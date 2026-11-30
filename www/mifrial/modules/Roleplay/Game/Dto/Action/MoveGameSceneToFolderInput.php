<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.moveSceneToFolder: перенос сцены в папку.
 */
final class MoveGameSceneToFolderInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $sceneId Сцена.
     * @param string $folderCode Код папки или '' для корня.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $sceneId,
        public readonly string $folderCode,
    ) {
    }
}
