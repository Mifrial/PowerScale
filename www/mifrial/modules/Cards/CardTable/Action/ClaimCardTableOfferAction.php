<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\ClaimCardTableOfferInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.claimOffer.
 */
final class ClaimCardTableOfferAction implements IActionHandler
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
     * @param ClaimCardTableOfferInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(ClaimCardTableOfferInput $input): array
    {
        return $this->cardTableToolsHttpService->claimOffer($input);
    }
}
