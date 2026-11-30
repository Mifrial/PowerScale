<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameSceneToFolderInput;
use Mifrial\Roleplay\Game\Service\GameSceneFolderHttp;

/**
 * Перенос сцены в папку.
 */
final class MoveGameSceneToFolderAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameSceneFolderHttp $folderHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneFolderHttp $folderHttp,
    ) {
    }

    /**
     * Переносит сцену.
     *
     * @param MoveGameSceneToFolderInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(MoveGameSceneToFolderInput $input): array
    {
        return $this->folderHttp->moveToFolder($input);
    }
}
