<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Exception;

use Throwable;

/**
 * Нет права на изменение чужой колоды.
 */
final class CardDeckDeniedException extends CardDeckException
{
    /**
     * Создаёт ошибку владения колодой.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Card deck access is denied',
        ?Throwable $previous = null,
    ) {
        parent::__construct('CARD_DECK_DENIED', $message, $previous);
    }
}
