<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Value\JsonObject;

final class CardTableToolsHttpMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_tools';
    }

    /**
     * Счётчики: цели, HTTP-граница targetId, лимиты, права, приватность и CAS.
     *
     * @return void
     */
    public function testCountersHttpMatrixPrivacyAndCas(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $carol = $this->addUser('carol');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $seat2 = $setup['seat2'];
        $detail = $setup['detail'];
        $zones = $this->zonesByKey($detail);
        $stack = $zones['|stack'];
        $aliceHand = $zones[$seat1 . '|hand'];
        $bobHand = $zones[$seat2 . '|hand'];
        $aliceCardId = $aliceHand['cards'][0]['id'];
        $version = $detail['table']['version'];

        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);

        $this->setCardsActor($carol);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => null,
            'type' => 'hp',
            'count' => -1,
            'expectedVersion' => $version,
        ])['error']['code']);

        $this->setCardsActor($alice);
        $set = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'count' => 5,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($set['success'], json_encode($set, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $set['data']['table']['version'];
        self::assertContains(['type' => 'hp', 'count' => 5], $set['data']['table']['counters']);
        self::assertSame('CARD_CONFLICT', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'count' => 6,
            'expectedVersion' => $version - 1,
        ])['error']['code']);
        self::assertSame(5, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['counters'][0]['count']);

        $set = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'targetId' => null,
            'type' => 'mana',
            'count' => 0,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($set['success']);
        $version = $set['data']['table']['version'];
        $adjusted = $this->dispatch('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'targetId' => $tableId,
            'type' => 'mana',
            'delta' => 2,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($adjusted['success']);
        $version = $adjusted['data']['table']['version'];
        self::assertContains(['type' => 'mana', 'count' => 2], $adjusted['data']['table']['counters']);
        $minus = $this->dispatch('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'mana',
            'delta' => -2,
            'expectedVersion' => $version,
        ]);
        $version = $minus['data']['table']['version'];
        self::assertContains(['type' => 'mana', 'count' => 0], $minus['data']['table']['counters']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'mana',
            'delta' => -1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('count', $this->dispatch('cardTable.adjustCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'mana',
            'delta' => -1,
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'mana',
            'count' => 1.5,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'nope',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'targetId' => 999,
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('targetId', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'targetId' => 999,
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        foreach (['card', 'seat', 'zone'] as $targetType) {
            $missing = $this->dispatch('cardTable.setCounter', [
                'id' => $tableId,
                'targetType' => $targetType,
                'targetId' => null,
                'type' => 'hp',
                'count' => 1,
                'expectedVersion' => $version,
            ]);
            self::assertSame('CARD_INVALID', $missing['error']['code']);
            self::assertSame('targetId', $missing['error']['details']['field'] ?? null);
        }

        $badTypePayload = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'targetId' => '1',
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
        ]);
        self::assertSame('INVALID_PARAMS', $badTypePayload['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'targetId' => [1],
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
            'extra' => true,
        ])['error']['code']);

        $removed = $this->dispatch('cardTable.removeCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($removed['success']);
        $version = $removed['data']['table']['version'];
        self::assertNotContains('hp', array_column($removed['data']['table']['counters'], 'type'));
        $again = $this->dispatch('cardTable.removeCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($again['success']);
        self::assertSame($version + 1, $again['data']['table']['version']);
        $version = $again['data']['table']['version'];

        $ownSeat = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat1,
            'type' => 'shield',
            'count' => 2,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($ownSeat['success']);
        $version = $ownSeat['data']['table']['version'];
        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat1,
            'type' => 'shield',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => 99999,
            'type' => 'shield',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        $bobSeat = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'seat',
            'targetId' => $seat2,
            'type' => 'mana',
            'count' => 4,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($bobSeat['success']);
        $version = $bobSeat['data']['table']['version'];

        $this->setCardsActor($alice);
        $zoneCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'zone',
            'targetId' => $aliceHand['id'],
            'type' => 'shield',
            'count' => 1,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($zoneCounter['success']);
        $version = $zoneCounter['data']['table']['version'];
        $stackCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'zone',
            'targetId' => $stack['id'],
            'type' => 'mana',
            'count' => 1,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($stackCounter['success']);
        $version = $stackCounter['data']['table']['version'];
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'zone',
            'targetId' => $bobHand['id'],
            'type' => 'shield',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'zone',
            'targetId' => 99999,
            'type' => 'shield',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => 99999,
            'type' => 'shield',
            'count' => 1,
            'expectedVersion' => $version,
        ])['error']['code']);

        $cardCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $aliceCardId,
            'type' => 'reaction',
            'count' => 1,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($cardCounter['success']);
        $version = $cardCounter['data']['table']['version'];
        $aliceView = $cardCounter['data'];
        $aliceCard = $this->cardById($aliceView, $aliceCardId);
        self::assertContains(['type' => 'reaction', 'count' => 1], $aliceCard['counters']);
        $this->setCardsActor($bob);
        $bobView = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $bobAliceHand = $this->zoneByKey($bobView, $seat1 . '|hand');
        self::assertTrue($bobAliceHand['hidden']);
        self::assertSame([], $bobAliceHand['cards']);
        self::assertSame([], $bobAliceHand['counters']);
        self::assertStringNotContainsString('"reaction"', json_encode($bobAliceHand) ?: '');
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $aliceCardId,
            'type' => 'reaction',
            'count' => 2,
            'expectedVersion' => $version,
        ])['error']['code']);

        $this->setCardsActor($alice);
        $bobOwnHand = $this->zoneByKey($this->dispatch('cardTable.get', ['id' => $tableId])['data'], $seat2 . '|hand');
        self::assertTrue($bobOwnHand['hidden']);
        $moved = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $aliceCardId,
            'targetZoneId' => $stack['id'],
            'targetPosition' => 0,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($moved['success']);
        $version = $moved['data']['table']['version'];
        $flipped = $this->dispatch('cardTable.flipCard', [
            'id' => $tableId,
            'cardId' => $aliceCardId,
            'faceUp' => true,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($flipped['success']);
        $version = $flipped['data']['table']['version'];
        $this->setCardsActor($bob);
        $publicCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $aliceCardId,
            'type' => 'shield',
            'count' => 2,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($publicCounter['success']);
        $version = $publicCounter['data']['table']['version'];
        self::assertContains(
            ['type' => 'shield', 'count' => 2],
            $this->cardById($publicCounter['data'], $aliceCardId)['counters'],
        );

        $this->setCardsActor($alice);
        $finished = $this->dispatch('cardTable.finish', ['id' => $tableId, 'expectedVersion' => $version]);
        self::assertTrue($finished['success']);
        $version = $finished['data']['table']['version'];
        $finishedCounter = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'table',
            'type' => 'hp',
            'count' => 1,
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $finishedCounter['error']['code']);
        self::assertSame('status', $finishedCounter['error']['details']['field'] ?? null);
    }

    /**
     * Оверрайды: типы полей, image-файл через activeFiles, приватность и отсутствие автоснятия.
     *
     * @return void
     */
    public function testOverridesHttpMatrixAndImageFiles(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $seat2 = $setup['seat2'];
        $wallId = $setup['data']['wallId'];
        $heroId = $setup['data']['heroId'];
        $detail = $setup['detail'];
        $version = $detail['table']['version'];
        $zones = $this->zonesByKey($detail);
        $wallCard = null;
        foreach ($zones[$seat1 . '|hand']['cards'] as $card) {
            if ($card['definitionId'] === $wallId) {
                $wallCard = $card;
                break;
            }
        }
        self::assertNotNull($wallCard, 'В руке должна быть стена');
        $cardId = $wallCard['id'];

        $set = $this->dispatch('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'wall',
            'value' => 5,
            'until' => ' turn ',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($set['success'], json_encode($set, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $set['data']['table']['version'];
        $override = $this->cardById($set['data'], $cardId)['overrides'][0];
        self::assertSame(['field', 'value', 'until'], array_keys($override));
        self::assertSame(['field' => 'wall', 'value' => 5, 'until' => 'turn'], $override);

        $replaced = $this->dispatch('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'wall',
            'value' => 7,
            'until' => 'my custom',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($replaced['success']);
        $version = $replaced['data']['table']['version'];
        $wallOverrides = array_values(array_filter(
            $this->cardById($replaced['data'], $cardId)['overrides'],
            static fn (array $item): bool => $item['field'] === 'wall',
        ));
        self::assertCount(1, $wallOverrides);
        self::assertSame(7, $wallOverrides[0]['value']);
        self::assertSame('my custom', $wallOverrides[0]['until']);

        $tags = $this->dispatch('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'tags',
            'value' => [' a ', 'a', 'b', ' '],
            'until' => 'turn',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($tags['success']);
        $version = $tags['data']['table']['version'];
        self::assertContains(
            ['field' => 'tags', 'value' => ['a', 'b'], 'until' => 'turn'],
            $this->cardById($tags['data'], $cardId)['overrides'],
        );
        $bool = $this->dispatch('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'unique',
            'value' => true,
            'until' => 'permanent',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($bool['success']);
        $version = $bool['data']['table']['version'];

        $invalidCases = [
            ['missing', 1, 'turn', 'field'],
            ['wall', '5', 'turn', 'value'],
            ['wall', null, 'turn', 'value'],
            ['unique', 'true', 'turn', 'value'],
            ['tags', [1], 'turn', 'value'],
            ['tags', [null], 'turn', 'value'],
            ['wall', new JsonObject(['x' => 1]), 'turn', 'value'],
            ['wall', 5, '  ', 'until'],
            ['wall', 5, str_repeat('a', 256), 'until'],
            ['destroy_at_turn_end', true, 'turn', 'field'],
        ];
        foreach ($invalidCases as [$field, $value, $until, $expectedField]) {
            $failed = $this->dispatch('cardTable.setOverride', [
                'id' => $tableId,
                'cardId' => $cardId,
                'field' => $field,
                'value' => $value,
                'until' => $until,
                'expectedVersion' => $version,
            ]);
            self::assertSame('CARD_INVALID', $failed['error']['code'], $field . ' ' . $expectedField);
            self::assertSame($expectedField, $failed['error']['details']['field'] ?? null, $field);
        }
        self::assertSame($version, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version']);

        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'wall',
            'value' => 1,
            'until' => 'turn',
            'expectedVersion' => $version,
        ])['error']['code']);
        $bobDetail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $bobAliceHand = $this->zoneByKey($bobDetail, $seat1 . '|hand');
        self::assertTrue($bobAliceHand['hidden']);
        self::assertSame([], $bobAliceHand['cards']);

        $this->setCardsActor($alice);
        $this->dispatch('cardTable.setTurn', ['id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version]);
        $current = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.setRound', [
            'id' => $tableId, 'round' => 2, 'expectedVersion' => $current['table']['version'],
        ]);
        $current = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $this->dispatch('cardTable.setPhase', [
            'id' => $tableId, 'phase' => 'main', 'expectedVersion' => $current['table']['version'],
        ]);
        $this->setCardsActor($alice);
        $after = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $afterCard = $this->cardById($after, $cardId);
        self::assertContains(['field' => 'wall', 'value' => 7, 'until' => 'my custom'], $afterCard['overrides']);

        $removed = $this->dispatch('cardTable.removeOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'wall',
            'expectedVersion' => $after['table']['version'],
        ]);
        self::assertTrue($removed['success']);
        self::assertNotContains(
            'wall',
            array_column($this->cardById($removed['data'], $cardId)['overrides'], 'field'),
        );
        $idempotent = $this->dispatch('cardTable.removeOverride', [
            'id' => $tableId,
            'cardId' => $cardId,
            'field' => 'wall',
            'expectedVersion' => $removed['data']['table']['version'],
        ]);
        self::assertTrue($idempotent['success']);
        self::assertSame($removed['data']['table']['version'] + 1, $idempotent['data']['table']['version']);

        // Image-оверрайд через IFiles::activeFiles и duel без стека.
        $activeFile = $this->seedFile($alice, false);
        $unattachedActive = $this->seedFile($alice, false);
        $archivedFile = $this->seedFile($alice, true);
        $duel = $this->createRunningDuelTable($alice, $bob, $activeFile);
        $duelTableId = $duel['tableId'];
        $duelSeat1 = $duel['seat1'];
        $duelDetail = $duel['detail'];
        $duelZones = [];
        foreach ($duelDetail['zones'] as $zone) {
            $duelZones[($zone['seatId'] ?? 'table') . '|' . $zone['code']] = $zone;
        }
        self::assertArrayNotHasKey('table|stack', $duelZones);
        $duelCardId = $duelZones[$duelSeat1 . '|hand']['cards'][0]['id'];
        $duelVersion = $duelDetail['table']['version'];
        $imageOverride = $this->dispatch('cardTable.setOverride', [
            'id' => $duelTableId,
            'cardId' => $duelCardId,
            'field' => 'portrait',
            'value' => $unattachedActive,
            'until' => 'turn',
            'expectedVersion' => $duelVersion,
        ]);
        self::assertTrue($imageOverride['success'], json_encode($imageOverride, JSON_UNESCAPED_UNICODE) ?: '');
        $duelVersion = $imageOverride['data']['table']['version'];
        $overridden = $this->cardById($imageOverride['data'], $duelCardId)['overrides'][0];
        self::assertSame(['field' => 'portrait', 'value' => $unattachedActive, 'until' => 'turn'], $overridden);
        foreach ([$archivedFile, 99999, 0, '2'] as $badFile) {
            $failedImage = $this->dispatch('cardTable.setOverride', [
                'id' => $duelTableId,
                'cardId' => $duelCardId,
                'field' => 'portrait',
                'value' => $badFile,
                'until' => 'turn',
                'expectedVersion' => $duelVersion,
            ]);
            self::assertSame('CARD_INVALID', $failedImage['error']['code']);
            self::assertSame('value', $failedImage['error']['details']['field'] ?? null);
        }
        $boardZoneId = $duelZones['table|board']['id'];
        $pushFail = $this->dispatch('cardTable.pushToStack', [
            'id' => $duelTableId,
            'cardId' => $duelCardId,
            'stackZoneId' => $boardZoneId,
            'expectedVersion' => $duelVersion,
        ]);
        self::assertSame('CARD_INVALID', $pushFail['error']['code']);
        self::assertSame('stackZoneId', $pushFail['error']['details']['field'] ?? null);
        $round = $this->dispatch('cardTable.setRound', [
            'id' => $duelTableId,
            'round' => 1,
            'expectedVersion' => $duelVersion,
        ]);
        self::assertTrue($round['success']);
        self::assertSame(1, $round['data']['table']['round']);
        self::assertNotEmpty($heroId);
        self::assertSame($seat1, $setup['seat1']);
    }

    /**
     * Связи: attach/embed, порядок, циклы, права, видимость при скрытии и удаление.
     *
     * @return void
     */
    public function testLinksHttpCyclesVisibilityLifecycleAndCas(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $carol = $this->addUser('carol');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $wallId = $setup['data']['wallId'];
        $detail = $setup['detail'];
        $zones = $this->zonesByKey($detail);
        $stack = $zones['|stack'];
        $hand = $zones[$seat1 . '|hand'];
        $version = $detail['table']['version'];
        $this->setCardsActor($alice);
        $cardIds = array_column($hand['cards'], 'id');
        self::assertGreaterThanOrEqual(3, count($cardIds));
        $a = $cardIds[0];
        $b = $cardIds[1];
        $c = $cardIds[2];
        $d = $cardIds[3] ?? $cardIds[2];
        $moved = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $a, 'targetZoneId' => $stack['id'], 'targetPosition' => 0,
            'expectedVersion' => $version,
        ]);
        $version = $moved['data']['table']['version'];
        $moved = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $b, 'targetZoneId' => $stack['id'], 'targetPosition' => 1,
            'expectedVersion' => $version,
        ]);
        $version = $moved['data']['table']['version'];
        $moved = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $c, 'targetZoneId' => $stack['id'], 'targetPosition' => 2,
            'expectedVersion' => $version,
        ]);
        $version = $moved['data']['table']['version'];
        foreach ([$a, $b, $c] as $cardId) {
            $flipped = $this->dispatch('cardTable.flipCard', [
                'id' => $tableId, 'cardId' => $cardId, 'faceUp' => true, 'expectedVersion' => $version,
            ]);
            $version = $flipped['data']['table']['version'];
        }

        $link = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $a, 'childInstanceId' => $b, 'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($link['success'], json_encode($link, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $link['data']['table']['version'];
        self::assertSame(['id', 'parentInstanceId', 'childInstanceId', 'kind', 'position'], array_keys($link['data']['links'][0]));
        $embed = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $a, 'childInstanceId' => $b, 'kind' => 'embed',
            'position' => 5, 'expectedVersion' => $version,
        ]);
        self::assertTrue($embed['success']);
        $version = $embed['data']['table']['version'];

        $duplicate = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $a, 'childInstanceId' => $b, 'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $duplicate['error']['code']);
        self::assertSame('childInstanceId', $duplicate['error']['details']['field'] ?? null);
        $self = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $a, 'childInstanceId' => $a, 'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $self['error']['code']);
        $cycle = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $b, 'childInstanceId' => $a, 'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $cycle['error']['code']);
        self::assertSame('childInstanceId', $cycle['error']['details']['field'] ?? null);
        $badPosition = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $c, 'childInstanceId' => $a, 'kind' => 'attach',
            'position' => 1000001, 'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $badPosition['error']['code']);
        self::assertSame('position', $badPosition['error']['details']['field'] ?? null);
        self::assertSame($version, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version']);

        $hiddenLink = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $d, 'childInstanceId' => $a, 'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($hiddenLink['success'], json_encode($hiddenLink, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $hiddenLink['data']['table']['version'];
        $hiddenLinkId = $hiddenLink['data']['links'][count($hiddenLink['data']['links']) - 1]['id'];
        $this->setCardsActor($bob);
        $bobView = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        foreach ($bobView['links'] as $viewLink) {
            self::assertNotSame($hiddenLinkId, $viewLink['id']);
        }
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.unlinkCard', [
            'id' => $tableId, 'linkId' => $hiddenLinkId, 'expectedVersion' => $version,
        ])['error']['code']);
        $this->setCardsActor($carol);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $a, 'childInstanceId' => $b, 'kind' => 'attach',
            'expectedVersion' => $version,
        ])['error']['code']);

        $this->setCardsActor($alice);
        $movedD = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $d, 'targetZoneId' => $zones[$seat1 . '|graveyard']['id'],
            'targetPosition' => 0, 'expectedVersion' => $version,
        ]);
        self::assertTrue($movedD['success']);
        $version = $movedD['data']['table']['version'];
        $flippedD = $this->dispatch('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $d, 'faceUp' => true, 'expectedVersion' => $version,
        ]);
        $version = $flippedD['data']['table']['version'];
        $this->setCardsActor($bob);
        $bobAfter = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertContains($hiddenLinkId, array_column($bobAfter['links'], 'id'));
        $this->setCardsActor($alice);
        $unlinked = $this->dispatch('cardTable.unlinkCard', [
            'id' => $tableId, 'linkId' => $hiddenLinkId, 'expectedVersion' => $version,
        ]);
        self::assertTrue($unlinked['success']);
        $version = $unlinked['data']['table']['version'];
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.unlinkCard', [
            'id' => $tableId, 'linkId' => $hiddenLinkId, 'expectedVersion' => $version,
        ])['error']['code']);

        $this->setCardsActor($alice);
        $stale = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $b, 'childInstanceId' => $c, 'kind' => 'attach',
            'expectedVersion' => $version - 1,
        ]);
        self::assertSame('CARD_CONFLICT', $stale['error']['code']);
        self::assertSame($version - 1, $stale['error']['details']['expectedVersion'] ?? null);
        self::assertSame($version, $stale['error']['details']['actualVersion'] ?? null);

        $this->dispatch('card.deactivate', ['id' => $wallId]);
        $still = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertNotEmpty($still['links']);
        $finished = $this->dispatch('cardTable.finish', ['id' => $tableId, 'expectedVersion' => $version]);
        $version = $finished['data']['table']['version'];
        $finishedLink = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId, 'parentInstanceId' => $b, 'childInstanceId' => $c, 'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $finishedLink['error']['code']);
        self::assertSame('status', $finishedLink['error']['details']['field'] ?? null);
        self::assertNotEmpty($stack);
        self::assertNotEmpty($seat1);
    }

    /**
     * Зоны по ключу.
     *
     * @param array<string, mixed> $detail JSON.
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
     * Зона по ключу.
     *
     * @param array<string, mixed> $detail JSON.
     * @param string $key Ключ.
     *
     * @return array<string, mixed> Зона.
     */
    private function zoneByKey(array $detail, string $key): array
    {
        $zones = $this->zonesByKey($detail);
        self::assertArrayHasKey($key, $zones);

        return $zones[$key];
    }

    /**
     * Карта по id.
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
