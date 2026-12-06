<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameActionRepository;

/**
 * Открытый удар 1→1 боя в форме карточки игры.
 *
 * Нужен тем ответам, которые отдают бой без карточки игры: realtime-клиент
 * обновляет окно защиты из `game.getBattleSheets`, а не тяжёлым `game.get`.
 */
final class GameStrikeProjection
{
    /**
     * Создаёт чтение открытого удара.
     *
     * @param GameActionRepository $actions Действия боя.
     * @param GameViewAssembler $view Форма открытого удара.
     *
     * @return void
     */
    public function __construct(
        private readonly GameActionRepository $actions,
        private readonly GameViewAssembler $view,
    ) {
    }

    /**
     * Открытый удар боя или null.
     *
     * @param int $battleId Бой.
     *
     * @return array<string, mixed>|null JSON удара.
     *
     * @throws GameInvalidException Если строка действия битая.
     */
    public function of(int $battleId): ?array
    {
        return $this->view->openStrike($this->actions->findOpenWithStrikes($battleId, 'strike'));
    }
}
