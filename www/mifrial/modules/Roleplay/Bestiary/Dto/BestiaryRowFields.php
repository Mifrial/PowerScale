<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Чтение колонок нормализованной строки для DTO бестиария.
 */
final class BestiaryRowFields
{
    /**
     * Обязательное целое.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return int Значение.
     *
     * @throws BestiaryInvalidException Если колонки нет или она не int.
     */
    public static function int(array $fields, string $key, string $message): int
    {
        $value = $fields[$key] ?? null;
        if (!is_int($value)) {
            throw new BestiaryInvalidException($message);
        }

        return $value;
    }

    /**
     * Целое или null.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return int|null Значение или null.
     *
     * @throws BestiaryInvalidException Если значение не int и не null.
     */
    public static function nullableInt(array $fields, string $key, string $message): ?int
    {
        if (($fields[$key] ?? null) === null) {
            return null;
        }

        return self::int($fields, $key, $message);
    }

    /**
     * Непустая строка.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return string Значение.
     *
     * @throws BestiaryInvalidException Если колонки нет, она не string или пустая.
     */
    public static function nonEmptyString(array $fields, string $key, string $message): string
    {
        $value = $fields[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new BestiaryInvalidException($message);
        }

        return $value;
    }

    /**
     * Строка или null.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return string|null Значение или null.
     *
     * @throws BestiaryInvalidException Если значение не string и не null.
     */
    public static function nullableString(array $fields, string $key, string $message): ?string
    {
        $value = $fields[$key] ?? null;
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new BestiaryInvalidException($message);
        }

        return $value;
    }

    /**
     * Произвольная строка (включая пустую).
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return string Значение.
     *
     * @throws BestiaryInvalidException Если колонки нет или она не string.
     */
    public static function string(array $fields, string $key, string $message): string
    {
        $value = $fields[$key] ?? null;
        if (!is_string($value)) {
            throw new BestiaryInvalidException($message);
        }

        return $value;
    }

    /**
     * Логическое значение.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return bool Значение.
     *
     * @throws BestiaryInvalidException Если колонки нет или она не bool.
     */
    public static function bool(array $fields, string $key, string $message): bool
    {
        $value = $fields[$key] ?? null;
        if (!is_bool($value)) {
            throw new BestiaryInvalidException($message);
        }

        return $value;
    }

    /**
     * Обязательный JSON-объект.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return array<string, mixed> Объект.
     *
     * @throws BestiaryInvalidException Если колонки нет или она не объект.
     */
    public static function assoc(array $fields, string $key, string $message): array
    {
        $value = $fields[$key] ?? null;
        if (!is_array($value) || array_is_list($value)) {
            throw new BestiaryInvalidException($message);
        }

        return $value;
    }

    /**
     * JSON-объект или null.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return array<string, mixed>|null Объект или null.
     *
     * @throws BestiaryInvalidException Если значение не объект и не null.
     */
    public static function nullableAssoc(array $fields, string $key, string $message): ?array
    {
        if (($fields[$key] ?? null) === null) {
            return null;
        }

        return self::assoc($fields, $key, $message);
    }
}
