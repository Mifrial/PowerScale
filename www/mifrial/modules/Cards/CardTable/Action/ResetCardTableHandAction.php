<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\ResetCardTableHandInput;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.resetHand.
 */
final class ResetCardTableHandAction implements IActionHandler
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
     * @param ResetCardTableHandInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(ResetCardTableHandInput $input): array
    {
        return $this->cardTableHttpService->resetHand($input);
    }
}
