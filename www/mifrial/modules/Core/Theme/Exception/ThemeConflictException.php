<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Exception;

use Throwable;

/**
 * Upsert не удался после нескольких попыток из-за гонки.
 */
final class ThemeConflictException extends ThemeException
{
    /**
     * Создаёт ошибку конфликта записи.
     *
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('THEME_CONFLICT', 'Theme write conflict', $previous);
    }
}
