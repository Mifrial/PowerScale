<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `bestiary.get`.
 */
final class GetBestiaryCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Существо.
     * @param OptionalInt $gameId Игра контекста для игровой области.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly OptionalInt $gameId,
    ) {
    }
}
