<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Map\Dto\Action\SaveMapFoldersInput;
use Mifrial\Roleplay\Map\Service\MapLibraryHttp;

/**
 * HTTP-обработчик сохранения дерева папок библиотеки.
 */
final class SaveMapFoldersAction implements IActionHandler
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
     * @param SaveMapFoldersInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SaveMapFoldersInput $input): array
    {
        return $this->service->saveFolders($input);
    }
}
