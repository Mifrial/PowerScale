<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Dto\Action\SetCardRulesetActiveInput;
use Mifrial\Cards\Card\Service\CardRulesetAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Мягкое включение/выключение системы правил.
 */
final class SetCardRulesetActiveAction implements IActionHandler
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
     * Меняет активность.
     *
     * @param SetCardRulesetActiveInput $input JSON.
     *
     * @return array<string, mixed> RuleSetRecord.
     */
    public function handle(SetCardRulesetActiveInput $input): array
    {
        return $this->cardRulesetAdminHttpService->setActive($input->id, $input->active);
    }
}
