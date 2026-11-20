<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.translateNpcs — один батч.
 */
final class TranslateGameNpcsInput implements IActionInput
{
    /**
     * Собирает вход. Валидация — в HTTP-фасаде.
     *
     * @param int $gameId Игра.
     * @param int $cursorNpcId id последней просмотренной строки.
     * @param int $limit Размер батча.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $cursorNpcId = 0,
        public readonly int $limit = 50,
    ) {
    }
}
