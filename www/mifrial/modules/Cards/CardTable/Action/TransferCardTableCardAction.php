<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\TransferCardTableCardInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.transferCard.
 */
final class TransferCardTableCardAction implements IActionHandler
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
     * @param TransferCardTableCardInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(TransferCardTableCardInput $input): array
    {
        return $this->cardTableHttpService->transferCard($input);
    }
}
