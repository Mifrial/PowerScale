<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\RotateCardTableCardInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.rotateCard.
 */
final class RotateCardTableCardAction implements IActionHandler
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
     * @param RotateCardTableCardInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(RotateCardTableCardInput $input): array
    {
        return $this->cardTableHttpService->rotateCard($input);
    }
}
