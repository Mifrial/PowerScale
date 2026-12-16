<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Dto\Action\GetCardRulesetInput;
use Mifrial\Cards\Card\Service\CardRulesetAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Админское чтение системы правил.
 */
final class GetCardRulesetAction implements IActionHandler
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
     * Возвращает систему.
     *
     * @param GetCardRulesetInput $input JSON.
     *
     * @return array<string, mixed> RuleSetRecord.
     */
    public function handle(GetCardRulesetInput $input): array
    {
        return $this->cardRulesetAdminHttpService->get($input->id);
    }
}
