<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use LogicException;
use Mifrial\Messages\Chat\Dto\ChatRecord;
use Mifrial\Messages\Chat\Dto\MessageAudience;
use Mifrial\Messages\Chat\Dto\MessagePage;
use Mifrial\Messages\Chat\Dto\NewGroupChat;
use Mifrial\Messages\Chat\Exception\ChatDuplicateException;
use Mifrial\Messages\Chat\Exception\ChatInvalidException;
use Mifrial\Messages\Chat\Exception\ChatNotFoundException;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Throwable;

/**
 * In-memory IChats с журналом вызовов и инъекцией сбоев для unit-тестов Cards.
 */
final class FakeCardTableChats implements IChats
{
    /** @var array<int, array<int, int>> */
    public array $members = [];

    /** @var array<int, string> */
    public array $types = [];

    /** @var array<int, string> */
    public array $names = [];

    /** @var array<int, array{chatId: int, userId: int, content: string, attachments: array<int, mixed>}> */
    public array $messages = [];

    /** @var array<int, string> */
    public array $calls = [];

    /** @var array<int, Throwable> */
    public array $addMemberErrors = [];

    /** @var array<int, Throwable> */
    public array $removeMemberErrors = [];

    public ?Throwable $addTypedError = null;

    public ?Throwable $getMemberIdsError = null;

    public ?Throwable $sendError = null;

    public int $nextChatId = 100;

    /**
     * Создаёт private-чат.
     *
     * @param int $firstUserId Первая учётка.
     * @param int $secondUserId Вторая учётка.
     *
     * @return int Id.
     */
    public function addPrivate(int $firstUserId, int $secondUserId): int
    {
        throw new LogicException('unused');
    }

    /**
     * Создаёт групповой чат.
     *
     * @param NewGroupChat $newGroupChat Группа.
     *
     * @return int Id.
     */
    public function addGroup(NewGroupChat $newGroupChat): int
    {
        throw new LogicException('unused');
    }

    /**
     * Создаёт типизированный чат.
     *
     * @param string $type Тип.
     * @param NewGroupChat $newGroupChat Группа.
     *
     * @return int Id.
     */
    public function addTyped(string $type, NewGroupChat $newGroupChat): int
    {
        $this->calls[] = 'addTyped:' . $type;
        if ($this->addTypedError instanceof Throwable) {
            throw $this->addTypedError;
        }

        $chatId = $this->nextChatId++;
        $this->types[$chatId] = $type;
        $this->names[$chatId] = $newGroupChat->getName();
        $this->members[$chatId] = array_values(array_unique(array_merge(
            [$newGroupChat->getCreatorId()],
            $newGroupChat->getMemberIds(),
        )));

        return $chatId;
    }

    /**
     * Чат по id.
     *
     * @param int $chatId Чат.
     *
     * @return ChatRecord Запись.
     */
    public function getById(int $chatId): ChatRecord
    {
        if (!isset($this->members[$chatId])) {
            throw new ChatNotFoundException();
        }

        throw new LogicException('unused');
    }

    /**
     * Чаты пользователя.
     *
     * @param int $userId Учётка.
     *
     * @return array<int, int> Id.
     */
    public function getChatIdsOfUser(int $userId): array
    {
        throw new LogicException('unused');
    }

    /**
     * Члены чата.
     *
     * @param int $chatId Чат.
     *
     * @return array<int, int> Id.
     */
    public function getMemberIds(int $chatId): array
    {
        $this->calls[] = 'getMemberIds:' . $chatId;
        if ($this->getMemberIdsError instanceof Throwable) {
            throw $this->getMemberIdsError;
        }

        if (!isset($this->members[$chatId])) {
            throw new ChatNotFoundException();
        }

        return array_values($this->members[$chatId]);
    }

    /**
     * Добавляет члена.
     *
     * @param int $chatId Чат.
     * @param int $userId Учётка.
     *
     * @return void
     */
    public function addMember(int $chatId, int $userId): void
    {
        $this->calls[] = 'addMember:' . $chatId . ':' . $userId;
        if (isset($this->addMemberErrors[$userId])) {
            throw $this->addMemberErrors[$userId];
        }

        if (!isset($this->members[$chatId])) {
            throw new ChatNotFoundException();
        }

        if (in_array($userId, $this->members[$chatId], true)) {
            throw new ChatDuplicateException();
        }

        $this->members[$chatId][] = $userId;
    }

    /**
     * Снимает члена.
     *
     * @param int $chatId Чат.
     * @param int $userId Учётка.
     *
     * @return void
     */
    public function removeMember(int $chatId, int $userId): void
    {
        $this->calls[] = 'removeMember:' . $chatId . ':' . $userId;
        if (isset($this->removeMemberErrors[$userId])) {
            throw $this->removeMemberErrors[$userId];
        }

        if (!isset($this->members[$chatId])) {
            throw new ChatNotFoundException();
        }

        $index = array_search($userId, $this->members[$chatId], true);
        if ($index === false) {
            throw new ChatNotFoundException();
        }

        if (count($this->members[$chatId]) <= 1) {
            throw new ChatInvalidException('Group chat requires a member');
        }

        unset($this->members[$chatId][$index]);
        $this->members[$chatId] = array_values($this->members[$chatId]);
    }

    /**
     * Пишет сообщение.
     *
     * @param int $chatId Чат.
     * @param int $userId Автор.
     * @param string $content Текст.
     * @param array<int, mixed> $attachments Вложения.
     * @param MessageAudience|null $audience Аудитория.
     *
     * @return int Id.
     */
    public function send(
        int $chatId,
        int $userId,
        string $content,
        array $attachments,
        ?MessageAudience $audience = null,
    ): int {
        $this->calls[] = 'send:' . $chatId . ':' . $userId;
        if ($this->sendError instanceof Throwable) {
            throw $this->sendError;
        }

        if (!isset($this->members[$chatId]) || !in_array($userId, $this->members[$chatId], true)) {
            throw new ChatNotFoundException();
        }

        $this->messages[] = [
            'chatId' => $chatId,
            'userId' => $userId,
            'content' => $content,
            'attachments' => $attachments,
        ];

        return count($this->messages);
    }

    /**
     * Страница сообщений.
     *
     * @param int $chatId Чат.
     * @param int $userId Читатель.
     * @param int $limit Лимит.
     * @param int $offset Сдвиг.
     *
     * @return MessagePage Страница.
     */
    public function findMessagePage(int $chatId, int $userId, int $limit, int $offset): MessagePage
    {
        throw new LogicException('unused');
    }

    /**
     * Отметка прочтения.
     *
     * @param int $chatId Чат.
     * @param int $userId Учётка.
     *
     * @return void
     */
    public function markRead(int $chatId, int $userId): void
    {
        throw new LogicException('unused');
    }
}
