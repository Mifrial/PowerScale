<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\ShuffleCardTableDeckInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.shuffleDeck.
 */
final class ShuffleCardTableDeckAction implements IActionHandler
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
     * @param ShuffleCardTableDeckInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(ShuffleCardTableDeckInput $input): array
    {
        return $this->cardTableHttpService->shuffleDeck($input);
    }
}
