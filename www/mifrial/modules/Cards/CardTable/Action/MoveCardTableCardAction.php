<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\MoveCardTableCardInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.moveCard.
 */
final class MoveCardTableCardAction implements IActionHandler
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
     * @param MoveCardTableCardInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(MoveCardTableCardInput $input): array
    {
        return $this->cardTableHttpService->moveCard($input);
    }
}
