<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameMapToFolderInput;
use Mifrial\Roleplay\Game\Service\GameMapFolderHttp;

/**
 * Перенос строки набора карт в папку.
 */
final class MoveGameMapToFolderAction implements IActionHandler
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
     * Переносит строку.
     *
     * @param MoveGameMapToFolderInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(MoveGameMapToFolderInput $input): array
    {
        return $this->folderHttp->moveToFolder($input);
    }
}
