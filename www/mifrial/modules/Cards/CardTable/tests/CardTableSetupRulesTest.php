<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupChoiceRecord;
use Mifrial\Cards\CardTable\Dto\TableSetupZoneInput;
use Mifrial\Cards\CardTable\Service\CardTableSetupRules;
use Mifrial\Cards\CardTable\Service\CardTableShuffler;
use Mifrial\Cards\CardTable\Service\CardTableZoneOrder;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardTableSetupRulesTest extends TestCase
{
    /**
     * Дека: активная/неактивная/несовпадение TableKind/чужая допустима.
     *
     * @return void
     */
    public function testValidateDeck(): void
    {
        $rules = $this->setupRules();
        $table = $this->table();
        self::assertSame(1, $rules->validateDeck($table, 1)->getId());
        // Чужая дека того же TableKind допустима.
        self::assertSame(2, $rules->validateDeck($table, 2)->getId());
        $this->assertInvalidField(fn () => $rules->validateDeck($table, 3), 'deckId');
        $this->assertInvalidField(fn () => $rules->validateDeck($table, 4), 'deckId');
        try {
            $rules->validateDeck($table, 999);
            self::fail('Ожидался CARD_NOT_FOUND');
        } catch (CardNotFoundException $exception) {
            self::assertSame('CARD_NOT_FOUND', $exception->getErrorCode());
        }
        $this->assertInvalidField(fn () => $rules->validateDeck($table, 999, true), 'deckId');
    }

    /**
     * Ручные зоны любого кода, min/max, активность определений/наборов/типов.
     *
     * @return void
     */
    public function testManualZonesAndDefinitions(): void
    {
        $manifest = $this->manifestRecord($this->modifiedManifest());
        $rules = $this->setupRules($this->manifestStore($this->modifiedManifest()));
        $table = $this->table();
        $mode = $rules->requireActiveTableManifest($table)['mode'];
        $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::SEAT, [
            new TableSetupZoneInput('extra_manual', [1, 3]),
            new TableSetupZoneInput('hero', [1]),
        ]);
        $this->assertInvalidField(
            fn () => $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::SEAT, [
                new TableSetupZoneInput('extra_manual', [1, 3, 1]),
                new TableSetupZoneInput('hero', [1]),
            ]),
            'zones.0.definitionIds',
        );
        $this->assertInvalidField(
            fn () => $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::SEAT, [
                new TableSetupZoneInput('extra_manual', [1]),
            ]),
            'zones.seat.hero',
        );
        $this->assertInvalidField(
            fn () => $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::SEAT, [
                new TableSetupZoneInput('hero', [2]),
            ]),
            'zones.0.definitionIds',
        );
        $this->assertInvalidField(
            fn () => $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::SEAT, [
                new TableSetupZoneInput('hero', [5]),
            ]),
            'zones.0.definitionIds',
        );
        $this->assertInvalidField(
            fn () => $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::TABLE, [
                new TableSetupZoneInput('hero', [1]),
            ]),
            'zones.0.zoneCode',
        );
        $rules->validateZoneChoices($table, $manifest, $mode, \Mifrial\Cards\Card\Enum\ZoneScope::TABLE, [
            new TableSetupZoneInput('table_manual', [3]),
        ]);
    }

    /**
     * DrawFromDeck материализуется в объявленную зону любого kind; строго по source.
     *
     * @return void
     */
    public function testDeckPlanStrictlyBySource(): void
    {
        $rules = $this->setupRules();
        $table = $this->table();
        $mode = $rules->requireActiveTableManifest($table)['mode'];
        $plan = $rules->getDeckPlan($mode);
        self::assertTrue($plan['hasSource']);
        self::assertNotNull($plan['deckZone']);
        self::assertSame('deck', $plan['deckZone']->getCode());
        self::assertSame('hand', $plan['drawZones'][0]->getCode());
        self::assertCount(1, $plan['drawZones']);
        $rules->validateDrawCounts($mode, [1 => [1, 2, 3, 4]]);
        $this->assertInvalidField(fn () => $rules->validateDrawCounts($mode, [1 => [1, 2, 3]]), 'deck');
        $modifiedRules = $this->setupRules($this->manifestStore($this->modifiedManifest()));
        $modifiedMode = $modifiedRules->requireActiveTableManifest($table)['mode'];
        self::assertSame('battlefield', $modifiedRules->getDeckPlan($modifiedMode)['drawZones'][1]->getCode());

        $deckNoneRules = $this->setupRules($this->manifestStore($this->withoutDeckSources()));
        $modeNone = $deckNoneRules->requireActiveTableManifest($table)['mode'];
        self::assertFalse($deckNoneRules->getDeckPlan($modeNone)['hasSource']);

        $onlyDraw = $this->withoutDeckSources();
        foreach ($onlyDraw['modes'][0]['zones'] as &$zone) {
            if (($zone['code'] ?? null) === 'battlefield') {
                $zone['starting'] = ['source' => 'drawFromDeck', 'count' => 2];
            }
        }
        unset($zone);
        $brokenRules = $this->setupRules($this->manifestStore($onlyDraw));
        $modeBroken = $brokenRules->requireActiveTableManifest($table)['mode'];
        self::assertTrue($brokenRules->getDeckPlan($modeBroken)['hasSource']);
        self::assertNull($brokenRules->getDeckPlan($modeBroken)['deckZone']);
    }

    /**
     * Stale-строки сетапа и старт-условия; свободные незанятые стулья допустимы.
     *
     * @return void
     */
    public function testStartValidationAndStaleSetup(): void
    {
        $manifest = $this->manifestRecord($this->modifiedManifest());
        $rules = $this->setupRules($this->manifestStore($this->modifiedManifest()));
        $table = $this->table();
        $mode = $rules->requireActiveTableManifest($table)['mode'];
        $seats = [
            $this->seat(1, 1, 1, null, 1),
            $this->seat(2, 2, 2, null, 1),
            $this->seat(3, 3, null, null, null),
        ];
        $choices = [
            $this->choice(1, 1, 'hero', 1, 0),
            $this->choice(2, 2, 'hero', 1, 0),
            $this->choice(3, null, 'table_manual', 3, 0),
        ];
        $rules->validateStart($table, $manifest, $mode, $seats, $choices);
        $this->assertInvalidField(
            fn () => $rules->validateStart($table, $manifest, $mode, [
                $this->seat(1, 1, 1, null, 1),
                $this->seat(2, 2, null, 2, 1),
            ], [$this->choice(1, 1, 'hero', 1, 0), $this->choice(2, 2, 'hero', 1, 0)]),
            'reserved',
        );
        $this->assertInvalidField(
            fn () => $rules->validateStart($table, $manifest, $mode, [
                $this->seat(1, 1, 1, null, 1),
                $this->seat(2, 2, null, null, null),
            ], [$this->choice(1, 1, 'hero', 1, 0)]),
            'seats',
        );
        $this->assertInvalidField(
            fn () => $rules->validateStart($table, $manifest, $mode, $seats, [
                $this->choice(1, 1, 'hero', 1, 0),
                $this->choice(2, 2, 'hero', 1, 0),
                $this->choice(1, 1, 'battlefield', 3, 0),
            ]),
            'zones.seat.battlefield',
        );
        // Свежая валидная строка убирает stale.
        $rules->validateStart($table, $manifest, $mode, $seats, $choices);
    }

    /**
     * Хот-сит 3 и 5 стульев: все заняты, деки у всех, одна дека независимо допустима,
     * ручные зоны по каждому стулу, инварианты хранения.
     *
     * @return void
     */
    public function testHotSeatStartValidationAndDecksForThreeAndFiveSeats(): void
    {
        $manifest = $this->manifestRecord($this->modifiedManifest());
        $rules = $this->setupRules($this->manifestStore($this->modifiedManifest()));
        $table = $this->table(true);
        $mode = $rules->requireActiveTableManifest($table)['mode'];

        foreach ([3, 5] as $count) {
            $seats = [];
            for ($position = 1; $position <= $count; $position++) {
                $seats[] = $this->seat(
                    $position,
                    $position,
                    $position === 1 ? 1 : null,
                    null,
                    1,
                );
            }

            $choices = [];
            foreach ($seats as $index => $seat) {
                $choices[] = $this->choice(100 + $index, $seat->getId(), 'hero', 1, 0);
            }

            // Одна и та же дека 1 на всех стульях допустима.
            $rules->validateStart($table, $manifest, $mode, $seats, $choices);

            // Разные деки (1 и 2).
            $different = $seats;
            $different[1] = $this->seat(2, 2, null, null, 2);
            $rules->validateStart($table, $manifest, $mode, $different, $choices);

            // Зоны и выборы по каждому стулу.
            $withSeatZones = $choices;
            $withSeatZones[] = $this->choice(200, 1, 'extra_manual', 1, 0);
            $rules->validateStart($table, $manifest, $mode, $seats, $withSeatZones);

            // Без деки любого стула — CARD_INVALID deckId.
            $missing = $seats;
            $missing[$count - 1] = $this->seat($count, $count, null, null, null);
            $this->assertInvalidField(
                fn () => $rules->validateStart($table, $manifest, $mode, $missing, $choices),
                'deckId',
            );

            // Неактивная и чужая (duel) деки отвергаются.
            foreach ([3, 4] as $badDeckId) {
                $bad = $seats;
                $bad[0] = $this->seat(1, 1, 1, null, $badDeckId);
                $this->assertInvalidField(
                    fn () => $rules->validateStart($table, $manifest, $mode, $bad, $choices),
                    'deckId',
                );
            }

            // Резерв в хот-сит-столе запрещён.
            $reserved = $seats;
            $reserved[1] = $this->seat(2, 2, null, 2, 1);
            $this->assertInvalidField(
                fn () => $rules->validateStart($table, $manifest, $mode, $reserved, $choices),
                'reserved',
            );

            // Не-хост-стул не может хранить user_id.
            $strayUser = $seats;
            $strayUser[1] = $this->seat(2, 2, 2, null, 1);
            $this->assertInvalidField(
                fn () => $rules->validateStart($table, $manifest, $mode, $strayUser, $choices),
                'seats',
            );
        }
    }

    /**
     * Верх колоды, вставка/переиндексация, перемешивание — мультимножество.
     *
     * @return void
     */
    public function testZoneOrderAndShuffler(): void
    {
        $order = new CardTableZoneOrder();
        $cards = [$this->card(1, 5, 2), $this->card(2, 5, 1), $this->card(3, 0, 3)];
        $sorted = $order->sort($cards);
        self::assertSame([3, 1, 2], array_map(static fn (CardInstanceRecord $c): int => $c->getId(), $sorted));
        self::assertSame(3, $order->top($cards)?->getId());
        self::assertSame(
            [['id' => 3, 'position' => 0], ['id' => 1, 'position' => 1], ['id' => 2, 'position' => 2]],
            $order->planReindex($sorted),
        );
        $inserted = $order->insert($sorted, $cards[0], 2);
        self::assertSame([3, 2, 1], array_map(static fn (CardInstanceRecord $c): int => $c->getId(), $inserted));
        $shuffler = new CardTableShuffler();
        $shuffled = $shuffler->shuffle([1, 2, 3, 4, 5, 6, 7]);
        sort($shuffled);
        self::assertSame([1, 2, 3, 4, 5, 6, 7], $shuffled);
    }

    /**
     * Ошибка CARD_INVALID с полем.
     *
     * @param callable $action Действие.
     * @param string $field Поле.
     *
     * @return void
     */
    private function assertInvalidField(callable $action, string $field): void
    {
        try {
            $action();
            self::fail('Ожидался CARD_INVALID');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }

    /**
     * Правила с моками портов.
     *
     * @param InMemoryOpenedRecords|null $store Манифесты.
     *
     * @return CardTableSetupRules Правила.
     */
    private function setupRules(?InMemoryOpenedRecords $store = null): CardTableSetupRules
    {
        $validator = new RuleSetManifestValidator();
        $store ??= $this->manifestStore();
        $manifests = new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());
        $decks = $this->createMock(ICardDecks::class);
        $decks->method('getDeck')->willReturnCallback(function (int $id): CardDeckRecord {
            $decks = [
                1 => ['dki', 'commander', true],
                2 => ['dki', 'commander', true],
                3 => ['dki', 'commander', false],
                4 => ['duel', 'arena', true],
            ];
            if (!isset($decks[$id])) {
                throw new CardNotFoundException('Card deck was not found');
            }

            return CardDeckRecord::fromNormalized([
                'id' => $id,
                'owner_id' => 9,
                'ruleset' => $decks[$id][0],
                'mode' => $decks[$id][1],
                'name' => 'Дека',
                'active' => $decks[$id][2],
                'created_at' => DateTime::fromUnix(1),
                'updated_at' => DateTime::fromUnix(1),
            ]);
        });
        $definitions = $this->createMock(ICardDefinitions::class);
        $definitions->method('findByIds')->willReturnCallback(function (array $ids, bool $includeInactive = true): array {
            $all = [1 => [1, ['hero'], true], 3 => [1, ['enchantment', 'wall'], true], 2 => [1, ['hero'], false], 5 => [2, ['fighter'], true]];
            $result = [];
            foreach ($ids as $id) {
                if (!isset($all[$id]) || (!$includeInactive && !$all[$id][2])) {
                    continue;
                }

                $result[$id] = CardDefinitionRecord::fromNormalized([
                    'id' => $id,
                    'set_id' => $all[$id][0],
                    'form' => 'typed',
                    'types' => $all[$id][1],
                    'name' => 'Карта ' . $id,
                    'fields' => [],
                    'image_id' => null,
                    'active' => $all[$id][2],
                    'created_at' => DateTime::fromUnix(1),
                    'updated_at' => DateTime::fromUnix(1),
                ]);
            }

            return $result;
        });
        $sets = $this->createMock(ICardSets::class);
        $sets->method('findByIds')->willReturnCallback(function (array $ids, bool $includeInactive = true): array {
            $all = [1 => ['dki', true], 2 => ['duel', true], 3 => ['dki', false]];
            $result = [];
            foreach ($ids as $id) {
                if (!isset($all[$id]) || (!$includeInactive && !$all[$id][1])) {
                    continue;
                }

                $result[$id] = CardSetRecord::fromNormalized([
                    'id' => $id,
                    'owner_id' => 1,
                    'ruleset' => $all[$id][0],
                    'name' => 'Набор ' . $id,
                    'active' => $all[$id][1],
                    'created_at' => DateTime::fromUnix(1),
                    'updated_at' => DateTime::fromUnix(1),
                ]);
            }

            return $result;
        });

        return new CardTableSetupRules($manifests, $decks, $definitions, $sets);
    }

    /**
     * Хранилище манифестов.
     *
     * @param array<string, mixed>|null $dkiData Данные dki.
     *
     * @return InMemoryOpenedRecords Хранилище.
     */
    private function manifestStore(?array $dkiData = null): InMemoryOpenedRecords
    {
        $validator = new RuleSetManifestValidator();

        return new InMemoryOpenedRecords([
            [
                'id' => 1,
                'code' => 'dki',
                'manifest' => $validator->validateManifest($dkiData ?? DkiManifest::data())->toArray(),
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
     * Запись манифеста dki.
     *
     * @param array<string, mixed> $data Данные.
     *
     * @return \Mifrial\Cards\Card\Dto\RuleSetRecord Запись.
     */
    private function manifestRecord(array $data): \Mifrial\Cards\Card\Dto\RuleSetRecord
    {
        $validator = new RuleSetManifestValidator();
        $store = $this->manifestStore($data);
        $manifests = new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());

        return $manifests->getByCode('dki');
    }

    /**
     * DKI с дополнительными ручными зонами и drawFromDeck в battlefield.
     *
     * @return array<string, mixed> Данные.
     */
    private function modifiedManifest(): array
    {
        $data = DkiManifest::data();
        $data['modes'][0]['zones'][] = [
            'code' => 'extra_manual',
            'title' => 'Особая ручная',
            'scope' => 'seat',
            'kind' => 'storage',
            'visibility' => 'public',
            'ownerOnly' => true,
            'starting' => ['source' => 'manual', 'min' => 0, 'max' => 2],
        ];
        $data['modes'][0]['zones'][] = [
            'code' => 'table_manual',
            'title' => 'Ручная стола',
            'scope' => 'table',
            'kind' => 'storage',
            'visibility' => 'public',
            'ownerOnly' => false,
            'starting' => ['source' => 'manual', 'min' => 0, 'max' => 1],
        ];
        foreach ($data['modes'][0]['zones'] as &$zone) {
            if (($zone['code'] ?? null) === 'battlefield') {
                $zone['starting'] = ['source' => 'drawFromDeck', 'count' => 2];
            }
        }
        unset($zone);

        return $data;
    }

    /**
     * Манифест без seatDeck/drawFromDeck.
     *
     * @return array<string, mixed> Данные.
     */
    private function withoutDeckSources(): array
    {
        $data = DkiManifest::data();
        foreach ($data['modes'][0]['zones'] as &$zone) {
            if (in_array($zone['starting']['source'] ?? '', ['seatDeck', 'drawFromDeck'], true)) {
                $zone['starting'] = ['source' => 'none'];
            }
        }
        unset($zone);

        return $data;
    }

    /**
     * Стол.
     *
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return CardTableRecord Запись.
     */
    private function table(bool $hotSeat = false): CardTableRecord
    {
        return CardTableRecord::fromNormalized([
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => 'preparing',
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => null,
            'round' => 0,
            'phase' => '',
            'hot_seat' => $hotSeat,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Стул.
     *
     * @param int $id Id.
     * @param int $position Позиция.
     * @param int|null $userId Занявший.
     * @param int|null $reserved Резерв.
     * @param int|null $deckId Дека.
     *
     * @return CardTableSeatRecord Запись.
     */
    private function seat(int $id, int $position, ?int $userId, ?int $reserved, ?int $deckId): CardTableSeatRecord
    {
        return CardTableSeatRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'user_id' => $userId,
            'reserved_user_id' => $reserved,
            'position' => $position,
            'deck_id' => $deckId,
        ]);
    }

    /**
     * Строка сетапа.
     *
     * @param int $id Id.
     * @param int|null $seatId Стул.
     * @param string $zoneCode Зона.
     * @param int $definitionId Определение.
     * @param int $position Позиция.
     *
     * @return TableSetupChoiceRecord Запись.
     */
    private function choice(int $id, ?int $seatId, string $zoneCode, int $definitionId, int $position): TableSetupChoiceRecord
    {
        return TableSetupChoiceRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'seat_id' => $seatId,
            'scope_key' => $seatId === null ? 'table' : 'seat:' . $seatId,
            'zone_code' => $zoneCode,
            'definition_id' => $definitionId,
            'position' => $position,
        ]);
    }

    /**
     * Экземпляр карты.
     *
     * @param int $id Id.
     * @param int $position Позиция.
     * @param int $zoneId Зона.
     *
     * @return CardInstanceRecord Запись.
     */
    private function card(int $id, int $position, int $zoneId): CardInstanceRecord
    {
        return CardInstanceRecord::fromNormalized([
            'id' => $id,
            'zone_id' => $zoneId,
            'definition_id' => 1,
            'source_instance_id' => null,
            'owner_seat_id' => 1,
            'controller_seat_id' => 1,
            'face_up' => false,
            'rotated' => false,
            'is_token' => false,
            'position' => $position,
        ]);
    }
}
