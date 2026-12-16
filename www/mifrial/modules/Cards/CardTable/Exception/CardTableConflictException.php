<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Exception;

use Throwable;

/**
 * Конфликт версии стола при оптимистичной команде.
 */
final class CardTableConflictException extends CardTableException
{
    /**
     * Создаёт конфликт версий.
     *
     * @param int $expectedVersion Ожидаемая версия.
     * @param int $actualVersion Актуальная версия.
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        private readonly int $expectedVersion,
        private readonly int $actualVersion,
        string $message = 'Card table version conflict',
        ?Throwable $previous = null,
    ) {
        parent::__construct('CARD_CONFLICT', $message, $previous);
    }

    /**
     * Версии в конверте ошибки.
     *
     * @return array{expectedVersion: int, actualVersion: int} Версии.
     */
    public function getErrorDetails(): array
    {
        return [
            'expectedVersion' => $this->expectedVersion,
            'actualVersion' => $this->actualVersion,
        ];
    }
}
