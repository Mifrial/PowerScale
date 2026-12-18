<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Messages\Chat\Exception\ChatNotFoundException;
use Mifrial\Messages\Chat\Interface\Container\IChatContainer;
use Mifrial\Messages\Chat\Interface\Service\IChats;

final class CardTableJournalMysqlTest extends CardTableHttpTestCase
{
    private int $readerId = 0;

    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_journal';
    }

    /**
     * Матрица ключевых команд, приватность, правка definition, конфликт без записи, архив и посторонний.
     *
     * @return void
     */
    public function testJournalCommandsPrivacyDefinitionArchiveAndOutsider(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $charlie = $this->addUser('charlie');
        $this->readerId = $alice;
        $setup = $this->createRunningDkiTable($alice, $bob, true);
        $tableId = $setup['tableId'];
        $seat1 = $setup['seat1'];
        $seat2 = $setup['seat2'];
        $wallId = $setup['data']['wallId'];
        $chats = $this->chats();
        $chatId = $setup['detail']['table']['chatId'];
        self::assertIsInt($chatId);
        $members = $chats->getMemberIds($chatId);
        sort($members);
        $expected = [$alice, $bob];
        sort($expected);
        self::assertSame($expected, $members);
        self::assertSame('Запускает стол', $this->lastMessage($chatId, $alice)['content']);
        self::assertSame(7, $this->totalMessages($chatId, $alice));

        $zones = $this->zonesByKey($setup['detail']);
        $version = $setup['detail']['table']['version'];
        $this->setCardsActor($alice);
        $drawn = $this->ok('cardTable.drawTop', [
            'id' => $tableId,
            'deckZoneId' => $zones[$seat1 . '|deck']['id'],
            'handZoneId' => $zones[$seat1 . '|hand']['id'],
            'expectedVersion' => $version,
        ]);
        $version = $drawn['table']['version'];
        $this->assertLast($chatId, 'Берёт карту из колоды в руку', ['tableId' => $tableId]);
        $drawnZones = $this->zonesByKey($drawn);
        $drawnCard = $drawnZones[$seat1 . '|hand']['cards'][count($drawnZones[$seat1 . '|hand']['cards']) - 1];

        $rotatedHidden = $this->ok('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $drawnCard['id'], 'rotated' => true, 'expectedVersion' => $version,
        ]);
        $version = $rotatedHidden['table']['version'];
        $this->assertLast($chatId, 'Поворачивает карту', ['tableId' => $tableId]);

        $stackZone = $this->zonesByKey($rotatedHidden)['|stack'];
        $moved = $this->ok('cardTable.moveCard', [
            'id' => $tableId,
            'cardId' => $drawnCard['id'],
            'targetZoneId' => $stackZone['id'],
            'targetPosition' => count($stackZone['cards']),
            'expectedVersion' => $version,
        ]);
        $version = $moved['table']['version'];
        $this->assertLast($chatId, 'Перемещает карту', ['tableId' => $tableId]);

        $flipped = $this->ok('cardTable.flipCard', [
            'id' => $tableId, 'cardId' => $drawnCard['id'], 'faceUp' => true, 'expectedVersion' => $version,
        ]);
        $version = $flipped['table']['version'];
        $stackCard = $this->zonesByKey($flipped)['|stack']['cards'][0];
        $drawnName = (string) ($stackCard['definition']['name'] ?? '');
        $this->assertLast(
            $chatId,
            sprintf('Переворачивает карту «%s» лицом вверх', $drawnName),
            ['tableId' => $tableId, 'cardId' => $drawnCard['id']],
        );

        $rotatedPublic = $this->ok('cardTable.rotateCard', [
            'id' => $tableId, 'cardId' => $drawnCard['id'], 'rotated' => false, 'expectedVersion' => $version,
        ]);
        $version = $rotatedPublic['table']['version'];
        $this->assertLast(
            $chatId,
            sprintf('Разворачивает карту «%s»', $drawnName),
            ['tableId' => $tableId, 'cardId' => $drawnCard['id']],
        );

        $graveZone = $this->zonesByKey($rotatedPublic)['|table_graveyard'];
        $tokenOne = $this->createToken($tableId, $alice, $wallId, $graveZone['id'], $version);
        $version = $tokenOne['version'];
        $this->assertLast(
            $chatId,
            'Создаёт фишку «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );
        $override = $this->ok('cardTable.setOverride', [
            'id' => $tableId,
            'cardId' => $tokenOne['id'],
            'field' => 'wall',
            'value' => 2,
            'until' => 'turn',
            'expectedVersion' => $version,
        ]);
        $version = $override['table']['version'];
        $this->assertLast($chatId, 'Меняет поле «wall» карты «Стена»', ['tableId' => $tableId, 'cardId' => $tokenOne['id']]);
        $overrideRemoved = $this->ok('cardTable.removeOverride', [
            'id' => $tableId, 'cardId' => $tokenOne['id'], 'field' => 'wall', 'expectedVersion' => $version,
        ]);
        $version = $overrideRemoved['table']['version'];
        $this->assertLast(
            $chatId,
            'Убирает изменение поля «wall» у карты «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );
        $counter = $this->ok('cardTable.setCounter', [
            'id' => $tableId, 'targetType' => 'card', 'targetId' => $tokenOne['id'],
            'type' => 'hp', 'count' => 2, 'expectedVersion' => $version,
        ]);
        $version = $counter['table']['version'];
        $this->assertLast(
            $chatId,
            'Устанавливает счётчик «hp» = 2 на карте «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );
        $adjusted = $this->ok('cardTable.adjustCounter', [
            'id' => $tableId, 'targetType' => 'card', 'targetId' => $tokenOne['id'],
            'type' => 'hp', 'delta' => 3, 'expectedVersion' => $version,
        ]);
        $version = $adjusted['table']['version'];
        $this->assertLast(
            $chatId,
            'Изменяет счётчик «hp» на +3 на карте «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );
        $counterRemoved = $this->ok('cardTable.removeCounter', [
            'id' => $tableId, 'targetType' => 'card', 'targetId' => $tokenOne['id'],
            'type' => 'hp', 'expectedVersion' => $version,
        ]);
        $version = $counterRemoved['table']['version'];
        $this->assertLast(
            $chatId,
            'Убирает счётчик «hp» с карты «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );

        $tokenTwo = $this->createToken($tableId, $alice, $wallId, $graveZone['id'], $version);
        $version = $tokenTwo['version'];
        $this->assertLast(
            $chatId,
            'Создаёт фишку «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenTwo['id']],
        );
        $link = $this->ok('cardTable.linkCard', [
            'id' => $tableId,
            'parentInstanceId' => $tokenOne['id'],
            'childInstanceId' => $tokenTwo['id'],
            'kind' => 'attach',
            'expectedVersion' => $version,
        ]);
        $version = $link['table']['version'];
        $linkId = $link['links'][count($link['links']) - 1]['id'];
        $this->assertLast(
            $chatId,
            'Прикрепляет карту «Стена» к карте «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );
        $unlinked = $this->ok('cardTable.unlinkCard', [
            'id' => $tableId, 'linkId' => $linkId, 'expectedVersion' => $version,
        ]);
        $version = $unlinked['table']['version'];
        $this->assertLast(
            $chatId,
            'Открепляет карту «Стена» от карты «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );
        $converted = $this->ok('cardTable.convertToken', [
            'id' => $tableId, 'cardId' => $tokenTwo['id'], 'expectedVersion' => $version,
        ]);
        $version = $converted['table']['version'];
        $this->assertLast(
            $chatId,
            'Превращает фишку «Стена» в карту',
            ['tableId' => $tableId, 'cardId' => $tokenTwo['id']],
        );
        $deletedToken = $this->ok('cardTable.deleteToken', [
            'id' => $tableId, 'cardId' => $tokenOne['id'], 'expectedVersion' => $version,
        ]);
        $version = $deletedToken['table']['version'];
        $this->assertLast(
            $chatId,
            'Удаляет фишку «Стена»',
            ['tableId' => $tableId, 'cardId' => $tokenOne['id']],
        );

        $stackId = $this->zonesByKey($deletedToken)['|stack']['id'];
        $pushed = $this->ok('cardTable.pushToStack', [
            'id' => $tableId, 'cardId' => $tokenTwo['id'], 'stackZoneId' => $stackId, 'expectedVersion' => $version,
        ]);
        $version = $pushed['table']['version'];
        $this->assertLast(
            $chatId,
            'Кладёт карту «Стена» в стек',
            ['tableId' => $tableId, 'cardId' => $tokenTwo['id']],
        );
        $popped = $this->ok('cardTable.popFromStack', [
            'id' => $tableId, 'stackZoneId' => $stackId,
            'targetZoneId' => $graveZone['id'], 'expectedVersion' => $version,
        ]);
        $version = $popped['table']['version'];
        $this->assertLast(
            $chatId,
            'Снимает карту «Стена» со стека',
            ['tableId' => $tableId, 'cardId' => $tokenTwo['id']],
        );
        $stackCleared = $this->ok('cardTable.stackToGraveyard', [
            'id' => $tableId, 'stackZoneId' => $stackId,
            'graveyardZoneId' => $graveZone['id'], 'expectedVersion' => $version,
        ]);
        $version = $stackCleared['table']['version'];
        $this->assertLast(
            $chatId,
            sprintf('Переносит карту «%s» из стека в кладбище', $drawnName),
            ['tableId' => $tableId, 'cardId' => $drawnCard['id']],
        );
        $untapped = $this->ok('cardTable.untapMine', ['id' => $tableId, 'expectedVersion' => $version]);
        $version = $untapped['table']['version'];
        $this->assertLast($chatId, 'Разворачивает свои карты', ['tableId' => $tableId]);

        $beforeReset = $this->zonesByKey($this->ok('cardTable.get', ['id' => $tableId]));
        $handCount = count($beforeReset[$seat1 . '|hand']['cards']);
        $reset = $this->ok('cardTable.resetHand', [
            'id' => $tableId,
            'handZoneId' => $beforeReset[$seat1 . '|hand']['id'],
            'graveyardZoneId' => $beforeReset[$seat1 . '|graveyard']['id'],
            'expectedVersion' => $version,
        ]);
        $version = $reset['table']['version'];
        $resetText = 'Сбрасывает руку в кладбище' . ($handCount > 0 ? sprintf(' (%d карт)', $handCount) : '');
        $this->assertLast($chatId, $resetText, ['tableId' => $tableId]);
        $round = $this->ok('cardTable.setRound', ['id' => $tableId, 'round' => 2, 'expectedVersion' => $version]);
        $version = $round['table']['version'];
        $this->assertLast($chatId, 'Устанавливает раунд 2', ['tableId' => $tableId]);
        $phase = $this->ok('cardTable.setPhase', ['id' => $tableId, 'phase' => 'Ход', 'expectedVersion' => $version]);
        $version = $phase['table']['version'];
        $this->assertLast($chatId, 'Устанавливает фазу «Ход»', ['tableId' => $tableId]);
        $phaseCleared = $this->ok('cardTable.setPhase', ['id' => $tableId, 'phase' => '', 'expectedVersion' => $version]);
        $version = $phaseCleared['table']['version'];
        $this->assertLast($chatId, 'Очищает фазу', ['tableId' => $tableId]);
        $turn = $this->ok('cardTable.setTurn', [
            'id' => $tableId, 'targetSeatId' => $seat2, 'expectedVersion' => $version,
        ]);
        $version = $turn['table']['version'];
        $this->assertLast($chatId, 'Передаёт ход на стул 2', ['tableId' => $tableId]);

        $totalBeforeConflict = $this->totalMessages($chatId, $alice);
        $this->setCardsActor($alice);
        $conflict = $this->dispatch('cardTable.setRound', [
            'id' => $tableId, 'round' => 9, 'expectedVersion' => $version - 1,
        ]);
        self::assertSame('CARD_CONFLICT', $conflict['error']['code']);
        self::assertSame($totalBeforeConflict, $this->totalMessages($chatId, $alice));

        $this->gateway()->open(CardDefinitionTable::class)->records()->update($wallId, ['name' => 'Переименованная стена']);
        $renamed = $this->createToken($tableId, $alice, $wallId, $graveZone['id'], $version);
        $version = $renamed['version'];
        $this->assertLast(
            $chatId,
            'Создаёт фишку «Переименованная стена»',
            ['tableId' => $tableId, 'cardId' => $renamed['id']],
        );
        $contents = array_column($this->allMessages($chatId, $alice), 'content');
        self::assertContains('Создаёт фишку «Стена»', $contents);

        $finished = $this->ok('cardTable.finish', ['id' => $tableId, 'expectedVersion' => $version]);
        $this->assertLast($chatId, 'Завершает стол', ['tableId' => $tableId]);
        self::assertEquals($chatId, $finished['table']['chatId']);
        $this->setCardsActor($bob);
        $bobView = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertTrue($bobView['success']);
        self::assertSame('finished', $bobView['data']['table']['status']);
        self::assertEquals($chatId, $bobView['data']['table']['chatId']);
        $this->setCardsActor($charlie);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardTable.get', ['id' => $tableId])['error']['code']);
        self::assertNotContains($chatId, $chats->getChatIdsOfUser($charlie));
        try {
            $chats->findMessagePage($chatId, $charlie, 10, 0);
            self::fail('outsider must not read chat');
        } catch (ChatNotFoundException) {
            self::assertTrue(true);
        }

        foreach ($this->allMessages($chatId, $alice) as $message) {
            self::assertSame('card_table', $message['attachments'][0]['type']);
            $keys = array_keys($message['attachments'][0]['payload']);
            self::assertSame([], array_diff($keys, ['tableId', 'cardId']));
            $encoded = (string) json_encode($message);
            self::assertStringNotContainsString('definitionId', $encoded);
            self::assertStringNotContainsString('http', $encoded);
        }
    }

    /**
     * Lifecycle-действия и сетап дают записи; сбой addMember не откатывает join и догоняется на get.
     *
     * @return void
     */
    public function testLifecycleSeatSetupAndAddMemberFailure(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $charlie = $this->addUser('charlie');
        $this->readerId = $alice;
        $this->setCardsActor($alice);
        $data = $this->seedDkiDeck();
        $created = $this->ok('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Подготовка',
            'seats' => [new \Mifrial\Core\Kernel\Value\JsonObject([]), new \Mifrial\Core\Kernel\Value\JsonObject([])],
        ]);
        $tableId = $created['table']['id'];
        $chatId = $created['table']['chatId'];
        self::assertIsInt($chatId);
        $version = $created['table']['version'];
        $this->assertLast($chatId, 'Создаёт стол «Подготовка»', ['tableId' => $tableId]);

        $updated = $this->ok('cardTable.update', [
            'id' => $tableId, 'name' => 'Новое имя', 'expectedVersion' => $version,
        ]);
        $version = $updated['table']['version'];
        $this->assertLast($chatId, 'Переименовывает стол в «Новое имя»', ['tableId' => $tableId]);

        $withSeat = $this->ok('cardTable.addSeat', [
            'id' => $tableId, 'position' => 3, 'reservedUserId' => $bob, 'expectedVersion' => $version,
        ]);
        $version = $withSeat['table']['version'];
        $seat3 = $withSeat['seats'][count($withSeat['seats']) - 1]['id'];
        $this->assertLast($chatId, 'Добавляет стул 3', ['tableId' => $tableId]);

        $removed = $this->ok('cardTable.removeSeat', [
            'id' => $tableId, 'seatId' => $seat3, 'expectedVersion' => $version,
        ]);
        $version = $removed['table']['version'];
        $this->assertLast($chatId, 'Удаляет стул 3', ['tableId' => $tableId]);

        $withFreeSeat = $this->ok('cardTable.addSeat', [
            'id' => $tableId, 'position' => 3, 'reservedUserId' => null, 'expectedVersion' => $version,
        ]);
        $version = $withFreeSeat['table']['version'];
        $seat3 = $withFreeSeat['seats'][count($withFreeSeat['seats']) - 1]['id'];
        $this->assertLast($chatId, 'Добавляет стул 3', ['tableId' => $tableId]);

        $reserved = $this->ok('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $seat3, 'reservedUserId' => $bob, 'expectedVersion' => $version,
        ]);
        $version = $reserved['table']['version'];
        $this->assertLast($chatId, 'Назначает резерв на стул 3', ['tableId' => $tableId]);

        $unreserved = $this->ok('cardTable.setReservation', [
            'id' => $tableId, 'seatId' => $seat3, 'reservedUserId' => null, 'expectedVersion' => $version,
        ]);
        $version = $unreserved['table']['version'];
        $this->assertLast($chatId, 'Снимает резерв со стула 3', ['tableId' => $tableId]);

        $seat2 = $unreserved['seats'][1]['id'];
        $this->setCardsActor($bob);
        $joined = $this->ok('cardTable.join', [
            'id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => $version,
        ]);
        $version = $joined['table']['version'];
        $this->assertLast($chatId, 'Занимает стул 2', ['tableId' => $tableId]);

        $withDeck = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => $data['deckId'], 'expectedVersion' => $version,
        ]);
        $version = $withDeck['table']['version'];
        $this->assertLast($chatId, 'Выбирает деку для стула 2', ['tableId' => $tableId]);

        $withoutDeck = $this->ok('cardTable.setSeatDeck', [
            'id' => $tableId, 'seatId' => $seat2, 'deckId' => null, 'expectedVersion' => $version,
        ]);
        $version = $withoutDeck['table']['version'];
        $this->assertLast($chatId, 'Снимает выбор деки у стула 2', ['tableId' => $tableId]);

        $seatSetup = $this->ok('cardTable.setSeatSetup', [
            'id' => $tableId,
            'seatId' => $seat2,
            'zones' => [['zoneCode' => 'hero', 'definitionIds' => [$data['heroId']]]],
            'expectedVersion' => $version,
        ]);
        $version = $seatSetup['table']['version'];
        $this->assertLast($chatId, 'Меняет стартовые карты стула 2', ['tableId' => $tableId]);

        $this->setCardsActor($alice);
        $tableSetup = $this->ok('cardTable.setTableSetup', [
            'id' => $tableId, 'zones' => [], 'expectedVersion' => $version,
        ]);
        $version = $tableSetup['table']['version'];
        $this->assertLast($chatId, 'Меняет стартовые карты стола', ['tableId' => $tableId]);
        $messagesBeforeFailure = $this->totalMessages($chatId, $alice);

        $connection = $this->connection()->illuminateConnection();
        $connection->statement('DROP TRIGGER IF EXISTS cards_fail_chat_member_insert');
        $connection->statement(
            "CREATE TRIGGER cards_fail_chat_member_insert BEFORE INSERT ON chat_member "
            . "FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'chat member insert failed'",
        );
        $this->setCardsActor($charlie);
        $failedJoin = $this->ok('cardTable.join', [
            'id' => $tableId, 'seatId' => $seat3, 'expectedVersion' => $version,
        ]);
        self::assertSame($version + 1, $failedJoin['table']['version']);
        self::assertSame($charlie, $failedJoin['seats'][2]['userId']);
        self::assertNotContains($charlie, $this->chats()->getMemberIds($chatId));
        self::assertSame($messagesBeforeFailure, $this->totalMessages($chatId, $alice));

        $connection->statement('DROP TRIGGER IF EXISTS cards_fail_chat_member_insert');
        $this->setCardsActor($charlie);
        $reconciled = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertTrue($reconciled['success']);
        self::assertIsInt($reconciled['data']['table']['chatId']);
        self::assertContains($charlie, $this->chats()->getMemberIds($chatId));
        self::assertSame($messagesBeforeFailure, $this->totalMessages($chatId, $alice));
    }

    /**
     * Хот-сит: журнал команд от активного стула пишется хостом, чат только с хостом.
     *
     * @return void
     */
    public function testHotSeatJournalCommandsUseHostActor(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->readerId = $alice;
        $setup = $this->createRunningHotSeatDkiTable($alice, 3);
        $tableId = $setup['tableId'];
        $seat2 = $setup['seats'][1];
        $chatId = $setup['detail']['table']['chatId'];
        self::assertIsInt($chatId);
        $chats = $this->chats();
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        self::assertNotContains($bob, $chats->getMemberIds($chatId));
        $version = $setup['detail']['table']['version'];
        $this->setCardsActor($alice);
        $round = $this->ok('cardTable.setRound', [
            'id' => $tableId,
            'round' => 4,
            'expectedVersion' => $version,
            'seatId' => $seat2,
        ]);
        self::assertSame($seat2, $round['mySeatId']);
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        $message = $this->lastMessage($chatId, $alice);
        self::assertSame($alice, $message['userId']);
        self::assertSame('Устанавливает раунд 4', $message['content']);
        self::assertSame(['tableId' => $tableId], $message['attachments'][0]['payload']);
    }

    /**
     * Создаёт фишку и возвращает id/версию.
     *
     * @param int $tableId Стол.
     * @param int $actorId Актор.
     * @param int $definitionId Определение.
     * @param int $zoneId Зона.
     * @param int $version Версия.
     *
     * @return array{id: int, version: int} Результат.
     */
    private function createToken(int $tableId, int $actorId, int $definitionId, int $zoneId, int $version): array
    {
        $this->setCardsActor($actorId);
        $data = $this->ok('cardTable.createToken', [
            'id' => $tableId,
            'definitionId' => $definitionId,
            'targetZoneId' => $zoneId,
            'expectedVersion' => $version,
        ]);
        $cards = $this->zonesByKey($data)['|table_graveyard']['cards'];

        return [
            'id' => $cards[count($cards) - 1]['id'],
            'version' => $data['table']['version'],
        ];
    }

    /**
     * Успешный dispatch и data.
     *
     * @param string $action Действие.
     * @param array<string, mixed> $payload Тело.
     *
     * @return array<string, mixed> Data.
     */
    private function ok(string $action, array $payload): array
    {
        $response = $this->dispatch($action, $payload);
        self::assertTrue($response['success'], json_encode($response, JSON_UNESCAPED_UNICODE) ?: '');

        return $response['data'];
    }

    /**
     * Последнее сообщение чата.
     *
     * @param int $chatId Чат.
     * @param int $reader Читатель.
     *
     * @return array<string, mixed> Сообщение.
     */
    private function lastMessage(int $chatId, int $reader): array
    {
        $item = $this->chats()->findMessagePage($chatId, $reader, 1, 0)->getItems()[0] ?? null;
        self::assertNotNull($item);

        return [
            'content' => $item->getContent(),
            'userId' => $item->getUserId(),
            'attachments' => $item->getAttachments(),
        ];
    }

    /**
     * Проверяет последнее сообщение чата.
     *
     * @param int $chatId Чат.
     * @param string $content Текст.
     * @param array<string, int> $payload Вложение.
     *
     * @return void
     */
    private function assertLast(int $chatId, string $content, array $payload): void
    {
        $message = $this->lastMessage($chatId, $this->readerId);
        self::assertSame($content, $message['content']);
        self::assertSame('card_table', $message['attachments'][0]['type']);
        self::assertEquals($payload, $message['attachments'][0]['payload']);
    }

    /**
     * Все сообщения чата в хронологическом порядке.
     *
     * @param int $chatId Чат.
     * @param int $reader Читатель.
     *
     * @return array<int, array{content: string, attachments: array<int, mixed>}> Сообщения.
     */
    private function allMessages(int $chatId, int $reader): array
    {
        $items = $this->chats()->findMessagePage($chatId, $reader, 500, 0)->getItems();
        $messages = [];
        foreach (array_reverse($items) as $item) {
            $messages[] = ['content' => $item->getContent(), 'attachments' => $item->getAttachments()];
        }

        return $messages;
    }

    /**
     * Общее число сообщений чата.
     *
     * @param int $chatId Чат.
     * @param int $reader Читатель.
     *
     * @return int Число.
     */
    private function totalMessages(int $chatId, int $reader): int
    {
        return $this->chats()->findMessagePage($chatId, $reader, 1, 0)->getTotal();
    }

    /**
     * Зоны detail по ключу seat|code.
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
     * Фасад чатов.
     *
     * @return IChats Фасад.
     */
    private function chats(): IChats
    {
        $chats = $this->application()->getLocator()->get(IChatContainer::class)->get(IChats::class);
        self::assertInstanceOf(IChats::class, $chats);

        return $chats;
    }
}
