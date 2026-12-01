<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Map\Dto\Action\MoveMapToFolderInput;
use Mifrial\Roleplay\Map\Service\MapLibraryHttp;

/**
 * HTTP-обработчик переноса карты в папку.
 */
final class MoveMapToFolderAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param MapLibraryHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly MapLibraryHttp $service,
    ) {
    }

    /**
     * Выполняет сценарий.
     *
     * @param MoveMapToFolderInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(MoveMapToFolderInput $input): array
    {
        return $this->service->moveToFolder($input);
    }
}
