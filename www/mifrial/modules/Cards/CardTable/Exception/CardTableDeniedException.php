<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Exception;

use Throwable;

/**
 * Нет права на действие со столом, стулом, зоной или картой.
 */
final class CardTableDeniedException extends CardTableException
{
    /**
     * Создаёт ошибку доступа.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     * @param array<string, mixed> $details Дополнительные поля.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Card table access is denied',
        ?Throwable $previous = null,
        private readonly array $details = [],
    ) {
        parent::__construct('CARD_TABLE_DENIED', $message, $previous);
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
