<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход game.worldMapGet.
 */
final class GetGameWorldMapInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $worldMapId Строка набора.
     * @param OptionalInt $variantId Вариант-эпоха.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $worldMapId,
        public readonly OptionalInt $variantId,
    ) {
    }
}
