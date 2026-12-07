<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameMapFoldersInput;
use Mifrial\Roleplay\Game\Service\GameMapFolderHttp;

/**
 * Полная замена дерева папок набора карт.
 */
final class SaveGameMapFoldersAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameMapFolderHttp $folderHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameMapFolderHttp $folderHttp,
    ) {
    }

    /**
     * Сохраняет дерево.
     *
     * @param SaveGameMapFoldersInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SaveGameMapFoldersInput $input): array
    {
        return $this->folderHttp->saveFolders($input);
    }
}
