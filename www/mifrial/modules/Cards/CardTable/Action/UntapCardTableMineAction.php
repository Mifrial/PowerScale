<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\UntapCardTableMineInput;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.untapMine.
 */
final class UntapCardTableMineAction implements IActionHandler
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
     * @param UntapCardTableMineInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UntapCardTableMineInput $input): array
    {
        return $this->cardTableHttpService->untapMine($input);
    }
}
