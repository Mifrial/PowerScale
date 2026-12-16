<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\AddCardTableSeatInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.addSeat.
 */
final class AddCardTableSeatAction implements IActionHandler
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
     * @param AddCardTableSeatInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(AddCardTableSeatInput $input): array
    {
        return $this->cardTableHttpService->addSeat($input);
    }
}
