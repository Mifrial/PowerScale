<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Value;

use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;

/**
 * Название темы: обрезанная строка 1..255 символов UTF-8.
 */
final class ThemeTitle
{
    /**
     * Создаёт проверенное название.
     *
     * @param string $title Нормализованный текст.
     *
     * @return void
     */
    private function __construct(
        private readonly string $title,
    ) {
    }

    /**
     * Проверяет и собирает название.
     *
     * @param string $title Входной текст.
     *
     * @return self Название.
     *
     * @throws ThemeInvalidException Если пусто, длиннее лимита или не UTF-8.
     */
    public static function fromString(string $title): self
    {
        $normalizedTitle = trim($title);
        if (
            $normalizedTitle === ''
            || mb_check_encoding($normalizedTitle, 'UTF-8') === false
            || mb_strlen($normalizedTitle, 'UTF-8') > ThemeLimits::TITLE_MAX_LENGTH
        ) {
            throw new ThemeInvalidException('Theme title is invalid');
        }

        return new self($normalizedTitle);
    }

    /**
     * Возвращает нормализованное название.
     *
     * @return string Название.
     */
    public function toString(): string
    {
        return $this->title;
    }
}
