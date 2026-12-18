<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Table\CardTableTable;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Messages\Chat\Interface\Container\IChatContainer;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Mifrial\Messages\Chat\Schema\ChatSchema;
use Mifrial\Messages\Chat\Table\ChatMemberTable;
use Mifrial\Messages\Chat\Table\ChatMessageTable;
use Mifrial\Messages\Chat\Table\ChatTable;
use Mifrial\Messages\Chat\Tests\ChatMysqlTables;

final class CardTableChatMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_chat';
    }

    /**
     * Создание/join/leave/резерв: один чат card_table, видимость chatId, авторство записей.
     *
     * @return void
     */
    public function testCreateJoinLeaveReservationAndChatIdVisibility(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $charlie = $this->addUser('charlie');
        $this->setCardsActor($alice);
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол чата',
            'seats' => [new JsonObject([]), ['reservedUserId' => $bob], new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $chatId = $created['data']['table']['chatId'];
        self::assertIsInt($chatId);
        $seats = $created['data']['seats'];
        $chats = $this->chats();
        self::assertSame('card_table', $chats->getById($chatId)->getType());
        self::assertSame('Стол чата', $chats->getById($chatId)->getName());
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        self::assertSame(['tableId' => $tableId], $this->lastMessage($chatId, $alice)['attachments'][0]['payload']);
        self::assertSame('Создаёт стол «Стол чата»', $this->lastMessage($chatId, $alice)['content']);

        $this->setCardsActor($bob);
        $reserved = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertSame('reserved', $reserved['data']['access']);
        self::assertNull($reserved['data']['table']['chatId']);
        self::assertNotContains($bob, $chats->getMemberIds($chatId));
        $this->setCardsActor($bob);
        $joined = $this->dispatch('cardTable.join', [
            'id' => $tableId,
            'seatId' => $seats[1]['id'],
            'expectedVersion' => 1,
        ]);
        self::assertTrue($joined['success']);
        self::assertEquals($chatId, $joined['data']['table']['chatId']);
        self::assertContains($bob, $chats->getMemberIds($chatId));
        self::assertSame('Занимает стул 2', $this->lastMessage($chatId, $alice)['content']);
        self::assertSame($bob, $this->lastMessage($chatId, $alice)['userId']);

        $this->setCardsActor($bob);
        $left = $this->dispatch('cardTable.leave', ['id' => $tableId, 'expectedVersion' => 2]);
        self::assertTrue($left['success']);
        self::assertNull($left['data']['table']['chatId']);
        self::assertNotContains($bob, $chats->getMemberIds($chatId));
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        self::assertSame('Освобождает стул 2', $this->lastMessage($chatId, $alice)['content']);

        $this->setCardsActor($charlie);
        $open = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertSame('open', $open['data']['access']);
        self::assertNull($open['data']['table']['chatId']);
        $this->setCardsActor($charlie);
        $charlieJoin = $this->dispatch('cardTable.join', [
            'id' => $tableId,
            'seatId' => $seats[2]['id'],
            'expectedVersion' => 3,
        ]);
        self::assertTrue($charlieJoin['success']);
        self::assertEquals($chatId, $charlieJoin['data']['table']['chatId']);
        $members = $chats->getMemberIds($chatId);
        sort($members);
        $expected = [$alice, $charlie];
        sort($expected);
        self::assertSame($expected, $members);
    }

    /**
     * Удаление: сообщение хоста, prune до хоста; без chat_id новый чат не создаётся.
     *
     * @return void
     */
    public function testDeleteSendsAndPrunesToHostOnly(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setCardsActor($alice);
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Удаляемый',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        $tableId = $created['data']['table']['id'];
        $chatId = $created['data']['table']['chatId'];
        $seat2 = $created['data']['seats'][1]['id'];
        $this->setCardsActor($bob);
        $this->dispatch('cardTable.join', ['id' => $tableId, 'seatId' => $seat2, 'expectedVersion' => 1]);
        $chats = $this->chats();
        self::assertContains($bob, $chats->getMemberIds($chatId));
        $this->setCardsActor($alice);
        $deleted = $this->dispatch('cardTable.delete', ['id' => $tableId, 'expectedVersion' => 2]);
        self::assertTrue($deleted['success']);
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        self::assertSame('Отменяет стол «Удаляемый»', $this->lastMessage($chatId, $alice)['content']);
        self::assertSame(['tableId' => $tableId], $this->lastMessage($chatId, $alice)['attachments'][0]['payload']);

        $this->setCardsActor($alice);
        $second = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Без чата',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        $secondId = $second['data']['table']['id'];
        $this->tableRecords()->update($secondId, ['chat_id' => null]);
        $beforeChatIds = $chats->getChatIdsOfUser($alice);
        $beforeMessages = $this->messageCounts($chats, $beforeChatIds, $alice);
        $this->setCardsActor($alice);
        $deletedSecond = $this->dispatch('cardTable.delete', ['id' => $secondId, 'expectedVersion' => 1]);
        self::assertTrue($deletedSecond['success']);
        self::assertSame($beforeChatIds, $chats->getChatIdsOfUser($alice));
        self::assertSame($beforeMessages, $this->messageCounts($chats, $beforeChatIds, $alice));
    }

    /**
     * Сбой addTyped не откатывает create; get после восстановления Chat догоняет чат.
     *
     * @return void
     */
    public function testChatFailureDoesNotRollbackAndGetReconciles(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->dropChatTables();
        $this->setCardsActor($alice);
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Догон',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        self::assertNull($created['data']['table']['chatId']);
        self::assertSame(1, $created['data']['table']['version']);
        $row = $this->tableRecords()->getById($tableId);
        self::assertNull($row['chat_id'] ?? null);
        $deliveryRows = $this->gateway()->open(\Mifrial\Cards\CardTable\Table\CardTableDeliveryTable::class)
            ->records()->getList(ListQuery::fromOptions([
                'filter' => ['=table_id' => $tableId],
                'limit' => 10,
            ]))->rows();
        self::assertCount(1, $deliveryRows);

        $this->installChatSchema();
        $this->setCardsActor($alice);
        $reconciled = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertTrue($reconciled['success']);
        $chatId = $reconciled['data']['table']['chatId'];
        self::assertIsInt($chatId);
        self::assertSame([$alice], $this->chats()->getMemberIds($chatId));
        self::assertSame('card_table', $this->chats()->getById($chatId)->getType());
    }

    /**
     * Сбой send не откатывает create/update: версия растёт, чат остаётся.
     *
     * @return void
     */
    public function testSendFailureDoesNotRollbackGame(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->gateway()->open(ChatMessageTable::class)->schema()->deleteTable();
        $this->setCardsActor($alice);
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Сбой записи',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertIsInt($created['data']['table']['chatId']);
        self::assertSame(1, $created['data']['table']['version']);
        $this->setCardsActor($alice);
        $updated = $this->dispatch('cardTable.update', [
            'id' => $created['data']['table']['id'],
            'name' => 'Новое имя',
            'expectedVersion' => 1,
        ]);
        self::assertTrue($updated['success']);
        self::assertSame(2, $updated['data']['table']['version']);
        self::assertSame('Новое имя', $updated['data']['table']['name']);
        self::assertIsInt($updated['data']['table']['chatId']);
    }

    /**
     * Stale chat_id сброшен в NULL, пересоздание упало — get возвращает chatId null, а не stale.
     *
     * @return void
     */
    public function testStaleChatAndFailedRecreateReturnsNullChatIdOnGet(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $this->setCardsActor($alice);
        $created = $this->dispatch('cardTable.create', [
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Stale чат',
            'seats' => [new JsonObject([]), new JsonObject([])],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE) ?: '');
        $tableId = $created['data']['table']['id'];
        $staleChatId = $created['data']['table']['chatId'];
        self::assertIsInt($staleChatId);
        $this->tableRecords()->update($tableId, ['chat_id' => 999999]);
        $this->gateway()->open(ChatMemberTable::class)->schema()->deleteTable();

        $this->setCardsActor($alice);
        $got = $this->dispatch('cardTable.get', ['id' => $tableId]);
        self::assertTrue($got['success'], json_encode($got, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertNull($got['data']['table']['chatId']);
        self::assertNull($this->tableRecords()->getById($tableId)['chat_id'] ?? null);
    }

    /**
     * Хот-сит: член чата только хост, команды от активного стула журналируются без лишних участников.
     *
     * @return void
     */
    public function testHotSeatChatMembershipOnlyHostAndCommandsJournal(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $setup = $this->createRunningHotSeatDkiTable($alice, 3);
        $tableId = $setup['tableId'];
        $seat2 = $setup['seats'][1];
        $chatId = $setup['detail']['table']['chatId'];
        self::assertIsInt($chatId);
        $chats = $this->chats();
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        self::assertNotContains($bob, $chats->getMemberIds($chatId));
        $this->setCardsActor($alice);
        $view = $this->dispatch('cardTable.get', ['id' => $tableId, 'seatId' => $seat2]);
        self::assertTrue($view['success']);
        self::assertSame($seat2, $view['data']['mySeatId']);
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        $round = $this->dispatch('cardTable.setRound', [
            'id' => $tableId,
            'round' => 3,
            'expectedVersion' => $setup['detail']['table']['version'],
            'seatId' => $seat2,
        ]);
        self::assertTrue($round['success'], json_encode($round, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame([$alice], $chats->getMemberIds($chatId));
        self::assertSame($alice, $this->lastMessage($chatId, $alice)['userId']);
    }

    /**
     * Читает последнее сообщение чата.
     *
     * @param int $chatId Чат.
     * @param int $reader Читатель.
     *
     * @return array{content: string, userId: int, attachments: array<int, mixed>} Сообщение.
     */
    private function lastMessage(int $chatId, int $reader): array
    {
        $page = $this->chats()->findMessagePage($chatId, $reader, 1, 0);
        $item = $page->getItems()[0];
        self::assertNotNull($item);

        return [
            'content' => $item->getContent(),
            'userId' => $item->getUserId(),
            'attachments' => $item->getAttachments(),
        ];
    }

    /**
     * Суммарное число сообщений в чатах.
     *
     * @param IChats $chats Чаты.
     * @param array<int, int> $chatIds Чаты.
     * @param int $reader Читатель.
     *
     * @return int Число.
     */
    private function messageCounts(IChats $chats, array $chatIds, int $reader): int
    {
        $total = 0;
        foreach ($chatIds as $chatId) {
            $total += $chats->findMessagePage($chatId, $reader, 100, 0)->getTotal();
        }

        return $total;
    }

    /**
     * Фасад чатов из контейнера Chat.
     *
     * @return IChats Фасад.
     */
    private function chats(): IChats
    {
        $chats = $this->application()->getLocator()->get(IChatContainer::class)->get(IChats::class);
        self::assertInstanceOf(IChats::class, $chats);

        return $chats;
    }

    /**
     * Строки карточных столов.
     *
     * @return \Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords Строки.
     */
    private function tableRecords(): \Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords
    {
        return $this->gateway()->open(CardTableTable::class)->records();
    }

    /**
     * Сносит таблицы Chat для имитации недоступности.
     *
     * @return void
     */
    private function dropChatTables(): void
    {
        ChatMysqlTables::drop($this->gateway());
    }

    /**
     * Устанавливает схему Chat после сноса.
     *
     * @return void
     */
    private function installChatSchema(): void
    {
        $gateway = $this->gateway();
        (new ChatSchema(
            $gateway->open(ChatTable::class)->schema(),
            $gateway->open(ChatMemberTable::class)->schema(),
            $gateway->open(ChatMessageTable::class)->schema(),
        ))->install();
    }
}
