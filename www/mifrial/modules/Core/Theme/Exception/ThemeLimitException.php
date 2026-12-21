<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Exception;

use Throwable;

/**
 * Достигнут лимит пользовательских тем аккаунта.
 */
final class ThemeLimitException extends ThemeException
{
    /**
     * Создаёт ошибку лимита тем.
     *
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('THEME_LIMIT', 'Theme limit is reached', $previous);
    }
}
