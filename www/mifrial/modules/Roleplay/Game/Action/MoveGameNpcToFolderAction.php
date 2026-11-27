<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameNpcToFolderInput;
use Mifrial\Roleplay\Game\Service\GameNpcFolderHttp;

/**
 * Перенос NPC в папку.
 */
final class MoveGameNpcToFolderAction implements IActionHandler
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
     * Переносит NPC.
     *
     * @param MoveGameNpcToFolderInput $input JSON.
     *
     * @return array<string, mixed> Результат переноса.
     */
    public function handle(MoveGameNpcToFolderInput $input): array
    {
        return $this->folderHttp->moveToFolder($input);
    }
}
