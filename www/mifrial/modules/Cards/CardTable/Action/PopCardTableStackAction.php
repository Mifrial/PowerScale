<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\PopCardTableStackInput;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.popFromStack.
 */
final class PopCardTableStackAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableFlowHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableFlowHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param PopCardTableStackInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(PopCardTableStackInput $input): array
    {
        return $this->cardTableHttpService->popFromStack($input);
    }
}
