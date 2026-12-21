<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Value;

use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;

/**
 * Ключ страницы: `route.name` вида `^[A-Za-z][A-Za-z0-9]*$`, 1..64.
 */
final class ThemePageKey
{
    /**
     * Создаёт проверенный ключ.
     *
     * @param string $pageKey Ключ страницы.
     *
     * @return void
     */
    private function __construct(
        private readonly string $pageKey,
    ) {
    }

    /**
     * Проверяет и собирает ключ страницы.
     *
     * @param string $pageKey Кандидат.
     *
     * @return self Ключ.
     *
     * @throws ThemeInvalidException Если формат или длина неверны.
     */
    public static function fromString(string $pageKey): self
    {
        if (
            strlen($pageKey) > ThemeLimits::PAGE_KEY_MAX_LENGTH
            || preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $pageKey) !== 1
        ) {
            throw new ThemeInvalidException('Theme page key is invalid');
        }

        return new self($pageKey);
    }

    /**
     * Пробует собрать ключ для чтения.
     *
     * @param string $pageKey Кандидат.
     *
     * @return self|null Ключ или null при неверном формате.
     */
    public static function tryFromString(string $pageKey): ?self
    {
        try {
            return self::fromString($pageKey);
        } catch (ThemeInvalidException) {
            return null;
        }
    }

    /**
     * Возвращает ключ.
     *
     * @return string Ключ страницы.
     */
    public function toString(): string
    {
        return $this->pageKey;
    }
}
