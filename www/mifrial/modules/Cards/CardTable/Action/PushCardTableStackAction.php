<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\PushCardTableStackInput;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.pushToStack.
 */
final class PushCardTableStackAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableFlowHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableFlowHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param PushCardTableStackInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(PushCardTableStackInput $input): array
    {
        return $this->cardTableHttpService->pushToStack($input);
    }
}
