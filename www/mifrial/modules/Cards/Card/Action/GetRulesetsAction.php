<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Action;

use Mifrial\Cards\Card\Service\CardHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичный список активных систем правил.
 */
final class GetRulesetsAction implements IActionHandler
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
     * Возвращает системы правил.
     *
     * @return array<int, array<string, mixed>> Системы правил.
     */
    public function handle(): array
    {
        return $this->cardHttpService->getRulesets();
    }
}
