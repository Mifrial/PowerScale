<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameMapFoldersInput;
use Mifrial\Roleplay\Game\Service\GameMapFolderHttp;

/**
 * Дерево папок набора карт игры.
 */
final class GetGameMapFoldersAction implements IActionHandler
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
     * Читает дерево.
     *
     * @param GetGameMapFoldersInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameMapFoldersInput $input): array
    {
        return $this->folderHttp->getFolders($input);
    }
}
