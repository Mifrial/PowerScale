<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Dto\Action\GetRulesetByCodeInput;
use Mifrial\Cards\Card\Service\CardHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичное чтение манифеста системы правил по коду.
 */
final class GetRulesetByCodeAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardHttpService $cardHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardHttpService $cardHttpService,
    ) {
    }

    /**
     * Возвращает манифест по коду.
     *
     * @param GetRulesetByCodeInput $input JSON.
     *
     * @return array<string, mixed> RuleSetRecord.
     */
    public function handle(GetRulesetByCodeInput $input): array
    {
        return $this->cardHttpService->getRulesetByCode($input->code);
    }
}
