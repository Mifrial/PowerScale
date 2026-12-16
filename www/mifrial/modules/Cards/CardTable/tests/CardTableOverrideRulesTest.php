<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Closure;
use JSONException;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Constant\CardTableLimits;
use Mifrial\Cards\CardTable\Service\CardTableOverrideRules;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use PHPUnit\Framework\TestCase;

final class CardTableOverrideRulesTest extends TestCase
{
    /**
     * Поля merged-схемы (включая второй тип), неизвестное/выключенное поле и маркер токена.
     *
     * @return void
     */
    public function testFieldsAndReservedMarker(): void
    {
        $rules = $this->rules(['fighter', 'scout']);
        $record = $this->record();
        self::assertSame('stance', $rules->normalizeFieldCode(' stance ', 'field'));
        $this->assertInvalidField(fn () => $rules->normalizeFieldCode('', 'field'), 'field');
        $this->assertInvalidField(fn () => $rules->normalizeFieldCode(5, 'field'), 'field');
        $valid = $rules->normalizeOverride($record, 1, false, 'agility', 3, ' turn ');
        self::assertSame(['field' => 'agility', 'value' => 3, 'until' => 'turn'], $valid);
        $this->assertInvalidField(
            fn () => $rules->normalizeOverride($record, 1, false, 'missing', 1, 'turn'),
            'field',
        );
        $this->assertInvalidField(
            fn () => $rules->normalizeOverride($record, 1, false, CardTableLimits::DESTROY_AT_TURN_END, true, 'turn'),
            'field',
        );
        $marker = $rules->normalizeOverride($record, 1, true, CardTableLimits::DESTROY_AT_TURN_END, true, 'end');
        self::assertTrue($marker['value']);
        $this->assertInvalidField(
            fn () => $rules->normalizeOverride($record, 1, true, CardTableLimits::DESTROY_AT_TURN_END, 'yes', 'end'),
            'value',
        );
        $this->assertInvalidField(
            fn () => $rules->normalizeOverride($record, 1, true, CardTableLimits::DESTROY_AT_TURN_END, null, 'end'),
            'value',
        );

        $data = DuelManifest::data();
        foreach ($data['types'][0]['fields'] as &$field) {
            if (($field['code'] ?? null) === 'stance') {
                $field['active'] = false;
            }
        }
        unset($field);
        $inactiveRules = $this->rules(['fighter'], $data);
        $inactiveRecord = $this->record($data);
        $this->assertInvalidField(
            fn () => $inactiveRules->normalizeOverride($inactiveRecord, 1, false, 'stance', 'x', 'turn'),
            'field',
        );
    }

    /**
     * Проверка и нормализация значения по каждому CardFieldType и лимиты.
     *
     * @return void
     */
    public function testValuesByType(): void
    {
        $rules = $this->rules(['fighter', 'scout']);
        $record = $this->record();
        self::assertSame('x', $rules->normalizeOverride($record, 1, false, 'stance', 'x', 'turn')['value']);
        self::assertSame(1.5, $rules->normalizeOverride($record, 1, false, 'might', 1.5, 'turn')['value']);
        self::assertTrue($rules->normalizeOverride($record, 1, false, 'elite', true, 'turn')['value']);
        self::assertSame(
            ['a', 'b'],
            $rules->normalizeOverride($record, 1, false, 'keywords', [' a ', 'a', 'b', ' '], 'turn')['value'],
        );
        self::assertSame(2, $rules->normalizeOverride($record, 1, false, 'portrait', 2, 'turn')['value']);
        self::assertSame('<p>x</p>', $rules->normalizeOverride($record, 1, false, 'rules', '<p>x</p>', 'turn')['value']);

        $invalid = [
            ['stance', 5, 'value'],
            ['stance', str_repeat('a', CardTableLimits::TEXT_MAX + 1), 'value'],
            ['rules', str_repeat('a', CardTableLimits::HTML_MAX + 1), 'value'],
            ['might', '5', 'value'],
            ['might', true, 'value'],
            ['might', NAN, 'value'],
            ['might', new JsonObject(['x' => 1]), 'value'],
            ['elite', 1, 'value'],
            ['elite', 'true', 'value'],
            ['keywords', 'a', 'value'],
            ['keywords', [1], 'value'],
            ['keywords', array_map(static fn (int $i): string => 't' . $i, range(1, 129)), 'value'],
            ['keywords', [str_repeat('a', 65)], 'value'],
            ['portrait', 0, 'value'],
            ['portrait', -1, 'value'],
            ['portrait', 1, 'value'],
            ['portrait', 99, 'value'],
            ['portrait', null, 'value'],
            ['might', $this->nestedArray(9), 'value'],
        ];
        foreach ($invalid as [$field, $value, $expectedField]) {
            $this->assertInvalidField(
                fn () => $rules->normalizeOverride($record, 1, false, $field, $value, 'turn'),
                $expectedField,
            );
        }

        self::assertSame('turn', $rules->normalizeUntil(' turn '));
        $this->assertInvalidField(fn () => $rules->normalizeUntil('  '), 'until');
        $this->assertInvalidField(fn () => $rules->normalizeUntil(str_repeat('a', 256)), 'until');
        $this->assertInvalidField(fn () => $rules->normalizeUntil(5), 'until');
    }

    /**
     * Поддерживает ли карта JsonValue-объект без поломки.
     *
     * @return void
     */
    public function testObjectPayloadRejected(): void
    {
        $rules = $this->rules(['fighter']);
        $record = $this->record();
        $value = ['nested' => ['a' => 1]];
        $object = new JsonObject($value);
        $this->assertInvalidField(
            fn () => $rules->normalizeOverride($record, 1, false, 'might', $object, 'turn'),
            'value',
        );
        $this->assertInvalidField(
            fn () => $rules->normalizeOverride($record, 1, false, 'might', ['a' => 1], 'turn'),
            'value',
        );
        try {
            json_encode($object, JSON_THROW_ON_ERROR);
        } catch (JSONException $exception) {
            self::fail($exception->getMessage());
        }
    }

    /**
     * Создаёт правила с определением и набором.
     *
     * @param array<int, string> $types Типы определения.
     * @param array<string, mixed>|null $manifestData Данные манифеста.
     *
     * @return CardTableOverrideRules Правила.
     */
    private function rules(array $types, ?array $manifestData = null): CardTableOverrideRules
    {
        $validator = new RuleSetManifestValidator();
        $data = $manifestData ?? DuelManifest::data();
        $store = new InMemoryOpenedRecords([[
            'id' => 1,
            'code' => 'duel',
            'manifest' => $validator->validateManifest($data)->toArray(),
            'active' => true,
        ]]);
        $manifests = new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());
        $definition = CardDefinitionRecord::fromNormalized([
            'id' => 1,
            'set_id' => 1,
            'form' => 'typed',
            'types' => $types,
            'name' => 'Боец',
            'fields' => [],
            'image_id' => null,
            'active' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
        $set = CardSetRecord::fromNormalized([
            'id' => 1,
            'owner_id' => 1,
            'ruleset' => 'duel',
            'name' => 'Набор',
            'active' => true,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
        $definitions = $this->createMock(ICardDefinitions::class);
        $definitions->method('getDefinition')->willReturn($definition);
        $sets = $this->createMock(ICardSets::class);
        $sets->method('getSet')->willReturn($set);
        $files = $this->createMock(IFiles::class);
        $file = FileRecord::fromNormalized([
            'id' => 2,
            'public_id' => str_repeat('a', 32),
            'owner_id' => 1,
            'original_name' => 'portrait.png',
            'mime' => 'image/png',
            'size' => 10,
            'sha256' => str_repeat('b', 64),
            'storage_path' => 'aa/bb/' . str_repeat('a', 32),
            'width' => 10,
            'height' => 10,
            'is_archived' => false,
            'created_at' => DateTime::fromUnix(1),
        ]);
        $files->method('activeFiles')->willReturnCallback(
            static fn (array $ids): array => in_array(2, $ids, true) ? [2 => $file] : [],
        );

        return new CardTableOverrideRules($manifests, $definitions, $sets, $files);
    }

    /**
     * Запись системы правил duel.
     *
     * @param array<string, mixed>|null $data Данные манифеста.
     *
     * @return RuleSetRecord Запись.
     */
    private function record(?array $data = null): RuleSetRecord
    {
        $validator = new RuleSetManifestValidator();
        $store = new InMemoryOpenedRecords([[
            'id' => 1,
            'code' => 'duel',
            'manifest' => $validator->validateManifest($data ?? DuelManifest::data())->toArray(),
            'active' => true,
        ]]);

        return (new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger()))
            ->getByCode('duel');
    }

    /**
     * Вложенный список заданной глубины.
     *
     * @param int $depth Глубина.
     *
     * @return array<int, mixed> Значение.
     */
    private function nestedArray(int $depth): array
    {
        $value = 1;
        for ($index = 0; $index < $depth; $index++) {
            $value = [$value];
        }

        return is_array($value) ? $value : [];
    }

    /**
     * Проверяет CARD_INVALID и details.field.
     *
     * @param Closure(): void $action Действие.
     * @param string $field Поле.
     *
     * @return void
     */
    private function assertInvalidField(Closure $action, string $field): void
    {
        try {
            $action();
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
