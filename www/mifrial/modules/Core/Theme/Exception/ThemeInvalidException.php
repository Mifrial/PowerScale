<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Exception;

use Throwable;

/**
 * Значение или инвариант темы недопустим.
 */
final class ThemeInvalidException extends ThemeException
{
    /**
     * Создаёт ошибку значений темы.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Theme values are invalid',
        ?Throwable $previous = null,
    ) {
        parent::__construct('THEME_INVALID', $message, $previous);
    }
}
