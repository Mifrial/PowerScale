<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\SetCardTableSeatSetupInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.setSeatSetup.
 */
final class SetCardTableSeatSetupAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param SetCardTableSeatSetupInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SetCardTableSeatSetupInput $input): array
    {
        return $this->cardTableHttpService->setSeatSetup($input);
    }
}
