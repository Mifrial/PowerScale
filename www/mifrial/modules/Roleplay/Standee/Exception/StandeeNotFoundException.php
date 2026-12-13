<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Exception;

use Throwable;

/**
 * Набор моделек не найден.
 */
final class StandeeNotFoundException extends StandeeException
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
        string $message = 'Standee pack was not found',
        ?Throwable $previous = null,
    ) {
        parent::__construct('STANDEE_NOT_FOUND', $message, $previous);
    }
}
