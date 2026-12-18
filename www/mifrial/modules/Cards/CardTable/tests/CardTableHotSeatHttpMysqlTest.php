<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.FunctionLength.TooLong
// phpcs:disable MifrialCodingStandard.Metrics.CognitiveComplexity.TooComplex

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Dto\ListQuery;

final class CardTableHotSeatHttpMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_hot_seat';
    }

    /**
     * Создание 3/5 стульев, владение хостом, запрет join/leave/резервов, add/removeSeat,
     * список и ошибки seatId в обычном столе.
     *
     * @return void
     */
    public function testCreateOwnershipListSeatsAndSeatIdErrors(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $charlie = $this->addUser('charlie');
        $this->setCardsActor($alice);

        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Плохой хот-сит',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ])['error']['code']);
        self::assertSame('seats.1.reservedUserId', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Плохой хот-сит',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ])['error']['details']['field'] ?? null);

        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Хот-сит 3',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $detail = $created['data'];
        $tableId = $detail['table']['id'];
        self::assertTrue($detail['table']['hotSeat']);
        self::assertCount(3, $detail['seats']);
        self::assertSame($detail['seats'][0]['id'], $detail['mySeatId']);
        self::assertSame('host', $detail['access']);
        foreach ($detail['seats'] as $index => $seat) {
            self::assertSame($alice, $seat['userId']);
            self::assertNull($seat['reservedUserId']);
            self::assertSame($index === 0, $seat['isHost']);
        }
        $seat1 = $detail['seats'][0]['id'];
        $seat2 = $detail['seats'][1]['id'];
        $seat3 = $detail['seats'][2]['id'];
        $rows = $this->seatRows($tableId);
        self::assertSame($alice, $rows[0]->user_id);
        self::assertNull($rows[1]->user_id);
        self::assertNull($rows[1]->reserved_user_id);
        self::assertNull($rows[2]->user_id);
        self::assertNull($rows[2]->reserved_user_id);

        $page = $this->dispatch('cardTable.findPage', null)['data'];
        self::assertSame(1, $page['total']);
        self::assertTrue($page['items'][0]['hotSeat']);
        self::assertSame(3, $page['items'][0]['occupiedSeatCount']);
        self::assertSame(0, $page['items'][0]['freeSeatCount']);
        self::assertSame($seat1, $page['items'][0]['mySeatId']);

        $this->setCardsActor($bob);
        self::assertSame(0, $this->dispatch('cardTable.findPage', null)['data']['total']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.leave', [
            'id' => $tableId, 'expectedVersion' => 1,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => 1, 'expectedVersion' => 1,
        ])['error']['code']);

        $this->setCardsActor($alice);
        $joinFail = $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $joinFail['error']['code']);
        self::assertSame('seatId', $joinFail['error']['details']['field'] ?? null);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.leave', [
            'id' => $tableId, 'expectedVersion' => 1,
        ])['error']['code']);
        $reserveFail = $this->dispatch('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $seat2, 'reservedUserId' => $bob, 'expectedVersion' => 1,
        ]);
        self::assertSame('CARD_INVALID', $reserveFail['error']['code']);
        self::assertSame('seatId', $reserveFail['error']['details']['field'] ?? null);

        $added = $this->ok('cardTable.addSeat', [
            'id' => $tableId,
            'position' => 4,
            'reservedUserId' => null,
            'expectedVersion' => 1,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $added['mySeatId']);
        self::assertCount(4, $added['seats']);
        $badReserve = $this->dispatch('cardTable.addSeat', [
            'id' => $tableId,
            'position' => 5,
            'reservedUserId' => $bob,
            'expectedVersion' => 2,
        ]);
        self::assertSame('CARD_INVALID', $badReserve['error']['code']);
        self::assertSame('reservedUserId', $badReserve['error']['details']['field'] ?? null);

        $counterId = $this->gateway()->open(CardCounterTable::class)->records()->add([
            'table_id' => $tableId,
            'target_type' => 'seat',
            'target_id' => $seat3,
            'type' => 'hp',
            'count' => 1,
        ]);
        $removed = $this->ok('cardTable.removeSeat', [
            'id' => $tableId,
            'seatId' => $seat3,
            'expectedVersion' => 2,
            'activeSeatId' => $seat2,
        ]);
        self::assertSame($seat2, $removed['mySeatId']);
        self::assertCount(3, $removed['seats']);
        self::assertNull($this->gateway()->open(CardCounterTable::class)->records()->getById($counterId));
        $fallback = $this->ok('cardTable.removeSeat', [
            'id' => $tableId,
            'seatId' => $seat2,
            'expectedVersion' => 3,
            'activeSeatId' => $seat2,
        ]);
        self::assertSame($seat1, $fallback['mySeatId']);
        self::assertCount(2, $fallback['seats']);
        $remainingSeat = $fallback['seats'][1]['id'];
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $remainingSeat, 'expectedVersion' => 4,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $seat1, 'expectedVersion' => 4,
        ])['error']['code']);
        $badActive = $this->dispatch('cardTable.removeSeat', [
            'id' => $tableId,
            'seatId' => $remainingSeat,
            'expectedVersion' => 4,
            'activeSeatId' => 99999,
        ]);
        self::assertSame('CARD_NOT_FOUND', $badActive['error']['code']);
        self::assertSame(4, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version']);

        $fiveCreated = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Хот-сит 5',
            'hotSeat' => true,
            'seats' => array_fill(0, 5, new JsonObject([])),
        ]);
        self::assertTrue($fiveCreated['success'], json_encode($fiveCreated, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertCount(5, $fiveCreated['data']['seats']);
        self::assertGreaterThan(0, $fiveCreated['data']['table']['id']);
        $fiveRows = $this->seatRows($fiveCreated['data']['table']['id']);
        self::assertCount(5, $fiveRows);
        self::assertSame($alice, $fiveRows[0]->user_id);
        for ($index = 1; $index < 5; $index++) {
            self::assertNull($fiveRows[$index]->user_id);
            self::assertNull($fiveRows[$index]->reserved_user_id);
        }

        // Обычный стол без hotSeat сохраняет контракт и отвергает чужие seatId.
        $normal = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Обычный',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($normal['success'], json_encode($normal, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertFalse($normal['data']['table']['hotSeat']);
        $normalId = $normal['data']['table']['id'];
        $normalSeat1 = $normal['data']['seats'][0]['id'];
        $normalSeat2 = $normal['data']['seats'][1]['id'];
        $freeSeat = $normal['data']['seats'][2]['id'];
        $this->setCardsActor($bob);
        $this->ok('cardTable.join', [
            'id' => $normalId, 'seatId' => $normalSeat2, 'expectedVersion' => 1,
        ]);
        $bobOwn = $this->dispatch('cardTable.get', [
            'id' => $normalId, 'seatId' => $normalSeat2,
        ]);
        self::assertSame($normalSeat2, $bobOwn['data']['mySeatId']);
        $foreign = $this->dispatch('cardTable.get', [
            'id' => $normalId, 'seatId' => $normalSeat1,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $foreign['error']['code']);
        self::assertSame('seatId', $foreign['error']['details']['field'] ?? null);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', [
            'id' => $normalId, 'seatId' => 99999,
        ])['error']['code']);

        $this->setCardsActor($charlie);
        $openForeign = $this->dispatch('cardTable.get', [
            'id' => $normalId, 'seatId' => $freeSeat,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $openForeign['error']['code']);
        self::assertSame('seatId', $openForeign['error']['details']['field'] ?? null);
        $openView = $this->dispatch('cardTable.get', ['id' => $normalId])['data'];
        self::assertSame('open', $openView['access']);
        self::assertNull($openView['mySeatId']);
        self::assertStringNotContainsString('hotSeat":true', (string) json_encode($openView));
    }

    /**
     * Подготовка 3 и 5 стульев: деки (разные/одинаковые/ошибки), приватный setup,
     * старт без деки и независимая материализация; вторая система duel.
     *
     * @return void
     */
    public function testPreparationDecksSetupStartAndDuel(): void
    {
        $this->seedManifests();
        $dki = $this->cardManifests()->getByCode('dki');
        $manifest = $dki->getManifest()->toArray();
        foreach ($manifest['modes'][0]['zones'] as &$zone) {
            if (($zone['code'] ?? null) === 'hero') {
                $zone['visibility'] = 'private';
            }
        }
        unset($zone);
        $this->admin()->update($dki->getId(), $manifest);

        $alice = $this->addUser('alice');
        $this->setCardsActor($alice);
        $deckData = $this->seedDkiDeck();
        $deckTwo = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Вторая',
        ])['data']['id'];
        $this->ok('cardDeck.updateEntries', [
            'id' => $deckTwo,
            'entries' => [
                ['definitionId' => $deckData['heroId'], 'count' => 1],
                ['definitionId' => $deckData['wallId'], 'count' => 4],
            ],
        ]);
        $instantDeck = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki', 'mode' => 'instant', 'name' => 'Другой режим',
        ])['data']['id'];
        $inactiveDeck = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Неактивная',
        ])['data']['id'];
        $this->ok('cardDeck.updateEntries', [
            'id' => $inactiveDeck,
            'entries' => [
                ['definitionId' => $deckData['heroId'], 'count' => 1],
                ['definitionId' => $deckData['wallId'], 'count' => 4],
            ],
        ]);
        $deactivated = $this->dispatch('cardDeck.deactivate', ['id' => $inactiveDeck]);
        self::assertTrue($deactivated['success'], json_encode($deactivated, JSON_UNESCAPED_UNICODE) ?: '');

        $created = $this->ok('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Подготовка',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), new JsonObject([]), new JsonObject([])],
        ]);
        $tableId = $created['table']['id'];
        $seat1 = $created['seats'][0]['id'];
        $seat2 = $created['seats'][1]['id'];
        $seat3 = $created['seats'][2]['id'];
        $version = $created['table']['version'];

        $this->assertInvalidField(
            $this->dispatch('cardTable.setSeatDeck', [
                'id' => $tableId, 'seatId' => $seat1, 'deckId' => $instantDeck, 'expectedVersion' => $version,
            ]),
            'deckId',
        );
        $this->assertInvalidField(
            $this->dispatch('cardTable.setSeatDeck', [
                'id' => $tableId, 'seatId' => $seat1, 'deckId' => $inactiveDeck, 'expectedVersion' => $version,
            ]),
            'deckId',
        );

        $res1 = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $deckData['deckId'], 'expectedVersion' => $version,
        ]);
        self::assertSame($seat1, $res1['mySeatId']);
        $version = $res1['table']['version'];
        $res2 = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $deckTwo, 'expectedVersion' => $version,
        ]);
        self::assertSame($seat2, $res2['mySeatId']);
        $version = $res2['table']['version'];
        $res3 = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat3, 'deckId' => $deckData['deckId'], 'expectedVersion' => $version,
        ]);
        self::assertSame($seat3, $res3['mySeatId']);
        $version = $res3['table']['version'];

        foreach ([$seat1, $seat2, $seat3] as $seatId) {
            $setup = $this->ok('cardTable.setSeatSetup', [
                'id' => $tableId,
                'seatId' => $seatId,
                'zones' => [
                    ['zoneCode' => 'hero', 'definitionIds' => [$deckData['heroId']]],
                ],
                'expectedVersion' => $version,
            ]);
            self::assertSame($seatId, $setup['mySeatId']);
            $version = $setup['table']['version'];
        }

        $view1 = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat1])['data'];
        self::assertSame($seat1, $view1['mySeatId']);
        self::assertSame([$deckData['heroId']], $view1['setup']['seats'][0]['zones'][0]['definitionIds']);
        self::assertSame([], $view1['setup']['seats'][1]['zones']);
        $view2 = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat2])['data'];
        self::assertSame($seat2, $view2['mySeatId']);
        self::assertSame([], $view2['setup']['seats'][0]['zones']);
        self::assertSame([$deckData['heroId']], $view2['setup']['seats'][1]['zones'][0]['definitionIds']);

        $cleared = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat3, 'deckId' => null, 'expectedVersion' => $version,
        ]);
        $version = $cleared['table']['version'];
        $noDeckStart = $this->dispatch('cardTable.start', [
            'id' => $tableId, 'expectedVersion' => $version,
        ]);
        self::assertInvalidField($noDeckStart, 'deckId');
        self::assertSame($version, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version']);

        $restored = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat3, 'deckId' => $deckData['deckId'], 'expectedVersion' => $version,
        ]);
        $version = $restored['table']['version'];
        $started = $this->ok('cardTable.start', [
            'id' => $tableId, 'expectedVersion' => $version, 'seatId' => $seat3,
        ]);
        self::assertSame($seat3, $started['mySeatId']);
        self::assertSame('running', $started['table']['status']);
        self::assertNull($started['setup']);
        self::assertSame($seat1, $started['table']['turnSeatId']);
        $zonesByKey = $this->zonesByKey($started);
        $handIds = [];
        foreach ([$seat1, $seat2, $seat3] as $seatId) {
            $hand = $zonesByKey[$seatId . '|hand'];
            $deck = $zonesByKey[$seatId . '|deck'];
            self::assertSame(4, $hand['count']);
            self::assertSame(1, $deck['count']);
            foreach ($hand['cards'] as $card) {
                self::assertSame($seatId, $card['controllerSeatId']);
                self::assertSame($seatId, $card['ownerSeatId']);
                if ($seatId === $seat1 || $seatId === $seat3) {
                    $handIds[] = $card['id'];
                }
            }
            self::assertSame(1, $zonesByKey[$seatId . '|hero']['count']);
            if ($seatId === $seat3) {
                self::assertCount(1, $zonesByKey[$seatId . '|hero']['cards']);
            } else {
                self::assertTrue($zonesByKey[$seatId . '|hero']['hidden']);
                self::assertSame([], $zonesByKey[$seatId . '|hero']['cards']);
            }
        }
        self::assertCount(count(array_unique($handIds)), $handIds);

        $five = $this->createRunningHotSeatDkiTable($alice, 5);
        $fiveDetail = $five['detail'];
        self::assertCount(5, $fiveDetail['seats']);
        self::assertSame('running', $fiveDetail['table']['status']);
        self::assertSame($five['seats'][0], $fiveDetail['table']['turnSeatId']);
        $fiveZones = $this->zonesByKey($fiveDetail);
        foreach ($five['seats'] as $seatId) {
            self::assertSame(4, $fiveZones[$seatId . '|hand']['count']);
            self::assertSame(1, $fiveZones[$seatId . '|deck']['count']);
            self::assertSame(1, $fiveZones[$seatId . '|hero']['count']);
        }

        // Вторая система правил duel без DKI-ветвлений.
        $duelSet = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel'])['data']['id'];
        $fighter = $this->createTypedCard($duelSet, ['fighter'], 'Боец', ['might' => 3, 'rules' => '<p>Бой</p>']);
        $duelDeck = $this->dispatch('cardDeck.create', [
            'ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Дуэль',
        ])['data']['id'];
        $this->ok('cardDeck.updateEntries', [
            'id' => $duelDeck,
            'entries' => [['definitionId' => $fighter, 'count' => 4]],
        ]);
        $duelCreated = $this->ok('cardTable.create', [
            'ruleset' => 'duel',
            'mode' => 'arena',
            'name' => 'Дуэль хот-сит',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        $duelTableId = $duelCreated['table']['id'];
        $duelSeats = array_map(static fn (array $seat): int => $seat['id'], $duelCreated['seats']);
        $duelVersion = $duelCreated['table']['version'];
        foreach ($duelSeats as $duelSeatId) {
            $res = $this->ok('cardTable.setSeatDeck', [
                'id' => $duelTableId,
                'seatId' => $duelSeatId,
                'deckId' => $duelDeck,
                'expectedVersion' => $duelVersion,
            ]);
            $duelVersion = $res['table']['version'];
        }
        $duelStarted = $this->ok('cardTable.start', [
            'id' => $duelTableId, 'expectedVersion' => $duelVersion,
        ]);
        self::assertSame('running', $duelStarted['table']['status']);
        $duelZones = $this->zonesByKey($duelStarted);
        foreach ($duelSeats as $duelSeatId) {
            self::assertSame(3, $duelZones[$duelSeatId . '|hand']['count']);
            self::assertSame(1, $duelZones[$duelSeatId . '|deck']['count']);
        }
    }

    /**
     * Все базовые команды и инструменты от активного стула 3-стульного хот-сита,
     * приватность рук и проекция ответа под seatId.
     *
     * @return void
     */
    public function testCommandsToolsAndPrivacyFromActiveSeat(): void
    {
        $alice = $this->addUser('alice');
        $setup = $this->createRunningHotSeatDkiTable($alice, 3, true);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seats'][0];
        $seat2 = $setup['seats'][1];
        $seat3 = $setup['seats'][2];
        $data = $setup['data'];
        $detail = $setup['detail'];
        $this->setCardsActor($alice);
        $version = $detail['table']['version'];
        $zones = $this->zonesByKey($detail);
        $seat2Hand = $zones[$seat2 . '|hand'];
        $seat2HandPreview = $zones[$seat2 . '|hand'];
        self::assertTrue($seat2HandPreview['hidden']);
        self::assertSame([], $seat2HandPreview['cards']);
        self::assertSame(4, $seat2HandPreview['count']);
        self::assertSame(4, $detail['seats'][1]['handCount']);
        self::assertFalse($zones[$seat1 . '|hand']['hidden']);
        self::assertSame(4, $zones[$seat1 . '|hand']['count']);

        $seat2View = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat2])['data'];
        self::assertSame($seat2, $seat2View['mySeatId']);
        $zones2 = $this->zonesByKey($seat2View);
        self::assertTrue($zones2[$seat1 . '|hand']['hidden']);
        self::assertSame([], $zones2[$seat1 . '|hand']['cards']);
        self::assertFalse($zones2[$seat2 . '|hand']['hidden']);
        self::assertCount(4, $zones2[$seat2 . '|hand']['cards']);

        $shuffled = $this->ok('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $zones2[$seat2 . '|deck']['id'], 'expectedVersion' => $version, 'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $shuffled['mySeatId']);
        $version = $shuffled['table']['version'];

        $drawn = $this->ok('cardTable.drawTop', [
            'id' => $tableId,
            'deckZoneId' => $zones2[$seat2 . '|deck']['id'],
            'handZoneId' => $zones2[$seat2 . '|hand']['id'],
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $drawn['mySeatId']);
        $version = $drawn['table']['version'];
        $drawnZones = $this->zonesByKey($drawn);
        self::assertSame(5, $drawnZones[$seat2 . '|hand']['count']);
        self::assertSame(0, $drawnZones[$seat2 . '|deck']['count']);
        $drawnCards = $drawnZones[$seat2 . '|hand']['cards'];
        $handCardId = $drawnCards[0]['id'];
        $transferCardId = $drawnCards[1]['id'];
        $transferCard = $this->cardById($drawn, $transferCardId);
        self::assertSame($seat2, $transferCard['controllerSeatId']);

        $moved = $this->ok('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $handCardId,
            'targetZoneId' => $zones2[$seat2 . '|graveyard']['id'],
            'targetPosition' => 0,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $moved['mySeatId']);
        $version = $moved['table']['version'];

        $rotated = $this->ok('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'rotated' => true,
            'expectedVersion' => $version, 'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $rotated['mySeatId']);
        $version = $rotated['table']['version'];
        $flipped = $this->ok('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'faceUp' => true,
            'expectedVersion' => $version, 'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $flipped['mySeatId']);
        $version = $flipped['table']['version'];

        $seat1HandId = $zones[$seat1 . '|hand']['id'];
        $seat2HandId = $zones2[$seat2 . '|hand']['id'];
        $transferred = $this->ok('cardTable.transferCard', [
            'id' => $tableId,
            'cardId' => $transferCardId,
            'targetZoneId' => $seat1HandId,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $transferred['mySeatId']);
        $version = $transferred['table']['version'];
        $transferredZones = $this->zonesByKey($transferred);
        self::assertTrue($transferredZones[$seat1 . '|hand']['hidden']);
        self::assertSame(5, $transferredZones[$seat1 . '|hand']['count']);
        self::assertSame(3, $transferredZones[$seat2 . '|hand']['count']);
        $seat1View = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat1])['data'];
        $seat1Zones = $this->zonesByKey($seat1View);
        self::assertFalse($seat1Zones[$seat1 . '|hand']['hidden']);
        self::assertSame(
            $seat1,
            $this->cardById($seat1View, $transferCardId)['controllerSeatId'],
        );
        self::assertTrue($seat1Zones[$seat2 . '|hand']['hidden']);

        $seat3HandId = $zones[$seat3 . '|hand']['id'];
        $sharedId = $zones['|shared_deck']['id'];
        $dealt = $this->ok('cardTable.dealFromSharedDeck', [
            'id' => $tableId,
            'deckZoneId' => $sharedId,
            'targetZoneId' => $seat3HandId,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $dealt['mySeatId']);
        $version = $dealt['table']['version'];
        $dealtZones = $this->zonesByKey($dealt);
        self::assertSame(1, $dealtZones['|shared_deck']['count']);
        self::assertTrue($dealtZones[$seat3 . '|hand']['hidden']);
        self::assertSame(5, $dealtZones[$seat3 . '|hand']['count']);
        $seat3View = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat3])['data'];
        self::assertSame(5, $this->zonesByKey($seat3View)[$seat3 . '|hand']['count']);

        $deniedMove = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $transferCardId,
            'targetZoneId' => $zones2[$seat2 . '|graveyard']['id'],
            'targetPosition' => 0,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $deniedMove['error']['code']);

        $this->assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat3, 'expectedVersion' => $version, 'seatId' => $seat2,
        ])['error']['code']);
        $turnToThree = $this->ok('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat3, 'expectedVersion' => $version, 'seatId' => $seat1,
        ]);
        self::assertSame($seat1, $turnToThree['mySeatId']);
        self::assertSame($seat3, $turnToThree['table']['turnSeatId']);
        $version = $turnToThree['table']['version'];
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version, 'seatId' => $seat1,
        ])['error']['code']);
        $turnToTwo = $this->ok('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version, 'seatId' => $seat3,
        ]);
        self::assertSame($seat3, $turnToTwo['mySeatId']);
        self::assertSame($seat2, $turnToTwo['table']['turnSeatId']);
        $version = $turnToTwo['table']['version'];

        $round = $this->ok('cardTable.setRound', [
            'id' => $tableId, 'round' => 2, 'expectedVersion' => $version, 'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $round['mySeatId']);
        self::assertSame(2, $round['table']['round']);
        $version = $round['table']['version'];
        $phase = $this->ok('cardTable.setPhase', [
            'id' => $tableId, 'phase' => 'Бой', 'expectedVersion' => $version, 'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $phase['mySeatId']);
        self::assertSame('Бой', $phase['table']['phase']);
        $version = $phase['table']['version'];

        $seatCounter = $this->ok('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat2,
            'type' => 'hp',
            'count' => 5,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $seatCounter['mySeatId']);
        self::assertContains(['type' => 'hp', 'count' => 5], $seatCounter['seats'][1]['counters']);
        $version = $seatCounter['table']['version'];
        $wrongSeatCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat1,
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $wrongSeatCounter['error']['code']);
        self::assertSame('targetId', $wrongSeatCounter['error']['details']['field'] ?? null);
        $adjusted = $this->ok('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat2,
            'type' => 'hp',
            'delta' => 2,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        $version = $adjusted['table']['version'];
        self::assertContains(['type' => 'hp', 'count' => 7], $adjusted['seats'][1]['counters']);
        $removedCounter = $this->ok('cardTable.removeCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat2,
            'type' => 'hp',
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        $version = $removedCounter['table']['version'];
        self::assertSame([], $removedCounter['seats'][1]['counters']);

        $untapped = $this->ok('cardTable.untapMine', [
            'id' => $tableId, 'expectedVersion' => $version, 'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $untapped['mySeatId']);
        $version = $untapped['table']['version'];
        self::assertFalse($this->cardById($untapped, $handCardId)['rotated']);
        $reset = $this->ok('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $seat2HandId,
            'graveyardZoneId' => $zones2[$seat2 . '|graveyard']['id'],
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $reset['mySeatId']);
        $version = $reset['table']['version'];
        self::assertSame(0, $this->zonesByKey($reset)[$seat2 . '|hand']['count']);

        // Инструменты от активного стула 1: токены, оверрайды, связи, стек.
        $seat1View = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat1])['data'];
        $seat1Zones = $this->zonesByKey($seat1View);
        $seat1GraveId = $seat1Zones[$seat1 . '|graveyard']['id'];
        $tokenOne = $this->ok('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $seat1GraveId,
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        self::assertSame($seat1, $tokenOne['mySeatId']);
        $version = $tokenOne['table']['version'];
        $tokenOneId = $this->maxCardIdInZone($tokenOne, $seat1GraveId);
        $override = $this->ok('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $tokenOneId,
            'field' => 'wall',
            'value' => 5,
            'until' => 'turn',
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        self::assertSame($seat1, $override['mySeatId']);
        $version = $override['table']['version'];
        $overrideRemoved = $this->ok('cardTable.removeOverride', [
            'id' => $tableId,
            'cardId' => $tokenOneId,
            'field' => 'wall',
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        $version = $overrideRemoved['table']['version'];
        $tokenTwo = $this->ok('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $seat1GraveId,
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        $version = $tokenTwo['table']['version'];
        $tokenTwoId = $this->maxCardIdInZone($tokenTwo, $seat1GraveId);
        $link = $this->ok('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $tokenOneId,
            'childInstanceId' => $tokenTwoId,
            'kind' => 'attach',
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        self::assertSame($seat1, $link['mySeatId']);
        $version = $link['table']['version'];
        $linkId = $link['links'][count($link['links']) - 1]['id'];
        $unlinked = $this->ok('cardTable.unlinkCard', [
            'id' => $tableId,
            'linkId' => $linkId,
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        $version = $unlinked['table']['version'];
        $converted = $this->ok('cardTable.convertToken', [
            'id' => $tableId, 'cardId' => $tokenTwoId, 'expectedVersion' => $version, 'seatId' => $seat1,
        ]);
        $version = $converted['table']['version'];
        $deleted = $this->ok('cardTable.deleteToken', [
            'id' => $tableId, 'cardId' => $tokenOneId, 'expectedVersion' => $version, 'seatId' => $seat1,
        ]);
        $version = $deleted['table']['version'];

        $seat1Zones = $this->zonesByKey($deleted);
        $stackId = $seat1Zones['|stack']['id'];
        $hand1CardId = $seat1Zones[$seat1 . '|hand']['cards'][0]['id'];
        $pushed = $this->ok('cardTable.pushToStack', [
            'id' => $tableId,
            'cardId' => $hand1CardId,
            'stackZoneId' => $stackId,
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        self::assertSame($seat1, $pushed['mySeatId']);
        $version = $pushed['table']['version'];
        $popped = $this->ok('cardTable.popFromStack', [
            'id' => $tableId,
            'stackZoneId' => $stackId,
            'targetZoneId' => $seat1Zones[$seat1 . '|hand']['id'],
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        $version = $popped['table']['version'];
        $seat1Zones = $this->zonesByKey($popped);
        $hand1CardId = $seat1Zones[$seat1 . '|hand']['cards'][0]['id'];
        $pushedAgain = $this->ok('cardTable.pushToStack', [
            'id' => $tableId,
            'cardId' => $hand1CardId,
            'stackZoneId' => $stackId,
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        $version = $pushedAgain['table']['version'];
        $toGrave = $this->ok('cardTable.stackToGraveyard', [
            'id' => $tableId,
            'stackZoneId' => $stackId,
            'graveyardZoneId' => $seat1GraveId,
            'expectedVersion' => $version,
            'seatId' => $seat1,
        ]);
        self::assertSame($seat1, $toGrave['mySeatId']);
    }

    /**
     * Host-only update/start/finish, архив read-only с переключением стула, ошибки seatId
     * без изменения версии/outbox, обычный стол без регрессий.
     *
     * @return void
     */
    public function testHostOnlyFinishArchiveErrorsAndNormalRegression(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningHotSeatDkiTable($alice, 3);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seats'][0];
        $seat2 = $setup['seats'][1];
        $seat3 = $setup['seats'][2];
        $version = $setup['detail']['table']['version'];
        $this->setCardsActor($alice);
        $zones = $this->zonesByKey($setup['detail']);

        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardTable.get', [
            'id' => $tableId, 'seatId' => 'abc',
        ])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $zones[$seat1 . '|deck']['id'],
            'expectedVersion' => $version, 'seatId' => ['1'],
        ])['error']['code']);

        $this->setCardsActor($bob);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $zones[$seat1 . '|deck']['id'], 'expectedVersion' => $version,
        ])['error']['code']);

        $this->setCardsActor($alice);
        $deliveryBefore = $this->deliveryCount($tableId);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', [
            'id' => $tableId, 'seatId' => 99999,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId,
            'zoneId' => $zones[$seat2 . '|deck']['id'],
            'expectedVersion' => $version,
            'seatId' => 99999,
        ])['error']['code']);
        self::assertSame($deliveryBefore, $this->deliveryCount($tableId));
        self::assertSame($version, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version']);

        $preparing = $this->ok('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Переименование',
            'hotSeat' => true,
            'seats' => [new JsonObject([]), new JsonObject([]), new JsonObject([])],
        ]);
        $preparingId = $preparing['table']['id'];
        $preparingVersion = $preparing['table']['version'];
        $preparingSeat2 = $preparing['seats'][1]['id'];
        $renamed = $this->ok('cardTable.update', [
            'id' => $preparingId,
            'name' => 'Новое имя',
            'expectedVersion' => $preparingVersion,
            'seatId' => $preparingSeat2,
        ]);
        self::assertSame($preparingSeat2, $renamed['mySeatId']);
        self::assertSame('Новое имя', $renamed['table']['name']);
        $preparingVersion = $renamed['table']['version'];
        $badUpdate = $this->dispatch('cardTable.update', [
            'id' => $preparingId,
            'name' => 'Не должно',
            'expectedVersion' => $preparingVersion,
            'seatId' => 99999,
        ]);
        self::assertSame('CARD_NOT_FOUND', $badUpdate['error']['code']);
        self::assertSame(
            $preparingVersion,
            $this->dispatch('cardTable.get', ['id' => $preparingId])['data']['table']['version'],
        );

        $finished = $this->ok('cardTable.finish', [
            'id' => $tableId, 'expectedVersion' => $version, 'seatId' => $seat3,
        ]);
        self::assertSame($seat3, $finished['mySeatId']);
        self::assertSame('finished', $finished['table']['status']);
        $archive = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat2])['data'];
        self::assertSame($seat2, $archive['mySeatId']);
        self::assertSame('finished', $archive['table']['status']);
        self::assertTrue($archive['table']['hotSeat']);
        self::assertTrue($this->zonesByKey($archive)[$seat1 . '|hand']['hidden']);
        $statusError = $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId,
            'zoneId' => $zones[$seat2 . '|deck']['id'],
            'expectedVersion' => $finished['table']['version'],
            'seatId' => $seat2,
        ]);
        self::assertSame('CARD_INVALID', $statusError['error']['code']);
        self::assertSame('status', $statusError['error']['details']['field'] ?? null);

        // Обычный стол: прежние доступы, свой стул и отказ на чужой seatId.
        $normal = $this->createRunningDkiTable($alice, $bob);
        $normalId = $normal['tableId'];
        $this->setCardsActor($bob);
        $normalView = $this->dispatch('cardTable.get', ['id' => $normalId])['data'];
        self::assertFalse($normalView['table']['hotSeat']);
        self::assertSame($normal['seat2'], $normalView['mySeatId']);
        $normalOwn = $this->dispatch('cardTable.get', [
            'id' => $normalId, 'seatId' => $normal['seat2'],
        ])['data'];
        self::assertSame($normal['seat2'], $normalOwn['mySeatId']);
        $normalForeign = $this->dispatch('cardTable.get', [
            'id' => $normalId, 'seatId' => $normal['seat1'],
        ]);
        self::assertSame('CARD_TABLE_DENIED', $normalForeign['error']['code']);
        self::assertSame('seatId', $normalForeign['error']['details']['field'] ?? null);
        self::assertSame('seat', $normalView['access']);
        $this->setCardsActor($alice);
        $otherSeatDeck = $this->dispatch('cardTable.setSeatDeck', [
            'id' => $normalId,
            'seatId' => $normal['seat2'],
            'deckId' => $normal['data']['deckId'],
            'expectedVersion' => $normal['detail']['table']['version'],
        ]);
        self::assertSame('CARD_TABLE_DENIED', $otherSeatDeck['error']['code']);
    }

    /**
     * В hotSeat setReservation всегда даёт CARD_INVALID field=seatId независимо от статуса,
     * а обычный стол сохраняет прежний порядок проверок (сначала status).
     *
     * @return void
     */
    public function testSetReservationHotSeatAlwaysInvalidBySeatIdAndNormalStatusOrder(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningHotSeatDkiTable($alice, 3);
        $tableId = $setup['tableId'];
        $seat2 = $setup['seats'][1];
        $version = $setup['detail']['table']['version'];
        $this->setCardsActor($alice);

        $runningFail = $this->dispatch('cardTable.setReservation', [
            'id' => $tableId,
            'seatId' => $seat2,
            'reservedUserId' => $bob,
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $runningFail['error']['code'] ?? null);
        self::assertSame('seatId', $runningFail['error']['details']['field'] ?? null);
        self::assertSame(
            $version,
            $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version'],
        );

        $finished = $this->ok('cardTable.finish', [
            'id' => $tableId,
            'expectedVersion' => $version,
        ]);
        $finishedVersion = $finished['table']['version'];
        $finishedFail = $this->dispatch('cardTable.setReservation', [
            'id' => $tableId,
            'seatId' => $seat2,
            'reservedUserId' => null,
            'expectedVersion' => $finishedVersion,
        ]);
        self::assertSame('CARD_INVALID', $finishedFail['error']['code'] ?? null);
        self::assertSame('seatId', $finishedFail['error']['details']['field'] ?? null);

        $normal = $this->createRunningDkiTable($alice, $bob);
        $this->setCardsActor($alice);
        $normalVersion = $normal['detail']['table']['version'];
        $normalRunningFail = $this->dispatch('cardTable.setReservation', [
            'id' => $normal['tableId'],
            'seatId' => $normal['seat2'],
            'reservedUserId' => null,
            'expectedVersion' => $normalVersion,
        ]);
        self::assertSame('CARD_INVALID', $normalRunningFail['error']['code'] ?? null);
        self::assertSame('status', $normalRunningFail['error']['details']['field'] ?? null);
        $normalFinished = $this->ok('cardTable.finish', [
            'id' => $normal['tableId'],
            'expectedVersion' => $normalVersion,
        ]);
        $normalFinishedFail = $this->dispatch('cardTable.setReservation', [
            'id' => $normal['tableId'],
            'seatId' => $normal['seat2'],
            'reservedUserId' => null,
            'expectedVersion' => $normalFinished['table']['version'],
        ]);
        self::assertSame('CARD_INVALID', $normalFinishedFail['error']['code'] ?? null);
        self::assertSame('status', $normalFinishedFail['error']['details']['field'] ?? null);
    }

    /**
     * Проверяет CARD_INVALID с ожидаемым полем.
     *
     * @param array<string, mixed> $response Конверт.
     * @param string $field Поле.
     *
     * @return void
     */
    private function assertInvalidField(array $response, string $field): void
    {
        self::assertSame('CARD_INVALID', $response['error']['code'] ?? null, json_encode($response) ?: '');
        self::assertSame($field, $response['error']['details']['field'] ?? null);
    }

    /**
     * Успешное действие с возвратом data.
     *
     * @param string $action Действие.
     * @param array<string, mixed> $payload Тело.
     *
     * @return array<string, mixed> Data.
     */
    private function ok(string $action, array $payload): array
    {
        $response = $this->dispatch($action, $payload);
        self::assertTrue(
            $response['success'] ?? false,
            $action . ': ' . (json_encode($response, JSON_UNESCAPED_UNICODE) ?: ''),
        );

        return $response['data'];
    }

    /**
     * Строки card_table_seat стола по позиции.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, object> Строки.
     */
    private function seatRows(int $tableId): array
    {
        $raw = $this->connection()->illuminateConnection();

        return array_values($raw->select(
            'select * from card_table_seat where table_id = ? order by position asc',
            [$tableId],
        ));
    }

    /**
     * Количество строк outbox стола.
     *
     * @param int $tableId Стол.
     *
     * @return int Число строк.
     */
    private function deliveryCount(int $tableId): int
    {
        return count($this->gateway()->open(CardTableDeliveryTable::class)->records()->getList(
            ListQuery::fromOptions(['filter' => ['=table_id' => $tableId], 'limit' => 10000]),
        )->rows());
    }

    /**
     * Зоны detail по ключу seatId|code.
     *
     * @param array<string, mixed> $detail Detail.
     *
     * @return array<string, array<string, mixed>> Зоны.
     */
    private function zonesByKey(array $detail): array
    {
        $zones = [];
        foreach ($detail['zones'] as $zone) {
            $zones[($zone['seatId'] ?? '') . '|' . $zone['code']] = $zone;
        }

        return $zones;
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
        self::fail('Card not found: ' . $cardId);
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
            if ((int) $zone['id'] === $zoneId) {
                return max(array_map(static fn (array $card): int => (int) $card['id'], $zone['cards']));
            }
        }
        self::fail('Zone not found: ' . $zoneId);
    }
}
