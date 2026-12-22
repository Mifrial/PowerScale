<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Value\JsonObject;

final class CardTableCommandsHttpMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_commands';
    }

    /**
     * Все 8 команд: властность, контроллер, рубашка без контроллера, общая колода, ход, CAS, приватность.
     *
     * @return void
     */
    public function testAllCommandsPrivacyAndCas(): void
    {
        $this->seedManifests();
        $dki = $this->cardManifests()->getByCode('dki');
        $manifest = $dki->getManifest()->toArray();
        $manifest['modes'][0]['zones'][] = [
            'code' => 'table_relic',
            'title' => 'Реликвии',
            'scope' => 'table',
            'kind' => 'storage',
            'visibility' => 'public',
            'ownerOnly' => false,
            'starting' => ['source' => 'manual', 'min' => 0, 'max' => 2],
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
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $tableResponse = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Команды',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($tableResponse['success'], json_encode($tableResponse, JSON_UNESCAPED_UNICODE) ?: '');
        $table = $tableResponse['data'];
        $tableId = $table['table']['id'];
        $seat1 = $table['seats'][0]['id'];
        $seat2 = $table['seats'][1]['id'];
        $freeSeat = $table['seats'][2]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $this->setCardsActor($bob);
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
                ['zoneCode' => 'table_relic', 'definitionIds' => [$data['heroId'], $data['wallId']]],
                ['zoneCode' => 'shared_deck', 'definitionIds' => [$data['wallId'], $data['heroId']]],
            ], 'expectedVersion' => 6,
        ]);
        $started = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 7]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');
        $detail = $started['data'];
        $version = $detail['table']['version'];
        $zones = [];
        foreach ($detail['zones'] as $zone) {
            $zones[$zone['seatId'] . '|' . $zone['code']] = $zone;
        }
        $aliceHand = $zones[$seat1 . '|hand'];
        $aliceDeck = $zones[$seat1 . '|deck'];
        $aliceGrave = $zones[$seat1 . '|graveyard'];
        $bobHand = $zones[$seat2 . '|hand'];
        $bobDeck = $zones[$seat2 . '|deck'];
        $bobGrave = $zones[$seat2 . '|graveyard'];
        $relic = $zones['|table_relic'];
        $shared = $zones['|shared_deck'];
        self::assertSame(4, $aliceHand['count']);
        self::assertSame(1, $aliceDeck['count']);
        self::assertSame(2, $relic['count']);
        self::assertSame(2, $shared['count']);
        self::assertFalse($shared['cards'][0]['faceUp']);
        self::assertNull($shared['cards'][0]['controllerSeatId']);
        self::assertTrue($relic['cards'][0]['faceUp']);

        // Гость не допущен ни к одной команде.
        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $aliceDeck['id'], 'expectedVersion' => $version,
        ])['error']['code']);

        // shuffleDeck: своя колода; чужая запрещена.
        $this->setCardsActor($alice);
        $shuffled = $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $aliceDeck['id'], 'expectedVersion' => $version,
        ]);
        self::assertTrue($shuffled['success']);
        $version = $shuffled['data']['table']['version'];
        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $aliceDeck['id'], 'expectedVersion' => $version,
        ])['error']['code']);

        // drawTop: своя колода → рука; пустая и чужая — ошибка.
        $this->setCardsActor($alice);
        $drawn = $this->dispatch('cardTable.drawTop', [
            'id' => $tableId, 'deckZoneId' => $aliceDeck['id'], 'handZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($drawn['success']);
        $version = $drawn['data']['table']['version'];
        $aliceHandAfter = $this->zoneByKey($drawn['data'], $seat1 . '|hand');
        $aliceDeckAfter = $this->zoneByKey($drawn['data'], $seat1 . '|deck');
        self::assertSame(5, $aliceHandAfter['count']);
        self::assertSame(0, $aliceDeckAfter['count']);
        self::assertFalse($aliceHandAfter['cards'][4]['faceUp']);
        self::assertSame($seat1, $aliceHandAfter['cards'][4]['controllerSeatId']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.drawTop', [
            'id' => $tableId, 'deckZoneId' => $aliceDeck['id'], 'handZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('deckZoneId', $this->dispatch('cardTable.drawTop', [
            'id' => $tableId, 'deckZoneId' => $aliceDeck['id'], 'handZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.drawTop', [
            'id' => $tableId, 'deckZoneId' => $aliceDeck['id'], 'handZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ])['error']['code']);

        // moveCard: рука → своё кладбище, поворот и возврат в руку нормализует рубашку.
        $this->setCardsActor($alice);
        $handCardId = $aliceHandAfter['cards'][0]['id'];
        $moved = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'targetZoneId' => $aliceGrave['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ]);
        self::assertTrue($moved['success']);
        $version = $moved['data']['table']['version'];
        $graveCard = $this->cardById($moved['data'], $handCardId);
        self::assertFalse($graveCard['faceUp']);
        self::assertSame($seat1, $graveCard['controllerSeatId']);
        self::assertSame($seat1, $graveCard['ownerSeatId']);
        $rotated = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'rotated' => true, 'expectedVersion' => $version,
        ]);
        $version = $rotated['data']['table']['version'];
        self::assertTrue($this->cardById($rotated['data'], $handCardId)['rotated']);
        $backToHand = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'targetZoneId' => $aliceHand['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ]);
        $version = $backToHand['data']['table']['version'];
        $backCard = $this->cardById($backToHand['data'], $handCardId);
        self::assertFalse($backCard['faceUp']);
        self::assertFalse($backCard['rotated']);
        self::assertSame($seat1, $backCard['controllerSeatId']);
        // В чужую руку moveCard нельзя; неверная позиция — CARD_INVALID targetPosition.
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'targetZoneId' => $bobHand['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'targetZoneId' => $aliceGrave['id'],
            'targetPosition' => 99, 'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('targetPosition', $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $handCardId, 'targetZoneId' => $aliceGrave['id'],
            'targetPosition' => 99, 'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        // Внутри зоны: перемещение руки.
        $reordered = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $aliceHandAfter['cards'][0]['id'], 'targetZoneId' => $aliceHand['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ]);
        self::assertTrue($reordered['success']);
        $version = $reordered['data']['table']['version'];

        // Открытая общая карта: rotate/flip любым занявшим; закрытие без контроллера назначает контроллера.
        $relicCardId = $relic['cards'][0]['id'];
        $this->setCardsActor($bob);
        $relicRotated = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'rotated' => true, 'expectedVersion' => $version,
        ]);
        $version = $relicRotated['data']['table']['version'];
        self::assertTrue($this->cardById($relicRotated['data'], $relicCardId)['rotated']);
        self::assertTrue($this->cardById($relicRotated['data'], $relicCardId)['faceUp']);
        $closed = $this->dispatch('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'faceUp' => false, 'expectedVersion' => $version,
        ]);
        $version = $closed['data']['table']['version'];
        $closedCard = $this->cardById($closed['data'], $relicCardId);
        self::assertFalse($closedCard['faceUp']);
        self::assertSame($seat2, $closedCard['controllerSeatId']);
        // Рубашка: только контроллер (bob); alice запрещено.
        $this->setCardsActor($alice);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'rotated' => false, 'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'faceUp' => true, 'expectedVersion' => $version,
        ])['error']['code']);
        $this->setCardsActor($bob);
        $opened = $this->dispatch('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'faceUp' => true, 'expectedVersion' => $version,
        ]);
        $version = $opened['data']['table']['version'];
        self::assertTrue($this->cardById($opened['data'], $relicCardId)['faceUp']);
        // Открытая карта снова управляема любым занявшим (контроллер сохраняется).
        $this->setCardsActor($alice);
        $openedRotate = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'rotated' => false, 'expectedVersion' => $version,
        ]);
        $version = $openedRotate['data']['table']['version'];
        self::assertFalse($this->cardById($openedRotate['data'], $relicCardId)['rotated']);
        self::assertSame($seat2, $this->cardById($openedRotate['data'], $relicCardId)['controllerSeatId']);
        // Открытая карта в табличную колоду — рубашка без контроллера.
        $sharedCardId = $shared['cards'][0]['id'];
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $sharedCardId, 'targetZoneId' => $aliceGrave['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ])['error']['code']);
        $toDeck = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'targetZoneId' => $shared['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ]);
        $version = $toDeck['data']['table']['version'];
        $inDeck = $this->cardById($toDeck['data'], $relicCardId);
        self::assertFalse($inDeck['faceUp']);
        self::assertNull($inDeck['controllerSeatId']);

        // transferCard: явное исключение для чужой руки; owner сохраняется, controller меняется.
        $this->setCardsActor($alice);
        $transferCardId = $backCard['id'];
        $transferred = $this->dispatch('cardTable.transferCard', [
            'id' => $tableId, 'cardId' => $transferCardId, 'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($transferred['success']);
        $version = $transferred['data']['table']['version'];
        $transferViewAlice = $this->zoneByKey($transferred['data'], $seat2 . '|hand');
        self::assertTrue($transferViewAlice['hidden']);
        self::assertSame([], $transferViewAlice['cards']);
        $this->setCardsActor($bob);
        $bobView = $this->dispatch('cardTable.get', ['id' => $tableId]);
        $bobHandView = $this->zoneByKey($bobView['data'], $seat2 . '|hand');
        self::assertFalse($bobHandView['hidden']);
        $movedToBob = $this->cardById($bobView['data'], $transferCardId);
        self::assertSame($seat1, $movedToBob['ownerSeatId']);
        self::assertSame($seat2, $movedToBob['controllerSeatId']);
        self::assertFalse($movedToBob['faceUp']);
        self::assertFalse($movedToBob['rotated']);
        $otherHandCardId = $aliceHandAfter['cards'][1]['id'];
        $this->setCardsActor($alice);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.transferCard', [
            'id' => $tableId, 'cardId' => $otherHandCardId, 'targetZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('targetZoneId', $this->dispatch('cardTable.transferCard', [
            'id' => $tableId, 'cardId' => $otherHandCardId, 'targetZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);

        // dealFromSharedDeck: верх общей рубашки без контроллера → чужая рука; свой стул нельзя.
        $deckTopId = $this->zoneByKey($toDeck['data'], '|shared_deck')['cards'][0]['id'];
        $dealt = $this->dispatch('cardTable.dealFromSharedDeck', [
            'id' => $tableId, 'deckZoneId' => $shared['id'], 'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($dealt['success']);
        $version = $dealt['data']['table']['version'];
        $sharedAfter = $this->zoneByKey($dealt['data'], '|shared_deck');
        self::assertSame(2, $sharedAfter['count']);
        $this->setCardsActor($bob);
        $bobDealView = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertSame($seat2, $this->cardById($bobDealView['data'], $deckTopId)['controllerSeatId']);
        $this->setCardsActor($alice);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.dealFromSharedDeck', [
            'id' => $tableId, 'deckZoneId' => $shared['id'], 'targetZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('targetZoneId', $this->dispatch('cardTable.dealFromSharedDeck', [
            'id' => $tableId, 'deckZoneId' => $shared['id'], 'targetZoneId' => $aliceHand['id'],
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.dealFromSharedDeck', [
            'id' => $tableId, 'deckZoneId' => $aliceDeck['id'], 'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ])['error']['code']);

        // setTurn: только текущий игрок, только занятый другой стул; round/phase не меняются.
        $this->setCardsActor($alice);
        $turn = $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version,
        ]);
        self::assertTrue($turn['success']);
        $version = $turn['data']['table']['version'];
        self::assertSame($seat2, $turn['data']['table']['turnSeatId']);
        self::assertSame(1, $turn['data']['table']['round']);
        self::assertSame('', $turn['data']['table']['phase']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat1, 'expectedVersion' => $version,
        ])['error']['code']);
        $this->setCardsActor($bob);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $freeSeat, 'expectedVersion' => $version,
        ])['error']['code']);
        $backTurn = $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat1, 'expectedVersion' => $version,
        ]);
        $version = $backTurn['data']['table']['version'];
        self::assertSame($seat1, $backTurn['data']['table']['turnSeatId']);

        // passTurn: следующий по порядку, после последнего раунд +1.
        $this->setCardsActor($alice);
        $passed = $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'advance' => true, 'expectedVersion' => $version,
        ]);
        self::assertTrue($passed['success']);
        $version = $passed['data']['table']['version'];
        self::assertSame($seat2, $passed['data']['table']['turnSeatId']);
        self::assertSame(1, $passed['data']['table']['round']);
        $this->setCardsActor($bob);
        $wrapped = $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'advance' => true, 'expectedVersion' => $version,
        ]);
        self::assertTrue($wrapped['success']);
        $version = $wrapped['data']['table']['version'];
        self::assertSame($seat1, $wrapped['data']['table']['turnSeatId']);
        self::assertSame(2, $wrapped['data']['table']['round']);
        $this->setCardsActor($alice);

        // CAS: старый expectedVersion → CARD_CONFLICT с деталями и без перезаписи.
        $this->setCardsActor($alice);
        $before = $this->cardById($this->dispatch('cardTable.get', ['id' => $tableId])['data'], $otherHandCardId);
        $conflict = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $otherHandCardId, 'rotated' => !$before['rotated'],
            'expectedVersion' => $version - 1,
        ]);
        self::assertSame('CARD_CONFLICT', $conflict['error']['code']);
        self::assertSame($version - 1, $conflict['error']['details']['expectedVersion'] ?? null);
        self::assertSame($version, $conflict['error']['details']['actualVersion'] ?? null);
        $after = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertSame($version, $after['data']['table']['version']);
        self::assertSame($before['rotated'], $this->cardById($after['data'], $otherHandCardId)['rotated']);

        // Приватность: чужая рука только количество; общая колода — рубашка без определения.
        $this->setCardsActor($alice);
        $aliceView = $this->dispatch('cardTable.get', ['id' => $tableId]);
        $bobHandInAlice = $this->zoneByKey($aliceView['data'], $seat2 . '|hand');
        self::assertTrue($bobHandInAlice['hidden']);
        self::assertSame([], $bobHandInAlice['cards']);
        $sharedView = $this->zoneByKey($aliceView['data'], '|shared_deck');
        self::assertFalse($sharedView['hidden']);
        self::assertTrue($sharedView['cards'][0]['hidden']);
        self::assertNull($sharedView['cards'][0]['definitionId']);
        self::assertNull($sharedView['cards'][0]['definition']);
        $this->setCardsActor($bob);
        $bobViewTwo = $this->dispatch('cardTable.get', ['id' => $tableId]);
        $aliceHandInBob = $this->zoneByKey($bobViewTwo['data'], $seat1 . '|hand');
        self::assertTrue($aliceHandInBob['hidden']);
        self::assertSame([], $aliceHandInBob['cards']);

        // Завершённый стол — read-only для команд.
        $this->setCardsActor($alice);
        $finished = $this->dispatch('cardTable.finish', ['id' => $tableId, 'expectedVersion' => $version]);
        self::assertSame('finished', $finished['data']['table']['status']);
        $version = $finished['data']['table']['version'];
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $relicCardId, 'rotated' => true, 'expectedVersion' => $version,
        ])['error']['code']);
        $this->setCardsActor($bob);
        $finishedCommand = $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => $bobDeck['id'], 'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $finishedCommand['error']['code']);
        self::assertSame('status', $finishedCommand['error']['details']['field'] ?? null);
    }

    /**
     * Зона по ключу seatId|code из JSON.
     *
     * @param array<string, mixed> $detail JSON.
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

        self::fail('Зона не найдена: ' . $key);
    }

    /**
     * Карта по id из JSON.
     *
     * @param array<string, mixed> $detail JSON.
     * @param int $cardId Id.
     *
     * @return array<string, mixed> Карта.
     */
    private function cardById(array $detail, int $cardId): array
    {
        foreach ($detail['zones'] as $zone) {
            foreach ($zone['cards'] as $card) {
                if ($card['id'] === $cardId) {
                    return $card;
                }
            }
        }

        self::fail('Карта не найдена: ' . $cardId);
    }
}
