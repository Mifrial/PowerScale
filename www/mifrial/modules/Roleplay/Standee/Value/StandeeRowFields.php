<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Value;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;

/**
 * Чтение колонок нормализованной строки для DTO.
 */
final class StandeeRowFields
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
     * @throws StandeeInvalidException Если колонки нет или она не int.
     */
    public static function int(array $fields, string $key, string $message): int
    {
        $value = $fields[$key] ?? null;
        if (!is_int($value)) {
            throw new StandeeInvalidException($message);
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
     * @throws StandeeInvalidException Если значение не int и не null.
     */
    public static function nullableInt(array $fields, string $key, string $message): ?int
    {
        if (($fields[$key] ?? null) === null) {
            return null;
        }

        return self::int($fields, $key, $message);
    }

    /**
     * Обязательная строка.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return string Значение.
     *
     * @throws StandeeInvalidException Если колонки нет или она не string.
     */
    public static function string(array $fields, string $key, string $message): string
    {
        $value = $fields[$key] ?? null;
        if (!is_string($value)) {
            throw new StandeeInvalidException($message);
        }

        return $value;
    }

    /**
     * Обязательный bool.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return bool Значение.
     *
     * @throws StandeeInvalidException Если колонки нет или она не bool.
     */
    public static function bool(array $fields, string $key, string $message): bool
    {
        $value = $fields[$key] ?? null;
        if (!is_bool($value)) {
            throw new StandeeInvalidException($message);
        }

        return $value;
    }

    /**
     * Обязательный JSON-массив.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return array<string, mixed> Значение.
     *
     * @throws StandeeInvalidException Если колонки нет или она не массив.
     */
    public static function array(array $fields, string $key, string $message): array
    {
        $value = $fields[$key] ?? null;
        if (!is_array($value)) {
            throw new StandeeInvalidException($message);
        }

        return $value;
    }

    /**
     * Массив или пустой массив.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return array<string, mixed> Значение.
     *
     * @throws StandeeInvalidException Если значение не массив и не null.
     */
    public static function optionalArray(array $fields, string $key, string $message): array
    {
        if (($fields[$key] ?? null) === null) {
            return [];
        }

        return self::array($fields, $key, $message);
    }

    /**
     * Обязательный момент.
     *
     * @param array<string, mixed> $fields Колонки.
     * @param string $key Колонка.
     * @param string $message Текст ошибки.
     *
     * @return DateTime Значение.
     *
     * @throws StandeeInvalidException Если колонки нет или она не DateTime.
     */
    public static function dateTime(array $fields, string $key, string $message): DateTime
    {
        $value = $fields[$key] ?? null;
        if (!$value instanceof DateTime) {
            throw new StandeeInvalidException($message);
        }

        return $value;
    }
}
