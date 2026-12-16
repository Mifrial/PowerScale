<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\UpdateCardDeckInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Переименование колоды.
 */
final class UpdateCardDeckAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardDeckHttpService $cardDeckHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDeckHttpService $cardDeckHttpService,
    ) {
    }

    /**
     * Возвращает результат действия.
     *
     * @param UpdateCardDeckInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UpdateCardDeckInput $input): array
    {
        return $this->cardDeckHttpService->update($input);
    }
}
