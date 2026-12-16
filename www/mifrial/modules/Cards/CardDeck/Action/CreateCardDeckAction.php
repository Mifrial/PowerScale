<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\CreateCardDeckInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Создание колоды.
 */
final class CreateCardDeckAction implements IActionHandler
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
     * @param CreateCardDeckInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(CreateCardDeckInput $input): array
    {
        return $this->cardDeckHttpService->create($input);
    }
}
