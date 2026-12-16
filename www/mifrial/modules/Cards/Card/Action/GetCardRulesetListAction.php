<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Service\CardRulesetAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Админский список систем правил.
 */
final class GetCardRulesetListAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardRulesetAdminHttpService $cardRulesetAdminHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardRulesetAdminHttpService $cardRulesetAdminHttpService,
    ) {
    }

    /**
     * Возвращает список систем.
     *
     * @return array<int, array<string, mixed>> RuleSetRecord[].
     */
    public function handle(): array
    {
        return $this->cardRulesetAdminHttpService->getList();
    }
}
