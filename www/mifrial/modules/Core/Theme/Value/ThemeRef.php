<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Value;

use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;

/**
 * Ссылка на тему: встроенный ключ или `user-<id>`.
 */
final class ThemeRef
{
    /**
     * Создаёт проверенную ссылку.
     *
     * @param string $value Каноническая строка.
     * @param int|null $userId Владелец пользовательской темы или null.
     *
     * @return void
     */
    private function __construct(
        private readonly string $value,
        private readonly ?int $userId,
    ) {
    }

    /**
     * Проверяет и собирает ссылку.
     *
     * @param string $value Кандидат.
     *
     * @return self Ссылка.
     *
     * @throws ThemeInvalidException Если формат неверен или id переполнен.
     */
    public static function fromString(string $value): self
    {
        if ($value === '' || strlen($value) > ThemeLimits::THEME_REF_MAX_LENGTH) {
            throw new ThemeInvalidException('Theme ref is invalid');
        }

        if (str_starts_with($value, 'user-')) {
            return new self($value, self::parseUserId($value));
        }

        if (preg_match('/^[a-z][a-z0-9-]*$/', $value) !== 1 || $value === 'system') {
            throw new ThemeInvalidException('Theme ref is invalid');
        }

        return new self($value, null);
    }

    /**
     * Пробует собрать ссылку для чтения.
     *
     * @param string $value Кандидат.
     *
     * @return self|null Ссылка или null при неверном формате.
     */
    public static function tryFromString(string $value): ?self
    {
        try {
            return self::fromString($value);
        } catch (ThemeInvalidException) {
            return null;
        }
    }

    /**
     * Возвращает каноническую строку.
     *
     * @return string Ссылка.
     */
    public function toString(): string
    {
        return $this->value;
    }

    /**
     * Пользовательская ли это тема.
     *
     * @return bool true для `user-<id>`.
     */
    public function isUser(): bool
    {
        return $this->userId !== null;
    }

    /**
     * Встроенная ли это тема.
     *
     * @return bool true для ключа реестра.
     */
    public function isBuiltIn(): bool
    {
        return $this->userId === null;
    }

    /**
     * Возвращает id владельца пользовательской темы.
     *
     * @return int|null Id или null для встроенной.
     */
    public function getUserId(): ?int
    {
        return $this->userId;
    }

    /**
     * Разбирает положительный id без ведущих нулей и переполнения.
     *
     * @param string $value `user-<id>`.
     *
     * @return int Id.
     *
     * @throws ThemeInvalidException Если id не положительный int.
     */
    private static function parseUserId(string $value): int
    {
        if (preg_match('/^user-[1-9][0-9]*$/', $value) !== 1) {
            throw new ThemeInvalidException('Theme user ref is invalid');
        }

        $userId = filter_var(substr($value, 5), FILTER_VALIDATE_INT);
        if (!is_int($userId) || $userId < 1) {
            throw new ThemeInvalidException('Theme user ref is invalid');
        }

        return $userId;
    }
}
