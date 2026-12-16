<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Action;

use Mifrial\Cards\CardDeck\Dto\Action\DeactivateCardDeckInput;
use Mifrial\Cards\CardDeck\Service\CardDeckHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Мягкое выключение колоды.
 */
final class DeactivateCardDeckAction implements IActionHandler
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
     * @param DeactivateCardDeckInput $input JSON.
     *
     * @return null Результат.
     */
    public function handle(DeactivateCardDeckInput $input): null
    {
        return $this->cardDeckHttpService->deactivate($input);
    }
}
