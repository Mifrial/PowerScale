<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneFoldersInput;
use Mifrial\Roleplay\Game\Service\GameSceneFolderHttp;

/**
 * Дерево папок сцен игры.
 */
final class GetGameSceneFoldersAction implements IActionHandler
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
     * Читает дерево.
     *
     * @param GetGameSceneFoldersInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameSceneFoldersInput $input): array
    {
        return $this->folderHttp->getFolders($input);
    }
}
