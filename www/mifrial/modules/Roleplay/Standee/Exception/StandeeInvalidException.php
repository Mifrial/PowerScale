<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Exception;

use Throwable;

/**
 * Набор, кадр или параметр моделек недопустим.
 */
final class StandeeInvalidException extends StandeeException
{
    /**
     * Создаёт ошибку недопустимого входа.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Standee values are invalid',
        ?Throwable $previous = null,
    ) {
        parent::__construct('STANDEE_INVALID', $message, $previous);
    }
}
