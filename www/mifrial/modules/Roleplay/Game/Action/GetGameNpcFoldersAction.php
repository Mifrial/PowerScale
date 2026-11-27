<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameNpcFoldersInput;
use Mifrial\Roleplay\Game\Service\GameNpcFolderHttp;

/**
 * Дерево папок NPC игры.
 */
final class GetGameNpcFoldersAction implements IActionHandler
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
     * Возвращает дерево папок.
     *
     * @param GetGameNpcFoldersInput $input JSON.
     *
     * @return array<string, mixed> Дерево.
     */
    public function handle(GetGameNpcFoldersInput $input): array
    {
        return $this->folderHttp->getFolders($input);
    }
}
