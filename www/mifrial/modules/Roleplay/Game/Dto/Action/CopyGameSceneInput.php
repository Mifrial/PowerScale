<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneCopy.
 */
final class CopyGameSceneInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $locationId Локация-источник.
     * @param string|null $name Имя копии или null — имя локации.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $locationId,
        public readonly ?string $name = null,
    ) {
    }
}
