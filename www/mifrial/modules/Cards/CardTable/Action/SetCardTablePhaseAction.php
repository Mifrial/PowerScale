<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\SetCardTablePhaseInput;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.setPhase.
 */
final class SetCardTablePhaseAction implements IActionHandler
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
     * @param SetCardTablePhaseInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SetCardTablePhaseInput $input): array
    {
        return $this->cardTableHttpService->setPhase($input);
    }
}
