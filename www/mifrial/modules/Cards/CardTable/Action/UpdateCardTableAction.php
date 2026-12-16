<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\UpdateCardTableInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.update.
 */
final class UpdateCardTableAction implements IActionHandler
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
     * @param UpdateCardTableInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UpdateCardTableInput $input): array
    {
        return $this->cardTableHttpService->update($input);
    }
}
