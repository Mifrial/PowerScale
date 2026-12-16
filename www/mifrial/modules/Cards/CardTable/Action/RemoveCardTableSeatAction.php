<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\RemoveCardTableSeatInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.removeSeat.
 */
final class RemoveCardTableSeatAction implements IActionHandler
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
     * @param RemoveCardTableSeatInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(RemoveCardTableSeatInput $input): array
    {
        return $this->cardTableHttpService->removeSeat($input);
    }
}
