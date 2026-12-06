<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.cancelConcomitant.
 */
final class CancelGameConcomitantInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param string $idempotencyKey Ключ повтора.
     * @param int $battleId Бой.
     * @param int $expectedBattleVersion Версия боя.
     * @param array $actor Актор: type character/npc и id.
     * @param string $actionCode Карточка сопутствующего действия.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly string $idempotencyKey,
        public readonly int $battleId,
        public readonly int $expectedBattleVersion,
        public readonly array $actor,
        public readonly string $actionCode,
    ) {
    }

    /**
     * Тело replay.
     *
     * @return array<string, mixed> Тело replay.
     */
    public function body(): array
    {
        return [
            'idempotencyKey' => $this->idempotencyKey,
            'battleId' => $this->battleId,
            'expectedBattleVersion' => $this->expectedBattleVersion,
            'actor' => $this->actor,
            'actionCode' => $this->actionCode,
        ];
    }
}
