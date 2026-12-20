<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\CancelCardTableOffersInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.cancelOffers.
 */
final class CancelCardTableOffersAction implements IActionHandler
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
     * @param CancelCardTableOffersInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(CancelCardTableOffersInput $input): array
    {
        return $this->cardTableToolsHttpService->cancelOffers($input);
    }
}
