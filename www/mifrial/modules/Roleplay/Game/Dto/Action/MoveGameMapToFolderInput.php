<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.moveMapToFolder: перенос строки набора в папку.
 */
final class MoveGameMapToFolderInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $worldMapId Строка набора.
     * @param string $folderCode Код папки или '' для корня.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $worldMapId,
        public readonly string $folderCode,
    ) {
    }
}
