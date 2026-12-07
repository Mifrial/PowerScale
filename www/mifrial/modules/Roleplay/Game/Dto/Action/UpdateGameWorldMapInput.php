<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalBool;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход game.worldMapUpdate.
 */
final class UpdateGameWorldMapInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $worldMapId Строка набора.
     * @param OptionalString $visibility Новая видимость.
     * @param OptionalBool $isCurrent Новая текущесть.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $worldMapId,
        public readonly OptionalString $visibility,
        public readonly OptionalBool $isCurrent,
    ) {
    }
}
