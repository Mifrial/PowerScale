<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Map\Dto\Action\SaveMapLibraryInput;
use Mifrial\Roleplay\Map\Service\MapLibraryHttp;

/**
 * HTTP-обработчик настроек библиотеки карт.
 */
final class SaveMapLibraryAction implements IActionHandler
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
     * @param SaveMapLibraryInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SaveMapLibraryInput $input): array
    {
        return $this->service->saveLibrary($input);
    }
}
