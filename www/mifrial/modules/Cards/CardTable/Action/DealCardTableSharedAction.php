<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\DealCardTableSharedInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.dealFromSharedDeck.
 */
final class DealCardTableSharedAction implements IActionHandler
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
     * @param DealCardTableSharedInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(DealCardTableSharedInput $input): array
    {
        return $this->cardTableHttpService->dealFromSharedDeck($input);
    }
}
