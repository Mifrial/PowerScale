<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\UpdateCardSetInput;
use Mifrial\Cards\CardSet\Service\CardSetHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Правка набора.
 */
final class UpdateCardSetAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardSetHttpService $cardSetHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardSetHttpService $cardSetHttpService,
    ) {
    }

    /**
     * Возвращает набор.
     *
     * @param UpdateCardSetInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UpdateCardSetInput $input): array
    {
        return $this->cardSetHttpService->update($input);
    }
}
