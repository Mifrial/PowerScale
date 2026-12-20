<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\ShowCardTableHandInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.showHand.
 */
final class ShowCardTableHandAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableToolsHttpService $cardTableToolsHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableToolsHttpService $cardTableToolsHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param ShowCardTableHandInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(ShowCardTableHandInput $input): array
    {
        return $this->cardTableToolsHttpService->showHand($input);
    }
}
