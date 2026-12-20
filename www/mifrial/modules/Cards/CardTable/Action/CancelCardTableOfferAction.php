<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\CancelCardTableOfferInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.cancelOffer.
 */
final class CancelCardTableOfferAction implements IActionHandler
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
     * @param CancelCardTableOfferInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(CancelCardTableOfferInput $input): array
    {
        return $this->cardTableToolsHttpService->cancelOffer($input);
    }
}
