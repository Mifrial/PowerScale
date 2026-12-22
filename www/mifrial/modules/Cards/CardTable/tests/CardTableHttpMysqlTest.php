<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Table\CardTableSetupTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Value\JsonObject;

final class CardTableHttpMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_http';
    }

    /**
     * Гость/права, create/валидации, список mine/open, доступ open и join, резервы, leave, delete/finished.
     *
     * @return void
     */
    public function testLifecycleAccessListOpenJoinDeleteAndFinished(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $charlie = $this->addUser('charlie');
        $inactive = $this->addUser('inactive');
        $this->userAccounts()->update($inactive, \Mifrial\Core\User\Dto\UserPatch::fromNormalized(['active' => false]));

        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardTable.findPage', null)['error']['code']);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardTable.get', ['id' => 1])['error']['code']);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ])['error']['code']);

        $this->setActor($alice);
        self::assertSame('AUTH_DENIED', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ])['error']['code']);
        $this->setCardsActor($alice);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.create', [
            'ruleset' => 'nope', 'mode' => 'commander', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'missing', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ])['error']['code']);
        self::assertSame('mode', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'missing', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ])['error']['details']['field'] ?? null);
        foreach ([
            [[], 'seats'],
            [[new JsonObject([]), [], new JsonObject([])], 'seats.1'],
            [[['reservedUserId' => 9, 'x' => 1], []], 'seats'],
            [[new JsonObject([]), ['reservedUserId' => 123456]], 'seats.1.reservedUserId'],
            [[new JsonObject([]), ['reservedUserId' => 1]], 'seats.1.reservedUserId'],
            [[new JsonObject([]), ['reservedUserId' => $alice]], 'seats.1.reservedUserId'],
            [[new JsonObject([]), ['reservedUserId' => $inactive]], 'seats.1.reservedUserId'],
            [[new JsonObject([]), ['reservedUserId' => $bob], ['reservedUserId' => $bob]], 'seats.2.reservedUserId'],
        ] as [$seats, $field]) {
            $fail = $this->dispatch('cardTable.create', [
                'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Стол', 'seats' => $seats,
            ]);
            self::assertSame($field, $fail['error']['details']['field'] ?? null, json_encode($fail) ?: '');
        }
        $nameFail = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => '  ', 'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertSame('name', $nameFail['error']['details']['field'] ?? null);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])], 'extra' => 1,
        ])['error']['code']);
        $duelId = $this->cardManifests()->getByCode('duel')->getId();
        $this->admin()->setActive($duelId, false);
        $inactiveRuleset = $this->dispatch('cardTable.create', [
            'ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertSame('ruleset', $inactiveRuleset['error']['details']['field'] ?? null);
        $this->admin()->setActive($duelId, true);
        $duelRecord = $this->cardManifests()->getByCode('duel');
        $manifestData = $duelRecord->getManifest()->toArray();
        $manifestData['modes'][0]['active'] = false;
        $this->admin()->update($duelId, $manifestData);
        $inactiveMode = $this->dispatch('cardTable.create', [
            'ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Стол', 'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertSame('mode', $inactiveMode['error']['details']['field'] ?? null);
        $manifestData['modes'][0]['active'] = true;
        $this->admin()->update($duelId, $manifestData);

        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => ' Стол Аллады ', 'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $detail = $created['data'];
        self::assertSame(
            ['table', 'manifest', 'seats', 'setup', 'mySeatId', 'access', 'zones', 'links', 'offers'],
            array_keys($detail),
        );
        self::assertSame(
            ['id', 'hostId', 'ruleset', 'mode', 'hotSeat', 'name', 'status', 'version', 'chatId', 'turnSeatId', 'round', 'phase', 'createdAt', 'updatedAt', 'counters'],
            array_keys($detail['table']),
        );
        self::assertSame('Стол Аллады', $detail['table']['name']);
        self::assertSame('preparing', $detail['table']['status']);
        self::assertSame(1, $detail['table']['version']);
        self::assertSame('host', $detail['access']);
        self::assertSame($detail['seats'][0]['id'], $detail['mySeatId']);
        self::assertSame([], $detail['zones']);
        self::assertNotNull($detail['setup']);
        self::assertCount(3, $detail['setup']['seats']);
        self::assertSame([], $detail['setup']['tableZones']);
        self::assertSame(
            ['id', 'position', 'turnOrder', 'userId', 'reservedUserId', 'deckId', 'isHost', 'handCount', 'counters'],
            array_keys($detail['seats'][0]),
        );
        $tableId = $detail['table']['id'];
        $hostSeat = $detail['seats'][0]['id'];
        $reservedSeat = $detail['seats'][1]['id'];
        $freeSeat = $detail['seats'][2]['id'];

        // Bob видит стол как reserved в mine; get доступен; join только свой резерв.
        $this->setCardsActor($bob);
        $bobPage = $this->dispatch('cardTable.findPage', null);
        self::assertSame(1, $bobPage['data']['total']);
        self::assertSame('reserved', $bobPage['data']['items'][0]['relation']);
        $bobGet = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertSame('reserved', $bobGet['data']['access']);
        self::assertNull($bobGet['data']['mySeatId']);
        self::assertNotNull($bobGet['data']['setup']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.shuffleDeck', [
            'id' => $tableId, 'zoneId' => 1, 'expectedVersion' => 1,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => '   ', 'expectedVersion' => 1,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.addSeat', [
            'id' => $tableId, 'position' => 99, 'reservedUserId' => null, 'expectedVersion' => 1,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => $freeSeat, 'expectedVersion' => 1,
        ])['error']['code']);
        $joined = $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => $reservedSeat, 'expectedVersion' => 1,
        ]);
        self::assertTrue($joined['success']);
        self::assertSame('seat', $joined['data']['access']);
        self::assertSame($reservedSeat, $joined['data']['mySeatId']);
        self::assertSame($bob, $joined['data']['seats'][1]['userId']);
        self::assertSame($bob, $joined['data']['seats'][1]['reservedUserId']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => $freeSeat, 'expectedVersion' => 2,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => '   ', 'expectedVersion' => 2,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => 99999, 'expectedVersion' => 2,
        ])['error']['code']);
        self::assertSame('seatId', $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => 99999, 'expectedVersion' => 2,
        ])['error']['details']['field'] ?? null);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => 'Чужое', 'expectedVersion' => 2,
        ])['error']['code']);

        // Charlie как open: подготовительная проекция без setup/чужих данных; join в свободный стул.
        $this->setCardsActor($charlie);
        $charliePage = $this->dispatch('cardTable.findPage', null);
        self::assertSame(1, $charliePage['data']['total']);
        self::assertSame('open', $charliePage['data']['items'][0]['relation']);
        $open = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertTrue($open['success']);
        self::assertSame('open', $open['data']['access']);
        self::assertNull($open['data']['setup']);
        self::assertNull($open['data']['mySeatId']);
        self::assertSame([], $open['data']['zones']);
        self::assertStringNotContainsString('reset', json_encode($open['data']) ?: '');
        $charlieJoin = $this->dispatch('cardTable.join', [
            'id' => $tableId, 'seatId' => $freeSeat, 'expectedVersion' => 2,
        ]);
        self::assertTrue($charlieJoin['success']);
        self::assertSame('seat', $charlieJoin['data']['access']);
        self::assertSame($freeSeat, $charlieJoin['data']['mySeatId']);

        // Все стулья заняты: посторонний (новый пользователь) не видит стол.
        $dave = $this->addUser('dave');
        $this->setCardsActor($dave);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => '   ', 'expectedVersion' => 3,
        ])['error']['code']);
        self::assertSame(0, $this->dispatch('cardTable.findPage', null)['data']['total']);

        // Bob выходит (резерв остаётся, setup стула чистится); хост выйти не может.
        $this->setCardsActor($bob);
        $left = $this->dispatch('cardTable.leave', ['id' => $tableId, 'expectedVersion' => 3]);
        self::assertTrue($left['success']);
        self::assertNull($left['data']['seats'][1]['userId']);
        self::assertSame($bob, $left['data']['seats'][1]['reservedUserId']);
        $this->setCardsActor($alice);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.leave', [
            'id' => $tableId, 'expectedVersion' => 4,
        ])['error']['code']);
        // После выхода bob снова резерв, не open.
        $this->setCardsActor($dave);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);

        // Хост: имя, addSeat/removeSeat, setReservation, лимиты и защита занятых/хоста.
        $this->setCardsActor($alice);
        $renamed = $this->dispatch('cardTable.update', ['id' => $tableId, 'name' => 'Новое', 'expectedVersion' => 4]);
        self::assertSame('Новое', $renamed['data']['table']['name']);
        self::assertSame(5, $renamed['data']['table']['version']);
        $badName = $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => '   ', 'expectedVersion' => 5,
        ]);
        self::assertSame('CARD_INVALID', $badName['error']['code']);
        self::assertSame('name', $badName['error']['details']['field'] ?? null);
        self::assertSame('CARD_CONFLICT', $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => 'X', 'expectedVersion' => 4,
        ])['error']['code']);
        self::assertSame(5, $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => 'X', 'expectedVersion' => 4,
        ])['error']['details']['actualVersion'] ?? null);
        $withSeat = $this->dispatch('cardTable.addSeat', [
            'id' => $tableId, 'position' => 4, 'reservedUserId' => null, 'expectedVersion' => 5,
        ]);
        self::assertTrue($withSeat['success']);
        self::assertCount(4, $withSeat['data']['seats']);
        $fourthSeat = $withSeat['data']['seats'][3]['id'];
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.addSeat', [
            'id' => $tableId, 'position' => 4, 'reservedUserId' => null, 'expectedVersion' => 6,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $hostSeat, 'reservedUserId' => $bob, 'expectedVersion' => 6,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $fourthSeat, 'reservedUserId' => $charlie, 'expectedVersion' => 6,
        ])['error']['code']);
        $reserved = $this->dispatch('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $fourthSeat, 'reservedUserId' => $dave, 'expectedVersion' => 6,
        ]);
        self::assertSame($dave, $reserved['data']['seats'][3]['reservedUserId']);
        $cleared = $this->dispatch('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $fourthSeat, 'reservedUserId' => null, 'expectedVersion' => 7,
        ]);
        self::assertNull($cleared['data']['seats'][3]['reservedUserId']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $hostSeat, 'expectedVersion' => 8,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $freeSeat, 'expectedVersion' => 8,
        ])['error']['code']);
        $removed = $this->dispatch('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $fourthSeat, 'expectedVersion' => 8,
        ]);
        self::assertCount(3, $removed['data']['seats']);

        // Delete: конфликт версии не удаляет, не-хост DENIED, посторонний NOT_FOUND; затем успех.
        self::assertSame('CARD_CONFLICT', $this->dispatch('cardTable.delete', [
            'id' => $tableId, 'expectedVersion' => 7,
        ])['error']['code']);
        self::assertTrue($this->dispatch('cardTable.get', ['id' => $tableId])['success']);
        $this->setCardsActor($dave);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.delete', [
            'id' => $tableId, 'expectedVersion' => 9,
        ])['error']['code']);
        $this->setCardsActor($charlie);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.delete', [
            'id' => $tableId, 'expectedVersion' => 9,
        ])['error']['code']);
        $this->setCardsActor($alice);
        $deleted = $this->dispatch('cardTable.delete', ['id' => $tableId, 'expectedVersion' => 9]);
        self::assertTrue($deleted['success']);
        self::assertNull($deleted['data']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.delete', [
            'id' => $tableId, 'expectedVersion' => 9,
        ])['error']['code']);

        // Отдельный стол для finish/read-only/скрытия постороннему + пагинация/порядок mine раньше open.
        $this->setCardsActor($alice);
        $deckData = $this->seedDkiDeck();
        $second = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Второй', 'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ])['data'];
        $secondId = $second['table']['id'];
        $this->setCardsActor($bob);
        $secondJoined = $this->dispatch('cardTable.join', [
            'id' => $secondId, 'seatId' => $second['seats'][1]['id'], 'expectedVersion' => 1,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $secondId, 'seatId' => $second['seats'][0]['id'], 'deckId' => $deckData['deckId'], 'expectedVersion' => 2,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $secondId, 'seatId' => $second['seats'][0]['id'], 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$deckData['heroId']]],
            ], 'expectedVersion' => 3,
        ]);
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $secondId, 'seatId' => $second['seats'][1]['id'], 'deckId' => $deckData['deckId'], 'expectedVersion' => 4,
        ]);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $secondId, 'seatId' => $second['seats'][1]['id'], 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$deckData['heroId']]],
            ], 'expectedVersion' => 5,
        ]);
        $this->setCardsActor($alice);
        $started = $this->dispatch('cardTable.start', ['id' => $secondId, 'expectedVersion' => 6]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame('running', $started['data']['table']['status']);
        self::assertNull($started['data']['setup']);
        self::assertSame($second['seats'][0]['id'], $started['data']['table']['turnSeatId']);
        self::assertNotSame([], $started['data']['zones']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.delete', [
            'id' => $secondId, 'expectedVersion' => 7,
        ])['error']['code']);
        self::assertSame('status', $this->dispatch('cardTable.delete', [
            'id' => $secondId, 'expectedVersion' => 7,
        ])['error']['details']['field'] ?? null);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.join', [
            'id' => $secondId, 'seatId' => $second['seats'][0]['id'], 'expectedVersion' => 7,
        ])['error']['code']);
        $this->setCardsActor($bob);
        $this->setCardsActor($alice);
        $finished = $this->dispatch('cardTable.finish', ['id' => $secondId, 'expectedVersion' => 7]);
        self::assertSame('finished', $finished['data']['table']['status']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.finish', [
            'id' => $secondId, 'expectedVersion' => 8,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.update', [
            'id' => $secondId, 'name' => 'X', 'expectedVersion' => 8,
        ])['error']['code']);
        $this->setCardsActor($dave);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $secondId])['error']['code']);
        $this->setCardsActor($bob);
        self::assertSame('seat', $this->dispatch('cardTable.get', ['id' => $secondId])['data']['access']);
        $this->setCardsActor($alice);
        self::assertSame(0, $this->dispatch('cardTable.findPage', ['includeFinished' => false])['data']['total']);
        $pageFinished = $this->dispatch('cardTable.findPage', ['includeFinished' => true]);
        self::assertSame(1, $pageFinished['data']['total']);
        self::assertSame('finished', $pageFinished['data']['items'][0]['status']);
        self::assertSame('host', $pageFinished['data']['items'][0]['relation']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.findPage', ['limit' => 0])['error']['code']);

        $routes = $this->application()->getModuleManager()->getRoutes();
        foreach (['cardTable.findPage', 'cardTable.get', 'cardTable.create', 'cardTable.delete', 'cardTable.start', 'cardTable.finish'] as $route) {
            self::assertTrue($routes[$route]['csrf'] ?? false);
        }
    }

    /**
     * Выбор деки/TableSetup, старт-условия, stale setup, материализация и вторая система duel.
     *
     * @return void
     */
    public function testSetupStartMaterializationStaleAndDuel(): void
    {
        $this->seedManifests();
        // Добавляем произвольную manual-зону вне героя и табличную ручную зону.
        $dki = $this->cardManifests()->getByCode('dki');
        $manifest = $dki->getManifest()->toArray();
        $manifest['modes'][0]['zones'][] = [
            'code' => 'extra_manual',
            'title' => 'Особая',
            'scope' => 'seat',
            'kind' => 'storage',
            'visibility' => 'public',
            'ownerOnly' => true,
            'starting' => ['source' => 'manual', 'min' => 0, 'max' => 2],
        ];
        $manifest['modes'][0]['zones'][] = [
            'code' => 'table_manual',
            'title' => 'Стол ручной',
            'scope' => 'table',
            'kind' => 'storage',
            'visibility' => 'public',
            'ownerOnly' => false,
            'starting' => ['source' => 'manual', 'min' => 0, 'max' => 2],
        ];
        $this->admin()->update($dki->getId(), $manifest);

        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $duelSet = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel'])['data']['id'];
        $fighter = $this->createTypedCard($duelSet, ['fighter'], 'Боец', ['might' => 3, 'rules' => '<p>x</p>']);
        $duelDeck = $this->dispatch('cardDeck.create', [
            'ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Дуэль',
        ])['data']['id'];
        $this->dispatch('cardDeck.updateEntries', [
            'id' => $duelDeck, 'entries' => [['definitionId' => $fighter, 'count' => 4]],
        ]);

        $createdResponse = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Стол',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($createdResponse['success'], json_encode($createdResponse, JSON_UNESCAPED_UNICODE) ?: '');
        $created = $createdResponse['data'];
        $tableId = $created['table']['id'];
        $seat1 = $created['seats'][0]['id'];
        $seat2 = $created['seats'][1]['id'];
        $freeSeat = $created['seats'][2]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);

        // Дека: только свой стул; чужая разрешена; несовпадение типа/неактивность.
        $this->setCardsActor($alice);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => 2,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $duelDeck, 'expectedVersion' => 2,
        ])['error']['code']);
        self::assertSame('deckId', $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $duelDeck, 'expectedVersion' => 2,
        ])['error']['details']['field'] ?? null);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => 99999, 'expectedVersion' => 2,
        ])['error']['code']);
        $this->setCardsActor($bob);
        $bobDeck = $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => 2,
        ]);
        self::assertTrue($bobDeck['success']);
        $this->setCardsActor($alice);
        $aliceDeck = $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $data['deckId'], 'expectedVersion' => 3,
        ]);
        self::assertTrue($aliceDeck['success']);

        // TableSetup: произвольная manual-зона, min/max, inactive definition, табличная зона только хостом.
        $badZones = $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => []],
            ], 'expectedVersion' => 4,
        ]);
        self::assertSame('CARD_INVALID', $badZones['error']['code']);
        self::assertSame('zones.0.definitionIds', $badZones['error']['details']['field'] ?? null);
        $this->dispatch('card.deactivate', ['id' => $data['wallId']]);
        $inactiveCard = $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
                ['zoneCode' => 'extra_manual', 'definitionIds' => [$data['wallId']]],
            ], 'expectedVersion' => 4,
        ]);
        self::assertSame('zones.1.definitionIds', $inactiveCard['error']['details']['field'] ?? null);
        // Используем новую активную стену, так как прежняя выключена.
        $wall3 = $this->createTypedCard($data['setId'], ['wall'], 'Стена 3', ['wall' => 1, 'description' => '<p>3</p>']);
        $aliceSetup = $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
                ['zoneCode' => 'extra_manual', 'definitionIds' => [$wall3]],
                ['zoneCode' => 'battlefield', 'definitionIds' => [$wall3, $data['heroId']]],
            ], 'expectedVersion' => 4,
        ]);
        self::assertTrue($aliceSetup['success'], json_encode($aliceSetup, JSON_UNESCAPED_UNICODE) ?: '');
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat2, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
            ], 'expectedVersion' => 5,
        ]);
        $this->setCardsActor($alice);
        $tableSetup = $this->dispatch('cardTable.setTableSetup', [
            'id' => $tableId, 'zones' => [
                ['zoneCode' => 'table_manual', 'definitionIds' => [$data['heroId'], $wall3]],
            ], 'expectedVersion' => 6,
        ]);
        self::assertTrue($tableSetup['success'], json_encode($tableSetup, JSON_UNESCAPED_UNICODE) ?: '');
        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setTableSetup', [
            'id' => $tableId, 'zones' => [], 'expectedVersion' => 7,
        ])['error']['code']);

        // Stale-строка setup отклоняется стартом с полем zones.<scope>.<zoneCode>.
        $this->gateway()->open(CardTableSetupTable::class)->records()->add([
            'table_id' => $tableId,
            'seat_id' => $seat1,
            'scope_key' => 'seat:' . $seat1,
            'zone_code' => 'stale_zone',
            'definition_id' => $data['heroId'],
            'position' => 0,
        ]);
        $this->setCardsActor($alice);
        $stale = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 7]);
        self::assertSame('CARD_INVALID', $stale['error']['code']);
        self::assertSame('zones.seat.stale_zone', $stale['error']['details']['field'] ?? null);
        $this->dispatch('cardTable.setSeatSetup', [
            'id' => $tableId, 'seatId' => $seat1, 'zones' => [
                ['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]],
                ['zoneCode' => 'extra_manual', 'definitionIds' => [$wall3]],
                ['zoneCode' => 'battlefield', 'definitionIds' => [$wall3, $data['heroId']]],
            ], 'expectedVersion' => 7,
        ]);
        // Start: версия обновлена после пересохранения setup (delete stale + insert).
        $current = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $started = $this->dispatch('cardTable.start', [
            'id' => $tableId, 'expectedVersion' => $current['table']['version'],
        ]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');
        $detail = $started['data'];
        self::assertSame('running', $detail['table']['status']);
        self::assertNull($detail['setup']);
        $runVersion = $detail['table']['version'];
        $runBadName = $this->dispatch('cardTable.update', [
            'id' => $tableId, 'name' => '   ', 'expectedVersion' => $runVersion,
        ]);
        self::assertSame('CARD_INVALID', $runBadName['error']['code']);
        self::assertSame('status', $runBadName['error']['details']['field'] ?? null);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => $runVersion,
        ])['error']['code']);
        $this->setCardsActor($bob);
        $bobDeckRunning = $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => $runVersion,
        ]);
        self::assertSame('CARD_INVALID', $bobDeckRunning['error']['code']);
        self::assertSame('status', $bobDeckRunning['error']['details']['field'] ?? null);
        $this->setCardsActor($alice);
        self::assertSame($seat1, $detail['table']['turnSeatId']);
        $zonesBy = [];
        foreach ($detail['zones'] as $zone) {
            $zonesBy[$zone['seatId'] . '|' . $zone['code']] = $zone;
        }
        // Свободный стул зон не получил.
        foreach ($detail['zones'] as $zone) {
            self::assertNotSame($freeSeat, $zone['seatId']);
        }
        $hand1 = $zonesBy[$seat1 . '|hand'];
        $deck1 = $zonesBy[$seat1 . '|deck'];
        $hero1 = $zonesBy[$seat1 . '|hero'];
        $extra1 = $zonesBy[$seat1 . '|extra_manual'];
        $battle1 = $zonesBy[$seat1 . '|battlefield'];
        $tableManual = $zonesBy['|table_manual'];
        self::assertSame(4, $hand1['count']);
        self::assertCount(4, $hand1['cards']);
        self::assertSame(1, $deck1['count']);
        self::assertSame(1, $hero1['count']);
        self::assertSame(1, $extra1['count']);
        self::assertSame(2, $battle1['count']);
        self::assertSame(2, $tableManual['count']);
        self::assertSame(4, $detail['seats'][0]['handCount']);
        foreach ($hand1['cards'] as $card) {
            self::assertFalse($card['faceUp']);
            self::assertSame($seat1, $card['controllerSeatId']);
            self::assertSame($seat1, $card['ownerSeatId']);
        }
        self::assertTrue($hero1['cards'][0]['faceUp']);
        self::assertSame($seat1, $battle1['cards'][0]['controllerSeatId']);
        self::assertNull($tableManual['cards'][0]['ownerSeatId']);
        self::assertNull($tableManual['cards'][0]['controllerSeatId']);
        self::assertTrue($tableManual['cards'][0]['faceUp']);
        self::assertSame([0, 1], array_map(static fn (array $c): int => $c['position'], $tableManual['cards']));
        // Приватность двух акторов и скрытые рубашки.
        $this->setCardsActor($bob);
        $bobView = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertSame('seat', $bobView['data']['access']);
        foreach ($bobView['data']['zones'] as $zone) {
            if ($zone['seatId'] === $seat1 && $zone['code'] === 'hand') {
                self::assertTrue($zone['hidden']);
                self::assertSame([], $zone['cards']);
                self::assertSame(4, $zone['count']);
            }
        }
        // Правка/выключение деки и определения после старта не пересобирает экземпляры.
        $this->setCardsActor($alice);
        $this->dispatch('card.deactivate', ['id' => $data['heroId']]);
        $afterDeactivate = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertTrue($afterDeactivate['success']);
        self::assertCount(4, $zonesBy[$seat1 . '|hand']['cards']);

        // Вторая система duel без DKI-ветвлений.
        $this->setCardsActor($alice);
        $duelTable = $this->dispatch('cardTable.create', [
            'ruleset' => 'duel', 'mode' => 'arena', 'name' => 'Дуэль', 'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ])['data'];
        $duelId = $duelTable['table']['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', [
            'id' => $duelId, 'seatId' => $duelTable['seats'][1]['id'], 'expectedVersion' => 1,
        ]);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $duelId, 'seatId' => $duelTable['seats'][1]['id'], 'deckId' => $duelDeck, 'expectedVersion' => 2,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $duelId, 'seatId' => $duelTable['seats'][0]['id'], 'deckId' => $duelDeck, 'expectedVersion' => 3,
        ]);
        $duelStarted = $this->dispatch('cardTable.start', ['id' => $duelId, 'expectedVersion' => 4]);
        self::assertTrue($duelStarted['success'], json_encode($duelStarted, JSON_UNESCAPED_UNICODE) ?: '');
        $duelZones = [];
        foreach ($duelStarted['data']['zones'] as $zone) {
            $duelZones[$zone['seatId'] . '|' . $zone['code']] = $zone;
        }
        self::assertSame(3, $duelZones[$duelTable['seats'][0]['id'] . '|hand']['count']);
        self::assertSame(1, $duelZones[$duelTable['seats'][0]['id'] . '|deck']['count']);
    }

    /**
     * Секции колоды материализуют героя, комплект, жетоны и библиотеку; черновик не допускается.
     *
     * @return void
     */
    public function testDeckSectionsStartingBundleCountersAndDraftRejection(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $dki = $this->cardManifests()->getByCode('dki');
        $manifest = $dki->getManifest()->toArray();
        foreach ($manifest['modes'][0]['zones'] as $index => $zone) {
            if ($zone['code'] === 'hero') {
                $manifest['modes'][0]['zones'][$index]['starting'] = ['source' => 'none'];
            }
        }
        $manifest['modes'][0]['deck'] = [
            'uniqueField' => 'unique',
            'sections' => [
                [
                    'code' => 'hero',
                    'title' => 'Герой',
                    'min' => 1,
                    'max' => 1,
                    'cardTypes' => ['hero'],
                    'excludeCardTypes' => [],
                    'fieldFilters' => [],
                    'maxCopies' => 1,
                    'targetZone' => 'battlefield',
                    'shuffle' => false,
                    'faceUp' => null,
                ],
                [
                    'code' => 'library',
                    'title' => 'Библиотека',
                    'min' => 1,
                    'max' => 10,
                    'cardTypes' => ['wall'],
                    'excludeCardTypes' => [],
                    'fieldFilters' => [],
                    'maxCopies' => 10,
                    'targetZone' => 'deck',
                    'shuffle' => true,
                    'faceUp' => null,
                ],
            ],
        ];
        $this->admin()->update($dki->getId(), $manifest);

        $this->setCardsActor($alice);
        $setId = $this->dispatch('cardSet.create', ['ruleset' => 'dki', 'name' => 'DKI Instant'])['data']['id'];
        $wall = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['wall'],
            'name' => 'Гора Плоти',
            'fields' => new JsonObject([
                'wall' => 1,
                'description' => '<p>Некроконструкт</p>',
                'unique' => false,
            ]),
            'imageId' => null,
            'startingCounters' => [new JsonObject(['type' => '+1/+1', 'count' => 1])],
            'deckable' => true,
        ]);
        self::assertTrue($wall['success'], json_encode($wall, JSON_UNESCAPED_UNICODE) ?: '');
        $wallId = $wall['data']['id'];
        $hero = $this->dispatch('card.create', [
            'setId' => $setId,
            'form' => 'typed',
            'types' => ['hero'],
            'name' => 'Некромант',
            'fields' => new JsonObject([
                'hp' => 20,
                'attack_base' => 1,
                'mana_max' => 2,
                'leadership_max' => 2,
                'abilities' => '<p>Умения</p>',
                'xp' => '<p>Опыт</p>',
            ]),
            'imageId' => null,
            'startingCards' => [new JsonObject(['definitionId' => $wallId, 'count' => 1])],
            'startingCounters' => [new JsonObject(['type' => 'shield', 'count' => 1])],
            'deckable' => true,
        ]);
        self::assertTrue($hero['success'], json_encode($hero, JSON_UNESCAPED_UNICODE) ?: '');
        $heroId = $hero['data']['id'];

        $deckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Колода Некроманта',
        ])['data']['id'];
        $entries = $this->dispatch('cardDeck.updateEntries', [
            'id' => $deckId,
            'entries' => [
                ['definitionId' => $heroId, 'count' => 1, 'sectionCode' => 'hero'],
                ['definitionId' => $wallId, 'count' => 6, 'sectionCode' => 'library'],
            ],
        ]);
        self::assertTrue($entries['success'], json_encode($entries, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame('hero', $entries['data']['entries'][0]['sectionCode'] ?? null);

        $draftDeckId = $this->dispatch('cardDeck.create', [
            'ruleset' => 'dki', 'mode' => 'commander', 'name' => 'Черновик',
        ])['data']['id'];
        $draft = $this->dispatch('cardDeck.updateEntries', [
            'id' => $draftDeckId,
            'entries' => [['definitionId' => $heroId, 'count' => 1, 'sectionCode' => 'hero']],
        ]);
        self::assertTrue($draft['success'], json_encode($draft, JSON_UNESCAPED_UNICODE) ?: '');

        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Instant стол',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob]],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $seat1 = $created['data']['seats'][0]['id'];
        $seat2 = $created['data']['seats'][1]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $draftReject = $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $draftDeckId, 'expectedVersion' => 2,
        ]);
        self::assertSame('CARD_INVALID', $draftReject['error']['code'] ?? null);
        self::assertSame('deckId', $draftReject['error']['details']['field'] ?? null);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $deckId, 'expectedVersion' => 2,
        ]);
        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat1, 'deckId' => $deckId, 'expectedVersion' => 3,
        ]);
        $started = $this->dispatch('cardTable.start', ['id' => $tableId, 'expectedVersion' => 4]);
        self::assertTrue($started['success'], json_encode($started, JSON_UNESCAPED_UNICODE) ?: '');
        $zones = [];
        foreach ($started['data']['zones'] as $zone) {
            $zones[$zone['seatId'] . '|' . $zone['code']] = $zone;
        }
        $battlefield = $zones[$seat1 . '|battlefield'];
        self::assertSame(2, $battlefield['count']);
        $heroCard = $battlefield['cards'][0];
        $bundleCard = $battlefield['cards'][1];
        self::assertSame($heroId, $heroCard['definitionId']);
        self::assertSame([['type' => 'shield', 'count' => 1]], $heroCard['counters']);
        self::assertSame($wallId, $bundleCard['definitionId']);
        self::assertSame([['type' => '+1/+1', 'count' => 1]], $bundleCard['counters']);
        self::assertSame(4, $zones[$seat1 . '|hand']['count']);
        self::assertSame(2, $zones[$seat1 . '|deck']['count']);
        foreach ($zones[$seat1 . '|hand']['cards'] as $card) {
            self::assertSame([], $card['counters']);
        }
    }
}
