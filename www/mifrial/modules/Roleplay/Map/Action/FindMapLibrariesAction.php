<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Map\Dto\Action\FindMapLibrariesInput;
use Mifrial\Roleplay\Map\Service\MapLibraryHttp;

/**
 * HTTP-обработчик каталога библиотек карт.
 */
final class FindMapLibrariesAction implements IActionHandler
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
     * @param FindMapLibrariesInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(FindMapLibrariesInput $input): array
    {
        return $this->service->findLibraries($input);
    }
}
