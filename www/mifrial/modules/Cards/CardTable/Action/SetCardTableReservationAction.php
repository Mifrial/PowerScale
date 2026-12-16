<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\SetCardTableReservationInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.setReservation.
 */
final class SetCardTableReservationAction implements IActionHandler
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
     * @param SetCardTableReservationInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SetCardTableReservationInput $input): array
    {
        return $this->cardTableHttpService->setReservation($input);
    }
}
