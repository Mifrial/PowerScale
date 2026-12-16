<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Exception;

use Throwable;

/**
 * Нет права на изменение чужого набора или карты.
 */
final class CardSetDeniedException extends CardSetException
{
    /**
     * Создаёт ошибку владения набором.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Card set access is denied',
        ?Throwable $previous = null,
    ) {
        parent::__construct('CARD_SET_DENIED', $message, $previous);
    }
}
