<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSnapshot;
use Mifrial\Cards\CardTable\Repository\CardTableRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ILogger;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Throwable;

/**
 * Best-effort журнал команд карточного стола через IChats после коммита.
 */
final class CardTableJournal
{
    /**
     * Создаёт журнал.
     *
     * @param IChats $chats Фасад чатов.
     * @param CardTableChat $chat Сценарий чата и членства.
     * @param CardTableRepository $tables Столы.
     * @param CardTableJournalFormatter $formatter Форматер текстов.
     * @param ILogger $logger Логгер сбоев.
     *
     * @return void
     */
    public function __construct(
        private readonly IChats $chats,
        private readonly CardTableChat $chat,
        private readonly CardTableRepository $tables,
        private readonly CardTableJournalFormatter $formatter,
        private readonly ILogger $logger,
    ) {
    }

    /**
     * Записывает одну команду после успешного коммита.
     *
     * @param CardTableCommandMeta $meta Метаданные команды.
     *
     * @return void
     */
    public function record(CardTableCommandMeta $meta): void
    {
        try {
            $table = $this->tables->getById($meta->getTableId());
            if ($meta->getAction() === 'cardTable.leave') {
                $this->recordLeave($meta, $table);

                return;
            }

            $this->send($this->chat->syncMembership($meta->getTableId()), $meta, $table);
        } catch (CardNotFoundException) {
            return;
        } catch (Throwable $exception) {
            $this->logFailure($meta->getAction(), $meta->getTableId(), $meta->getActorUserId(), $exception);
        }
    }

    /**
     * Записывает создание стола без фабрики меты.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     *
     * @return void
     */
    public function recordCreated(RequestActor $actor, int $tableId): void
    {
        $this->record(new CardTableCommandMeta(
            'cardTable.create',
            $tableId,
            $actor->getUserId(),
            1,
            'public',
            1,
            null,
            null,
        ));
    }

    /**
     * Записывает удаление: send и prune в независимых try.
     *
     * @param CardTableCommandMeta $meta Метаданные удаления.
     *
     * @return void
     */
    public function recordDeleted(CardTableCommandMeta $meta): void
    {
        $chatId = $meta->getDetails()['chatId'] ?? null;
        if (!is_int($chatId) || $chatId <= 0) {
            return;
        }

        $this->sendDeleted($chatId, $meta);
        $this->pruneDeleted($chatId, $meta);
    }

    /**
     * Догоняет чат и членство при открытии стола.
     *
     * @param CardTableSnapshot $snapshot Снимок стола.
     *
     * @return bool true, если chat_id изменился.
     */
    public function reconcile(CardTableSnapshot $snapshot): bool
    {
        $access = $snapshot->getAccess();
        if ($access !== 'host' && $access !== 'seat') {
            return false;
        }

        $table = $snapshot->getTable();
        $before = $table->getChatId();
        try {
            return $this->chat->syncMembership($table->getId()) !== $before;
        } catch (Throwable $exception) {
            $this->logFailure('cardTable.reconcile', $table->getId(), null, $exception);

            return false;
        }
    }

    /**
     * Особая последовательность выхода: send до снятия членства.
     *
     * @param CardTableCommandMeta $meta Метаданные.
     * @param CardTableRecord $table Стол.
     *
     * @return void
     */
    private function recordLeave(CardTableCommandMeta $meta, CardTableRecord $table): void
    {
        $chatId = $this->chat->ensureChatForTable($meta->getTableId());
        try {
            $this->send($chatId, $meta, $table);
        } catch (Throwable $exception) {
            $this->logFailure($meta->getAction(), $meta->getTableId(), $meta->getActorUserId(), $exception);
        }

        $this->chat->syncMembership($meta->getTableId());
    }

    /**
     * Отправляет сообщение удаления.
     *
     * @param int $chatId Чат.
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return void
     */
    private function sendDeleted(int $chatId, CardTableCommandMeta $meta): void
    {
        try {
            $this->send($chatId, $meta, null);
        } catch (Throwable $exception) {
            $this->logFailure($meta->getAction(), $meta->getTableId(), $meta->getActorUserId(), $exception);
        }
    }

    /**
     * Снимает не-хостов после удаления стола.
     *
     * @param int $chatId Чат.
     * @param CardTableCommandMeta $meta Метаданные.
     *
     * @return void
     */
    private function pruneDeleted(int $chatId, CardTableCommandMeta $meta): void
    {
        try {
            $this->chat->pruneMembers($chatId, [$meta->getActorUserId()]);
        } catch (Throwable $exception) {
            $this->logFailure($meta->getAction(), $meta->getTableId(), $meta->getActorUserId(), $exception);
        }
    }

    /**
     * Формирует и отправляет сообщение от актора.
     *
     * @param int $chatId Чат.
     * @param CardTableCommandMeta $meta Метаданные.
     * @param CardTableRecord|null $table Стол или null для удалённого.
     *
     * @return void
     */
    private function send(int $chatId, CardTableCommandMeta $meta, ?CardTableRecord $table): void
    {
        $formatted = $this->formatter->format($meta, $table);
        $this->chats->send($chatId, $meta->getActorUserId(), $formatted['content'], $formatted['attachments']);
    }

    /**
     * Пишет ошибку журнала без имён карт и секретов.
     *
     * @param string $action Действие.
     * @param int $tableId Стол.
     * @param int|null $actorId Актор.
     * @param Throwable $exception Ошибка.
     *
     * @return void
     */
    private function logFailure(string $action, int $tableId, ?int $actorId, Throwable $exception): void
    {
        $context = [
            'tableId' => $tableId,
            'action' => $action,
            'error' => $exception::class,
        ];
        if ($actorId !== null) {
            $context['actorId'] = $actorId;
        }

        $this->logger->error('Card table chat log failed', $context);
    }
}
