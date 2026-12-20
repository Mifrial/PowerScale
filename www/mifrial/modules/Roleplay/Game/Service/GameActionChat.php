<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Messages\Chat\Exception\ChatInvalidException;
use Mifrial\Messages\Chat\Exception\ChatNotFoundException;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;

/**
 * Сообщение чата о совершённом действии.
 */
final class GameActionChat
{
    /**
     * Создаёт билдер сообщения.
     *
     * @param IChats $chats Чат игры.
     * @param GameStrikeChat $strikeChat Токены участников.
     * @param GameActionBatch|null $batch Состояние пачки движения или null.
     *
     * @return void
     */
    public function __construct(
        private readonly IChats $chats,
        private readonly GameStrikeChat $strikeChat,
        private readonly ?GameActionBatch $batch = null,
    ) {
    }

    /**
     * Пишет сообщение о действии актора.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Автор сообщения.
     * @param string $actorKind Вид character или npc.
     * @param int $actorId Идентификатор актора.
     * @param string $actionRuleCode Карточка действия.
     * @param int $spent Потрачено ОД.
     * @param int $battleId Бой.
     * @param int $round Раунд.
     * @param int $activeIndex Индекс хода.
     * @param list<array{roll: array<string, mixed>, text: string}> $rolls Проверки прироста состояний.
     * @param string|null $stepName Имя описательного шага процесса или null.
     * @param string|null $processRuleCode Карточка процесса или null.
     * @param array<string, mixed>|null $maneuver Применённый манёвр или null.
     *
     * @return void
     *
     * @throws GameInvalidException Если чата нет или отправитель не участник.
     */
    public function post(
        GameRecord $game,
        int $actorUserId,
        string $actorKind,
        int $actorId,
        ?string $actionRuleCode,
        int $spent,
        int $battleId,
        int $round,
        int $activeIndex,
        array $rolls = [],
        ?string $stepName = null,
        ?string $processRuleCode = null,
        ?array $maneuver = null,
    ): void {
        if ($this->batch !== null && $this->batch->isActive()) {
            $this->batch->addChat([
                'actorKind' => $actorKind,
                'actorId' => $actorId,
                'actionRuleCode' => $actionRuleCode,
                'stepName' => $stepName,
                'spent' => $spent,
                'processRuleCode' => $processRuleCode,
                'battleId' => $battleId,
                'round' => $round,
                'activeIndex' => $activeIndex,
                'rolls' => $rolls,
            ]);

            return;
        }

        $chatId = $this->chatId($game);
        $token = $this->strikeChat->getEntityToken($actorKind, $actorId);
        $text = $this->actionText($token, $actionRuleCode, $stepName, $spent, $processRuleCode)
            . $this->maneuverText($maneuver);
        $thread = GameCombatThread::buildTurn($battleId, $round, $activeIndex);
        $attachments = $this->attachments($thread, $actorKind, $actorId);
        $this->send($chatId, $actorUserId, $text, $attachments);
        foreach ($rolls as $entry) {
            $this->send($chatId, $actorUserId, $token . ' ' . $entry['text'], [
                ['type' => 'roll', 'payload' => $entry['roll']],
                ...$attachments,
            ]);
        }
    }

    /**
     * Пишет одно сообщение о всей пачке движения.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Автор.
     *
     * @return void
     *
     * @throws GameInvalidException Если чата нет или отправитель не участник.
     */
    public function flushBatch(GameRecord $game, int $actorUserId): void
    {
        if ($this->batch === null || !$this->batch->isActive()) {
            return;
        }

        $entries = $this->batch->chat();
        $this->batch->clearChat();
        if ($entries === []) {
            return;
        }

        $first = $entries[0];
        $actorKind = (string) ($first['actorKind'] ?? '');
        $actorId = (int) ($first['actorId'] ?? 0);
        $battleId = (int) ($first['battleId'] ?? 0);
        $round = (int) ($first['round'] ?? 0);
        $activeIndex = (int) ($first['activeIndex'] ?? 0);
        $chatId = $this->chatId($game);
        $token = $this->strikeChat->getEntityToken($actorKind, $actorId);

        $total = 0;
        $parts = [];
        $lastPart = null;
        $count = 0;
        foreach ($entries as $entry) {
            $total += (int) ($entry['spent'] ?? 0);
            $code = $entry['processRuleCode'] ?? $entry['actionRuleCode'] ?? null;
            $code = is_string($code) && $code !== '' ? $code : null;
            $name = is_string($entry['stepName'] ?? null) ? $entry['stepName'] : '';
            $part = $code !== null ? '[[rule:' . $code . ']]' : 'шаг «' . $name . '»';
            if ($part === $lastPart) {
                $count += 1;
                continue;
            }

            if ($lastPart !== null) {
                $parts[] = $lastPart . ($count > 1 ? ' ×' . $count : '');
            }

            $lastPart = $part;
            $count = 1;
        }

        $parts[] = $lastPart . ($count > 1 ? ' ×' . $count : '');

        $text = $token . ' перемещается за ' . $total . 'ОД: ' . implode(', ', $parts) . '.';
        $thread = GameCombatThread::buildTurn($battleId, $round, $activeIndex);
        $attachments = $this->attachments($thread, $actorKind, $actorId);
        $this->send($chatId, $actorUserId, $text, $attachments);

        foreach ($entries as $entry) {
            $rolls = $entry['rolls'] ?? [];
            if (!is_array($rolls)) {
                continue;
            }

            foreach ($rolls as $roll) {
                if (!is_array($roll) || !is_array($roll['roll'] ?? null) || !is_string($roll['text'] ?? null)) {
                    continue;
                }

                $this->send($chatId, $actorUserId, $token . ' ' . $roll['text'], [
                    ['type' => 'roll', 'payload' => $roll['roll']],
                    ...$attachments,
                ]);
            }
        }
    }

    /**
     * Пишет объявление прикрытия в тред открытого удара.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Автор сообщения.
     * @param string $actorKind Вид character или npc.
     * @param int $actorId Идентификатор актора.
     * @param GameBattleRecord $battle Бой.
     * @param string $threadId Нить атаки.
     * @param string $actionRuleCode Карточка реакции.
     * @param array{type: string, id: int} $target Прикрываемый.
     * @param string $reaction Выбранная защита.
     * @param string $blockItemRuleCode Предмет блока.
     * @param int $cost Стоимость прикрытия.
     * @param string|null $parentId Родительский тред; null — тред хода.
     *
     * @return void
     *
     * @throws GameInvalidException Если чата нет или отправитель не участник.
     */
    public function postStrikeCover(
        GameRecord $game,
        int $actorUserId,
        string $actorKind,
        int $actorId,
        GameBattleRecord $battle,
        string $threadId,
        string $actionRuleCode,
        array $target,
        string $reaction,
        string $blockItemRuleCode,
        int $cost,
        ?string $parentId = null,
    ): void {
        $chatId = $this->chatId($game);
        $thread = GameCombatThread::buildAttack($battle, $threadId, $parentId);
        $text = $this->coverText($actorKind, $actorId, $actionRuleCode, $target, $reaction, $blockItemRuleCode, $cost);
        $this->send($chatId, $actorUserId, $text, $this->attachments($thread, $actorKind, $actorId));
    }

    /**
     * Пишет объявление реакции в тред открытого удара.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Автор сообщения.
     * @param string $actorKind Вид character или npc.
     * @param int $actorId Идентификатор актора.
     * @param GameBattleRecord $battle Бой.
     * @param string $threadId Нить атаки.
     * @param string $actionRuleCode Карточка реакции.
     * @param string $side Сторона удара: attacker или defender.
     * @param array{type: string, id: int} $sideActor Участник выбранной стороны.
     * @param int $spent Потрачено ОД.
     * @param int $advantage Преимущество.
     * @param string|null $parentId Родительский тред; null — тред хода.
     *
     * @return void
     *
     * @throws GameInvalidException Если чата нет или отправитель не участник.
     */
    public function postStrikeReaction(
        GameRecord $game,
        int $actorUserId,
        string $actorKind,
        int $actorId,
        GameBattleRecord $battle,
        string $threadId,
        string $actionRuleCode,
        string $side,
        array $sideActor,
        int $spent,
        int $advantage,
        ?string $parentId = null,
    ): void {
        $chatId = $this->chatId($game);
        $thread = GameCombatThread::buildAttack($battle, $threadId, $parentId);
        $text = $this->reactionText($actorKind, $actorId, $actionRuleCode, $side, $sideActor, $spent, $advantage);
        $this->send($chatId, $actorUserId, $text, $this->attachments($thread, $actorKind, $actorId));
    }

    /**
     * Хвост манёвра: что получила цель прошлого удара.
     *
     * @param array<string, mixed>|null $maneuver Применённый манёвр.
     *
     * @return string Текст или пустая строка.
     */
    private function maneuverText(?array $maneuver): string
    {
        if ($maneuver === null) {
            return '';
        }

        $targetKey = $maneuver['targetKey'] ?? null;
        $effects = $maneuver['effects'] ?? null;
        if (!is_string($targetKey) || !is_array($effects) || $effects === []) {
            return '';
        }

        $parts = explode(':', $targetKey, 2);
        if (count($parts) !== 2 || !is_numeric($parts[1])) {
            return '';
        }

        $target = $this->strikeChat->getEntityToken($parts[0], (int) $parts[1]);
        $applied = [];
        foreach ($effects as $effect) {
            $code = is_array($effect) ? ($effect['state'] ?? null) : null;
            $amount = is_array($effect) ? ($effect['amount'] ?? null) : null;
            if (!is_string($code) || $code === '' || !is_int($amount) || $amount < 1) {
                return '';
            }

            $applied[] = '[[rule:' . $code . ']] ' . $amount;
        }

        return ' Цель ' . $target . ' получает ' . implode(', ', $applied) . '.';
    }

    /**
     * Чат игры.
     *
     * @param GameRecord $game Игра.
     *
     * @return int Id чата.
     *
     * @throws GameInvalidException Если чата нет.
     */
    private function chatId(GameRecord $game): int
    {
        $chatId = $game->getGameChatId();
        if ($chatId === null) {
            throw new GameInvalidException('Game chat is missing');
        }

        return $chatId;
    }

    /**
     * Текст действия.
     *
     * @param string $token Токен актора.
     * @param string|null $actionRuleCode Карточка.
     * @param string|null $stepName Имя шага.
     * @param int $spent Потрачено ОД.
     * @param string|null $processRuleCode Карточка процесса.
     *
     * @return string Текст.
     */
    private function actionText(
        string $token,
        ?string $actionRuleCode,
        ?string $stepName,
        int $spent,
        ?string $processRuleCode,
    ): string {
        if ($processRuleCode !== null && $processRuleCode !== '') {
            $object = $actionRuleCode === null || $actionRuleCode === ''
                ? 'шаг «' . (string) $stepName . '»'
                : 'действие [[rule:' . $actionRuleCode . ']]';

            return $token . ' в рамках процесса [[rule:' . $processRuleCode . ']]'
                . ' выполняет ' . $object . ' за ' . $spent . 'ОД.';
        }

        $step = $stepName === null || $stepName === '' ? '' : ' (шаг «' . $stepName . '»)';

        return $token . ' совершает действие [[rule:' . (string) $actionRuleCode . ']]'
            . $step . ' за ' . $spent . 'ОД.';
    }

    /**
     * Текст прикрытия.
     *
     * @param string $actorKind Вид актора.
     * @param int $actorId Актор.
     * @param string $actionRuleCode Карточка.
     * @param array{type: string, id: int} $target Прикрываемый.
     * @param string $reaction Защита.
     * @param string $blockItemRuleCode Предмет блока.
     * @param int $cost Цена.
     *
     * @return string Текст.
     */
    private function coverText(
        string $actorKind,
        int $actorId,
        string $actionRuleCode,
        array $target,
        string $reaction,
        string $blockItemRuleCode,
        int $cost,
    ): string {
        $actor = $this->strikeChat->getEntityToken($actorKind, $actorId);
        $covered = $this->strikeChat->getEntityToken($target['type'], $target['id']);
        $block = $blockItemRuleCode !== '' ? ' с [[rule:' . $blockItemRuleCode . ']]' : '';

        return $actor . ' объявляет [[rule:' . $actionRuleCode . ']]: прикрывает '
            . $covered . ', [[rule:' . $reaction . ']]' . $block . ' за ' . $cost . ' ОД при старте.';
    }

    /**
     * Текст реакции.
     *
     * @param string $actorKind Вид актора.
     * @param int $actorId Актор.
     * @param string $actionRuleCode Карточка.
     * @param string $side Сторона удара.
     * @param array{type: string, id: int} $sideActor Участник стороны.
     * @param int $spent Потрачено ОД.
     * @param int $advantage Преимущество.
     *
     * @return string Текст.
     */
    private function reactionText(
        string $actorKind,
        int $actorId,
        string $actionRuleCode,
        string $side,
        array $sideActor,
        int $spent,
        int $advantage,
    ): string {
        $actor = $this->strikeChat->getEntityToken($actorKind, $actorId);
        $target = $this->strikeChat->getEntityToken($sideActor['type'], $sideActor['id']);
        $sideText = $side === 'attacker' ? 'атакующего' : 'защищающегося';

        return $actor . ' объявляет реакцию [[rule:' . $actionRuleCode . ']]: поддерживает '
            . $sideText . ' ' . $target . ' за ' . $spent . ' ОД, +' . $advantage . ' преимущества.';
    }

    /**
     * Вложения треда и спикера.
     *
     * @param array{id: string, parentId: string, kind: string} $thread Нить.
     * @param string $actorKind Вид актора.
     * @param int $actorId Актор.
     *
     * @return list<array{type: string, payload: array<string, mixed>}> Вложения.
     */
    private function attachments(array $thread, string $actorKind, int $actorId): array
    {
        return [
            ['type' => 'chat_system', 'payload' => ['thread' => $thread]],
            ['type' => 'chat_speaker', 'payload' => $this->strikeChat->getSpeakerOf($actorKind, $actorId)],
        ];
    }

    /**
     * Отправляет сообщение и переводит ошибки чата.
     *
     * @param int $chatId Чат.
     * @param int $actorUserId Автор.
     * @param string $text Текст.
     * @param list<array<string, mixed>> $attachments Вложения.
     *
     * @return void
     *
     * @throws GameInvalidException Если участник чата чужой.
     */
    private function send(int $chatId, int $actorUserId, string $text, array $attachments): void
    {
        try {
            $this->chats->send($chatId, $actorUserId, $text, $attachments, null);
        } catch (ChatNotFoundException | ChatInvalidException $exception) {
            throw new GameInvalidException('Game chat member is invalid', $exception);
        }
    }
}
