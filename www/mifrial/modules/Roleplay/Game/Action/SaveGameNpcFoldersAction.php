<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameNpcFoldersInput;
use Mifrial\Roleplay\Game\Service\GameNpcFolderHttp;

/**
 * Сохранение дерева папок NPC.
 */
final class SaveGameNpcFoldersAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameNpcFolderHttp $folderHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcFolderHttp $folderHttp,
    ) {
    }

    /**
     * Заменяет дерево папок.
     *
     * @param SaveGameNpcFoldersInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     */
    public function handle(SaveGameNpcFoldersInput $input): array
    {
        return $this->folderHttp->saveFolders($input);
    }
}
