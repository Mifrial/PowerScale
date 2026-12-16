<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\ConvertCardTableTokenInput;
use Mifrial\Cards\CardTable\Service\CardTableTokensHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.convertToken.
 */
final class ConvertCardTableTokenAction implements IActionHandler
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
     * @param ConvertCardTableTokenInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(ConvertCardTableTokenInput $input): array
    {
        return $this->cardTableHttpService->convertToken($input);
    }
}
