<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;

/**
 * Вход `game.checkBestiaryPackCompatibility`.
 */
final class CheckBestiaryPackCompatibilityInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация пака.
     * @param OptionalArray $creatureIds Отбор существ или пусто для всех.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $variationId,
        public readonly OptionalArray $creatureIds,
    ) {
    }
}
