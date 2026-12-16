<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Constant\CardTableChatType;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Cards\CardTable\Repository\CardTableSeatRepository;
use Mifrial\Core\Kernel\Interface\Service\ILogger;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Messages\Chat\Dto\NewGroupChat;
use Mifrial\Messages\Chat\Exception\ChatDuplicateException;
use Mifrial\Messages\Chat\Exception\ChatNotFoundException;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Mifrial\Messages\Chat\Interface\Service\IChatTypeRegistry;
use Throwable;

/**
 * Чат карточного стола: создание, членство по стульям и очистка состава.
 */
final class CardTableChat
{
    /**
     * Регистрирует тип донора и запоминает порты.
     *
     * @param IChatTypeRegistry $chatTypeRegistry Реестр типов процесса.
     * @param IChats $chats Фасад чатов.
     * @param CardTableRepository $tables Столы.
     * @param CardTableSeatRepository $seats Стулья.
     * @param ITransactionRunner $transactionRunner Транзакции.
     * @param ILogger $logger Логгер ошибок снятия членов.
     *
     * @return void
     */
    public function __construct(
        private readonly IChatTypeRegistry $chatTypeRegistry,
        private readonly IChats $chats,
        private readonly CardTableRepository $tables,
        private readonly CardTableSeatRepository $seats,
        private readonly ITransactionRunner $transactionRunner,
        private readonly ILogger $logger,
    ) {
        $this->chatTypeRegistry->register(CardTableChatType::TYPE);
    }

    /**
     * Возвращает id чата стола, создавая его под блокировкой строки при необходимости.
     *
     * @param int $tableId Стол.
     *
     * @return int Id чата.
     *
     * @throws CardNotFoundException Если стола нет.
     */
    public function ensureChatForTable(int $tableId): int
    {
        $this->chatTypeRegistry->register(CardTableChatType::TYPE);

        return (int) $this->transactionRunner->run(fn (): int => $this->lockAndCreateChat($tableId));
    }

    /**
     * Синхронизирует состав чата с хостом и занятыми стульями.
     *
     * @param int $tableId Стол.
     *
     * @return int Id чата.
     *
     * @throws CardNotFoundException Если стола нет.
     */
    public function syncMembership(int $tableId): int
    {
        $chatId = $this->ensureChatForTable($tableId);
        try {
            $existing = $this->chats->getMemberIds($chatId);
        } catch (ChatNotFoundException) {
            $this->resetMissingChat($tableId, $chatId);

            return $this->syncAfterReset($tableId);
        }

        $this->applyMembership($tableId, $chatId, $existing);

        return $chatId;
    }

    /**
     * Снимает всех участников чата вне списка сохраняемых.
     *
     * @param int $chatId Чат.
     * @param array<int, int> $keepUserIds Сохраняемые учётки.
     *
     * @return void
     *
     * @throws ChatNotFoundException Если чата или учётки нет.
     */
    public function pruneMembers(int $chatId, array $keepUserIds): void
    {
        $members = $this->chats->getMemberIds($chatId);
        $keep = array_fill_keys($keepUserIds, true);
        foreach ($members as $userId) {
            if (isset($keep[$userId])) {
                continue;
            }

            try {
                $this->chats->removeMember($chatId, $userId);
            } catch (Throwable $exception) {
                $this->logPruneFailure($chatId, $userId, $exception);
                continue;
            }
        }
    }

    /**
     * Логирует сбой снятия одного члена, не прерывая prune.
     *
     * @param int $chatId Чат.
     * @param int $userId Учётка.
     * @param Throwable $exception Ошибка Chat/БД.
     *
     * @return void
     */
    private function logPruneFailure(int $chatId, int $userId, Throwable $exception): void
    {
        $this->logger->error('Card table chat member removal failed', [
            'chatId' => $chatId,
            'userId' => $userId,
            'error' => $exception::class,
        ]);
    }

    /**
     * Читает id чата стола.
     *
     * @param int $tableId Стол.
     *
     * @return int|null Id чата или null.
     *
     * @throws CardNotFoundException Если стола нет.
     */
    public function findChatId(int $tableId): ?int
    {
        return $this->tables->getById($tableId)->getChatId();
    }

    /**
     * Создаёт чат или возвращает уже записанный в заблокированной строке.
     *
     * @param int $tableId Стол.
     *
     * @return int Id чата.
     *
     * @throws CardNotFoundException Если стола нет.
     */
    private function lockAndCreateChat(int $tableId): int
    {
        $table = $this->tables->getCurrentConditional($tableId);
        if (!$table instanceof CardTableRecord) {
            throw new CardNotFoundException('Card table was not found');
        }

        if ($table->getChatId() !== null) {
            return $table->getChatId();
        }

        $chatId = $this->chats->addTyped(CardTableChatType::TYPE, $this->newChat($table));
        $this->tables->update($tableId, ['chat_id' => $chatId]);

        return $chatId;
    }

    /**
     * Собирает DTO чата с именем стола, хостом и занятыми не-хостами.
     *
     * @param CardTableRecord $table Стол.
     *
     * @return NewGroupChat Описание чата.
     */
    private function newChat(CardTableRecord $table): NewGroupChat
    {
        $seats = $this->seats->findByTableId($table->getId());
        $hostId = $table->getHostId();
        $memberIds = [];
        foreach ($seats as $seat) {
            $userId = $seat->getUserId();
            if ($userId !== null && $userId !== $hostId) {
                $memberIds[$userId] = $userId;
            }
        }

        return NewGroupChat::fromNormalized([
            'name' => $table->getName(),
            'creatorId' => $hostId,
            'memberIds' => array_values($memberIds),
        ]);
    }

    /**
     * Повторная синхронизация после сброса пропавшего чата.
     *
     * @param int $tableId Стол.
     *
     * @return int Id нового чата.
     *
     * @throws CardNotFoundException Если стола нет.
     */
    private function syncAfterReset(int $tableId): int
    {
        $chatId = $this->ensureChatForTable($tableId);
        $existing = $this->chats->getMemberIds($chatId);
        $this->applyMembership($tableId, $chatId, $existing);

        return $chatId;
    }

    /**
     * Приводит участников чата к желаемому составу.
     *
     * @param int $tableId Стол.
     * @param int $chatId Чат.
     * @param array<int, int> $existing Текущие участники.
     *
     * @return void
     *
     * @throws CardNotFoundException Если стола нет.
     */
    private function applyMembership(int $tableId, int $chatId, array $existing): void
    {
        $table = $this->tables->getById($tableId);
        $desired = $this->desiredMemberIds($table);
        foreach ($desired as $userId) {
            if (!in_array($userId, $existing, true)) {
                $this->addMember($chatId, $userId);
            }
        }

        foreach ($existing as $userId) {
            if ($userId !== $table->getHostId() && !in_array($userId, $desired, true)) {
                $this->removeMember($chatId, $userId);
            }
        }
    }

    /**
     * Хост и все занявшие стул без повторов.
     *
     * @param CardTableRecord $table Стол.
     *
     * @return array<int, int> Id учёток.
     */
    private function desiredMemberIds(CardTableRecord $table): array
    {
        $ids = [$table->getHostId() => $table->getHostId()];
        foreach ($this->seats->findByTableId($table->getId()) as $seat) {
            $userId = $this->occupiedUserId($seat);
            if ($userId !== null) {
                $ids[$userId] = $userId;
            }
        }

        return array_values($ids);
    }

    /**
     * Id занявшего стул, если стул занят.
     *
     * @param CardTableSeatRecord $seat Стул.
     *
     * @return int|null Id учётки.
     */
    private function occupiedUserId(CardTableSeatRecord $seat): ?int
    {
        return $seat->getUserId();
    }

    /**
     * Добавляет члена, считая дубль успехом.
     *
     * @param int $chatId Чат.
     * @param int $userId Учётка.
     *
     * @return void
     *
     * @throws ChatNotFoundException Если чата или учётки нет.
     */
    private function addMember(int $chatId, int $userId): void
    {
        try {
            $this->chats->addMember($chatId, $userId);
        } catch (ChatDuplicateException) {
            return;
        }
    }

    /**
     * Снимает члена, считая отсутствие успехом.
     *
     * @param int $chatId Чат.
     * @param int $userId Учётка.
     *
     * @return void
     */
    private function removeMember(int $chatId, int $userId): void
    {
        try {
            $this->chats->removeMember($chatId, $userId);
        } catch (ChatNotFoundException) {
            return;
        }
    }

    /**
     * Сбрасывает пропавший chat_id под блокировкой строки.
     *
     * @param int $tableId Стол.
     * @param int $missingChatId Пропавший чат.
     *
     * @return void
     */
    private function resetMissingChat(int $tableId, int $missingChatId): void
    {
        $this->transactionRunner->run(function () use ($tableId, $missingChatId): void {
            $table = $this->tables->getCurrentConditional($tableId);
            if ($table instanceof CardTableRecord && $table->getChatId() === $missingChatId) {
                $this->tables->update($tableId, ['chat_id' => null]);
            }
        });
    }
}
