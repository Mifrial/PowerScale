<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\StackToGraveyardInput;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.stackToGraveyard.
 */
final class StackToGraveyardAction implements IActionHandler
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
     * @param StackToGraveyardInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(StackToGraveyardInput $input): array
    {
        return $this->cardTableHttpService->stackToGraveyard($input);
    }
}
