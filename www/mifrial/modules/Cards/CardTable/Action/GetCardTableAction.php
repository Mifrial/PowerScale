<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\GetCardTableInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.get.
 */
final class GetCardTableAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param GetCardTableInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(GetCardTableInput $input): array
    {
        return $this->cardTableHttpService->get($input);
    }
}
