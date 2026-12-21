<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Exception;

use Throwable;

/**
 * Название темы уже занято в аккаунте.
 */
final class ThemeDuplicateException extends ThemeException
{
    /**
     * Создаёт ошибку дубля темы.
     *
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('THEME_DUPLICATE', 'Theme is duplicate', $previous);
    }
}
