<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\SetCardTableSeatDeckInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.setSeatDeck.
 */
final class SetCardTableSeatDeckAction implements IActionHandler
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
     * @param SetCardTableSeatDeckInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SetCardTableSeatDeckInput $input): array
    {
        return $this->cardTableHttpService->setSeatDeck($input);
    }
}
