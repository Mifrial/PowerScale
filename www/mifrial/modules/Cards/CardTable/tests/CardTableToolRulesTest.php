<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Closure;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Service\CardTableToolRules;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardTableToolRulesTest extends TestCase
{
    /**
     * Типы счётчиков из активных tokenTypes, включая +1/+1 и duel; выключенный тип запрещён.
     *
     * @return void
     */
    public function testCounterTypes(): void
    {
        $store = $this->manifestStore();
        $manifests = $this->manifests($store);
        $rules = new CardTableToolRules($manifests);
        $dki = $manifests->getByCode('dki');
        $duel = $manifests->getByCode('duel');
        self::assertSame('+1/+1', $rules->normalizeCounterType($dki, ' +1/+1 '));
        self::assertSame('shield', $rules->normalizeCounterType($duel, 'shield'));
        self::assertSame('poison', $rules->normalizeCounterType($duel, 'poison'));
        $this->assertInvalidField(fn () => $rules->normalizeCounterType($duel, 'reaction'), 'type');
        $this->assertInvalidField(fn () => $rules->normalizeCounterType($dki, 'missing'), 'type');
        self::assertSame('stored', $rules->normalizeCounterTypeCode(' stored '));

        $data = DkiManifest::data();
        $data['tokenTypes'][0]['active'] = false;
        $inactive = $this->manifestRecord($data);
        $this->assertInvalidField(fn () => $rules->normalizeCounterType($inactive, 'hp'), 'type');
        self::assertSame('hp', $rules->findTokenType($inactive, 'hp')?->getCode());
    }

    /**
     * Границы count/delta/round/phase и нормализация целей.
     *
     * @return void
     */
    public function testBoundsAndTargets(): void
    {
        $rules = new CardTableToolRules($this->manifests($this->manifestStore()));
        self::assertSame(0, $rules->normalizeCounterCount(0));
        self::assertSame(1000000, $rules->normalizeCounterCount(1000000));
        $this->assertInvalidField(fn () => $rules->normalizeCounterCount(-1), 'count');
        $this->assertInvalidField(fn () => $rules->normalizeCounterCount(1000001), 'count');
        $this->assertInvalidField(fn () => $rules->normalizeCounterCount(1.5), 'count');
        $this->assertInvalidField(fn () => $rules->normalizeCounterCount('1'), 'count');
        self::assertSame(-1000000, $rules->normalizeCounterDelta(-1000000));
        $this->assertInvalidField(fn () => $rules->normalizeCounterDelta(1000001), 'delta');

        self::assertSame(7, $rules->normalizeTargetId(CounterTargetType::TABLE, null, 7));
        self::assertSame(7, $rules->normalizeTargetId(CounterTargetType::TABLE, 7, 7));
        $this->assertInvalidField(fn () => $rules->normalizeTargetId(CounterTargetType::TABLE, 8, 7), 'targetId');
        $this->assertInvalidField(fn () => $rules->normalizeTargetId(CounterTargetType::CARD, null, 7), 'targetId');
        self::assertSame(3, $rules->normalizeTargetId(CounterTargetType::ZONE, 3, 7));

        self::assertSame(0, $rules->normalizeRound(0));
        self::assertSame(1000000, $rules->normalizeRound(1000000));
        $this->assertInvalidField(fn () => $rules->normalizeRound(-1), 'round');
        $this->assertInvalidField(fn () => $rules->normalizeRound(1000001), 'round');
        $this->assertInvalidField(fn () => $rules->normalizeRound(1.5), 'round');
        self::assertSame('', $rules->normalizePhase('   '));
        self::assertSame('main phase', $rules->normalizePhase(' main phase '));
        $this->assertInvalidField(fn () => $rules->normalizePhase(str_repeat('a', 65)), 'phase');
    }

    /**
     * Append-позиции и нормализация состояния переноса.
     *
     * @return void
     */
    public function testPositionsAndMoveState(): void
    {
        $rules = new CardTableToolRules($this->manifests($this->manifestStore()));
        $cards = [$this->instance(1, 1, 2, true, true, 5)];
        self::assertSame(6, $rules->appendPosition($cards, 'targetZoneId'));
        self::assertSame(0, $rules->appendPosition([], 'targetZoneId'));
        $maxed = [$this->instance(1, 1, 2, true, true, 1000000)];
        $this->assertInvalidField(fn () => $rules->appendPosition($maxed, 'targetZoneId'), 'targetZoneId');
        $this->assertInvalidField(fn () => $rules->assertPosition(-1), 'position');

        $card = $this->instance(1, 1, 2, true, true, 0);
        $hand = CardZoneRecord::fromNormalized([
            'id' => 1, 'table_id' => 1, 'seat_id' => 2, 'scope_key' => 'seat:2', 'code' => 'hand', 'position' => 0,
        ]);
        $handState = $rules->normalizeMoveState($card, $hand, $this->zones()['hand']);
        self::assertFalse($handState['face_up']);
        self::assertFalse($handState['rotated']);
        self::assertSame(2, $handState['controller_seat_id']);
        self::assertSame(1, $handState['owner_seat_id']);
        $deck = CardZoneRecord::fromNormalized([
            'id' => 2, 'table_id' => 1, 'seat_id' => null, 'scope_key' => 'table', 'code' => 'deck', 'position' => 0,
        ]);
        $deckState = $rules->normalizeMoveState($card, $deck, $this->zones()['deck']);
        self::assertFalse($deckState['face_up']);
        self::assertNull($deckState['controller_seat_id']);
        $stack = CardZoneRecord::fromNormalized([
            'id' => 3, 'table_id' => 1, 'seat_id' => null, 'scope_key' => 'table', 'code' => 'stack', 'position' => 0,
        ]);
        $stackState = $rules->normalizeMoveState($card, $stack, $this->zones()['stack']);
        self::assertTrue($stackState['face_up']);
        self::assertSame(2, $stackState['controller_seat_id']);
        self::assertTrue($rules->isPrivateZone($this->zones()['hand'], $hand));
        self::assertTrue($rules->isPublicCardFace($card, $stack, $this->zones()['stack']));
        self::assertFalse($rules->isPublicCardFace($card, $stack, $this->zones()['stack'], false));
    }

    /**
     * Проверка определения/набора/типов фишки и наличия definition_id у источника.
     *
     * @return void
     */
    public function testTokenDefinitionAndSource(): void
    {
        $manifests = $this->manifests($this->manifestStore());
        $rules = new CardTableToolRules($manifests);
        $record = $manifests->getByCode('dki');
        $table = $this->table();
        $set = $this->set(1, 'dki', true);
        $definition = $this->definition(1, ['creature', 'wall'], CardForm::TYPED, true);
        $rules->assertTokenDefinition($table, $record, $definition, $set);
        $this->assertInvalidField(
            fn () => $rules->assertTokenDefinition(
                $table,
                $record,
                $this->definition(1, ['creature'], CardForm::TYPED, false),
                $set,
            ),
            'definitionId',
        );
        $this->assertInvalidField(
            fn () => $rules->assertTokenDefinition($table, $record, $definition, $this->set(1, 'dki', false)),
            'definitionId',
        );
        $this->assertInvalidField(
            fn () => $rules->assertTokenDefinition($table, $record, $definition, $this->set(1, 'duel', true)),
            'definitionId',
        );
        $this->assertInvalidField(
            fn () => $rules->assertTokenDefinition(
                $table,
                $record,
                $this->definition(1, ['missing'], CardForm::TYPED, true),
                $set,
            ),
            'definitionId',
        );
        $rules->assertTokenDefinition(
            $table,
            $record,
            $this->definition(2, [], CardForm::IMAGE, true),
            $set,
        );
        $rules->assertTokenSource($this->instance(1, 1, 2, true, false, 0));
        $this->assertInvalidField(
            fn () => $rules->assertTokenSource($this->instance(1, 1, 2, true, false, 0, null)),
            'sourceInstanceId',
        );
    }

    /**
     * Порт манифестов.
     *
     * @param InMemoryOpenedRecords $store Строки.
     *
     * @return RuleSetManifests Порт.
     */
    private function manifests(InMemoryOpenedRecords $store): RuleSetManifests
    {
        $validator = new RuleSetManifestValidator();

        return new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());
    }

    /**
     * Хранилище dki/duel.
     *
     * @return InMemoryOpenedRecords Строки.
     */
    private function manifestStore(): InMemoryOpenedRecords
    {
        $validator = new RuleSetManifestValidator();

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
        ]);
    }

    /**
     * Запись манифеста по данным.
     *
     * @param array<string, mixed> $data Данные.
     *
     * @return RuleSetRecord Запись.
     */
    private function manifestRecord(array $data): RuleSetRecord
    {
        $validator = new RuleSetManifestValidator();
        $store = new InMemoryOpenedRecords([[
            'id' => 1,
            'code' => 'dki',
            'manifest' => $validator->validateManifest($data)->toArray(),
            'active' => true,
        ]]);

        return $this->manifests($store)->getByCode('dki');
    }

    /**
     * Стол.
     *
     * @return CardTableRecord Стол.
     */
    private function table(): CardTableRecord
    {
        return CardTableRecord::fromNormalized([
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => 'running',
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => 1,
            'round' => 0,
            'phase' => '',
            'hot_seat' => false,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Экземпляр.
     *
     * @param int $id Id.
     * @param int $zoneId Зона.
     * @param int|null $controller Контроллер.
     * @param bool $faceUp Лицом вверх.
     * @param bool $rotated Повёрнута.
     * @param int $position Позиция.
     * @param int|null $definitionId Определение.
     *
     * @return CardInstanceRecord Запись.
     */
    private function instance(
        int $id,
        int $zoneId,
        ?int $controller,
        bool $faceUp,
        bool $rotated,
        int $position,
        ?int $definitionId = 1,
    ): CardInstanceRecord {
        return CardInstanceRecord::fromNormalized([
            'id' => $id,
            'zone_id' => $zoneId,
            'definition_id' => $definitionId,
            'source_instance_id' => null,
            'owner_seat_id' => 1,
            'controller_seat_id' => $controller,
            'face_up' => $faceUp,
            'rotated' => $rotated,
            'is_token' => false,
            'position' => $position,
        ]);
    }

    /**
     * Объявления зон.
     *
     * @return array<string, ManifestZone> Зоны.
     */
    private function zones(): array
    {
        $data = DkiManifest::data();
        $manifest = (new RuleSetManifestValidator())->validateManifest($data);
        $zones = [];
        foreach ($manifest->getModes()[0]->getZones() as $zone) {
            $zones[$zone->getCode()] = $zone;
        }

        return $zones;
    }

    /**
     * Набор.
     *
     * @param int $id Id.
     * @param string $ruleset Система.
     * @param bool $active Активен.
     *
     * @return CardSetRecord Набор.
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
     * Определение.
     *
     * @param int $id Id.
     * @param array<int, string> $types Типы.
     * @param CardForm $form Форма.
     * @param bool $active Активно.
     *
     * @return CardDefinitionRecord Определение.
     */
    private function definition(int $id, array $types, CardForm $form, bool $active): CardDefinitionRecord
    {
        return CardDefinitionRecord::fromNormalized([
            'id' => $id,
            'set_id' => 1,
            'form' => $form->value,
            'types' => $types,
            'name' => 'Карта',
            'fields' => [],
            'image_id' => null,
            'active' => $active,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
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
