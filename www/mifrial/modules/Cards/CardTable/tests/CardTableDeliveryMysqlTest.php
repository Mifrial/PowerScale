<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.FunctionLength.TooLong
// phpcs:disable MifrialCodingStandard.Metrics.CognitiveComplexity.TooComplex

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\CardTable\Dto\CardCounterNew;
use Mifrial\Cards\CardTable\Dto\CardTableMutationPolicy;
use Mifrial\Cards\CardTable\Dto\CardTableNew;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
use Mifrial\Cards\CardTable\Repository\CardTableDeliveryRepository;
use Mifrial\Cards\CardTable\Service\CardTableDelivery;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryKeys;
use Mifrial\Cards\CardTable\Service\CardTableDependencyFactory;
use Mifrial\Cards\CardTable\Service\CardTableMutationRunner;
use Mifrial\Cards\CardTable\Service\CardTables;
use Mifrial\Cards\CardTable\Service\CardTableSeats;
use Mifrial\Cards\CardTable\Service\CardTableShuffler;
use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardInstanceTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Table\CardZoneTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Cards\CardTable\Tests\Fixture\HookOpenedRecords;
use Mifrial\Cards\CardTable\Tests\Fixture\ThrowingOpenedRecords;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Dto\ListQuery;

final class CardTableDeliveryMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_delivery';
    }

    /**
     * Матрица всех 38 мутирующих действий: ровно одна строка outbox с версией и точными ключами.
     *
     * @return void
     */
    public function testAll38ActionsWriteExactOutbox(): void
    {
        $this->runLifecycleMatrix();
        $this->runRunnerMatrix();
        $this->runDeleteMatrix();
    }

    /**
     * Ошибка записи outbox откатывает create и все 11 собственных транзакций.
     *
     * @return void
     */
    public function testOwnTransactionsRollbackWhenDeliveryFails(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $charlie = $this->addUser('charlie');
        $this->seedManifests();
        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $delivery = new CardTableDeliveryRepository(new ThrowingOpenedRecords(), new CardTableDeliveryKeys());
        $tables = new CardTables(
            $deps->tableRepository($locator),
            $deps->seatRepository($locator),
            $deps->setupRepository($locator),
            $deps->zoneRepository($locator),
            $deps->instanceRepository($locator),
            $deps->rules($locator),
            $deps->setupRules($locator),
            $deps->snapshotReader($locator),
            $deps->decks($locator),
            new CardTableShuffler(),
            $deps->transactionRunner($locator),
            $deps->metaFactory($locator),
            $delivery,
            $deps->definitions($locator),
            $deps->counterRepository($locator),
        );
        $seats = new CardTableSeats(
            $deps->tableRepository($locator),
            $deps->seatRepository($locator),
            $deps->setupRepository($locator),
            $deps->rules($locator),
            $deps->setupRules($locator),
            $deps->transactionRunner($locator),
            $deps->metaFactory($locator),
            $delivery,
            $deps->counterRepository($locator),
        );
        $actorAlice = new RequestActor($alice, [CardPermissionKeys::TABLE_CREATE], false);
        $actorBob = new RequestActor($bob, [CardPermissionKeys::TABLE_CREATE], false);
        $beforeTables = count($this->gateway()->open(\Mifrial\Cards\CardTable\Table\CardTableTable::class)
            ->records()->getList(ListQuery::fromOptions(['limit' => 10000]))->rows());
        try {
            $tables->createTable($actorAlice, CardTableNew::fromNormalized([
                'ruleset' => 'dki',
                'mode' => 'commander',
                'name' => 'Откат',
                'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
            ]));
            self::fail('CARD_INVALID expected');
        } catch (\Mifrial\Cards\Card\Exception\CardInvalidException) {
        }
        $afterTables = count($this->gateway()->open(\Mifrial\Cards\CardTable\Table\CardTableTable::class)
            ->records()->getList(ListQuery::fromOptions(['limit' => 10000]))->rows());
        self::assertSame($beforeTables, $afterTables);

        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Подготовка',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($created['success']);
        $tableId = $created['data']['table']['id'];
        $seat1 = $created['data']['seats'][0]['id'];
        $seat2 = $created['data']['seats'][1]['id'];
        $seat3 = $created['data']['seats'][2]['id'];
        $base = $this->tableRow($tableId);
        $this->expectRollback(fn () => $tables->updateTable($actorAlice, $tableId, 'Новое', 1), $tableId, $base);
        $this->expectRollback(fn () => $tables->joinTable($actorBob, $tableId, $seat2, 1), $tableId, $base);
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $this->expectRollback(fn () => $tables->leaveTable($actorBob, $tableId, 2), $tableId, $this->tableRow($tableId));
        $base = $this->tableRow($tableId);
        $this->expectRollback(fn () => $seats->addSeat($actorAlice, $tableId, 4, null, 2), $tableId, $base);
        $this->assertSeatCount($tableId, 3);
        $this->expectRollback(fn () => $seats->removeSeat($actorAlice, $tableId, $seat3, 2), $tableId, $base);
        $this->assertSeatCount($tableId, 3);
        $this->expectRollback(fn () => $seats->setReservation($actorAlice, $tableId, $seat3, $charlie, 2), $tableId, $base);
        $this->expectRollback(
            fn () => $seats->setSeatDeck($actorBob, $tableId, $seat2, $data['deckId'], 2),
            $tableId,
            $base,
        );
        $this->expectRollback(
            fn () => $seats->setSeatSetup($actorBob, $tableId, $seat2, [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 2),
            $tableId,
            $base,
        );
        $this->expectRollback(fn () => $seats->setTableSetup($actorAlice, $tableId, [], 2), $tableId, $base);

        // start: подготовленный стол с обоими стульями и деками.
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => 2,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat2, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 3,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $data['deckId'], 'expectedVersion' => 4,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 5,
        ]);
        $beforeStart = $this->tableRow($tableId);
        $this->expectRollback(fn () => $tables->startTable($actorAlice, $tableId, 6), $tableId, $beforeStart);
        self::assertSame(0, count($this->zoneIdsByTable($tableId)));
        $started = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 6]);
        self::assertTrue($started['success']);
        $beforeFinish = $this->tableRow($tableId);
        $this->expectRollback(fn () => $tables->finishTable($actorAlice, $tableId, 7), $tableId, $beforeFinish);
    }

    /**
     * Ошибка outbox в runner-callback откатывает мутацию и версию в реальной MySQL-транзакции.
     *
     * @return void
     */
    public function testRunnerCallbackRollsBackOnDeliveryFailureWithRealTransaction(): void
    {
        $alice = $this->addUser('alice_runner_rb');
        $bob = $this->addUser('bob_runner_rb');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $delivery = new CardTableDeliveryRepository(new ThrowingOpenedRecords(), new CardTableDeliveryKeys());
        $runner = new CardTableMutationRunner(
            $deps->tableRepository($locator),
            $deps->seatRepository($locator),
            $deps->rules($locator),
            $deps->transactionRunner($locator),
            $deps->metaFactory($locator),
            $delivery,
        );
        $counterRepository = $deps->counterRepository($locator);
        $beforeTable = $this->tableRow($tableId);
        $beforeCounters = count($this->counterRows($tableId));
        $beforeDeliveryRows = count($this->deliveryRows($tableId));
        $beforeDeliveryMax = $this->deliveryMaxId();
        $actorAlice = new RequestActor($alice, [CardPermissionKeys::TABLE_CREATE], false);
        try {
            $runner->run(
                $actorAlice,
                'cardTable.setRound',
                $tableId,
                (int) $beforeTable['version'],
                CardTableMutationPolicy::runningSeated(),
                static function () use ($counterRepository, $tableId): array {
                    $counterRepository->add(CardCounterNew::fromNormalized([
                        'tableId' => $tableId,
                        'targetType' => CounterTargetType::TABLE,
                        'targetId' => $tableId,
                        'type' => 'hp',
                        'count' => 5,
                    ]));

                    return [
                        'metaDraft' => ['visibility' => 'public', 'affectedCount' => 1, 'card' => null],
                        'tableValues' => ['round' => 3],
                        'keys' => [['type' => 'table', 'id' => $tableId]],
                    ];
                },
            );
            self::fail('CARD_INVALID expected');
        } catch (\Mifrial\Cards\Card\Exception\CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
        $afterTable = $this->tableRow($tableId);
        self::assertSame($beforeTable['version'], $afterTable['version']);
        self::assertSame($beforeTable['round'], $afterTable['round']);
        self::assertSame($beforeTable['name'], $afterTable['name']);
        self::assertSame($beforeCounters, count($this->counterRows($tableId)));
        self::assertSame($beforeDeliveryRows, count($this->deliveryRows($tableId)));
        self::assertSame($beforeDeliveryMax, $this->deliveryMaxId());
    }

    /**
     * open() читает курсор раньше версии: коммит во время чтения курсора даёт согласованную новую пару.
     *
     * @return void
     */
    public function testOpenReturnsConsistentCursorAndVersionUnderConcurrentMutation(): void
    {
        $alice = $this->addUser('alice_open');
        $bob = $this->addUser('bob_open');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $actorAlice = new RequestActor($alice, [], false);
        $beforeTable = $this->tableRow($tableId);
        $oldCursor = $deps->delivery($locator)->open($actorAlice, $tableId)['cursor'];
        $version = (int) $beforeTable['version'];
        $inner = $this->gateway()->open(CardTableDeliveryTable::class)->records();
        $hook = function () use (&$version, $tableId, $alice): void {
            $this->setCardsActor($alice);
            $res = $this->dispatch('cardTable.setRound', [
                'id' => $tableId,
                'round' => 2,
                'expectedVersion' => $version,
            ]);
            self::assertTrue($res['success']);
            $version = (int) $res['data']['table']['version'];
        };
        $records = new HookOpenedRecords($inner, $hook);
        $delivery = new CardTableDelivery(
            $deps->tableRepository($locator),
            $deps->seatRepository($locator),
            $deps->rules($locator),
            $deps->manifests($locator),
            new CardTableDeliveryRepository($records),
            $deps->deliveryProjector($locator),
        );
        $opened = $delivery->open($actorAlice, $tableId);
        self::assertGreaterThan((int) $beforeTable['version'], $opened['version']);
        self::assertSame($version, $opened['version']);
        self::assertSame($this->tableRow($tableId)['version'], $opened['version']);
        self::assertGreaterThan($oldCursor, $opened['cursor']);
        $tail = $delivery->tail($actorAlice, $tableId, $oldCursor);
        self::assertNotNull($tail);
        self::assertSame($opened['cursor'], $tail['cursor']);
        self::assertSame($opened['version'], $tail['version']);
        self::assertSame([['type' => 'table', 'id' => $tableId]], $tail['keys']);
    }

    /**
     * 11 собственных транзакций + create/delete в подготовке.
     *
     * @return void
     */
    private function runLifecycleMatrix(): void
    {
        $alice = $this->addUser('alice_matrix');
        $bob = $this->addUser('bob_matrix');
        $charlie = $this->addUser('charlie_matrix');
        $this->seedManifests();
        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $beforeCreate = $this->deliveryMaxId();
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Матрица',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $seat1 = $created['data']['seats'][0]['id'];
        $seat2 = $created['data']['seats'][1]['id'];
        $seat3 = $created['data']['seats'][2]['id'];
        $this->assertDeliveryRow($tableId, $beforeCreate, [['type' => 'table', 'id' => $tableId]]);
        $version = $created['data']['table']['version'];

        $version = $this->actionVersion('cardTable.update', [
            'id' => $tableId, 'name' => 'Матрица 2', 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);

        $before = $this->deliveryMaxId();
        $added = $this->dispatch('cardTable.addSeat', [
            'id' => $tableId, 'position' => 4, 'reservedUserId' => null, 'expectedVersion' => $version,
        ]);
        self::assertTrue($added['success']);
        $seat4 = $this->seatIdByPosition($added['data'], 4);
        $this->assertDeliveryRow($tableId, $before, [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat4],
        ]);
        $version = $added['data']['table']['version'];
        $version = $this->actionVersion('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $seat4, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat4],
        ]);
        $version = $this->actionVersion('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $seat3, 'reservedUserId' => $charlie, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat3],
        ]);
        $cleared = $this->dispatch('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $seat3, 'reservedUserId' => null, 'expectedVersion' => $version,
        ]);
        self::assertTrue($cleared['success']);
        $version = $cleared['data']['table']['version'];

        $this->setCardsActor($bob);
        $version = $this->actionVersion('cardTable.join', [
            'id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $version = $this->actionVersion('cardTable.leave', [
            'id' => $tableId, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $version = $this->actionVersion('cardTable.join', [
            'id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $version = $this->actionVersion('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $version = $this->actionVersion('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat2, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $this->setCardsActor($alice);
        $version = $this->actionVersion('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $data['deckId'], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.setTableSetup', [
            'id' => $tableId, 'zones' => [], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);

        $before = $this->deliveryMaxId();
        $started = $this->dispatch('cardTable.start', [
            'id' => $tableId, 'expectedVersion' => $version,
        ]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');
        $expectedStart = [['type' => 'table', 'id' => $tableId]];
        foreach ($started['data']['seats'] as $seat) {
            $expectedStart[] = ['type' => 'seat', 'id' => $seat['id']];
        }

        foreach ($this->zoneIdsByTable($tableId) as $zoneId) {
            $expectedStart[] = ['type' => 'zone', 'id' => $zoneId];
        }

        foreach ($this->instanceIdsByZoneIds($this->zoneIdsByTable($tableId)) as $instanceId) {
            $expectedStart[] = ['type' => 'card', 'id' => $instanceId];
        }

        $this->assertDeliveryRow($tableId, $before, $expectedStart);
        $version = $started['data']['table']['version'];
        $version = $this->actionVersion('cardTable.finish', [
            'id' => $tableId, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);
        self::assertGreaterThan(0, $version);
    }

    /**
     * 25 runner-команд на идущем столе.
     *
     * @return void
     */
    private function runRunnerMatrix(): void
    {
        $alice = $this->addUser('alice_runner');
        $bob = $this->addUser('bob_runner');
        $matrix = $this->createMatrixRunningTable($alice, $bob);
        $tableId = $matrix['tableId'];
        $seat1 = $matrix['seat1'];
        $seat2 = $matrix['seat2'];
        $detail = $matrix['detail'];
        $version = $detail['table']['version'];
        $zones = [];
        foreach ($detail['zones'] as $zone) {
            $zones[$zone['seatId'] . '|' . $zone['code']] = $zone;
        }

        $hand = $zones[$seat1 . '|hand'];
        $deck = $zones[$seat1 . '|deck'];
        $battlefield = $zones[$seat1 . '|battlefield'];
        $graveyard = $zones[$seat1 . '|graveyard'];
        $bobHand = $zones[$seat2 . '|hand'];
        $shared = $zones['|shared_deck'];
        $stack = $zones['|stack'];

        $deckCardId = $deck['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $deck['id'], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'zone', 'id' => $deck['id']],
            ['type' => 'card', 'id' => $deckCardId],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $handCardId = $this->zoneByKey($detail, $seat1 . '|hand')['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'targetZoneId' => $battlefield['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $handCardId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'zone', 'id' => $battlefield['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $deckCardId = $this->zoneByKey($detail, $seat1 . '|deck')['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.drawTop', [
            'id' => $tableId, 'deckZoneId' => $deck['id'], 'handZoneId' => $hand['id'],
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $deckCardId],
            ['type' => 'zone', 'id' => $deck['id']],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $rotateId = $this->zoneByKey($detail, $seat1 . '|hand')['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $rotateId, 'rotated' => true, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $rotateId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $rotateId, 'faceUp' => true, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $rotateId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $transferId = $this->zoneByKey($detail, $seat1 . '|hand')['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.transferCard', [
            'id' => $tableId, 'cardId' => $transferId, 'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $transferId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'zone', 'id' => $bobHand['id']],
            ['type' => 'seat', 'id' => $seat1],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $sharedCardId = $shared['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.dealFromSharedDeck', [
            'id' => $tableId, 'deckZoneId' => $shared['id'], 'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $sharedCardId],
            ['type' => 'zone', 'id' => $shared['id']],
            ['type' => 'zone', 'id' => $bobHand['id']],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $version = $this->actionVersion('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'table', 'id' => $tableId],
            ['type' => 'seat', 'id' => $seat1],
            ['type' => 'seat', 'id' => $seat2],
        ]);
        $version = $this->actionVersion('cardTable.setCounter', [
            'id' => $tableId, 'targetType' => 'table', 'type' => 'hp', 'count' => 3, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);
        $version = $this->actionVersion('cardTable.adjustCounter', [
            'id' => $tableId, 'targetType' => 'seat', 'targetId' => $seat1, 'type' => 'mana', 'delta' => 1,
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'seat', 'id' => $seat1]]);
        $version = $this->actionVersion('cardTable.removeCounter', [
            'id' => $tableId, 'targetType' => 'table', 'type' => 'hp', 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $wallCardId = $this->handWallCardId($detail, $seat1, $matrix['wallId']);
        $version = $this->actionVersion('cardTable.setOverride', [
            'id' => $tableId, 'cardId' => $wallCardId, 'field' => 'wall', 'value' => 5, 'until' => 'turn',
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $wallCardId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.removeOverride', [
            'id' => $tableId, 'cardId' => $wallCardId, 'field' => 'wall', 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $wallCardId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $linkCards = array_column($this->zoneByKey($detail, $seat1 . '|hand')['cards'], 'id');
        $parentId = $linkCards[0];
        $childId = $linkCards[1];
        $before = $this->deliveryMaxId();
        $linked = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $parentId, 'childInstanceId' => $childId,
            'kind' => 'attach', 'expectedVersion' => $version,
        ]);
        self::assertTrue($linked['success'], json_encode($linked, JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertDeliveryRow($tableId, $before, [
            ['type' => 'card', 'id' => $parentId],
            ['type' => 'card', 'id' => $childId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $linked['data']['table']['version'];
        $linkId = $linked['data']['links'][count($linked['data']['links']) - 1]['id'];
        $version = $this->actionVersion('cardTable.unlinkCard', [
            'id' => $tableId, 'linkId' => $linkId, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $parentId],
            ['type' => 'card', 'id' => $childId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $before = $this->deliveryMaxId();
        $token = $this->dispatch('cardTable.createToken', [
            'id' => $tableId, 'definitionId' => $matrix['wallId'], 'targetZoneId' => $hand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($token['success'], json_encode($token, JSON_UNESCAPED_UNICODE) ?: '');
        $tokenId = $this->maxCardIdInZone($token['data'], $hand['id']);
        $this->assertDeliveryRow($tableId, $before, [
            ['type' => 'card', 'id' => $tokenId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $token['data']['table']['version'];
        $version = $this->actionVersion('cardTable.convertToken', [
            'id' => $tableId, 'cardId' => $tokenId, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $tokenId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $before = $this->deliveryMaxId();
        $token2 = $this->dispatch('cardTable.createToken', [
            'id' => $tableId, 'definitionId' => $matrix['wallId'], 'targetZoneId' => $hand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($token2['success'], json_encode($token2, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $token2['data']['table']['version'];
        $token2Id = $this->maxCardIdInZone($token2['data'], $hand['id']);
        $version = $this->actionVersion('cardTable.deleteToken', [
            'id' => $tableId, 'cardId' => $token2Id, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $token2Id],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.setRound', [
            'id' => $tableId, 'round' => 2, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);
        $version = $this->actionVersion('cardTable.setPhase', [
            'id' => $tableId, 'phase' => 'main', 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [['type' => 'table', 'id' => $tableId]]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $pushedId = $this->zoneByKey($detail, $seat1 . '|hand')['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $pushedId, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $pushedId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'zone', 'id' => $stack['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.popFromStack', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'targetZoneId' => $graveyard['id'],
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $pushedId],
            ['type' => 'zone', 'id' => $stack['id']],
            ['type' => 'zone', 'id' => $graveyard['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $secondPushId = $this->zoneByKey($detail, $seat1 . '|hand')['cards'][0]['id'];
        $version = $this->actionVersion('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $secondPushId, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $secondPushId],
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'zone', 'id' => $stack['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $version = $this->actionVersion('cardTable.stackToGraveyard', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'graveyardZoneId' => $graveyard['id'],
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), [
            ['type' => 'card', 'id' => $secondPushId],
            ['type' => 'zone', 'id' => $stack['id']],
            ['type' => 'zone', 'id' => $graveyard['id']],
            ['type' => 'seat', 'id' => $seat1],
        ]);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $rotated = $this->rotatedCardsOfActor($detail, $seat1);
        if ($rotated === []) {
            $rotateId = $this->zoneByKey($detail, $seat1 . '|hand')['cards'][0]['id'];
            $this->dispatch('cardTable.rotateCard', [
                'id' => $tableId, 'cardId' => $rotateId, 'rotated' => true, 'expectedVersion' => $version,
            ]);
            $version++;
            $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
            $rotated = $this->rotatedCardsOfActor($detail, $seat1);
        }
        $expectedUntap = [['type' => 'seat', 'id' => $seat1]];
        foreach ($rotated as $entry) {
            $expectedUntap[] = ['type' => 'card', 'id' => $entry['cardId']];
            $expectedUntap[] = ['type' => 'zone', 'id' => $entry['zoneId']];
        }

        $version = $this->actionVersion('cardTable.untapMine', [
            'id' => $tableId, 'expectedVersion' => $version,
        ], $this->deliveryMaxId(), $expectedUntap);
        $detail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $resetHandIds = array_column($this->zoneByKey($detail, $seat1 . '|hand')['cards'], 'id');
        $expectedReset = [
            ['type' => 'zone', 'id' => $hand['id']],
            ['type' => 'zone', 'id' => $graveyard['id']],
            ['type' => 'seat', 'id' => $seat1],
        ];
        foreach ($resetHandIds as $resetHandId) {
            $expectedReset[] = ['type' => 'card', 'id' => $resetHandId];
        }

        $version = $this->actionVersion('cardTable.resetHand', [
            'id' => $tableId, 'handZoneId' => $hand['id'], 'graveyardZoneId' => $graveyard['id'],
            'expectedVersion' => $version,
        ], $this->deliveryMaxId(), $expectedReset);
        self::assertGreaterThan(0, $version);
    }

    /**
     * Delete не пишет строку и каскадно удаляет историю outbox.
     *
     * @return void
     */
    private function runDeleteMatrix(): void
    {
        $alice = $this->addUser('alice_delete');
        $this->seedManifests();
        $this->setCardsActor($alice);
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Удаляемый',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($created['success']);
        $tableId = $created['data']['table']['id'];
        $version = $created['data']['table']['version'];
        $rowsBefore = count($this->deliveryRows($tableId));
        self::assertSame(1, $rowsBefore);
        $deleted = $this->dispatch('cardTable.delete', ['id' => $tableId, 'expectedVersion' => $version]);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame([], $this->deliveryRows($tableId));
    }

    /**
     * Создаёт идущий стол с общей колодой и табличным кладбищем для матрицы runner-команд.
     *
     * @param int $alice Хост.
     * @param int $bob Второй игрок.
     *
     * @return array<string, mixed> Контекст матрицы.
     */
    private function createMatrixRunningTable(int $alice, int $bob): array
    {
        $this->seedManifests();
        $dki = $this->cardManifests()->getByCode('dki');
        $manifest = $dki->getManifest()->toArray();
        $manifest['modes'][0]['zones'][] = [
            'code' => 'table_graveyard',
            'title' => 'Общее кладбище',
            'scope' => 'table',
            'kind' => 'graveyard',
            'visibility' => 'public',
            'ownerOnly' => false,
            'starting' => ['source' => 'none'],
        ];
        $manifest['modes'][0]['zones'][] = [
            'code' => 'shared_deck',
            'title' => 'Общая колода',
            'scope' => 'table',
            'kind' => 'deck',
            'visibility' => 'public',
            'ownerOnly' => false,
            'starting' => ['source' => 'manual', 'min' => 0, 'max' => 2],
        ];
        $this->admin()->update($dki->getId(), $manifest);
        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Матрица команд',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $seat1 = $created['data']['seats'][0]['id'];
        $seat2 = $created['data']['seats'][1]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => 2,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat2, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 3,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $data['deckId'], 'expectedVersion' => 4,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 5,
        ]);
        $this->dispatch('cardTable.setTableSetup', [
            'id' => $tableId, 'zones' => [
                ['zoneCode' => 'shared_deck', 'definitionIds' => [$data['wallId']]],
            ], 'expectedVersion' => 6,
        ]);
        $started = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 7]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');

        return [
            'tableId' => $tableId,
            'seat1' => $seat1,
            'seat2' => $seat2,
            'wallId' => $data['wallId'],
            'detail' => $started['data'],
        ];
    }

    /**
     * Выполняет действие, проверяет успех и ровно одну новую строку outbox.
     *
     * @param string $action Действие.
     * @param array<string, mixed> $payload Тело.
     * @param int $beforeMax Курсор до действия.
     * @param array<int, array{type: string, id: int}> $expectedKeys Ожидаемые ключи.
     *
     * @return int Новая версия стола.
     */
    private function actionVersion(string $action, array $payload, int $beforeMax, array $expectedKeys): int
    {
        $response = $this->dispatch($action, $payload);
        self::assertTrue($response['success'], $action . ': ' . (json_encode($response, JSON_UNESCAPED_UNICODE) ?: ''));
        $this->assertDeliveryRow((int) $payload['id'], $beforeMax, $expectedKeys);

        return $response['data']['table']['version'];
    }

    /**
     * Проверяет одну новую строку outbox после курсора.
     *
     * @param int $tableId Стол.
     * @param int $beforeMax Курсор до.
     * @param array<int, array{type: string, id: int}> $expectedKeys Ключи.
     *
     * @return void
     */
    private function assertDeliveryRow(int $tableId, int $beforeMax, array $expectedKeys): void
    {
        $newRows = array_values(array_filter(
            $this->deliveryRows($tableId),
            static fn (array $row): bool => $row['id'] > $beforeMax,
        ));
        self::assertCount(1, $newRows);
        $row = $newRows[0];
        self::assertSame($this->tableRow($tableId)['version'], $row['version']);
        self::assertEquals($this->sortedKeys($expectedKeys), $row['keys']);
    }

    /**
     * Строки outbox стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function deliveryRows(int $tableId): array
    {
        return $this->gateway()->open(CardTableDeliveryTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=table_id' => $tableId],
                'sort' => ['id' => 'asc'],
                'limit' => 10000,
            ]),
        )->rows();
    }

    /**
     * Максимальный id строки outbox.
     *
     * @return int Курсор.
     */
    private function deliveryMaxId(): int
    {
        $rows = $this->gateway()->open(CardTableDeliveryTable::class)->records()->getList(
            ListQuery::fromOptions(['sort' => ['id' => 'desc'], 'limit' => 1]),
        )->rows();

        return $rows === [] ? 0 : (int) $rows[0]['id'];
    }

    /**
     * Строка card_table.
     *
     * @param int $tableId Стол.
     *
     * @return array<string, mixed> Строка.
     */
    private function tableRow(int $tableId): array
    {
        $row = $this->gateway()->open(\Mifrial\Cards\CardTable\Table\CardTableTable::class)
            ->records()->getById($tableId);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * Стульев у стола.
     *
     * @param int $tableId Стол.
     * @param int $count Ожидаемое число.
     *
     * @return void
     */
    private function assertSeatCount(int $tableId, int $count): void
    {
        $rows = $this->gateway()->open(\Mifrial\Cards\CardTable\Table\CardTableSeatTable::class)
            ->records()->getList(ListQuery::fromOptions(['filter' => ['=table_id' => $tableId], 'limit' => 100]))->rows();
        self::assertCount($count, $rows);
    }

    /**
     * Ожидает откат действия и неизменность строки стола.
     *
     * @param callable $action Действие.
     * @param int $tableId Стол.
     * @param array<string, mixed> $before Строка до.
     *
     * @return void
     */
    private function expectRollback(callable $action, int $tableId, array $before): void
    {
        try {
            $action();
            self::fail('CARD_INVALID expected');
        } catch (\Mifrial\Cards\Card\Exception\CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
        $after = $this->tableRow($tableId);
        self::assertSame($before['version'], $after['version']);
        self::assertSame($before['status'], $after['status']);
        self::assertSame($before['name'], $after['name']);
    }

    /**
     * Строки счётчиков стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function counterRows(int $tableId): array
    {
        return $this->gateway()->open(CardCounterTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=table_id' => $tableId],
                'sort' => ['id' => 'asc'],
                'limit' => 1000,
            ]),
        )->rows();
    }

    /**
     * Id зон стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, int> Id зон.
     */
    private function zoneIdsByTable(int $tableId): array
    {
        $rows = $this->gateway()->open(CardZoneTable::class)->records()->getList(
            ListQuery::fromOptions(['filter' => ['=table_id' => $tableId], 'sort' => ['id' => 'asc'], 'limit' => 1000]),
        )->rows();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * Id экземпляров в зонах.
     *
     * @param array<int, int> $zoneIds Зоны.
     *
     * @return array<int, int> Id экземпляров.
     */
    private function instanceIdsByZoneIds(array $zoneIds): array
    {
        if ($zoneIds === []) {
            return [];
        }

        $rows = $this->gateway()->open(CardInstanceTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=zone_id' => $zoneIds],
                'sort' => ['id' => 'asc'],
                'limit' => 10000,
            ]),
        )->rows();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * Нормализует ожидаемые ключи как outbox.
     *
     * @param array<int, array{type: string, id: int}> $keys Ключи.
     *
     * @return array<int, array{type: string, id: int}> Нормализованные.
     */
    private function sortedKeys(array $keys): array
    {
        return (new CardTableDeliveryKeys())->normalize($keys);
    }

    /**
     * Стул по позиции из detail.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $position Позиция.
     *
     * @return int Id стула.
     */
    private function seatIdByPosition(array $detail, int $position): int
    {
        foreach ($detail['seats'] as $seat) {
            if ((int) $seat['position'] === $position) {
                return (int) $seat['id'];
            }
        }

        self::fail('Seat not found');
    }

    /**
     * Зона detail по ключу seat|code.
     *
     * @param array<string, mixed> $detail Detail.
     * @param string $key Ключ.
     *
     * @return array<string, mixed> Зона.
     */
    private function zoneByKey(array $detail, string $key): array
    {
        foreach ($detail['zones'] as $zone) {
            if (($zone['seatId'] ?? '') . '|' . $zone['code'] === $key) {
                return $zone;
            }
        }

        self::fail('Zone not found: ' . $key);
    }

    /**
     * Id стены в руке стула.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $seatId Стул.
     * @param int $wallDefinitionId Определение стены.
     *
     * @return int Id карты.
     */
    private function handWallCardId(array $detail, int $seatId, int $wallDefinitionId): int
    {
        $hand = $this->zoneByKey($detail, $seatId . '|hand');
        foreach ($hand['cards'] as $card) {
            if (($card['definitionId'] ?? null) === $wallDefinitionId) {
                return (int) $card['id'];
            }
        }
        self::fail('Wall card not found in hand');
    }

    /**
     * Максимальный id карты в зоне detail.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $zoneId Зона.
     *
     * @return int Id.
     */
    private function maxCardIdInZone(array $detail, int $zoneId): int
    {
        foreach ($detail['zones'] as $zone) {
            if ((int) $zone['id'] === $zoneId && $zone['cards'] !== []) {
                return max(array_map(static fn (array $card): int => (int) $card['id'], $zone['cards']));
            }
        }
        self::fail('Zone cards not found');
    }

    /**
     * Повёрнутые карты личных зон актора.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $seatId Стул.
     *
     * @return array<int, array{cardId: int, zoneId: int}> Карты.
     */
    private function rotatedCardsOfActor(array $detail, int $seatId): array
    {
        $result = [];
        foreach ($detail['zones'] as $zone) {
            if (($zone['seatId'] ?? null) !== $seatId || $zone['hidden']) {
                continue;
            }

            foreach ($zone['cards'] as $card) {
                if (($card['rotated'] ?? false) === true) {
                    $result[] = ['cardId' => (int) $card['id'], 'zoneId' => (int) $zone['id']];
                }
            }
        }

        return $result;
    }
}
