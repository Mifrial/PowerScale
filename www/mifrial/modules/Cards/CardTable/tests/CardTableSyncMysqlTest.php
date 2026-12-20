<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.FunctionLength.TooLong
// phpcs:disable MifrialCodingStandard.Metrics.CognitiveComplexity.TooComplex

namespace Mifrial\Cards\CardTable\Tests;

use Closure;
use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableDelivery;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSyncClock;
use Mifrial\Cards\CardTable\Service\CardTableDeliverySync;
use Mifrial\Cards\CardTable\Service\CardTableDependencyFactory;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Http\SseEmitter;
use Mifrial\Core\Kernel\Interface\Http\IHttpRequest;
use Mifrial\Core\Kernel\Value\JsonObject;

final class CardTableSyncMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_sync';
    }

    /**
     * Query-ошибки до потока, hello/повтор/>max/0/кривой курсор, длина потока и heartbeat.
     *
     * @return void
     */
    public function testSyncQueryErrorsCursorHelloReplayAndHeartbeat(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $carol = $this->addUser('carol');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $delivery = $this->delivery();
        $actorAlice = new RequestActor($alice, [], false);
        $opened = $delivery->open($actorAlice, $tableId);
        $helloCursor = $opened['cursor'];
        $version = $opened['version'];

        $this->setActor(0);
        $this->assertPreStreamError(['tableId' => (string) $tableId], 'AUTH_REQUIRED');
        $this->setCardsActor($alice);
        foreach ([
            [],
            ['tableId' => ''],
            ['tableId' => '01'],
            ['tableId' => '-1'],
            ['tableId' => 'abc'],
            ['tableId' => ['1']],
            ['tableId' => (string) $tableId, 'lastCursor' => ''],
            ['tableId' => (string) $tableId, 'lastCursor' => '-1'],
            ['tableId' => (string) $tableId, 'lastCursor' => '+1'],
            ['tableId' => (string) $tableId, 'lastCursor' => '1.0'],
            ['tableId' => (string) $tableId, 'lastCursor' => '01'],
            ['tableId' => (string) $tableId, 'lastCursor' => ' 1'],
            ['tableId' => (string) $tableId, 'lastCursor' => 'abc'],
            ['tableId' => (string) $tableId, 'lastCursor' => ['1']],
            ['tableId' => (string) $tableId, 'extra' => '1'],
        ] as $query) {
            $this->assertPreStreamError($query, 'INVALID_PARAMS');
        }

        $this->setCardsActor($carol);
        $this->assertPreStreamError(['tableId' => (string) $tableId], 'CARD_NOT_FOUND');
        $this->setCardsActor($alice);
        $this->assertPreStreamError(['tableId' => '99999'], 'CARD_NOT_FOUND');

        // Open-доступ постороннему запрещён; резервированному в preparing поток разрешён.
        $preparing = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Подготовка',
            'seats' => [new JsonObject([]), ['reservedUserId' => $carol], new JsonObject([])],
        ]);
        self::assertTrue($preparing['success']);
        $prepId = $preparing['data']['table']['id'];
        $this->setCardsActor($bob);
        $this->assertPreStreamError(['tableId' => (string) $prepId], 'CARD_TABLE_DENIED');
        $this->setCardsActor($carol);
        $chunks = '';
        $this->runSync(['tableId' => (string) $prepId], $chunks, 1);
        self::assertStringContainsString('event: sync', $chunks);

        $this->setCardsActor($alice);
        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId], $chunks, 1);
        self::assertStringContainsString(
            'id: ' . $tableId . '.' . $helloCursor . "\nevent: sync\ndata: ",
            $chunks,
        );
        self::assertMatchesRegularExpression('/"cursor":\d+,"version":' . $version . ',"keys":\[\]/', $chunks);

        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId, 'lastCursor' => (string) ($helloCursor + 100)], $chunks, 1);
        self::assertMatchesRegularExpression('/"cursor":' . $helloCursor . ',"version":' . $version . ',"keys":\[\]/', $chunks);

        $round = $this->dispatch('cardTable.setRound', [
            'id' => $tableId, 'round' => 2, 'expectedVersion' => $version,
        ]);
        self::assertTrue($round['success']);
        $newVersion = $round['data']['table']['version'];
        $after = $delivery->tail($actorAlice, $tableId, $helloCursor);
        self::assertNotNull($after);
        self::assertGreaterThan($helloCursor, $after['cursor']);
        self::assertSame($newVersion, $after['version']);
        self::assertSame([['type' => 'table', 'id' => $tableId]], $after['keys']);

        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId, 'lastCursor' => (string) $helloCursor], $chunks, 1);
        self::assertStringContainsString('id: ' . $tableId . '.' . $after['cursor'], $chunks);
        self::assertSame($after, $delivery->tail($actorAlice, $tableId, $helloCursor));

        $zeroFrame = $delivery->tail($actorAlice, $tableId, 0);
        self::assertNotNull($zeroFrame);
        self::assertSame($after['cursor'], $zeroFrame['cursor']);
        self::assertNotEmpty($zeroFrame['keys']);

        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId, 'lastCursor' => (string) $after['cursor']], $chunks, 15);
        self::assertStringContainsString(': ping', $chunks);
        self::assertStringNotContainsString('event: sync', $chunks);

        $finished = $this->dispatch('cardTable.finish', [
            'id' => $tableId, 'expectedVersion' => $newVersion,
        ]);
        self::assertTrue($finished['success']);
        $finishedVersion = $finished['data']['table']['version'];
        $this->setCardsActor($carol);
        $this->assertPreStreamError(['tableId' => (string) $tableId], 'CARD_NOT_FOUND');
        $this->setCardsActor($alice);
        $chunks = '';
        $this->runSync(['tableId' => (string) $tableId, 'lastCursor' => (string) $after['cursor']], $chunks, 1);
        self::assertStringContainsString('"version":' . $finishedVersion, $chunks);
    }

    /**
     * Два актора: скрытая рука/оверрайд/связь/фишка/счётчики не раскрывают id значений и файлов.
     *
     * @return void
     */
    public function testTwoActorsPrivacyFramesAndSnapshot(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createPrivacyTable($alice, $bob);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $seat2 = $setup['seat2'];
        $detail = $setup['detail'];
        $delivery = $this->delivery();
        $actorAlice = new RequestActor($alice, [], false);
        $actorBob = new RequestActor($bob, [], false);
        $zones = [];
        foreach ($detail['zones'] as $zone) {
            $zones[$zone['seatId'] . '|' . $zone['code']] = $zone;
        }

        $aliceHand = $zones[$seat1 . '|hand'];
        $bobHand = $zones[$seat2 . '|hand'];
        $battlefield = $zones[$seat1 . '|battlefield'];
        $shared = $zones['|shared_deck'];
        $cursor = $delivery->open($actorAlice, $tableId)['cursor'];
        $version = $detail['table']['version'];

        // Общая колода без контроллера: лицо не видит никто.
        $this->setCardsActor($alice);
        $aliceView = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $sharedAlice = $this->zoneByKey($aliceView, '|shared_deck')['cards'][0];
        self::assertTrue($sharedAlice['hidden']);
        self::assertNull($sharedAlice['definitionId']);
        $this->setCardsActor($bob);
        $bobView = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $sharedBob = $this->zoneByKey($bobView, '|shared_deck')['cards'][0];
        self::assertTrue($sharedBob['hidden']);
        self::assertNull($sharedBob['definitionId']);

        // Скрытая рука/фишка/оверрайд/связь: кадр Bob без card-id, только seat/zone.
        $this->setCardsActor($alice);
        $token = $this->dispatch('cardTable.createToken', [
            'id' => $tableId, 'definitionId' => $setup['wallId'], 'targetZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($token['success']);
        $version = $token['data']['table']['version'];
        $tokenId = $this->maxCardIdInZone($token['data'], $aliceHand['id']);
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        $this->assertFrameKeys($bobFrame, ['seat:' . $seat1, 'zone:' . $aliceHand['id']], ['card:' . $tokenId]);
        $bobView = $this->getAs($bob, $tableId);
        self::assertSame([], $this->zoneByKey($bobView, $seat1 . '|hand')['cards']);
        self::assertSame(5, $this->zoneByKey($bobView, $seat1 . '|hand')['count']);
        $wallCardId = $this->handWallCardId($aliceView, $seat1, $setup['wallId']);
        $this->setCardsActor($alice);
        $override = $this->dispatch('cardTable.setOverride', [
            'id' => $tableId, 'cardId' => $wallCardId, 'field' => 'wall', 'value' => 5, 'until' => 'turn',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($override['success']);
        $version = $override['data']['table']['version'];
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        $this->assertFrameKeys(
            $bobFrame,
            ['seat:' . $seat1, 'zone:' . $aliceHand['id']],
            ['card:' . $wallCardId],
        );
        $aliceView = $override['data'];
        $aliceCard = $this->cardById($aliceView, $wallCardId);
        self::assertSame([['field' => 'wall', 'value' => 5, 'until' => 'turn']], $aliceCard['overrides']);

        $cards = array_column($this->zoneByKey($aliceView, $seat1 . '|hand')['cards'], 'id');
        $link = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $cards[0], 'childInstanceId' => $cards[1],
            'kind' => 'attach', 'expectedVersion' => $version,
        ]);
        self::assertTrue($link['success']);
        $version = $link['data']['table']['version'];
        $linkId = $link['data']['links'][count($link['data']['links']) - 1]['id'];
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        $this->assertFrameKeys(
            $bobFrame,
            ['seat:' . $seat1, 'zone:' . $aliceHand['id']],
            ['card:' . $cards[0], 'card:' . $cards[1]],
        );
        $bobView = $this->getAs($bob, $tableId);
        foreach ($bobView['links'] as $linkView) {
            self::assertNotSame($linkId, $linkView['id']);
        }

        // (a) Счётчик стула: публичная сводка.
        $this->setCardsActor($alice);
        $seatCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId, 'targetType' => 'seat', 'targetId' => $seat1, 'type' => 'hp', 'count' => 11,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($seatCounter['success']);
        $version = $seatCounter['data']['table']['version'];
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        $this->assertFrameKeys($bobFrame, ['seat:' . $seat1], []);
        $bobView = $this->getAs($bob, $tableId);
        self::assertContains(['type' => 'hp', 'count' => 11], $bobView['seats'][0]['counters']);

        // (b) Счётчик скрытой карты: без card-id и значения в снапшоте.
        $this->setCardsActor($alice);
        $hiddenCardId = $cards[0];
        $cardCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId, 'targetType' => 'card', 'targetId' => $hiddenCardId, 'type' => 'shield', 'count' => 777,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($cardCounter['success']);
        $version = $cardCounter['data']['table']['version'];
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        $this->assertFrameKeys(
            $bobFrame,
            ['seat:' . $seat1, 'zone:' . $aliceHand['id']],
            ['card:' . $hiddenCardId],
        );
        $bobRaw = json_encode($this->getAs($bob, $tableId), JSON_UNESCAPED_UNICODE) ?: '';
        // Только значение счётчика: одиночные цифры могут случайно встретиться в id или timestamp.
        self::assertStringNotContainsString('"count":777', $bobRaw);
        self::assertSame([], $this->zoneByKey($this->getAs($bob, $tableId), $seat1 . '|hand')['cards']);

        // (c) Счётчик скрытой чужой зоны: только zone-ключ, counters пусты.
        $this->setCardsActor($alice);
        $zoneCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId, 'targetType' => 'zone', 'targetId' => $aliceHand['id'], 'type' => 'hp', 'count' => 888,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($zoneCounter['success']);
        $version = $zoneCounter['data']['table']['version'];
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        self::assertSame([['type' => 'zone', 'id' => $aliceHand['id']]], $bobFrame['keys']);
        $bobView = $this->getAs($bob, $tableId);
        $bobHiddenZone = $this->zoneByKey($bobView, $seat1 . '|hand');
        self::assertTrue($bobHiddenZone['hidden']);
        self::assertSame([], $bobHiddenZone['counters']);

        // (d) Публичная рубашка с контроллером: card-ключ допустим, значение видит только контроллер.
        $this->setCardsActor($alice);
        $moved = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $cards[1], 'targetZoneId' => $battlefield['id'],
            'targetPosition' => 0, 'expectedVersion' => $version, 'faceUp' => false,
        ]);
        self::assertTrue($moved['success']);
        $version = $moved['data']['table']['version'];
        $publicCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId, 'targetType' => 'card', 'targetId' => $cards[1], 'type' => 'shield', 'count' => 999,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($publicCounter['success']);
        $version = $publicCounter['data']['table']['version'];
        $publicCursor = $cursor;
        $bobFrame = $this->requireTail($delivery, $actorBob, $tableId, $cursor);
        $this->assertFrameKeys($bobFrame, ['card:' . $cards[1]], []);
        self::assertStringNotContainsString('"count":999', json_encode($bobFrame, JSON_UNESCAPED_UNICODE) ?: '');
        $bobView = $this->getAs($bob, $tableId);
        $bobBattlefield = $this->zoneByKey($bobView, $seat1 . '|battlefield');
        $bobPublicCard = $this->findCard($bobBattlefield, $cards[1]);
        self::assertTrue($bobPublicCard['hidden']);
        self::assertNull($bobPublicCard['definitionId']);
        self::assertNull($bobPublicCard['definition']);
        self::assertNull($bobPublicCard['sourceInstanceId']);
        self::assertSame([], $bobPublicCard['counters']);
        self::assertSame([], $bobPublicCard['overrides']);
        $aliceView = $this->getAs($alice, $tableId);
        $alicePublicCard = $this->findCard($this->zoneByKey($aliceView, $seat1 . '|battlefield'), $cards[1]);
        self::assertFalse($alicePublicCard['hidden']);
        self::assertNotNull($alicePublicCard['definitionId']);
        self::assertContains(['type' => 'shield', 'count' => 999], $alicePublicCard['counters']);

        $aliceFrame = $delivery->tail($actorAlice, $tableId, $publicCursor);
        self::assertNotNull($aliceFrame);
        $this->assertFrameKeys($aliceFrame, ['card:' . $cards[1]], []);
        $finalBobRaw = json_encode($this->getAs($bob, $tableId), JSON_UNESCAPED_UNICODE) ?: '';
        self::assertStringNotContainsString('/api/cards/image', $finalBobRaw);
        self::assertStringNotContainsString('/api/file', $finalBobRaw);
    }

    /**
     * Открытый поток закрывается штатно при delete/leave/removeSeat/снятии резерва; реконнект — JSON до потока.
     *
     * @return void
     */
    public function testAccessLossClosesStreamAndReconnectErrorsBeforeStream(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->seedManifests();
        $this->setCardsActor($alice);
        $this->seedDkiDeck();
        $delivery = $this->delivery();

        // leave из свободного стула -> роль open.
        $leaveTable = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Выход',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($leaveTable['success']);
        $leaveId = $leaveTable['data']['table']['id'];
        $leaveSeat = $leaveTable['data']['seats'][1]['id'];
        $this->setCardsActor($bob);
        $joined = $this->dispatch('cardTable.join', [
            'id' => $leaveId, 'seatId' => $leaveSeat, 'expectedVersion' => 1,
        ]);
        self::assertTrue($joined['success']);
        $lastCursor = $delivery->open(new RequestActor($bob, [], false), $leaveId)['cursor'];
        $this->setCardsActor($bob);
        $chunks = '';
        $clock = $this->runSyncWithHook(['tableId' => (string) $leaveId, 'lastCursor' => (string) $lastCursor], $chunks, function () use ($bob, $leaveId): void {
            $this->setCardsActor($bob);
            $left = $this->dispatch('cardTable.leave', ['id' => $leaveId, 'expectedVersion' => 2]);
            self::assertTrue($left['success']);
        });
        self::assertLessThanOrEqual(5, $clock->ticks);
        self::assertStringNotContainsString('CARD_', $chunks);
        $this->assertReconnectDenied($leaveId, $lastCursor, 'CARD_TABLE_DENIED', $bob);
        $openView = $this->getAs($bob, $leaveId);
        self::assertSame('open', $openView['access']);
        self::assertNull($openView['mySeatId']);

        // Снятие резерва -> роль open/denied.
        $this->setCardsActor($alice);
        $reservedTable = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Резерв',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($reservedTable['success']);
        $reservedId = $reservedTable['data']['table']['id'];
        $reservedSeat = $reservedTable['data']['seats'][1]['id'];
        $lastCursor = $delivery->open(new RequestActor($bob, [], false), $reservedId)['cursor'];
        $this->setCardsActor($bob);
        $chunks = '';
        $clock = $this->runSyncWithHook(['tableId' => (string) $reservedId, 'lastCursor' => (string) $lastCursor], $chunks, function () use ($reservedId, $reservedSeat, $alice): void {
            $this->setActor($alice, [CardPermissionKeys::TABLE_CREATE], false);
            $cleared = $this->dispatch('cardTable.setReservation', [
                'id' => $reservedId, 'seatId' => $reservedSeat, 'reservedUserId' => null, 'expectedVersion' => 1,
            ]);
            self::assertTrue($cleared['success']);
        });
        self::assertLessThanOrEqual(5, $clock->ticks);
        $this->assertReconnectDenied($reservedId, $lastCursor, 'CARD_TABLE_DENIED', $bob);
        self::assertSame('open', $this->getAs($bob, $reservedId)['access']);

        // delete стола -> CARD_NOT_FOUND.
        $this->setCardsActor($alice);
        $deleteTable = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Удаление',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($deleteTable['success']);
        $deleteId = $deleteTable['data']['table']['id'];
        $lastCursor = $delivery->open(new RequestActor($alice, [], false), $deleteId)['cursor'];
        $this->setCardsActor($alice);
        $chunks = '';
        $clock = $this->runSyncWithHook(['tableId' => (string) $deleteId, 'lastCursor' => (string) $lastCursor], $chunks, function () use ($deleteId, $alice): void {
            $this->setActor($alice, [CardPermissionKeys::TABLE_CREATE], false);
            $deleted = $this->dispatch('cardTable.delete', ['id' => $deleteId, 'expectedVersion' => 1]);
            self::assertTrue($deleted['success']);
        });
        self::assertLessThanOrEqual(5, $clock->ticks);
        $this->assertReconnectDenied($deleteId, $lastCursor, 'CARD_NOT_FOUND', $alice);
        $this->setCardsActor($alice);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $deleteId])['error']['code']);

        // removeSeat зарезервированного стула -> потеря доступа.
        $this->setCardsActor($alice);
        $seatTable = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Стул',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($seatTable['success']);
        $seatTableId = $seatTable['data']['table']['id'];
        $seatId = $seatTable['data']['seats'][1]['id'];
        $lastCursor = $delivery->open(new RequestActor($bob, [], false), $seatTableId)['cursor'];
        $this->setCardsActor($bob);
        $chunks = '';
        $clock = $this->runSyncWithHook(['tableId' => (string) $seatTableId, 'lastCursor' => (string) $lastCursor], $chunks, function () use ($seatTableId, $seatId, $alice): void {
            $this->setActor($alice, [CardPermissionKeys::TABLE_CREATE], false);
            $removed = $this->dispatch('cardTable.removeSeat', [
                'id' => $seatTableId, 'seatId' => $seatId, 'expectedVersion' => 1,
            ]);
            self::assertTrue($removed['success']);
        });
        self::assertLessThanOrEqual(5, $clock->ticks);
        $this->assertReconnectDenied($seatTableId, $lastCursor, 'CARD_TABLE_DENIED', $bob);
    }

    /**
     * Хот-сит SSE: строгий seatId, доступ только хосту, приватный кадр под активным стулом,
     * закрытие потока при удалении активного стула и работа в архиве.
     *
     * @return void
     */
    public function testHotSeatSyncSeatIdPrivacyAndSeatRemovalClosure(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningHotSeatDkiTable($alice, 3);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seats'][0];
        $seat2 = $setup['seats'][1];
        $seat3 = $setup['seats'][2];
        $detail = $setup['detail'];
        $delivery = $this->delivery();
        $actorAlice = new RequestActor($alice, [], false);

        $this->setActor(0);
        $this->assertPreStreamError(['tableId' => (string) $tableId, 'seatId' => '1'], 'AUTH_REQUIRED');
        $this->setCardsActor($alice);
        foreach (['', '0', 'abc', ' 1', '01', '-1', ['1']] as $rawSeatId) {
            $this->assertPreStreamError(
                ['tableId' => (string) $tableId, 'seatId' => $rawSeatId],
                'INVALID_PARAMS',
            );
        }
        $this->setCardsActor($bob);
        $this->assertPreStreamError(['tableId' => (string) $tableId, 'seatId' => (string) $seat1], 'CARD_NOT_FOUND');
        $this->setCardsActor($alice);
        $this->assertPreStreamError(['tableId' => (string) $tableId, 'seatId' => '99999'], 'CARD_NOT_FOUND');

        $normal = $this->createRunningDkiTable($alice, $bob);
        $this->setCardsActor($bob);
        $this->assertPreStreamError(
            ['tableId' => (string) $normal['tableId'], 'seatId' => (string) $normal['seat1']],
            'CARD_TABLE_DENIED',
        );
        $chunks = '';
        $this->runSync(['tableId' => (string) $normal['tableId'], 'seatId' => (string) $normal['seat2']], $chunks, 1);
        self::assertStringContainsString('event: sync', $chunks);
        $chunks = '';
        $this->runSync(['tableId' => (string) $normal['tableId']], $chunks, 1);
        self::assertStringContainsString('event: sync', $chunks);

        $this->setCardsActor($alice);
        $cursor = $delivery->open($actorAlice, $tableId, $seat2)['cursor'];
        $version = $detail['table']['version'];
        $seat2View = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat2])['data'];
        $zones2 = [];
        foreach ($seat2View['zones'] as $zone) {
            $zones2[($zone['seatId'] ?? '') . '|' . $zone['code']] = $zone;
        }
        self::assertTrue($zones2[$seat1 . '|hand']['hidden']);
        self::assertSame([], $zones2[$seat1 . '|hand']['cards']);
        $drawn = $this->dispatch('cardTable.drawTop', [
            'id' => $tableId,
            'deckZoneId' => $zones2[$seat2 . '|deck']['id'],
            'handZoneId' => $zones2[$seat2 . '|hand']['id'],
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertTrue($drawn['success'], json_encode($drawn, JSON_UNESCAPED_UNICODE) ?: '');
        $newVersion = $drawn['data']['table']['version'];
        $hand2 = null;
        foreach ($drawn['data']['zones'] as $zone) {
            if ($zone['id'] === $zones2[$seat2 . '|hand']['id']) {
                $hand2 = $zone;
            }
        }
        self::assertNotNull($hand2);
        $newCardId = $hand2['cards'][count($hand2['cards']) - 1]['id'];

        $frameOne = $delivery->tail($actorAlice, $tableId, $cursor, $seat1);
        self::assertNotNull($frameOne);
        $this->assertFrameKeys($frameOne, ['seat:' . $seat2], ['card:' . $newCardId]);
        $frameTwo = $delivery->tail($actorAlice, $tableId, $cursor, $seat2);
        self::assertNotNull($frameTwo);
        $this->assertFrameKeys($frameTwo, ['card:' . $newCardId, 'seat:' . $seat2], []);
        $frameDefault = $delivery->tail($actorAlice, $tableId, $cursor);
        self::assertNotNull($frameDefault);
        $this->assertFrameKeys($frameDefault, ['seat:' . $seat2], ['card:' . $newCardId]);

        $chunks = '';
        $this->runSync(
            ['tableId' => (string) $tableId, 'lastCursor' => (string) $cursor, 'seatId' => (string) $seat1],
            $chunks,
            1,
        );
        self::assertStringNotContainsString('"type":"card","id":' . $newCardId, $chunks);
        $chunks = '';
        $this->runSync(
            ['tableId' => (string) $tableId, 'lastCursor' => (string) $cursor, 'seatId' => (string) $seat2],
            $chunks,
            1,
        );
        self::assertStringContainsString('"type":"card","id":' . $newCardId, $chunks);

        $this->setCardsActor($alice);
        $preparing = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Хот-сит удаление',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($preparing['success'], json_encode($preparing, JSON_UNESCAPED_UNICODE) ?: '');
        $prepId = $preparing['data']['table']['id'];
        $prepSeats = array_map(static fn (array $seat): int => $seat['id'], $preparing['data']['seats']);
        $prepCursor = $delivery->open($actorAlice, $prepId, $prepSeats[1])['cursor'];
        $chunks = '';
        $clock = $this->runSyncWithHook(
            [
                'tableId' => (string) $prepId,
                'lastCursor' => (string) $prepCursor,
                'seatId' => (string) $prepSeats[1],
            ],
            $chunks,
            function () use ($prepId, $prepSeats, $alice): void {
                $this->setCardsActor($alice);
                $removed = $this->dispatch('cardTable.removeSeat', [
                    'id' => $prepId,
                    'seatId' => $prepSeats[1],
                    'expectedVersion' => 1,
                ]);
                self::assertTrue($removed['success'], json_encode($removed, JSON_UNESCAPED_UNICODE) ?: '');
            },
        );
        self::assertLessThanOrEqual(5, $clock->ticks);
        self::assertStringNotContainsString('CARD_', $chunks);
        $this->setCardsActor($alice);
        $this->assertPreStreamError(
            ['tableId' => (string) $prepId, 'seatId' => (string) $prepSeats[1]],
            'CARD_NOT_FOUND',
        );
        $chunks = '';
        $this->runSync(['tableId' => (string) $prepId, 'seatId' => (string) $prepSeats[0]], $chunks, 1);
        self::assertStringContainsString('event: sync', $chunks);

        $finished = $this->dispatch('cardTable.finish', [
            'id' => $tableId,
            'expectedVersion' => $newVersion,
            'seatId' => $seat3,
        ]);
        self::assertTrue($finished['success'], json_encode($finished, JSON_UNESCAPED_UNICODE) ?: '');
        $chunks = '';
        $this->runSync(
            ['tableId' => (string) $tableId, 'seatId' => (string) $seat3],
            $chunks,
            1,
        );
        self::assertStringContainsString('event: sync', $chunks);
    }

    /**
     * Создаёт стол с общей колодой для проверки приватности без контроллера.
     *
     * @param int $alice Хост.
     * @param int $bob Второй игрок.
     *
     * @return array<string, mixed> Контекст.
     */
    private function createPrivacyTable(int $alice, int $bob): array
    {
        $this->seedManifests();
        $dki = $this->cardManifests()->getByCode('dki');
        $manifest = $dki->getManifest()->toArray();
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
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Приватность',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($created['success']);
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
        self::assertTrue($started['success']);

        return [
            'tableId' => $tableId,
            'seat1' => $seat1,
            'seat2' => $seat2,
            'wallId' => $data['wallId'],
            'detail' => $started['data'],
        ];
    }

    /**
     * Доставка из фабрики.
     *
     * @return ICardTableDelivery Доставка.
     */
    private function delivery(): ICardTableDelivery
    {
        return (new CardTableDependencyFactory())->delivery($this->application()->getLocator());
    }

    /**
     * Запускает sync с fake clock и возвращает накопленные байты.
     *
     * @param array<string, mixed> $query Query.
     * @param string $chunks Байты.
     * @param int $ticks Тиков.
     *
     * @return void
     */
    private function runSync(array $query, string &$chunks, int $ticks): void
    {
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $emitter = new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        );
        $clock = new class ($ticks) implements ICardTableSyncClock {
            private int $unix = 1_700_000_000;

            /**
             * @param int $remaining Оставшиеся тики.
             */
            public function __construct(private int $remaining)
            {
            }

            /**
             * @return int Секунды.
             */
            public function now(): int
            {
                return $this->unix;
            }

            /**
             * @param int $seconds Секунды.
             *
             * @return void
             */
            public function sleep(int $seconds): void
            {
                $this->unix += $seconds;
                $this->remaining--;
            }

            /**
             * @return bool Признак.
             */
            public function isAborted(): bool
            {
                return $this->remaining <= 0;
            }
        };
        $sync = new CardTableDeliverySync($deps->userAccess($locator), $this->delivery(), $clock);
        $sync->run($this->request($query), $emitter);
    }

    /**
     * Запускает sync с хуком после первого тика.
     *
     * @param array<string, mixed> $query Query.
     * @param string $chunks Байты.
     * @param Closure $hook Хук.
     *
     * @return ICardTableSyncClock Часы.
     */
    private function runSyncWithHook(array $query, string &$chunks, Closure $hook): ICardTableSyncClock
    {
        $clock = new class ($hook) implements ICardTableSyncClock {
            public int $ticks = 0;

            private int $unix = 1_700_000_000;

            private bool $fired = false;

            /**
             * @param Closure $hook Хук.
             */
            public function __construct(private readonly Closure $hook)
            {
            }

            /**
             * @return int Секунды.
             */
            public function now(): int
            {
                return $this->unix;
            }

            /**
             * @param int $seconds Секунды.
             *
             * @return void
             */
            public function sleep(int $seconds): void
            {
                $this->unix += $seconds;
                $this->ticks++;
                if (!$this->fired) {
                    $this->fired = true;
                    ($this->hook)();
                }
            }

            /**
             * @return bool Признак.
             */
            public function isAborted(): bool
            {
                return false;
            }
        };
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $emitter = new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        );
        $sync = new CardTableDeliverySync($deps->userAccess($locator), $this->delivery(), $clock);
        $sync->run($this->request($query), $emitter);

        return $clock;
    }

    /**
     * Проверяет ошибку до старта потока.
     *
     * @param array<string, mixed> $query Query.
     * @param string $expectedCode Код.
     *
     * @return void
     */
    private function assertPreStreamError(array $query, string $expectedCode): void
    {
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $chunks = '';
        $emitter = new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        );
        $clock = new class () implements ICardTableSyncClock {
            /**
             * @return int Секунды.
             */
            public function now(): int
            {
                return 1;
            }

            /**
             * @param int $seconds Секунды.
             *
             * @return void
             */
            public function sleep(int $seconds): void
            {
                unset($seconds);
            }

            /**
             * @return bool Признак.
             */
            public function isAborted(): bool
            {
                return true;
            }
        };
        $sync = new CardTableDeliverySync($deps->userAccess($locator), $this->delivery(), $clock);
        try {
            $sync->run($this->request($query), $emitter);
            self::fail('ActionException expected: ' . $expectedCode);
        } catch (ActionException $exception) {
            self::assertSame($expectedCode, $exception->getErrorCode());
        }
        self::assertFalse($emitter->hasStarted());
        self::assertSame('', $chunks);
    }

    /**
     * Ловит ошибку синхронизации до потока и проверяет JSON-конверт через Application.
     *
     * @param array<string, mixed> $query Query.
     * @param string $expectedCode Код.
     * @param int $userId Актор.
     *
     * @return void
     */
    private function assertReconnectError(array $query, string $expectedCode, int $userId): void
    {
        $this->setActor($userId);
        $deps = new CardTableDependencyFactory();
        $locator = $this->application()->getLocator();
        $emitter = new SseEmitter(static function (string $chunk): void {
            unset($chunk);
        }, false);
        $request = $this->request($query);
        $sync = new CardTableDeliverySync(
            $deps->userAccess($locator),
            $this->delivery(),
            new class () implements ICardTableSyncClock {
                /**
                 * @return int Секунды.
                 */
                public function now(): int
                {
                    return 1;
                }

                /**
                 * @param int $seconds Секунды.
                 *
                 * @return void
                 */
                public function sleep(int $seconds): void
                {
                    unset($seconds);
                }

                /**
                 * @return bool Признак.
                 */
                public function isAborted(): bool
                {
                    return true;
                }
            },
        );
        try {
            $sync->run($request, $emitter);
            self::fail('ActionException expected');
        } catch (ActionException $exception) {
            self::assertSame($expectedCode, $exception->getErrorCode());
            self::assertFalse($emitter->hasStarted());
        }
    }

    /**
     * Проверяет повторный коннект с курсором до потока и JSON-ошибку.
     *
     * @param int $tableId Стол.
     * @param int $lastCursor Курсор.
     * @param string $expectedCode Код.
     * @param int $userId Актор.
     *
     * @return void
     */
    private function assertReconnectDenied(int $tableId, int $lastCursor, string $expectedCode, int $userId): void
    {
        $this->assertReconnectError(
            ['tableId' => (string) $tableId, 'lastCursor' => (string) $lastCursor],
            $expectedCode,
            $userId,
        );
    }

    /**
     * Request-заглушка с строгой картой query.
     *
     * @param array<string, mixed> $query Query.
     *
     * @return IHttpRequest Запрос.
     */
    private function request(array $query): IHttpRequest
    {
        $request = $this->createStub(IHttpRequest::class);
        $request->method('getQueryMap')->willReturn($query);
        $request->method('getQueryValue')->willReturnCallback(
            static fn (string $name): mixed => $query[$name] ?? null,
        );

        return $request;
    }

    /**
     * Хвост после курсора и обновление курсора.
     *
     * @param ICardTableDelivery $delivery Доставка.
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cursor Курсор по ссылке.
     *
     * @return array{cursor: int, version: int, keys: array<int, array{type: string, id: int}>} Кадр.
     */
    private function requireTail(
        ICardTableDelivery $delivery,
        RequestActor $actor,
        int $tableId,
        int &$cursor,
    ): array {
        $frame = $delivery->tail($actor, $tableId, $cursor);
        self::assertNotNull($frame, 'Expected delivery frame');
        $cursor = $frame['cursor'];

        return $frame;
    }

    /**
     * Проверяет наличие/отсутствие ключей в кадре.
     *
     * @param array{keys: array<int, array{type: string, id: int}>} $frame Кадр.
     * @param array<int, string> $required Обязательные type:id.
     * @param array<int, string> $forbidden Запрещённые type:id.
     *
     * @return void
     */
    private function assertFrameKeys(array $frame, array $required, array $forbidden): void
    {
        $flat = array_map(
            static fn (array $key): string => $key['type'] . ':' . $key['id'],
            $frame['keys'],
        );
        foreach ($required as $expected) {
            self::assertContains($expected, $flat);
        }

        foreach ($forbidden as $hidden) {
            self::assertNotContains($hidden, $flat);
        }
    }

    /**
     * Снимок под актора.
     *
     * @param int $userId Актор.
     * @param int $tableId Стол.
     *
     * @return array<string, mixed> Detail.
     */
    private function getAs(int $userId, int $tableId): array
    {
        $this->setCardsActor($userId);

        return $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
    }

    /**
     * Зона detail по seat|code.
     *
     * @param array<string, mixed> $detail Detail.
     * @param string $key Ключ.
     *
     * @return array<string, mixed> Зона.
     */
    private function zoneByKey(array $detail, string $key): array
    {
        foreach ($detail['zones'] as $zone) {
            $zoneKey = ($zone['seatId'] ?? '') . '|' . $zone['code'];
            if ($zoneKey === $key) {
                return $zone;
            }
        }
        self::fail('Zone not found: ' . $key);
    }

    /**
     * Карта detail по id.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $cardId Id.
     *
     * @return array<string, mixed> Карта.
     */
    private function cardById(array $detail, int $cardId): array
    {
        foreach ($detail['zones'] as $zone) {
            foreach ($zone['cards'] as $card) {
                if ((int) $card['id'] === $cardId) {
                    return $card;
                }
            }
        }
        self::fail('Card not found');
    }

    /**
     * Карта в зоне.
     *
     * @param array<string, mixed> $zone Зона.
     * @param int $cardId Id.
     *
     * @return array<string, mixed> Карта.
     */
    private function findCard(array $zone, int $cardId): array
    {
        foreach ($zone['cards'] as $card) {
            if ((int) $card['id'] === $cardId) {
                return $card;
            }
        }
        self::fail('Card not found in zone');
    }

    /**
     * Id стены в руке.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $seatId Стул.
     * @param int $wallDefinitionId Определение.
     *
     * @return int Id.
     */
    private function handWallCardId(array $detail, int $seatId, int $wallDefinitionId): int
    {
        foreach ($this->zoneByKey($detail, $seatId . '|hand')['cards'] as $card) {
            if (($card['definitionId'] ?? null) === $wallDefinitionId) {
                return (int) $card['id'];
            }
        }
        self::fail('Wall card not found');
    }

    /**
     * Максимальный id карты в зоне.
     *
     * @param array<string, mixed> $detail Detail.
     * @param int $zoneId Зона.
     *
     * @return int Id.
     */
    private function maxCardIdInZone(array $detail, int $zoneId): int
    {
        foreach ($detail['zones'] as $zone) {
            if ((int) $zone['id'] === $zoneId) {
                return max(array_map(static fn (array $card): int => (int) $card['id'], $zone['cards']));
            }
        }
        self::fail('Zone not found');
    }
}
