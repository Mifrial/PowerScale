<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardDeck\Service\CardDeckRules;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use PHPUnit\Framework\TestCase;

final class CardDeckRulesTest extends TestCase
{
    /**
     * Имя, тип колоды и активность режима по манифесту без DKI-ветвлений.
     *
     * @return void
     */
    public function testNameAndCreateType(): void
    {
        $store = $this->manifestStore();
        $rules = new CardDeckRules($this->manifests($store));
        self::assertSame('Колода', $rules->normalizeName('  Колода  '));
        self::assertSame(str_repeat('a', 255), $rules->normalizeName(str_repeat('a', 255)));
        $this->assertInvalidField(fn () => $rules->normalizeName('   '), 'name');
        $this->assertInvalidField(fn () => $rules->normalizeName(str_repeat('a', 256)), 'name');

        self::assertSame(['ruleset' => 'dki', 'mode' => 'commander'], $rules->resolveCreateType(' dki ', 'commander'));
        self::assertSame(['ruleset' => 'duel', 'mode' => 'arena'], $rules->resolveCreateType('duel', 'arena'));
        self::assertSame(['ruleset' => 'custom', 'mode' => 'arena'], $rules->resolveCreateType('custom', 'arena'));
        $this->assertInvalidField(fn () => $rules->resolveCreateType('dki', 'missing'), 'mode');
        try {
            $rules->resolveCreateType('missing', 'commander');
            self::fail('Ожидалась ошибка отсутствия системы');
        } catch (CardNotFoundException) {
            self::assertTrue(true);
        }

        $duelRecord = $this->manifests($store)->getByCode('duel');
        $manifestData = $duelRecord->getManifest()->toArray();
        $manifestData['modes'][0]['active'] = false;
        $store->update($duelRecord->getId(), ['manifest' => $manifestData]);
        $this->assertInvalidField(fn () => $rules->resolveCreateType('duel', 'arena'), 'mode');

        $dkiRecord = $this->manifests($store)->getByCode('dki');
        $store->update($dkiRecord->getId(), ['active' => false]);
        $this->assertInvalidField(fn () => $rules->resolveCreateType('dki', 'commander'), 'ruleset');
    }

    /**
     * entries строго список объектов; {} / скаляры / дубли / границы отвергаются.
     *
     * @return void
     */
    public function testParseEntries(): void
    {
        $rules = new CardDeckRules($this->manifests($this->manifestStore()));
        self::assertSame([], $rules->parseEntries([]));

        $parsed = $rules->parseEntries([
            new JsonObject(['definitionId' => 1, 'count' => 2]),
            ['definitionId' => 2, 'count' => 1],
        ]);
        self::assertCount(2, $parsed);
        self::assertSame(1, $parsed[0]->getDefinitionId());
        self::assertSame(2, $parsed[0]->getCount());

        $invalidRoot = [
            new JsonObject([]),
            new JsonObject(['0' => ['definitionId' => 1, 'count' => 1]]),
            ['a' => ['definitionId' => 1, 'count' => 1]],
            null,
            'list',
            1,
            true,
        ];
        foreach ($invalidRoot as $raw) {
            $this->assertInvalidField(fn () => $rules->parseEntries($raw), 'entries');
        }

        $badElements = [
            [1],
            [[]],
            [null],
            [new JsonObject(['definitionId' => 1])],
            [new JsonObject(['definitionId' => 1, 'count' => 1, 'extra' => 1])],
            [['definitionId' => 0, 'count' => 1]],
            [['definitionId' => -1, 'count' => 1]],
            [['definitionId' => '1', 'count' => 1]],
            [['definitionId' => 1.0, 'count' => 1]],
            [['definitionId' => 1, 'count' => 0]],
            [['definitionId' => 1, 'count' => -1]],
            [['definitionId' => 1, 'count' => '1']],
            [['definitionId' => 1, 'count' => 1.0]],
            [['definitionId' => 1, 'count' => 2147483648]],
        ];
        foreach ($badElements as $raw) {
            try {
                $rules->parseEntries($raw);
                self::fail('Ожидалась CARD_INVALID');
            } catch (CardInvalidException $exception) {
                self::assertSame('CARD_INVALID', $exception->getErrorCode());
                self::assertStringStartsWith('entries.0.', (string) ($exception->getErrorDetails()['field'] ?? ''));
            }
        }

        $this->assertInvalidField(
            fn () => $rules->parseEntries([
                ['definitionId' => 7, 'count' => 1],
                ['definitionId' => 7, 'count' => 2],
            ]),
            'entries.1.definitionId',
        );
        self::assertSame(2147483647, $rules->parseEntries([['definitionId' => 7, 'count' => 2147483647]])[0]->getCount());
    }

    /**
     * Состав: одна система, multi-наборы, stale-строки и отсутствие лимитов механики.
     *
     * @return void
     */
    public function testValidateEntriesRules(): void
    {
        $rules = new CardDeckRules($this->manifests($this->manifestStore()));
        $deck = $this->deck('dki');
        $definitions = [
            1 => $this->definition(1, 1, true),
            2 => $this->definition(2, 1, false),
            3 => $this->definition(3, 2, true),
            4 => $this->definition(4, 3, true),
            5 => $this->definition(5, 5, true),
            6 => $this->definition(6, 2, true),
        ];
        $sets = [
            1 => $this->set(1, 'dki', true),
            2 => $this->set(2, 'dki', false),
            3 => $this->set(3, 'duel', true),
            5 => $this->set(5, 'dki', true),
        ];
        $stored = [
            $this->entryRecord(1, 2, 2),
            $this->entryRecord(2, 3, 3),
            $this->entryRecord(3, 1, 1),
        ];

        $entries = [
            $this->entryNew(1, 50),
            $this->entryNew(2, 2),
            $this->entryNew(3, 3),
            $this->entryNew(5, 1),
        ];
        $rules->validateEntries($deck, $entries, $stored, $definitions, $sets);

        $rules->validateEntries($deck, [$this->entryNew(1, 1)], $stored, $definitions, $sets);

        $this->assertInvalidField(
            fn () => $rules->validateEntries($deck, [$this->entryNew(2, 3)], $stored, $definitions, $sets),
            'entries.0.count',
        );
        $this->assertInvalidField(
            fn () => $rules->validateEntries(
                $deck,
                [$this->entryNew(2, 2), $this->entryNew(6, 1)],
                $stored,
                $definitions,
                $sets,
            ),
            'entries.1.definitionId',
        );
        $this->assertInvalidField(
            fn () => $rules->validateEntries($deck, [$this->entryNew(4, 1)], $stored, $definitions, $sets),
            'entries.0.definitionId',
        );
        $this->assertInvalidField(
            fn () => $rules->validateEntries($deck, [$this->entryNew(99, 1)], $stored, $definitions, $sets),
            'entries.0.definitionId',
        );

        $rules->validateEntries($deck, [], $stored, $definitions, $sets);
    }

    /**
     * Выключенная система/режим: только полный no-op состава.
     *
     * @return void
     */
    public function testDisabledTypeAndNoOp(): void
    {
        $store = $this->manifestStore();
        $rules = new CardDeckRules($this->manifests($store));
        $deck = $this->deck('dki');
        self::assertNull($rules->getDisabledTypeField($deck));
        $stored = [$this->entryRecord(1, 1, 2), $this->entryRecord(2, 2, 1)];

        $rules->assertEntriesUnchanged([$this->entryNew(2, 1), $this->entryNew(1, 2)], $stored, 'mode');
        $this->assertInvalidField(
            fn () => $rules->assertEntriesUnchanged([$this->entryNew(1, 2)], $stored, 'mode'),
            'mode',
        );
        $this->assertInvalidField(
            fn () => $rules->assertEntriesUnchanged(
                [$this->entryNew(1, 3), $this->entryNew(2, 1)],
                $stored,
                'mode',
            ),
            'mode',
        );
        $this->assertInvalidField(
            fn () => $rules->assertEntriesUnchanged(
                [$this->entryNew(1, 2), $this->entryNew(2, 1), $this->entryNew(3, 1)],
                $stored,
                'ruleset',
            ),
            'ruleset',
        );

        $dkiRecord = $this->manifests($store)->getByCode('dki');
        $manifestData = $dkiRecord->getManifest()->toArray();
        $manifestData['modes'][0]['active'] = false;
        $store->update($dkiRecord->getId(), ['manifest' => $manifestData]);
        self::assertSame('mode', $rules->getDisabledTypeField($deck));
        $store->update($dkiRecord->getId(), ['active' => false]);
        self::assertSame('ruleset', $rules->getDisabledTypeField($deck));
    }

    /**
     * DKI и duel плюс произвольная третья система в хранилище манифестов.
     *
     * @return InMemoryOpenedRecords Хранилище.
     */
    private function manifestStore(): InMemoryOpenedRecords
    {
        $validator = new RuleSetManifestValidator();
        $custom = DuelManifest::data();
        $custom['code'] = 'custom';
        $custom['title'] = 'Произвольная система';

        return new InMemoryOpenedRecords([
            [
                'id' => 1,
                'code' => 'dki',
                'manifest' => $validator->validateManifest(DkiManifest::data())->toArray(),
                'active' => true,
            ],
            [
                'id' => 2,
                'code' => 'duel',
                'manifest' => $validator->validateManifest(DuelManifest::data())->toArray(),
                'active' => true,
            ],
            [
                'id' => 3,
                'code' => 'custom',
                'manifest' => $validator->validateManifest($custom)->toArray(),
                'active' => true,
            ],
        ]);
    }

    /**
     * Порт манифестов поверх in-memory строк.
     *
     * @param InMemoryOpenedRecords $store Строки.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(InMemoryOpenedRecords $store): IRuleSetManifests
    {
        $validator = new RuleSetManifestValidator();

        return new RuleSetManifests(
            new CardRulesetRepository($store, $validator),
            $validator,
            new TypeSchemaMerger(),
        );
    }

    /**
     * Колода для проверок правил.
     *
     * @param string $ruleset Система.
     *
     * @return CardDeckRecord Запись.
     */
    private function deck(string $ruleset): CardDeckRecord
    {
        return CardDeckRecord::fromNormalized([
            'id' => 1,
            'owner_id' => 1,
            'ruleset' => $ruleset,
            'mode' => $ruleset === 'dki' ? 'commander' : 'arena',
            'name' => 'Дека',
            'active' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Строка определения.
     *
     * @param int $id Id.
     * @param int $setId Набор.
     * @param bool $active Активность.
     *
     * @return CardDefinitionRecord Запись.
     */
    private function definition(int $id, int $setId, bool $active): CardDefinitionRecord
    {
        return CardDefinitionRecord::fromNormalized([
            'id' => $id,
            'set_id' => $setId,
            'form' => 'typed',
            'types' => ['hero'],
            'name' => 'Карта',
            'fields' => [],
            'image_id' => null,
            'active' => $active,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Строка набора.
     *
     * @param int $id Id.
     * @param string $ruleset Система.
     * @param bool $active Активность.
     *
     * @return CardSetRecord Запись.
     */
    private function set(int $id, string $ruleset, bool $active): CardSetRecord
    {
        return CardSetRecord::fromNormalized([
            'id' => $id,
            'owner_id' => 1,
            'ruleset' => $ruleset,
            'name' => 'Набор',
            'active' => $active,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Сохранённая запись состава.
     *
     * @param int $id Id записи.
     * @param int $definitionId Определение.
     * @param int $count Количество.
     *
     * @return CardDeckEntryRecord Запись.
     */
    private function entryRecord(int $id, int $definitionId, int $count): CardDeckEntryRecord
    {
        return CardDeckEntryRecord::fromNormalized([
            'id' => $id,
            'deck_id' => 1,
            'definition_id' => $definitionId,
            'count' => $count,
        ]);
    }

    /**
     * Новая запись состава.
     *
     * @param int $definitionId Определение.
     * @param int $count Количество.
     *
     * @return CardDeckEntryNew Запись.
     */
    private function entryNew(int $definitionId, int $count): CardDeckEntryNew
    {
        return CardDeckEntryNew::fromNormalized(['definitionId' => $definitionId, 'count' => $count]);
    }

    /**
     * Проверяет CARD_INVALID и details.field.
     *
     * @param callable $action Действие.
     * @param string $field Ожидаемое поле.
     *
     * @return void
     */
    private function assertInvalidField(callable $action, string $field): void
    {
        try {
            $action();
            self::fail('Ожидалась CARD_INVALID');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
