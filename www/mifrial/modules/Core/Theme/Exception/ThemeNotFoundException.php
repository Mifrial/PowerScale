<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Exception;

use Throwable;

/**
 * Тема не найдена или недоступна актору.
 */
final class ThemeNotFoundException extends ThemeException
{
    /**
     * Создаёт ошибку отсутствия темы.
     *
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('THEME_NOT_FOUND', 'Theme was not found', $previous);
    }
}
