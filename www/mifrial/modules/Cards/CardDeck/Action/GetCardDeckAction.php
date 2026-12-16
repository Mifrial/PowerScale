<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\GetCardDeckInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичное чтение колоды.
 */
final class GetCardDeckAction implements IActionHandler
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
     * @param GetCardDeckInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(GetCardDeckInput $input): array
    {
        return $this->cardDeckHttpService->get($input);
    }
}
