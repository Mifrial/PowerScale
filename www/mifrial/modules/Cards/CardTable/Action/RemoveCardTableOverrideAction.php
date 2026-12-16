<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\RemoveCardTableOverrideInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.removeOverride.
 */
final class RemoveCardTableOverrideAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableToolsHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableToolsHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param RemoveCardTableOverrideInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(RemoveCardTableOverrideInput $input): array
    {
        return $this->cardTableHttpService->removeOverride($input);
    }
}
