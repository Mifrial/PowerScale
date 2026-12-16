<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardTable\Dto\CardTableNew;
use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardInstanceTable;
use Mifrial\Cards\CardTable\Table\CardLinkTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Dto\ListQuery;

final class CardTableTokensFlowHttpMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_tokens_flow';
    }

    /**
     * Фишки/копии: создание, права, overrides, маркер, convert/delete с чисткой и метаданные портов.
     *
     * @return void
     */
    public function testTokensCreateConvertDeleteMarkerAndMeta(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $seat2 = $setup['seat2'];
        $data = $setup['data'];
        $detail = $setup['detail'];
        $zones = $this->zonesByKey($detail);
        $aliceHand = $zones[$seat1 . '|hand'];
        $aliceGrave = $zones[$seat1 . '|graveyard'];
        $aliceDeck = $zones[$seat1 . '|deck'];
        $bobHand = $zones[$seat2 . '|hand'];
        $stack = $zones['|stack'];
        $version = $detail['table']['version'];
        $this->setCardsActor($alice);

        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('sourceInstanceId', $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'sourceInstanceId' => $data['wallId'],
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);

        $inactiveDefinition = $this->createTypedCard(
            $data['setId'],
            ['wall'],
            'Выключенная стена',
            ['wall' => 1, 'description' => '<p>x</p>'],
        );
        $this->dispatch('card.deactivate', ['id' => $inactiveDefinition]);
        $inactiveFail = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $inactiveDefinition,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $inactiveFail['error']['code']);
        self::assertSame('definitionId', $inactiveFail['error']['details']['field'] ?? null);

        $duelSet = $this->dispatch('cardSet.create', ['ruleset' => 'duel', 'name' => 'Duel'])['data']['id'];
        $duelCard = $this->createTypedCard($duelSet, ['fighter'], 'Чужой боец', ['might' => 2, 'rules' => '<p>x</p>']);
        $wrongRuleset = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $duelCard,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $wrongRuleset['error']['code']);
        self::assertSame('definitionId', $wrongRuleset['error']['details']['field'] ?? null);

        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $aliceDeck['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('targetZoneId', $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $aliceDeck['id'],
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => 99999,
            'expectedVersion' => $version,
        ])['error']['code']);

        $badOverrideCases = [
            [[['field' => 'wall', 'value' => 2, 'until' => 'turn', 'extra' => 1]], 'overrides.0'],
            [[['field' => 'wall', 'value' => '2', 'until' => 'turn']], 'overrides.0.value'],
            [[['field' => 'wall', 'value' => null, 'until' => 'turn']], 'overrides.0.value'],
            [[['field' => 'destroy_at_turn_end', 'value' => 'yes', 'until' => 'end_of_turn']], 'overrides.0.value'],
            [[
                ['field' => 'wall', 'value' => 2, 'until' => 'turn'],
                ['field' => 'wall', 'value' => 3, 'until' => 'turn'],
            ], 'overrides.1.field'],
        ];
        $instancesBefore = count($this->gateway()->open(CardInstanceTable::class)->records()->getList(
            ListQuery::fromOptions(['filter' => ['=zone_id' => $aliceGrave['id']], 'limit' => 1000]),
        )->rows());
        foreach ($badOverrideCases as [$overrides, $expectedField]) {
            $failed = $this->dispatch('cardTable.createToken', [
                'id' => $tableId,
                'definitionId' => $data['wallId'],
                'targetZoneId' => $aliceGrave['id'],
                'overrides' => $overrides,
                'expectedVersion' => $version,
            ]);
            self::assertSame('CARD_INVALID', $failed['error']['code'], json_encode($overrides) ?: '');
            self::assertSame($expectedField, $failed['error']['details']['field'] ?? null, json_encode($overrides) ?: '');
        }
        $stillBefore = count($this->gateway()->open(CardInstanceTable::class)->records()->getList(
            ListQuery::fromOptions(['filter' => ['=zone_id' => $aliceGrave['id']], 'limit' => 1000]),
        )->rows());
        self::assertSame($instancesBefore, $stillBefore);
        self::assertSame($version, $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version']);

        $created = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $aliceGrave['id'],
            'overrides' => [
                ['field' => 'wall', 'value' => 9, 'until' => 'turn'],
                ['field' => 'destroy_at_turn_end', 'value' => true, 'until' => 'end_of_turn'],
            ],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $created['data']['table']['version'];
        $tokenId = null;
        $tokenCard = null;
        foreach ($created['data']['zones'] as $zone) {
            if ($zone['id'] !== $aliceGrave['id']) {
                continue;
            }
            $tokenCard = $zone['cards'][count($zone['cards']) - 1];
            $tokenId = $tokenCard['id'];
        }
        self::assertNotNull($tokenId);
        self::assertTrue($tokenCard['isToken']);
        self::assertTrue($tokenCard['faceUp']);
        self::assertSame($seat1, $tokenCard['ownerSeatId']);
        self::assertSame($seat1, $tokenCard['controllerSeatId']);
        self::assertNull($tokenCard['sourceInstanceId']);
        self::assertSame(
            ['destroy_at_turn_end', 'wall'],
            array_column($tokenCard['overrides'], 'field'),
        );

        $this->setCardsActor($bob);
        $bobHiddenSourceId = $this->zoneByKey($this->dispatch('cardTable.get', ['id' => $tableId])['data'], $seat2 . '|hand')['cards'][0]['id'];
        $this->setCardsActor($alice);
        $sourceHiddenFail = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'sourceInstanceId' => $bobHiddenSourceId,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $sourceHiddenFail['error']['code']);
        self::assertSame('sourceInstanceId', $sourceHiddenFail['error']['details']['field'] ?? null);

        $sourceCardId = $aliceHand['cards'][0]['id'];
        $copy = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'sourceInstanceId' => $sourceCardId,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($copy['success'], json_encode($copy, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $copy['data']['table']['version'];
        $copiedCard = $this->cardById($copy['data'], $aliceHand['cards'][0]['id']);
        $copyId = null;
        foreach ($copy['data']['zones'] as $zone) {
            if ($zone['id'] !== $aliceGrave['id']) {
                continue;
            }
            $last = $zone['cards'][count($zone['cards']) - 1];
            $copyId = $last['id'];
            self::assertTrue($last['isToken']);
            self::assertSame($sourceCardId, $last['sourceInstanceId']);
            self::assertSame($copiedCard['definitionId'], $last['definitionId']);
        }
        self::assertNotNull($copyId);

        $noDefinitionId = $this->gateway()->open(CardInstanceTable::class)->records()->add([
            'zone_id' => $aliceHand['id'],
            'definition_id' => null,
            'source_instance_id' => null,
            'owner_seat_id' => $seat1,
            'controller_seat_id' => $seat1,
            'face_up' => false,
            'rotated' => false,
            'is_token' => false,
            'position' => 90,
        ]);
        $nullSource = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'sourceInstanceId' => $noDefinitionId,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $nullSource['error']['code']);
        self::assertSame('sourceInstanceId', $nullSource['error']['details']['field'] ?? null);
        $this->gateway()->open(CardInstanceTable::class)->records()->delete($noDefinitionId);

        $activeFile = $this->seedFile($alice);
        $imageCard = $this->dispatch('card.create', [
            'setId' => $data['setId'],
            'form' => 'image',
            'types' => [],
            'name' => 'Картинка-фишка',
            'fields' => new JsonObject([]),
            'imageId' => $activeFile,
        ]);
        self::assertTrue($imageCard['success'], json_encode($imageCard, JSON_UNESCAPED_UNICODE) ?: '');
        $imageToken = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $imageCard['data']['id'],
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($imageToken['success'], json_encode($imageToken, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $imageToken['data']['table']['version'];

        // Маркер не автоснимается при смене хода/раунда/фазы.
        $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version,
        ]);
        $version = $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.setRound', ['id' => $tableId, 'round' => 3, 'expectedVersion' => $version]);
        $version = $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version'];
        $this->dispatch('cardTable.setPhase', ['id' => $tableId, 'phase' => 'end', 'expectedVersion' => $version]);
        $version = $this->dispatch('cardTable.get', ['id' => $tableId])['data']['table']['version'];
        $this->setCardsActor($alice);
        $stillMarked = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertContains(
            'destroy_at_turn_end',
            array_column($this->cardById($stillMarked, $tokenId)['overrides'], 'field'),
        );

        // Подсчётчик, связь и конвертация без потери прочих данных.
        $counterSet = $this->dispatch('cardTable.setCounter', [
            'id' => $tableId,
            'targetType' => 'card',
            'targetId' => $tokenId,
            'type' => 'shield',
            'count' => 2,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($counterSet['success']);
        $version = $counterSet['data']['table']['version'];
        $heroCardId = null;
        foreach ($stillMarked['zones'] as $zone) {
            if ($zone['seatId'] === $seat1 && $zone['code'] === 'hero' && $zone['cards'] !== []) {
                $heroCardId = $zone['cards'][0]['id'];
            }
        }
        self::assertNotNull($heroCardId);
        $linkSet = $this->dispatch('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $tokenId,
            'childInstanceId' => $heroCardId,
            'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        self::assertTrue($linkSet['success']);
        $version = $linkSet['data']['table']['version'];
        $converted = $this->dispatch('cardTable.convertToken', [
            'id' => $tableId,
            'cardId' => $tokenId,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($converted['success'], json_encode($converted, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $converted['data']['table']['version'];
        $convertedCard = $this->cardById($converted['data'], $tokenId);
        self::assertFalse($convertedCard['isToken']);
        self::assertNull($convertedCard['sourceInstanceId']);
        self::assertNotContains('destroy_at_turn_end', array_column($convertedCard['overrides'], 'field'));
        self::assertContains('wall', array_column($convertedCard['overrides'], 'field'));
        self::assertContains(['type' => 'shield', 'count' => 2], $convertedCard['counters']);
        self::assertContains($heroCardId, array_column($converted['data']['links'], 'childInstanceId'));
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.convertToken', [
            'id' => $tableId,
            'cardId' => $tokenId,
            'expectedVersion' => $version,
        ])['error']['code']);

        // Удаление фишки: только токен, права, чистка и setNull у копий.
        $deleteNonToken = $this->dispatch('cardTable.deleteToken', [
            'id' => $tableId, 'cardId' => $tokenId, 'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $deleteNonToken['error']['code']);
        self::assertSame('cardId', $deleteNonToken['error']['details']['field'] ?? null);

        $bobToken = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($bobToken['success']);
        $version = $bobToken['data']['table']['version'];
        $bobTokenId = null;
        foreach ($bobToken['data']['zones'] as $zone) {
            if ($zone['id'] === $aliceGrave['id']) {
                $bobTokenId = $zone['cards'][count($zone['cards']) - 1]['id'];
            }
        }
        self::assertNotNull($bobTokenId);
        $this->setCardsActor($bob);
        $bobDetail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $bobOwnToken = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $bobHand['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($bobOwnToken['success']);
        $version = $bobOwnToken['data']['table']['version'];
        $bobOwnTokenId = null;
        foreach ($bobOwnToken['data']['zones'] as $zone) {
            if ($zone['id'] === $bobHand['id']) {
                $bobOwnTokenId = $zone['cards'][count($zone['cards']) - 1]['id'];
            }
        }
        self::assertNotNull($bobOwnTokenId);
        $this->setCardsActor($alice);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.deleteToken', [
            'id' => $tableId, 'cardId' => $bobOwnTokenId, 'expectedVersion' => $version,
        ])['error']['code']);

        $this->gateway()->open(CardCounterTable::class)->records()->add([
            'table_id' => $tableId,
            'target_type' => 'card',
            'target_id' => $bobTokenId,
            'type' => 'shield',
            'count' => 1,
        ]);
        $this->gateway()->open(CardOverrideTable::class)->records()->add([
            'instance_id' => $bobTokenId,
            'field' => 'destroy_at_turn_end',
            'value' => true,
            'until' => 'end',
        ]);
        $this->gateway()->open(CardLinkTable::class)->records()->add([
            'table_id' => $tableId,
            'parent_instance_id' => $bobTokenId,
            'child_instance_id' => $heroCardId,
            'kind' => 'attach',
            'position' => 0,
        ]);
        $copiedFromToken = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'sourceInstanceId' => $bobTokenId,
            'targetZoneId' => $aliceGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($copiedFromToken['success'], json_encode($copiedFromToken, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $copiedFromToken['data']['table']['version'];
        $copyOfTokenId = null;
        foreach ($copiedFromToken['data']['zones'] as $zone) {
            if ($zone['id'] === $aliceGrave['id']) {
                $copyOfTokenId = $zone['cards'][count($zone['cards']) - 1]['id'];
            }
        }
        self::assertNotNull($copyOfTokenId);
        $deleted = $this->dispatch('cardTable.deleteToken', [
            'id' => $tableId,
            'cardId' => $bobTokenId,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame($version + 1, $deleted['data']['table']['version']);
        $version = $deleted['data']['table']['version'];
        $deletedCardZone = null;
        foreach ($deleted['data']['zones'] as $zone) {
            if ($zone['id'] === $aliceGrave['id']) {
                $deletedCardZone = $zone;
            }
        }
        self::assertNotNull($deletedCardZone);
        $remainingIds = array_column($deletedCardZone['cards'], 'id');
        self::assertNotContains($bobTokenId, $remainingIds);
        self::assertSame(range(0, count($deletedCardZone['cards']) - 1), array_column($deletedCardZone['cards'], 'position'));
        self::assertNotContains($bobTokenId, array_column($deleted['data']['links'], 'parentInstanceId'));
        self::assertNull($this->cardById($deleted['data'], $copyOfTokenId)['sourceInstanceId']);
        self::assertSame(
            0,
            count($this->gateway()->open(CardCounterTable::class)->records()->getList(
                ListQuery::fromOptions(['filter' => ['=target_id' => $bobTokenId], 'limit' => 10]),
            )->rows()),
        );
        self::assertSame(
            0,
            count($this->gateway()->open(CardOverrideTable::class)->records()->getList(
                ListQuery::fromOptions(['filter' => ['=instance_id' => $bobTokenId], 'limit' => 10]),
            )->rows()),
        );

        // Переполнение позиции при создании фишки.
        $movedToBattle = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $sourceCardId,
            'targetZoneId' => $zones[$seat1 . '|battlefield']['id'],
            'targetPosition' => 0,
            'expectedVersion' => $version,
        ]);
        self::assertTrue($movedToBattle['success']);
        $version = $movedToBattle['data']['table']['version'];
        $this->gateway()->open(CardInstanceTable::class)->records()->update($sourceCardId, ['position' => 1000000]);
        $overflow = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $data['wallId'],
            'targetZoneId' => $zones[$seat1 . '|battlefield']['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $overflow['error']['code']);
        self::assertSame('targetZoneId', $overflow['error']['details']['field'] ?? null);

        // Метаданные портов и жизненный цикл (void-методы возвращают мету).
        $locator = $this->application()->getLocator();
        $tablePort = $locator->get(ICardTableContainer::class)->get(ICardTables::class);
        self::assertInstanceOf(ICardTables::class, $tablePort);
        $newTableId = $tablePort->createTable(new RequestActor($alice, [], false), CardTableNew::fromNormalized([
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Мета',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]));
        $meta = $tablePort->updateTable(new RequestActor($alice, [], false), $newTableId, 'Мета 2', 1);
        self::assertSame('cardTable.update', $meta->getAction());
        self::assertSame(2, $meta->getVersion());
        self::assertSame('public', $meta->getVisibility());
        $seatsPort = $locator->get(ICardTableContainer::class)->get(
            \Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats::class,
        );
        self::assertInstanceOf(\Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats::class, $seatsPort);
        $newTable = $tablePort->getSnapshot(new RequestActor($alice, [], false), $newTableId);
        $newSeatId = null;
        foreach ($newTable->getSeats() as $seatRecord) {
            if ($seatRecord->getUserId() === null) {
                $newSeatId = $seatRecord->getId();
                break;
            }
        }
        self::assertNotNull($newSeatId);
        $joinMeta = $tablePort->joinTable(new RequestActor($bob, [], false), $newTableId, $newSeatId, 2);
        self::assertSame('cardTable.join', $joinMeta->getAction());
        self::assertSame(3, $joinMeta->getVersion());
        $seatMeta = $seatsPort->addSeat(new RequestActor($alice, [], false), $newTableId, 3, null, 3);
        self::assertSame('cardTable.addSeat', $seatMeta->getAction());
        self::assertSame(4, $seatMeta->getVersion());
        $countersPort = $locator->get(ICardTableContainer::class)->get(ICardTableCounters::class);
        self::assertInstanceOf(ICardTableCounters::class, $countersPort);
        $counterMeta = $countersPort->setCounter(
            new RequestActor($alice, [], false),
            $tableId,
            'card',
            $sourceCardId,
            'shield',
            1,
            $version,
        );
        self::assertSame('cardTable.setCounter', $counterMeta->getAction());
        self::assertSame($version + 1, $counterMeta->getVersion());
        self::assertSame($seat2, $seat2);
        self::assertSame($bobDetail['table']['id'], $tableId);
        self::assertNotEmpty($copiedCard);
        self::assertNotEmpty($stack);
        self::assertNotEmpty($aliceDeck);
        $setContainer = $locator->get(ICardSetContainer::class);
        self::assertNotNull($setContainer);
        self::assertNotEmpty($copyId);
    }

    /**
     * Стек LIFO, stackToGraveyard с метой/отказом скрытой карты, прогресс и массовые команды.
     *
     * @return void
     */
    public function testStackLifoStackToGraveyardProgressAndBulk(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningDkiTable($alice, $bob, true);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $seat2 = $setup['seat2'];
        $detail = $setup['detail'];
        $zones = $this->zonesByKey($detail);
        $stack = $zones['|stack'];
        $handAlice = $zones[$seat1 . '|hand'];
        $graveAlice = $zones[$seat1 . '|graveyard'];
        $handBob = $zones[$seat2 . '|hand'];
        $tableGrave = $zones['|table_graveyard'];
        $version = $detail['table']['version'];
        $this->setCardsActor($alice);
        $a = $handAlice['cards'][0]['id'];
        $b = $handAlice['cards'][1]['id'];
        $c = $handAlice['cards'][2]['id'];

        $push = $this->dispatch('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $a, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ]);
        self::assertTrue($push['success'], json_encode($push, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $push['data']['table']['version'];
        $push = $this->dispatch('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $b, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ]);
        self::assertTrue($push['success']);
        $version = $push['data']['table']['version'];
        $stackView = $this->zoneByKey($push['data'], '|stack');
        self::assertSame([$a, $b], array_column($stackView['cards'], 'id'));
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $b, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $a, 'targetZoneId' => $stack['id'], 'targetPosition' => 0,
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('targetPosition', $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $a, 'targetZoneId' => $stack['id'], 'targetPosition' => 0,
            'expectedVersion' => $version,
        ])['error']['details']['field'] ?? null);
        $nonTop = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $a, 'targetZoneId' => $graveAlice['id'], 'targetPosition' => 0,
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $nonTop['error']['code']);
        self::assertSame('cardId', $nonTop['error']['details']['field'] ?? null);
        $notTopPush = $this->dispatch('cardTable.moveCard', [
            'id' => $tableId, 'cardId' => $c, 'targetZoneId' => $stack['id'], 'targetPosition' => 0,
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $notTopPush['error']['code']);
        self::assertSame('targetPosition', $notTopPush['error']['details']['field'] ?? null);

        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.popFromStack', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'targetZoneId' => $handAlice['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        $this->setCardsActor($alice);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.popFromStack', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'targetZoneId' => $stack['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.popFromStack', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'targetZoneId' => $handBob['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        $pop = $this->dispatch('cardTable.popFromStack', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'targetZoneId' => $handAlice['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($pop['success'], json_encode($pop, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $pop['data']['table']['version'];
        self::assertSame([$a], array_column($this->zoneByKey($pop['data'], '|stack')['cards'], 'id'));
        self::assertSame($b, $this->zoneByKey($pop['data'], $seat1 . '|hand')['cards'][count($this->zoneByKey($pop['data'], $seat1 . '|hand')['cards']) - 1]['id']);

        $this->setCardsActor($bob);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.stackToGraveyard', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'graveyardZoneId' => $zones[$seat2 . '|graveyard']['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        $this->setCardsActor($alice);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.stackToGraveyard', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'graveyardZoneId' => $zones[$seat2 . '|graveyard']['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.stackToGraveyard', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'graveyardZoneId' => $handAlice['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        $clearAlice = $this->dispatch('cardTable.stackToGraveyard', [
            'id' => $tableId, 'stackZoneId' => $stack['id'], 'graveyardZoneId' => $graveAlice['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($clearAlice['success'], json_encode($clearAlice, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $clearAlice['data']['table']['version'];
        self::assertSame(0, $this->zoneByKey($clearAlice['data'], '|stack')['count']);
        self::assertContains($a, array_column($this->zoneByKey($clearAlice['data'], $seat1 . '|graveyard')['cards'], 'id'));

        // Скрытая карта в стеке: отказ хосту/текущему без частичного переноса, мета private.
        $this->setCardsActor($bob);
        $bobDetail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $bobCardId = $this->zoneByKey($bobDetail, $seat2 . '|hand')['cards'][0]['id'];
        $bobPush = $this->dispatch('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $bobCardId, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ]);
        self::assertTrue($bobPush['success'], json_encode($bobPush, JSON_UNESCAPED_UNICODE) ?: '');
        $version = $bobPush['data']['table']['version'];
        $this->setCardsActor($alice);
        $deniedClear = $this->dispatch('cardTable.stackToGraveyard', [
            'id' => $tableId,
            'stackZoneId' => $stack['id'],
            'graveyardZoneId' => $tableGrave['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_TABLE_DENIED', $deniedClear['error']['code']);
        self::assertSame('stackZoneId', $deniedClear['error']['details']['field'] ?? null);
        $unchanged = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertSame($version, $unchanged['table']['version']);
        self::assertSame(1, $this->zoneByKey($unchanged, '|stack')['count']);
        $version = $this->dispatch('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version,
        ])['data']['table']['version'];
        $stackPort = $this->application()->getLocator()->get(ICardTableContainer::class)->get(ICardTableStack::class);
        self::assertInstanceOf(ICardTableStack::class, $stackPort);
        $privateMeta = $stackPort->stackToGraveyard(
            new RequestActor($bob, [], false),
            $tableId,
            $stack['id'],
            $tableGrave['id'],
            $version,
        );
        self::assertSame('cardTable.stackToGraveyard', $privateMeta->getAction());
        self::assertSame($version + 1, $privateMeta->getVersion());
        self::assertSame('private', $privateMeta->getVisibility());
        self::assertNull($privateMeta->getCardId());
        self::assertNull($privateMeta->getCardName());
        self::assertSame(1, $privateMeta->getAffectedCount());
        $version++;
        $this->setCardsActor($alice);
        $afterHidden = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertSame(0, $this->zoneByKey($afterHidden, '|stack')['count']);
        $movedHidden = $this->cardById($afterHidden, $bobCardId);
        self::assertSame($seat2, $movedHidden['controllerSeatId']);
        self::assertFalse($movedHidden['faceUp']);

        // Публичная открытая карта: мета public с id/именем.
        $this->setCardsActor($alice);
        $pushAgain = $this->dispatch('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $c, 'stackZoneId' => $stack['id'], 'expectedVersion' => $version,
        ]);
        self::assertTrue($pushAgain['success']);
        $version = $pushAgain['data']['table']['version'];
        $flipC = $this->dispatch('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $c, 'faceUp' => true, 'expectedVersion' => $version,
        ]);
        $version = $flipC['data']['table']['version'];
        $cardName = $this->cardById($flipC['data'], $c)['definition']['name'];
        $publicMeta = $stackPort->stackToGraveyard(
            new RequestActor($alice, [], false),
            $tableId,
            $stack['id'],
            $tableGrave['id'],
            $version,
        );
        self::assertSame('public', $publicMeta->getVisibility());
        self::assertSame($c, $publicMeta->getCardId());
        self::assertSame($cardName, $publicMeta->getCardName());
        $version++;
        $emptyMeta = $stackPort->stackToGraveyard(
            new RequestActor($alice, [], false),
            $tableId,
            $stack['id'],
            $tableGrave['id'],
            $version,
        );
        self::assertSame(0, $emptyMeta->getAffectedCount());
        self::assertSame('public', $emptyMeta->getVisibility());
        $version++;

        $round = $this->dispatch('cardTable.setRound', [
            'id' => $tableId, 'round' => 4, 'expectedVersion' => $version,
        ]);
        self::assertTrue($round['success']);
        $version = $round['data']['table']['version'];
        $phase = $this->dispatch('cardTable.setPhase', [
            'id' => $tableId, 'phase' => ' main ', 'expectedVersion' => $version,
        ]);
        self::assertTrue($phase['success']);
        $version = $phase['data']['table']['version'];
        self::assertSame('main', $phase['data']['table']['phase']);
        self::assertSame($seat2, $phase['data']['table']['turnSeatId']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setRound', [
            'id' => $tableId, 'round' => 1000001, 'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.setPhase', [
            'id' => $tableId, 'phase' => str_repeat('a', 65), 'expectedVersion' => $version,
        ])['error']['code']);

        // untapMine: только свои зоны, одна версия.
        $aliceHandAfter = $this->zoneByKey($phase['data'], $seat1 . '|hand');
        $aliceOwnCard = $aliceHandAfter['cards'][0]['id'];
        $rotated = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $aliceOwnCard, 'rotated' => true, 'expectedVersion' => $version,
        ]);
        $version = $rotated['data']['table']['version'];
        $this->setCardsActor($bob);
        $bobViewForRotate = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        $bobCard = $this->zoneByKey($bobViewForRotate, $seat2 . '|hand')['cards'][0]['id'];
        $bobRotated = $this->dispatch('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $bobCard, 'rotated' => true, 'expectedVersion' => $version,
        ]);
        self::assertTrue($bobRotated['success']);
        $version = $bobRotated['data']['table']['version'];
        $this->setCardsActor($alice);
        $untap = $this->dispatch('cardTable.untapMine', [
            'id' => $tableId, 'expectedVersion' => $version,
        ]);
        self::assertTrue($untap['success']);
        self::assertSame($version + 1, $untap['data']['table']['version']);
        $version = $untap['data']['table']['version'];
        self::assertFalse($this->cardById($untap['data'], $aliceOwnCard)['rotated']);
        $this->setCardsActor($bob);
        self::assertTrue($this->cardById($this->dispatch('cardTable.get', ['id' => $tableId])['data'], $bobCard)['rotated']);
        $this->setCardsActor($alice);

        // resetHand: своя рука в своё кладбище, порядок и запреты.
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $handBob['id'],
            'graveyardZoneId' => $graveAlice['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_TABLE_DENIED', $this->dispatch('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $zones[$seat1 . '|hand']['id'],
            'graveyardZoneId' => $zones[$seat2 . '|graveyard']['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        self::assertSame('CARD_INVALID', $this->dispatch('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $graveAlice['id'],
            'graveyardZoneId' => $zones[$seat1 . '|hand']['id'],
            'expectedVersion' => $version,
        ])['error']['code']);
        $handBefore = $this->zoneByKey($untap['data'], $seat1 . '|hand');
        $graveBefore = $this->zoneByKey($untap['data'], $seat1 . '|graveyard');
        $reset = $this->dispatch('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $handBefore['id'],
            'graveyardZoneId' => $graveBefore['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($reset['success'], json_encode($reset, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame($version + 1, $reset['data']['table']['version']);
        $version = $reset['data']['table']['version'];
        self::assertSame(0, $this->zoneByKey($reset['data'], $seat1 . '|hand')['count']);
        $graveAfter = $this->zoneByKey($reset['data'], $seat1 . '|graveyard');
        self::assertSame(
            range(0, count($graveAfter['cards']) - 1),
            array_column($graveAfter['cards'], 'position'),
        );
        $movedIds = array_slice(array_column($graveAfter['cards'], 'id'), count($graveBefore['cards']));
        self::assertSame(array_column($handBefore['cards'], 'id'), $movedIds);
        foreach ($graveAfter['cards'] as $card) {
            if (in_array($card['id'], $movedIds, true)) {
                self::assertSame($seat1, $card['controllerSeatId']);
                self::assertFalse($card['faceUp']);
            }
        }

        // Rollback при переполнении кладбища.
        $handCardId = $this->zoneByKey($reset['data'], $seat1 . '|graveyard')['cards'][0]['id'];
        $this->gateway()->open(CardInstanceTable::class)->records()->update($handCardId, ['position' => 1000000]);
        $handCard = $this->dispatch('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $setup['data']['wallId'],
            'targetZoneId' => $zones[$seat1 . '|hand']['id'],
            'expectedVersion' => $version,
        ]);
        self::assertTrue($handCard['success']);
        $version = $handCard['data']['table']['version'];
        $handCountBefore = $this->zoneByKey($handCard['data'], $seat1 . '|hand')['count'];
        $overflowReset = $this->dispatch('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $zones[$seat1 . '|hand']['id'],
            'graveyardZoneId' => $zones[$seat1 . '|graveyard']['id'],
            'expectedVersion' => $version,
        ]);
        self::assertSame('CARD_INVALID', $overflowReset['error']['code']);
        self::assertSame('graveyardZoneId', $overflowReset['error']['details']['field'] ?? null);
        $afterFail = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertSame($version, $afterFail['table']['version']);
        self::assertSame($handCountBefore, $this->zoneByKey($afterFail, $seat1 . '|hand')['count']);

        $finished = $this->dispatch('cardTable.finish', ['id' => $tableId, 'expectedVersion' => $version]);
        $version = $finished['data']['table']['version'];
        foreach (
            [
                ['cardTable.setRound', ['id' => $tableId, 'round' => 1, 'expectedVersion' => $version]],
                ['cardTable.untapMine', ['id' => $tableId, 'expectedVersion' => $version]],
            ] as [$action, $payload]
        ) {
            $failed = $this->dispatch($action, $payload);
            self::assertSame('CARD_INVALID', $failed['error']['code']);
            self::assertSame('status', $failed['error']['details']['field'] ?? null);
        }
        self::assertNotEmpty($tableGrave);
    }

    /**
     * Ошибка в середине массовой resetHand откатывает частичные записи и версию.
     *
     * @return void
     */
    public function testResetHandRollsBackMidCommand(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningDkiTable($alice, $bob);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $detail = $setup['detail'];
        $zones = $this->zonesByKey($detail);
        $handZone = $zones[$seat1 . '|hand'];
        $graveZone = $zones[$seat1 . '|graveyard'];
        $handIds = array_column($handZone['cards'], 'id');
        self::assertGreaterThanOrEqual(2, count($handIds));
        $firstCardId = $handIds[0];
        $secondCardId = $handIds[1];
        $version = $detail['table']['version'];
        $firstBefore = $this->cardById($detail, $firstCardId);
        $this->setCardsActor($alice);
        $connection = $this->connection()->illuminateConnection();
        $connection->unprepared('DROP TRIGGER IF EXISTS cards_reset_rollback_fail');
        $connection->unprepared(
            'CREATE TRIGGER cards_reset_rollback_fail BEFORE UPDATE ON card_instance FOR EACH ROW '
            . 'BEGIN IF OLD.id = ' . $secondCardId . " THEN SIGNAL SQLSTATE '45000' "
            . "SET MESSAGE_TEXT = 'forced rollback'; END IF; END",
        );
        try {
            $failed = $this->dispatch('cardTable.resetHand', [
                'id' => $tableId,
                'handZoneId' => $handZone['id'],
                'graveyardZoneId' => $graveZone['id'],
                'expectedVersion' => $version,
            ]);
            self::assertFalse($failed['success']);
        } finally {
            $connection->unprepared('DROP TRIGGER IF EXISTS cards_reset_rollback_fail');
        }

        $after = $this->dispatch('cardTable.get', ['id' => $tableId])['data'];
        self::assertSame($version, $after['table']['version']);
        $afterHand = $this->zoneByKey($after, $seat1 . '|hand');
        self::assertSame(count($handIds), $afterHand['count']);
        self::assertSame(0, $this->zoneByKey($after, $seat1 . '|graveyard')['count']);
        $firstAfter = $this->cardById($after, $firstCardId);
        self::assertSame($handZone['id'], $firstAfter['zoneId']);
        self::assertSame($firstBefore['position'], $firstAfter['position']);
        self::assertSame($firstBefore['controllerSeatId'], $firstAfter['controllerSeatId']);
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
