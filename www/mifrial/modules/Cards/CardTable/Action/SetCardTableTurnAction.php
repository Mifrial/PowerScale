<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\SetCardTableTurnInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.setTurn.
 */
final class SetCardTableTurnAction implements IActionHandler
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
     * @param SetCardTableTurnInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SetCardTableTurnInput $input): array
    {
        return $this->cardTableHttpService->setTurn($input);
    }
}
