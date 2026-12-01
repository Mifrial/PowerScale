<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Map\Dto\Action\GetMapLibraryInput;
use Mifrial\Roleplay\Map\Service\MapLibraryHttp;

/**
 * HTTP-обработчик библиотеки карт.
 */
final class GetMapLibraryAction implements IActionHandler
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
     * @param GetMapLibraryInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(GetMapLibraryInput $input): array
    {
        return $this->service->getLibrary($input);
    }
}
