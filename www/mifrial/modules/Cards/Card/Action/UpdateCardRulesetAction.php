<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Dto\Action\UpdateCardRulesetInput;
use Mifrial\Cards\Card\Service\CardRulesetAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Правка системы правил.
 */
final class UpdateCardRulesetAction implements IActionHandler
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
     * Обновляет систему.
     *
     * @param UpdateCardRulesetInput $input JSON.
     *
     * @return array<string, mixed> RuleSetRecord.
     */
    public function handle(UpdateCardRulesetInput $input): array
    {
        return $this->cardRulesetAdminHttpService->update($input->id, $input->manifest);
    }
}
