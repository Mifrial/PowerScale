<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\AdjustCardTableCounterInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.adjustCounter.
 */
final class AdjustCardTableCounterAction implements IActionHandler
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
     * @param AdjustCardTableCounterInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(AdjustCardTableCounterInput $input): array
    {
        return $this->cardTableHttpService->adjustCounter($input);
    }
}
