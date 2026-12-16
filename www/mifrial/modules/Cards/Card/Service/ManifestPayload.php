<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Примитивы проверки формы и значений манифеста.
 */
final class ManifestPayload
{
    /**
     * Проверяет JSON-объект (ассоциативный массив).
     *
     * @param mixed $value Кандидат.
     * @param string $label Путь для сообщения.
     *
     * @return array<string, mixed> Объект.
     *
     * @throws RuleSetManifestInvalidException Если значение не объект.
     */
    public static function requireMap(mixed $value, string $label): array
    {
        if (!is_array($value) || array_is_list($value)) {
            self::invalid($label . ' must be an object');
        }

        return $value;
    }

    /**
     * Проверяет точный набор ключей объекта.
     *
     * @param array<string, mixed> $map Объект.
     * @param array<int, string> $allowed Допустимые ключи.
     * @param array<int, string> $required Обязательные ключи.
     * @param string $label Путь для сообщения.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если ключ лишний или отсутствует.
     */
    public static function assertExactKeys(array $map, array $allowed, array $required, string $label): void
    {
        foreach (array_keys($map) as $key) {
            if (!in_array($key, $allowed, true)) {
                self::invalid($label . ' has unknown key: ' . (string) $key);
            }
        }

        foreach ($required as $key) {
            if (!array_key_exists($key, $map)) {
                self::invalid($label . ' is missing key: ' . $key);
            }
        }
    }

    /**
     * Проверяет список с границами количества.
     *
     * @param mixed $value Кандидат.
     * @param string $label Путь для сообщения.
     * @param int $minCount Минимум элементов.
     * @param int $maxCount Максимум элементов.
     *
     * @return array<int, mixed> Список.
     *
     * @throws RuleSetManifestInvalidException Если это не список или нарушены границы.
     */
    public static function requireList(mixed $value, string $label, int $minCount, int $maxCount): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) < $minCount || count($value) > $maxCount) {
            self::invalid($label . ' must be a list within limits');
        }

        return $value;
    }

    /**
     * Читает обрезанную непустую строку в пределах длины.
     *
     * @param array<string, mixed> $map Объект.
     * @param string $key Ключ.
     * @param string $label Путь для сообщения.
     * @param int $maxLength Максимум символов.
     *
     * @return string Строка без краёв.
     *
     * @throws RuleSetManifestInvalidException Если значение не строка или пусто.
     */
    public static function requireString(array $map, string $key, string $label, int $maxLength): string
    {
        $value = $map[$key] ?? null;
        if (!is_string($value)) {
            self::invalid($label . '.' . $key . ' must be a string');
        }

        $trimmed = trim($value);
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            self::invalid($label . '.' . $key . ' is empty or too long');
        }

        return $trimmed;
    }

    /**
     * Читает код по шаблону манифеста.
     *
     * @param array<string, mixed> $map Объект.
     * @param string $key Ключ кода.
     * @param string $label Путь для сообщения.
     *
     * @return string Код.
     *
     * @throws RuleSetManifestInvalidException Если код не соответствует шаблону.
     */
    public static function requireCode(array $map, string $key, string $label): string
    {
        $code = self::requireString($map, $key, $label, RuleSetManifestSchema::MAX_CODE_LENGTH);
        if (preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $code) !== 1) {
            self::invalid($label . '.' . $key . ' has an invalid code');
        }

        return $code;
    }

    /**
     * Читает значение из конечного списка.
     *
     * @param array<string, mixed> $map Объект.
     * @param string $key Ключ.
     * @param array<int, string> $allowed Допустимые значения.
     * @param string $label Путь для сообщения.
     *
     * @return string Значение.
     *
     * @throws RuleSetManifestInvalidException Если значение не из списка.
     */
    public static function requireEnum(array $map, string $key, array $allowed, string $label): string
    {
        $value = $map[$key] ?? null;
        if (!is_string($value)) {
            self::invalid($label . '.' . $key . ' must be a string');
        }

        $trimmed = trim($value);
        if (!in_array($trimmed, $allowed, true)) {
            self::invalid($label . '.' . $key . ' has an unsupported value');
        }

        return $trimmed;
    }

    /**
     * Читает обязательный bool.
     *
     * @param array<string, mixed> $map Объект.
     * @param string $key Ключ.
     * @param string $label Путь для сообщения.
     *
     * @return bool Значение.
     *
     * @throws RuleSetManifestInvalidException Если значение не bool.
     */
    public static function requireBool(array $map, string $key, string $label): bool
    {
        $value = $map[$key] ?? null;
        if (!is_bool($value)) {
            self::invalid($label . '.' . $key . ' must be a bool');
        }

        return $value;
    }

    /**
     * Читает необязательный bool со значением по умолчанию.
     *
     * @param array<string, mixed> $map Объект.
     * @param string $key Ключ.
     * @param bool $default Значение при отсутствии ключа.
     * @param string $label Путь для сообщения.
     *
     * @return bool Значение.
     *
     * @throws RuleSetManifestInvalidException Если значение не bool.
     */
    public static function optionalBool(array $map, string $key, bool $default, string $label): bool
    {
        if (!array_key_exists($key, $map)) {
            return $default;
        }

        $value = $map[$key];
        if (!is_bool($value)) {
            self::invalid($label . '.' . $key . ' must be a bool');
        }

        return $value;
    }

    /**
     * Читает обязательное целое в границах.
     *
     * @param array<string, mixed> $map Объект.
     * @param string $key Ключ.
     * @param string $label Путь для сообщения.
     * @param int $min Минимум.
     * @param int $max Максимум.
     *
     * @return int Целое.
     *
     * @throws RuleSetManifestInvalidException Если значение не int или вне границ.
     */
    public static function requireInt(array $map, string $key, string $label, int $min, int $max): int
    {
        $value = $map[$key] ?? null;
        if (!is_int($value) || $value < $min || $value > $max) {
            self::invalid($label . '.' . $key . ' is not an int within bounds');
        }

        return $value;
    }

    /**
     * Бросает ошибку манифеста.
     *
     * @param string $message Текст ошибки.
     *
     * @return never
     *
     * @throws RuleSetManifestInvalidException Всегда.
     */
    private static function invalid(string $message): never
    {
        throw new RuleSetManifestInvalidException($message);
    }
}
