<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Service\CardTableChat;
use Mifrial\Cards\CardTable\Service\CardTableJournal;
use Mifrial\Cards\CardTable\Service\CardTableJournalFormatter;
use Mifrial\Cards\CardTable\Tests\Fixture\CardTableInMemoryState;
use Mifrial\Cards\CardTable\Tests\Fixture\FakeCardTableChatRegistry;
use Mifrial\Cards\CardTable\Tests\Fixture\FakeCardTableChats;
use Mifrial\Cards\CardTable\Tests\Fixture\FakeCardTableLogger;
use Mifrial\Core\Kernel\Dto\RequestActor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CardTableJournalTest extends TestCase
{
    /**
     * Создание стола строит мету само, пишет сообщение и не требует фабрики меты.
     *
     * @return void
     */
    public function testRecordCreatedBuildsMetaAndSends(): void
    {
        $state = new CardTableInMemoryState();
        $chats = new FakeCardTableChats();
        $logger = new FakeCardTableLogger();
        $journal = $this->journal($state, $chats, $logger);
        $journal->recordCreated(new RequestActor(1, [], false), 1);
        self::assertSame(100, $state->tableRecords->getById(1)['chat_id'] ?? null);
        self::assertCount(1, $chats->messages);
        self::assertSame('Создаёт стол «Стол»', $chats->messages[0]['content']);
        self::assertSame(1, $chats->messages[0]['userId']);
        self::assertSame([['type' => 'card_table', 'payload' => ['tableId' => 1]]], $chats->messages[0]['attachments']);
        self::assertSame([], $logger->errors);
    }

    /**
     * Сбой send логируется и не бросает наружу, версия не меняется.
     *
     * @return void
     */
    public function testSendFailureIsLoggedAndSwallowed(): void
    {
        $state = new CardTableInMemoryState();
        $chats = new FakeCardTableChats();
        $chats->sendError = new RuntimeException('send failed');
        $logger = new FakeCardTableLogger();
        $journal = $this->journal($state, $chats, $logger);
        $journal->recordCreated(new RequestActor(1, [], false), 1);
        self::assertCount(1, $logger->errors);
        self::assertSame('Card table chat log failed', $logger->errors[0]['message']);
        self::assertSame('cardTable.create', $logger->errors[0]['context']['action']);
        self::assertSame(1, $logger->errors[0]['context']['tableId']);
        self::assertSame(1, $logger->errors[0]['context']['actorId']);
        self::assertSame(RuntimeException::class, $logger->errors[0]['context']['error']);
        self::assertSame([], $chats->messages);
        self::assertSame(3, $state->tableRecords->getById(1)['version'] ?? null);
    }

    /**
     * Join: add до send; leave: send до remove, даже при сбое send.
     *
     * @return void
     */
    public function testJoinAndLeaveOrder(): void
    {
        $state = new CardTableInMemoryState();
        $state->seatRecords->update(2, ['user_id' => null]);
        $state->tableRecords->update(1, ['chat_id' => 100]);
        $chats = new FakeCardTableChats();
        $chats->members[100] = [1];
        $logger = new FakeCardTableLogger();
        $journal = $this->journal($state, $chats, $logger);
        $state->seatRecords->update(2, ['user_id' => 2]);
        $join = new CardTableCommandMeta(
            'cardTable.join',
            1,
            2,
            4,
            'public',
            1,
            null,
            null,
            ['position' => 2],
        );
        $journal->record($join);
        self::assertSame('addMember:100:2', $chats->calls[1] ?? null);
        self::assertSame('send:100:2', $chats->calls[2] ?? null);
        self::assertCount(1, $chats->messages);

        $chats->calls = [];
        $state->seatRecords->update(2, ['user_id' => null]);
        $leave = new CardTableCommandMeta(
            'cardTable.leave',
            1,
            2,
            5,
            'public',
            1,
            null,
            null,
            ['position' => 2],
        );
        $journal->record($leave);
        self::assertLessThan(
            array_search('removeMember:100:2', $chats->calls, true),
            array_search('send:100:2', $chats->calls, true),
        );
        self::assertNotContains(2, $chats->members[100]);

        $state->seatRecords->update(2, ['user_id' => 2]);
        $chats->members[100][] = 2;
        $chats->calls = [];
        $chats->sendError = new RuntimeException('send failed');
        $state->seatRecords->update(2, ['user_id' => null]);
        $journal->record($leave);
        self::assertNotContains(2, $chats->members[100]);
        self::assertCount(1, $logger->errors);
    }

    /**
     * Delete: сбой send не мешает prune; без чата новый не создаётся.
     *
     * @return void
     */
    public function testDeletePrunesEvenWhenSendFails(): void
    {
        $state = new CardTableInMemoryState();
        $chats = new FakeCardTableChats();
        $chats->members[80] = [1, 2, 3];
        $chats->sendError = new RuntimeException('send failed');
        $chats->removeMemberErrors[2] = new RuntimeException('remove failed');
        $logger = new FakeCardTableLogger();
        $journal = $this->journal($state, $chats, $logger);
        $meta = new CardTableCommandMeta(
            'cardTable.delete',
            1,
            1,
            3,
            'public',
            1,
            null,
            null,
            ['chatId' => 80, 'name' => 'Стол'],
        );
        $journal->recordDeleted($meta);
        self::assertSame([1, 2], $chats->members[80]);
        self::assertContains('send:80:1', $chats->calls);
        self::assertContains('removeMember:80:3', $chats->calls);
        self::assertCount(2, $logger->errors);
        self::assertSame('Card table chat member removal failed', $logger->errors[1]['message']);
        self::assertSame(2, $logger->errors[1]['context']['userId']);

        $emptyChats = new FakeCardTableChats();
        $noChatJournal = $this->journal($state, $emptyChats, $logger);
        $noChatJournal->recordDeleted(new CardTableCommandMeta(
            'cardTable.delete',
            1,
            1,
            3,
            'public',
            1,
            null,
            null,
            ['chatId' => null, 'name' => 'Стол'],
        ));
        self::assertSame([], $emptyChats->calls);
        self::assertSame([], $emptyChats->messages);
    }

    /**
     * Reconcile только для host/seat; ошибка логируется и даёт false.
     *
     * @return void
     */
    public function testReconcileAccessAndErrors(): void
    {
        $state = new CardTableInMemoryState();
        $chats = new FakeCardTableChats();
        $logger = new FakeCardTableLogger();
        $journal = $this->journal($state, $chats, $logger);
        $manifest = new RuleSetRecord(1, 'dki', true, (new RuleSetManifestValidator())->validateManifest(DkiManifest::data()));
        $table = $state->tables()->getById(1);
        $seats = $state->seats()->findByTableId(1);
        $reserved = new CardTableSnapshot($table, $seats, [], [], [], $manifest, 'reserved');
        self::assertFalse($journal->reconcile($reserved));
        self::assertSame([], array_filter($chats->calls, static fn (string $c): bool => str_starts_with($c, 'addTyped')));

        $host = new CardTableSnapshot($table, $seats, [], [], [], $manifest, 'host');
        self::assertTrue($journal->reconcile($host));
        self::assertCount(1, array_filter($chats->calls, static fn (string $c): bool => str_starts_with($c, 'addTyped')));
        self::assertSame([], $chats->messages);
        $freshTable = $state->tables()->getById(1);
        $freshHost = new CardTableSnapshot($freshTable, $seats, [], [], [], $manifest, 'host');
        self::assertFalse($journal->reconcile($freshHost));

        $failState = new CardTableInMemoryState();
        $failChats = new FakeCardTableChats();
        $failChats->addTypedError = new RuntimeException('chat down');
        $failLogger = new FakeCardTableLogger();
        $failJournal = $this->journal($failState, $failChats, $failLogger);
        $failTable = $failState->tables()->getById(1);
        $failHost = new CardTableSnapshot($failTable, $failState->seats()->findByTableId(1), [], [], [], $manifest, 'host');
        self::assertFalse($failJournal->reconcile($failHost));
        self::assertCount(1, $failLogger->errors);
    }

    /**
     * Собирает журнал.
     *
     * @param CardTableInMemoryState $state Состояние.
     * @param FakeCardTableChats $chats Чаты.
     * @param FakeCardTableLogger $logger Логгер.
     *
     * @return CardTableJournal Журнал.
     */
    private function journal(
        CardTableInMemoryState $state,
        FakeCardTableChats $chats,
        FakeCardTableLogger $logger,
    ): CardTableJournal {
        $chat = new CardTableChat(
            new FakeCardTableChatRegistry(),
            $chats,
            $state->tables(),
            $state->seats(),
            $state->transaction,
            $logger,
        );

        return new CardTableJournal(
            $chats,
            $chat,
            $state->tables(),
            new CardTableJournalFormatter(),
            $logger,
        );
    }
}
