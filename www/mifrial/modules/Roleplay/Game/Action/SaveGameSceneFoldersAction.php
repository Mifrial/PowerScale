<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameSceneFoldersInput;
use Mifrial\Roleplay\Game\Service\GameSceneFolderHttp;

/**
 * Полная замена дерева папок сцен.
 */
final class SaveGameSceneFoldersAction implements IActionHandler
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
     * Сохраняет дерево.
     *
     * @param SaveGameSceneFoldersInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SaveGameSceneFoldersInput $input): array
    {
        return $this->folderHttp->saveFolders($input);
    }
}
