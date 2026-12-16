<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\RemoveCardTableCounterInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.removeCounter.
 */
final class RemoveCardTableCounterAction implements IActionHandler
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
     * @param RemoveCardTableCounterInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(RemoveCardTableCounterInput $input): array
    {
        return $this->cardTableHttpService->removeCounter($input);
    }
}
