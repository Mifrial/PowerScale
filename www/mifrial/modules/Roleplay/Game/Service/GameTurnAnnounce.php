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
 * Сообщения конца хода: действие, броски и передача хода.
 */
final class GameTurnAnnounce
{
    /**
     * Создаёт сообщения.
     *
     * @param GameCombatNotices $notices Сообщения боя.
     * @param GameActionChat $actions Сообщения карточки.
     * @param IChats $chats Чат игры.
     * @param GameStrikeChat $tokens Токены участников.
     * @param GameStrikeConsequenceChat $damageChat Сообщения урона тика.
     *
     * @return void
     */
    public function __construct(
        private readonly GameCombatNotices $notices,
        private readonly GameActionChat $actions,
        private readonly IChats $chats,
        private readonly GameStrikeChat $tokens,
        private readonly GameStrikeConsequenceChat $damageChat,
    ) {
    }

    /**
     * Сообщение об исполненном Ожидании.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param array{type: string, id: int} $current Текущий.
     * @param GameBattleRecord $battle Бой.
     * @param string $waitCode Карточка Ожидания.
     * @param array<string, mixed> $performed Исполнение.
     *
     * @return void
     */
    public function wait(
        GameRecord $game,
        int $actorUserId,
        array $current,
        GameBattleRecord $battle,
        string $waitCode,
        array $performed,
    ): void {
        $this->actions->post(
            $game,
            $actorUserId,
            $current['type'],
            $current['id'],
            $waitCode,
            $performed['spent'],
            $battle->getId(),
            $battle->getRound(),
            $battle->getActiveIndex(),
            $performed['rolls'],
        );
    }

    /**
     * Броски тиков в чат игры.
     *
     * @param GameRecord $game Игра.
     * @param list<array{roll: array<string, mixed>, text: string}> $rolls Сообщения.
     * @param array{id: string, parentId: string, kind: string} $thread Нить хода.
     *
     * @return void
     *
     * @throws GameInvalidException Если чата нет или участника не принять.
     */
    public function rolls(GameRecord $game, array $rolls, array $thread): void
    {
        $chatId = $game->getGameChatId();
        if ($chatId === null) {
            throw new GameInvalidException('Game chat is invalid');
        }

        try {
            foreach ($rolls as $roll) {
                $payload = $roll['roll'];
                $attachments = isset($payload['roll']) && is_array($payload['roll'])
                    ? [['type' => 'roll', 'payload' => $payload]]
                    : [];
                $attachments[] = ['type' => 'chat_system', 'payload' => ['thread' => $thread]];
                $this->chats->send($chatId, $game->getOwnerId(), $roll['text'], $attachments, null);
            }
        } catch (ChatNotFoundException | ChatInvalidException $exception) {
            throw new GameInvalidException('Game chat member is invalid', $exception);
        }
    }

    /**
     * Пишет в чат смерть от смертельного увечья в этом ходу.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $current Погибший.
     * @param array{id: string, parentId: string} $thread Нить хода.
     *
     * @return void
     *
     * @throws GameInvalidException Если чат или участник недоступны.
     */
    public function death(GameRecord $game, array $current, array $thread): void
    {
        $chatId = $game->getGameChatId();
        if ($chatId === null) {
            throw new GameInvalidException('Game chat is invalid');
        }

        $name = $this->tokens->getEntityName($current['type'], $current['id']);
        try {
            $this->chats->send(
                $chatId,
                $game->getOwnerId(),
                $name . ' погибает от смертельного увечья.',
                [['type' => 'chat_system', 'payload' => ['thread' => $thread]]],
                null,
            );
        } catch (ChatNotFoundException | ChatInvalidException $exception) {
            throw new GameInvalidException('Game chat member is invalid', $exception);
        }
    }

    /**
     * Пишет в чат урон периодических состояний: повреждение, истощение, Воля и увечье.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param array{type: string, id: int} $current Цель.
     * @param list<array<string, mixed>> $reports Отчёты тиков.
     * @param array{id: string, parentId: string} $thread Нить хода.
     *
     * @return void
     *
     * @throws GameInvalidException Если чат или участник недоступны.
     */
    public function damage(GameRecord $game, int $actorUserId, array $current, array $reports, array $thread): void
    {
        if ($reports === []) {
            return;
        }

        $kind = $current['type'];
        $id = $current['id'];
        $target = $this->tokens->getEntityToken($kind, $id);
        $targetName = $this->tokens->getEntityName($kind, $id);
        $speaker = $this->tokens->getSpeakerOf($kind, $id);
        foreach ($reports as $report) {
            $consequence = is_array($report['consequence'] ?? null) ? $report['consequence'] : [];
            $amount = is_array($report['amount'] ?? null) ? (int) ($report['amount']['base'] ?? 0) : 0;
            $size = is_array($report['amount'] ?? null) ? (int) ($report['amount']['size'] ?? 0) : 0;
            $exhaustion = is_int($consequence['exhaustionDelta'] ?? null) ? $consequence['exhaustionDelta'] : 0;
            $damageTypeCode = is_string($report['damageTypeCode'] ?? null) ? $report['damageTypeCode'] : '';
            $genitive = is_string($report['damageTypeGenitive'] ?? null)
                ? $report['damageTypeGenitive']
                : $damageTypeCode;
            $typeBit = $damageTypeCode === '' ? $genitive : '[[rule:' . $damageTypeCode . ',' . $genitive . ']]';
            $text = $target . ' получает ' . $amount . ' '
                . $this->word($amount, 'повреждение', 'повреждения', 'повреждений') . ' от ' . $typeBit;
            if ($exhaustion > 0) {
                $text .= ', что наносит ему ' . $exhaustion . ' '
                    . $this->word($exhaustion, 'истощение', 'истощения', 'истощений');
            }

            $will = null;
            if (is_array($consequence['will'] ?? null)) {
                $rating = is_int($consequence['will']['rating'] ?? null) ? $consequence['will']['rating'] : 0;
                $outcome = is_string($consequence['willOutcome'] ?? null) ? $consequence['willOutcome'] : 'clear';
                $will = [
                    'roll' => $consequence['will'],
                    'text' => $this->tokens->getExhaustionText($targetName, $rating, $outcome),
                ];
            }

            $maim = null;
            if (is_array($consequence['maim'] ?? null)) {
                $maim = $this->tokens->getMaimPayload(
                    $targetName,
                    $consequence['maim'],
                    is_string($report['damageTypeName'] ?? null) ? $report['damageTypeName'] : $damageTypeCode,
                );
            }

            $this->damageChat->postOutcome(
                $game,
                $actorUserId,
                $thread['id'],
                $text,
                [
                    'label' => is_string($report['label'] ?? null) ? $report['label'] : '',
                    'raw' => $amount,
                    'hpDamage' => $amount,
                    'damage' => ['base' => $amount, 'size' => $size],
                    'damageTypeName' => is_string($report['damageTypeName'] ?? null)
                        ? $report['damageTypeName']
                        : $damageTypeCode,
                    'resistance' => 0,
                    'defenseIgnored' => false,
                    'exhaustion' => $exhaustion,
                    'layers' => [],
                ],
                $will,
                $maim,
                $speaker,
                $thread['parentId'],
                'dot',
                'dot-tick',
            );
        }
    }

    /**
     * Слово в нужном числе.
     *
     * @param int $count Число.
     * @param string $one Одна.
     * @param string $few Несколько.
     * @param string $many Много.
     *
     * @return string Слово.
     */
    private function word(int $count, string $one, string $few, string $many): string
    {
        $mod100 = $count % 100;
        if ($mod100 >= 11 && $mod100 <= 14) {
            return $many;
        }

        return match ($count % 10) {
            1 => $one,
            2, 3, 4 => $few,
            default => $many,
        };
    }

    /**
     * Передаёт ход следующему.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param GameBattleRecord $battle Бой.
     * @param array<string, mixed> $result Итог конца хода.
     *
     * @return void
     */
    public function passed(GameRecord $game, int $actorUserId, GameBattleRecord $battle, array $result): void
    {
        $order = $battle->getTurnOrder();
        $index = $result['activeIndex'] ?? 0;
        $entry = is_int($index) ? ($order[$index] ?? null) : null;
        $name = is_array($entry) && is_string($entry['name'] ?? null) && $entry['name'] !== ''
            ? $entry['name']
            : 'Участник';
        $round = is_int($result['round'] ?? null) ? $result['round'] : 1;
        $this->notices->passed($game, $actorUserId, $battle->getId(), $round, is_int($index) ? $index : 0, $name);
    }
}
