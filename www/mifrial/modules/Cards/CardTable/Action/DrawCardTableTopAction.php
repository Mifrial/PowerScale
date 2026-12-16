<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\DrawCardTableTopInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.drawTop.
 */
final class DrawCardTableTopAction implements IActionHandler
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
     * @param DrawCardTableTopInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(DrawCardTableTopInput $input): array
    {
        return $this->cardTableHttpService->drawTop($input);
    }
}
