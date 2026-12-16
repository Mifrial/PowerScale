<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Dto\Action\CreateCardRulesetInput;
use Mifrial\Cards\Card\Service\CardRulesetAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Создание системы правил.
 */
final class CreateCardRulesetAction implements IActionHandler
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
     * Создаёт систему.
     *
     * @param CreateCardRulesetInput $input JSON.
     *
     * @return array<string, mixed> RuleSetRecord.
     */
    public function handle(CreateCardRulesetInput $input): array
    {
        return $this->cardRulesetAdminHttpService->create($input->manifest);
    }
}
