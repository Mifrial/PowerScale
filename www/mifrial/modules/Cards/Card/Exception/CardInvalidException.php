<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Exception;

use Throwable;

/**
 * Недопустимое значение или операция карточной модели.
 */
final class CardInvalidException extends CardException
{
    /**
     * Создаёт ошибку недопустимого входа.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     * @param array<string, mixed> $details Дополнительные поля ошибки.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Card value is invalid',
        ?Throwable $previous = null,
        private readonly array $details = [],
    ) {
        parent::__construct('CARD_INVALID', $message, $previous);
    }

    /**
     * Дополнительные поля конверта ошибки.
     *
     * @return array<string, mixed> Детали.
     */
    public function getErrorDetails(): array
    {
        return $this->details;
    }
}
