<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Exception;

use Throwable;

/**
 * Строка карточной модели не найдена.
 */
final class CardNotFoundException extends CardException
{
    /**
     * Создаёт ошибку отсутствия строки.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Card record was not found',
        ?Throwable $previous = null,
    ) {
        parent::__construct('CARD_NOT_FOUND', $message, $previous);
    }
}
