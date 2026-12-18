<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\ManifestZone;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Cards\CardTable\Exception\CardTableConflictException;
use Mifrial\Cards\CardTable\Service\CardTableRules;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\User\Dto\UserRecord;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use PHPUnit\Framework\TestCase;

final class CardTableRulesTest extends TestCase
{
    /**
     * Имя, активные система/режим и отсутствие DKI-ветвлений.
     *
     * @return void
     */
    public function testNameAndActiveKind(): void
    {
        $rules = $this->rules($this->manifestStore());
        self::assertSame('Стол', $rules->normalizeName('  Стол  '));
        $this->assertInvalidField(fn () => $rules->normalizeName('  '), 'name');
        $this->assertInvalidField(fn () => $rules->normalizeName(str_repeat('a', 256)), 'name');
        self::assertSame('dki', $rules->resolveActiveRuleset(' dki ', 'commander')->getCode());
        self::assertSame('duel', $rules->resolveActiveRuleset('duel', 'arena')->getCode());
        $this->assertInvalidField(fn () => $rules->resolveActiveRuleset('dki', 'missing'), 'mode');
        try {
            $rules->resolveActiveRuleset('missing', 'commander');
            self::fail('Ожидался CARD_NOT_FOUND');
        } catch (CardNotFoundException $exception) {
            self::assertSame('CARD_NOT_FOUND', $exception->getErrorCode());
        }

        $store = $this->manifestStore();
        $rules = $this->rules($store);
        $duel = $rules->getManifestRecord('duel');
        $data = $duel->getManifest()->toArray();
        $data['modes'][0]['active'] = false;
        $store->update($duel->getId(), ['manifest' => $data]);
        $this->assertInvalidField(fn () => $rules->resolveActiveRuleset('duel', 'arena'), 'mode');
        $dki = $rules->getManifestRecord('dki');
        $store->update($dki->getId(), ['active' => false]);
        $this->assertInvalidField(fn () => $rules->resolveActiveRuleset('dki', 'commander'), 'ruleset');
    }

    /**
     * Строгий разбор стульев и резервов.
     *
     * @return void
     */
    public function testParseSeats(): void
    {
        $rules = $this->rules($this->manifestStore());
        self::assertSame(
            [['reservedUserId' => null], ['reservedUserId' => 2]],
            $rules->parseSeats([new JsonObject([]), ['reservedUserId' => 2]], 1),
        );
        $invalid = [
            [new JsonObject([])],
            [[], [], [], [], [], [], []],
            [[], ['reservedUserId' => 1]],
            [[], ['reservedUserId' => 2], ['reservedUserId' => 2]],
            [[], ['reservedUserId' => 99]],
            [['reservedUserId' => 2], []],
            [[], ['reservedUserId' => 2, 'extra' => 1]],
            new JsonObject([]),
        ];
        foreach ($invalid as $raw) {
            try {
                $rules->parseSeats($raw, 1);
                self::fail('Ожидался CARD_INVALID');
            } catch (CardInvalidException $exception) {
                self::assertSame('CARD_INVALID', $exception->getErrorCode());
            }
        }

        // Хот-сит: 2–6 стульев, пустые объекты, резервы запрещены.
        self::assertSame(
            [
                ['reservedUserId' => null],
                ['reservedUserId' => null],
                ['reservedUserId' => null],
            ],
            $rules->parseSeats(
                [new JsonObject([]), ['reservedUserId' => null], new JsonObject([])],
                1,
                true,
            ),
        );
        foreach (
            [
                [new JsonObject([])],
                [new JsonObject([]), ['reservedUserId' => 2]],
                [new JsonObject([]), ['reservedUserId' => null], ['reservedUserId' => 2]],
            ] as $raw
        ) {
            try {
                $rules->parseSeats($raw, 1, true);
                self::fail('Ожидался CARD_INVALID');
            } catch (CardInvalidException $exception) {
                self::assertSame('CARD_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Строгий разбор зон: {}/лишние ключи/дубли отвергаются.
     *
     * @return void
     */
    public function testParseZones(): void
    {
        $rules = $this->rules($this->manifestStore());
        $zones = $rules->parseZones([
            new JsonObject(['zoneCode' => 'hero', 'definitionIds' => [1]]),
            ['zoneCode' => 'battlefield', 'definitionIds' => []],
        ]);
        self::assertCount(2, $zones);
        self::assertSame('hero', $zones[0]->zoneCode);
        self::assertSame([1], $zones[0]->definitionIds);
        foreach (
            [
                new JsonObject([]),
                ['hero' => ['zoneCode' => 'hero', 'definitionIds' => []]],
                [['zoneCode' => 'hero', 'definitionIds' => [], 'extra' => 1]],
                [['zoneCode' => 'hero', 'definitionIds' => ['1']]],
                [
                    ['zoneCode' => 'hero', 'definitionIds' => [1]],
                    ['zoneCode' => 'hero', 'definitionIds' => [2]],
                ],
                null,
            ] as $raw
        ) {
            try {
                $rules->parseZones($raw);
                self::fail('Ожидался CARD_INVALID');
            } catch (CardInvalidException $exception) {
                self::assertSame('CARD_INVALID', $exception->getErrorCode());
                self::assertTrue((string) ($exception->getErrorDetails()['field'] ?? '') === 'zones' || str_starts_with((string) ($exception->getErrorDetails()['field'] ?? ''), 'zones.'));
            }
        }
    }

    /**
     * Роли, open-доступ, права зон и карт, рука приватна по смыслу.
     *
     * @return void
     */
    public function testRelationsAndPermissions(): void
    {
        $rules = $this->rules($this->manifestStore());
        $seats = [
            $this->seat(1, 1, 1, null),
            $this->seat(2, 2, null, null),
        ];
        $table = $this->table('preparing');
        self::assertSame('host', $rules->getRelation($table, $seats, 1));
        self::assertSame('open', $rules->getRelation($table, $seats, 9));
        $reserved = [$seats[0], $this->seat(2, 2, null, 5)];
        self::assertSame('reserved', $rules->getRelation($table, $reserved, 5));
        self::assertSame('seat', $rules->getRelation($this->table('running'), [$seats[0], $this->seat(2, 2, 2, null)], 2));
        self::assertSame('none', $rules->getRelation($this->table('running'), [$seats[0], $this->seat(2, 2, null, null), $this->seat(3, 3, null, null)], 9));

        $hotTable = $this->table('preparing', true);
        $hotSeats = [
            $this->seat(1, 1, 1, null),
            $this->seat(2, 2, null, null),
            $this->seat(3, 3, null, null),
        ];
        self::assertSame('host', $rules->getRelation($hotTable, $hotSeats, 1));
        self::assertSame('none', $rules->getRelation($hotTable, $hotSeats, 2));
        self::assertFalse($rules->hasOpenSeat($hotTable, $hotSeats));
        self::assertTrue($rules->isSeatOccupied($hotTable, $hotSeats[1]));

        $zone = CardZoneRecord::fromNormalized([
            'id' => 1,
            'table_id' => $table->getId(),
            'seat_id' => 2,
            'scope_key' => 'seat:2',
            'code' => 'graveyard',
            'position' => 2,
        ]);
        $zoneTwo = CardZoneRecord::fromNormalized([
            'id' => 2,
            'table_id' => $table->getId(),
            'seat_id' => null,
            'scope_key' => 'table',
            'code' => 'stack',
            'position' => 7,
        ]);
        $mode = $rules->findMode($rules->getManifestRecord('dki')->getManifest(), 'commander');
        self::assertNotNull($mode);
        $graveyard = $rules->findZone($mode, 'graveyard');
        $stack = $rules->findZone($mode, 'stack');
        self::assertInstanceOf(ManifestZone::class, $graveyard);
        self::assertInstanceOf(ManifestZone::class, $stack);
        $seatTwo = $seats[1];
        self::assertTrue($rules->canUseZone($graveyard, $zone, $seatTwo));
        self::assertFalse($rules->canUseZone($graveyard, $zone, $seats[0]));
        self::assertTrue($rules->canUseZone($stack, $zoneTwo, $seats[0]));
        $openCard = $this->instance(1, 2, true, null);
        $ownBack = $this->instance(2, 2, false, 2);
        $foreignBack = $this->instance(3, 2, false, 1);
        $noController = $this->instance(4, 2, false, null);
        self::assertTrue($rules->canActOnCard($openCard, $graveyard, $zone, $seatTwo));
        self::assertTrue($rules->canActOnCard($ownBack, $graveyard, $zone, $seatTwo));
        self::assertFalse($rules->canActOnCard($foreignBack, $graveyard, $zone, $seatTwo));
        self::assertFalse($rules->canActOnCard($noController, $graveyard, $zone, $seatTwo));
        self::assertTrue($rules->canActOnCard($openCard, $stack, $zoneTwo, $seats[0]));
        self::assertFalse($rules->canActOnCard($noController, $stack, $zoneTwo, $seats[0]));
    }

    /**
     * Статусы и конфликт версии с деталями.
     *
     * @return void
     */
    public function testStatusAndVersion(): void
    {
        $rules = $this->rules($this->manifestStore());
        $rules->assertStatus($this->table('preparing'), \Mifrial\Cards\CardTable\Enum\TableStatus::PREPARING);
        $this->assertInvalidField(
            fn () => $rules->assertStatus($this->table('running'), \Mifrial\Cards\CardTable\Enum\TableStatus::PREPARING),
            'status',
        );
        $rules->assertVersion($this->table('preparing'), 1);
        try {
            $rules->assertVersion($this->table('preparing'), 5);
            self::fail('Ожидался CARD_CONFLICT');
        } catch (CardTableConflictException $exception) {
            self::assertSame(['expectedVersion' => 5, 'actualVersion' => 1], $exception->getErrorDetails());
        }
    }

    /**
     * Ошибка CARD_INVALID с полем.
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
            self::fail('Ожидался CARD_INVALID');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }

    /**
     * Правила с моком учёток.
     *
     * @param InMemoryOpenedRecords $store Строки манифестов.
     *
     * @return CardTableRules Правила.
     */
    private function rules(InMemoryOpenedRecords $store): CardTableRules
    {
        $users = $this->createMock(IUserAccounts::class);
        $users->method('getByIds')->willReturnCallback(function (array $ids): array {
            $all = [1 => $this->user(1, true), 2 => $this->user(2, true), 3 => $this->user(3, false)];
            $result = [];
            foreach ($ids as $id) {
                if (isset($all[$id])) {
                    $result[$id] = $all[$id];
                }
            }

            return $result;
        });

        return new CardTableRules($this->manifests($store), $users);
    }

    /**
     * Строки манифестов dki/duel.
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
     * Порт манифестов.
     *
     * @param InMemoryOpenedRecords $store Строки.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(InMemoryOpenedRecords $store): IRuleSetManifests
    {
        $validator = new RuleSetManifestValidator();

        return new RuleSetManifests(new CardRulesetRepository($store, $validator), $validator, new TypeSchemaMerger());
    }

    /**
     * Учётка.
     *
     * @param int $id Id.
     * @param bool $active Активна.
     *
     * @return UserRecord Запись.
     */
    private function user(int $id, bool $active): UserRecord
    {
        return UserRecord::fromNormalized([
            'id' => $id,
            'login' => 'u' . $id,
            'email' => null,
            'name' => 'U' . $id,
            'surname' => null,
            'nickname' => null,
            'active' => $active,
            'registered_at' => DateTime::fromUnix(1),
            'deactivated_until' => null,
            'deactivate_reason' => null,
        ]);
    }

    /**
     * Стол.
     *
     * @param string $status Статус.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return CardTableRecord Запись.
     */
    private function table(string $status, bool $hotSeat = false): CardTableRecord
    {
        return CardTableRecord::fromNormalized([
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => $status,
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
     *
     * @return CardTableSeatRecord Запись.
     */
    private function seat(int $id, int $position, ?int $userId, ?int $reserved): CardTableSeatRecord
    {
        return CardTableSeatRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'user_id' => $userId,
            'reserved_user_id' => $reserved,
            'position' => $position,
            'deck_id' => null,
        ]);
    }

    /**
     * Экземпляр.
     *
     * @param int $id Id.
     * @param int $zoneId Зона.
     * @param bool $faceUp Лицом вверх.
     * @param int|null $controller Контроллер.
     *
     * @return CardInstanceRecord Запись.
     */
    private function instance(int $id, int $zoneId, bool $faceUp, ?int $controller): CardInstanceRecord
    {
        return CardInstanceRecord::fromNormalized([
            'id' => $id,
            'zone_id' => $zoneId,
            'definition_id' => 1,
            'source_instance_id' => null,
            'owner_seat_id' => null,
            'controller_seat_id' => $controller,
            'face_up' => $faceUp,
            'rotated' => false,
            'is_token' => false,
            'position' => 0,
        ]);
    }
}
