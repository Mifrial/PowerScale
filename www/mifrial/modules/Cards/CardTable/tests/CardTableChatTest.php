<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Constant\CardTableChatType;
use Mifrial\Cards\CardTable\Service\CardTableChat;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableInMemoryState;
use Mifrial\Cards\CardTable\Tests\Fixture\FakeCardTableChatRegistry;
use Mifrial\Cards\CardTable\Tests\Fixture\FakeCardTableChats;
use Mifrial\Cards\CardTable\Tests\Fixture\FakeCardTableLogger;
use Mifrial\Messages\Chat\Exception\ChatDuplicateException;
use Mifrial\Messages\Chat\Exception\ChatInvalidException;
use Mifrial\Messages\Chat\Exception\ChatNotFoundException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CardTableChatTest extends TestCase
{
    /**
     * Конструктор регистрирует тип; ensure идемпотентен и не меняет версию/дату.
     *
     * @return void
     */
    public function testRegistersTypeAndEnsuresSingleChat(): void
    {
        $state = new CardTableInMemoryState();
        $registry = new FakeCardTableChatRegistry();
        $chats = new FakeCardTableChats();
        $service = new CardTableChat(
            $registry,
            $chats,
            $state->tables(),
            $state->seats(),
            $state->transaction,
            new FakeCardTableLogger(),
        );
        self::assertTrue($registry->isRegistered(CardTableChatType::TYPE));
        $first = $service->ensureChatForTable(1);
        $second = $service->ensureChatForTable(1);
        self::assertSame($first, $second);
        self::assertSame(CardTableChatType::TYPE, $chats->types[$first]);
        self::assertSame('Стол', $chats->names[$first]);
        self::assertSame([1, 2], $chats->members[$first]);
        self::assertCount(1, array_filter($chats->calls, static fn (string $call): bool => str_starts_with($call, 'addTyped')));
        self::assertGreaterThanOrEqual(2, count($registry->calls));
        self::assertContains(CardTableChatType::TYPE, $registry->calls);
        $row = $state->tableRecords->getById(1);
        self::assertSame($first, $row['chat_id'] ?? null);
        self::assertSame(3, $row['version'] ?? null);
        self::assertSame(1, $row['updated_at']?->toUnix());
    }

    /**
     * Сбой addTyped не пишет chat_id и пробрасывается.
     *
     * @return void
     */
    public function testEnsureFailureLeavesNullChatId(): void
    {
        $state = new CardTableInMemoryState();
        $chats = new FakeCardTableChats();
        $chats->addTypedError = new RuntimeException('fail');
        $service = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $chats,
            $state->tables(),
            $state->seats(),
            $state->transaction,
            new FakeCardTableLogger(),
        );
        try {
            $service->ensureChatForTable(1);
            self::fail('exception expected');
        } catch (RuntimeException $exception) {
            self::assertSame('fail', $exception->getMessage());
        }
        self::assertNull($state->tableRecords->getById(1)['chat_id'] ?? null);
        self::assertSame(3, $state->tableRecords->getById(1)['version'] ?? null);
    }

    /**
     * Синхронизация добавляет занятых, снимает лишних, хост остаётся; дубль не ошибка.
     *
     * @return void
     */
    public function testSyncMembershipBySeats(): void
    {
        $state = new CardTableInMemoryState();
        $state->tableRecords->update(1, ['chat_id' => 55]);
        $chats = new FakeCardTableChats();
        $chats->members[55] = [1, 3, 4];
        $service = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $chats,
            $state->tables(),
            $state->seats(),
            $state->transaction,
            new FakeCardTableLogger(),
        );
        self::assertSame(55, $service->syncMembership(1));
        self::assertSame([1, 2], $chats->members[55]);
        self::assertContains('addMember:55:2', $chats->calls);
        self::assertContains('removeMember:55:3', $chats->calls);
        self::assertContains('removeMember:55:4', $chats->calls);

        $dupState = new CardTableInMemoryState();
        $dupState->tableRecords->update(1, ['chat_id' => 56]);
        $dupChats = new FakeCardTableChats();
        $dupChats->members[56] = [1];
        $dupChats->addMemberErrors[2] = new ChatDuplicateException();
        $dupService = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $dupChats,
            $dupState->tables(),
            $dupState->seats(),
            $dupState->transaction,
            new FakeCardTableLogger(),
        );
        self::assertSame(56, $dupService->syncMembership(1));
    }

    /**
     * Пропавший чат сбрасывает stale chat_id и пересоздаётся один раз.
     *
     * @return void
     */
    public function testStaleChatIsResetAndRecreated(): void
    {
        $state = new CardTableInMemoryState();
        $state->tableRecords->update(1, ['chat_id' => 999]);
        $chats = new FakeCardTableChats();
        $service = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $chats,
            $state->tables(),
            $state->seats(),
            $state->transaction,
            new FakeCardTableLogger(),
        );
        $newChatId = $service->syncMembership(1);
        self::assertSame(100, $newChatId);
        self::assertSame(100, $state->tableRecords->getById(1)['chat_id'] ?? null);
        self::assertSame([1, 2], $chats->members[100]);

        $failState = new CardTableInMemoryState();
        $failState->tableRecords->update(1, ['chat_id' => 55]);
        $failChats = new FakeCardTableChats();
        $failChats->members[55] = [1, 2];
        $failChats->getMemberIdsError = new ChatNotFoundException();
        $failService = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $failChats,
            $failState->tables(),
            $failState->seats(),
            $failState->transaction,
            new FakeCardTableLogger(),
        );
        $this->expectException(ChatNotFoundException::class);
        $failService->syncMembership(1);
    }

    /**
     * prune снимает всех вне keep и не прерывается на ошибке одного члена.
     *
     * @return void
     */
    public function testPruneContinuesAfterMemberFailure(): void
    {
        $state = new CardTableInMemoryState();
        $chats = new FakeCardTableChats();
        $chats->members[70] = [1, 2, 4];
        $chats->removeMemberErrors[2] = new ChatInvalidException('cannot remove');
        $logger = new FakeCardTableLogger();
        $service = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $chats,
            $state->tables(),
            $state->seats(),
            $state->transaction,
            $logger,
        );
        $service->pruneMembers(70, [1]);
        self::assertContains('removeMember:70:2', $chats->calls);
        self::assertContains('removeMember:70:4', $chats->calls);
        self::assertSame([1, 2], $chats->members[70]);
        self::assertCount(1, $logger->errors);
        self::assertSame('Card table chat member removal failed', $logger->errors[0]['message']);
        self::assertSame(70, $logger->errors[0]['context']['chatId']);
        self::assertSame(2, $logger->errors[0]['context']['userId']);
        self::assertSame(ChatInvalidException::class, $logger->errors[0]['context']['error']);
    }
}
