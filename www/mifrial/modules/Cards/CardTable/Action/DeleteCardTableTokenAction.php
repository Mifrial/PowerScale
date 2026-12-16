<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\DeleteCardTableTokenInput;
use Mifrial\Cards\CardTable\Service\CardTableTokensHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.deleteToken.
 */
final class DeleteCardTableTokenAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableTokensHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableTokensHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param DeleteCardTableTokenInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(DeleteCardTableTokenInput $input): array
    {
        return $this->cardTableHttpService->deleteToken($input);
    }
}
