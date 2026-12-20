<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\ResolveCardTableOfferClaimInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.resolveOfferClaim.
 */
final class ResolveCardTableOfferClaimAction implements IActionHandler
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
     * @param ResolveCardTableOfferClaimInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(ResolveCardTableOfferClaimInput $input): array
    {
        return $this->cardTableToolsHttpService->resolveOfferClaim($input);
    }
}
