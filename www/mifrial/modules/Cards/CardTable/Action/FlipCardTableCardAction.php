<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\FlipCardTableCardInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.flipCard.
 */
final class FlipCardTableCardAction implements IActionHandler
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
     * @param FlipCardTableCardInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(FlipCardTableCardInput $input): array
    {
        return $this->cardTableHttpService->flipCard($input);
    }
}
