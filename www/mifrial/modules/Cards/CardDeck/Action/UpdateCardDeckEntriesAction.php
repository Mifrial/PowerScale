<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\UpdateCardDeckEntriesInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Замена состава колоды.
 */
final class UpdateCardDeckEntriesAction implements IActionHandler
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
     * @param UpdateCardDeckEntriesInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UpdateCardDeckEntriesInput $input): array
    {
        return $this->cardDeckHttpService->updateEntries($input);
    }
}
