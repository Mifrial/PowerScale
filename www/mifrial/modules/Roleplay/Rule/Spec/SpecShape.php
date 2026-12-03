<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Фасад чтения формы: по методу на тип значения, дробить нечего.

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Чтение одного ключа документа: нет ключа — пустое значение, чужая форма — отказ.
 */
final class SpecShape
{
    /**
     * Список. Нет ключа или null — пустой список.
     *
     * @param array<string|int, mixed>|JsonObject $document Документ.
     * @param string $key Ключ.
     *
     * @return array<int|string, mixed> Список.
     *
     * @throws RuleSpecShapeException Если ключ не список.
     */
    public static function list(array|JsonObject $document, string $key): array
    {
        $value = self::optional($document, $key);
        if ($value === null) {
            return [];
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw new RuleSpecShapeException($key);
        }

        $items = [];
        foreach ($value as $item) {
            $items[] = $item instanceof JsonObject ? $item->getMembers() : $item;
        }

        return $items;
    }

    /**
     * Объект. Нет ключа или null — null.
     *
     * @param array<string|int, mixed>|JsonObject $document Документ.
     * @param string $key Ключ.
     *
     * @return array<string, mixed>|null Объект или null.
     *
     * @throws RuleSpecShapeException Если ключ не объект.
     */
    public static function object(array|JsonObject $document, string $key): ?array
    {
        $value = self::optional($document, $key);
        if ($value === null) {
            return null;
        }

        return self::requireMap($value, $key);
    }

    /**
     * JSON-объект или PHP-словарь. Список — отказ.
     *
     * @param mixed $value Узел.
     * @param string $key Ключ формы.
     *
     * @return array<string|int, mixed> Поля.
     *
     * @throws RuleSpecShapeException Если не объект.
     */
    public static function requireMap(mixed $value, string $key): array
    {
        if ($value instanceof JsonObject) {
            return $value->getMembers();
        }

        if (!is_array($value)) {
            throw new RuleSpecShapeException($key);
        }

        if ($value === []) {
            return [];
        }

        if (array_is_list($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Строка. Нет ключа — пустая строка.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return string Значение.
     *
     * @throws RuleSpecShapeException Если ключ не строка.
     */
    public static function string(array|JsonObject $document, string $key): string
    {
        $value = self::optional($document, $key);
        if ($value === null) {
            return '';
        }

        if (!is_string($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Строка или null. Нет ключа — null.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return string|null Значение.
     *
     * @throws RuleSpecShapeException Если ключ не строка.
     */
    public static function optionalString(array|JsonObject $document, string $key): ?string
    {
        if (!self::present($document, $key)) {
            return null;
        }

        $value = $document[$key];
        if (!is_string($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Целое. Нет ключа — 0.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return int Значение.
     *
     * @throws RuleSpecShapeException Если ключ не int.
     */
    public static function int(array|JsonObject $document, string $key): int
    {
        $value = self::optional($document, $key);
        if ($value === null) {
            return 0;
        }

        if (!is_int($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Целое или null.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return int|null Значение.
     *
     * @throws RuleSpecShapeException Если ключ не int.
     */
    public static function optionalInt(array|JsonObject $document, string $key): ?int
    {
        if (!self::present($document, $key)) {
            return null;
        }

        $value = $document[$key];
        if (!is_int($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Bool. Нет ключа — false.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return bool Значение.
     *
     * @throws RuleSpecShapeException Если ключ не bool.
     */
    public static function bool(array|JsonObject $document, string $key): bool
    {
        $value = self::optional($document, $key);
        if ($value === null) {
            return false;
        }

        if (!is_bool($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Bool с явным дефолтом. Нет ключа — дефолт.
     *
     * @param array<string|int, mixed>|JsonObject $document Документ.
     * @param string $key Ключ.
     * @param bool $default Значение без ключа.
     *
     * @return bool Значение.
     *
     * @throws RuleSpecShapeException Если ключ не bool.
     */
    public static function boolOr(array|JsonObject $document, string $key, bool $default): bool
    {
        if (!self::present($document, $key)) {
            return $default;
        }

        $value = $document[$key];
        if (!is_bool($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Int с явным дефолтом. Нет ключа — дефолт.
     *
     * @param array<string|int, mixed>|JsonObject $document Документ.
     * @param string $key Ключ.
     * @param int $default Значение без ключа.
     *
     * @return int Значение.
     *
     * @throws RuleSpecShapeException Если ключ не int.
     */
    public static function intOr(array|JsonObject $document, string $key, int $default): int
    {
        if (!self::present($document, $key)) {
            return $default;
        }

        $value = $document[$key];
        if (!is_int($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Ключ есть и значение не null.
     *
     * @param array<string|int, mixed>|JsonObject $document Документ.
     * @param string $key Ключ.
     *
     * @return bool true, если значение задано.
     */
    public static function has(array|JsonObject $document, string $key): bool
    {
        return self::present($document, $key);
    }

    /**
     * Ключ есть, даже если значение null. Нужен для полей с тройным состоянием.
     *
     * @param array<string|int, mixed>|JsonObject $document Документ.
     * @param string $key Ключ.
     *
     * @return bool true, если ключ задан.
     */
    public static function defined(array|JsonObject $document, string $key): bool
    {
        if ($document instanceof JsonObject) {
            return $document->offsetExists($key);
        }

        return array_key_exists($key, $document);
    }

    /**
     * Число int или float. Нет ключа — 0.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return int|float Значение.
     *
     * @throws RuleSpecShapeException Если ключ не число.
     */
    public static function number(array|JsonObject $document, string $key): int|float
    {
        $value = self::optional($document, $key);
        if ($value === null) {
            return 0;
        }

        if (!is_int($value) && !is_float($value)) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Список строк. Нет ключа — пустой список.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return array<int, string> Строки.
     *
     * @throws RuleSpecShapeException Если элемент не строка.
     */
    public static function stringList(array|JsonObject $document, string $key): array
    {
        $codes = [];
        foreach (self::list($document, $key) as $value) {
            if (!is_string($value)) {
                throw new RuleSpecShapeException($key);
            }

            $codes[] = $value;
        }

        return $codes;
    }

    /**
     * Карта строк: ключи и значения — непустые строки. Нет ключа — пустая карта.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return array<string, string> Карта.
     *
     * @throws RuleSpecShapeException Если ключ или значение не строка.
     */
    public static function stringMap(array|JsonObject $document, string $key): array
    {
        $map = self::object($document, $key) ?? [];
        $values = [];
        foreach ($map as $mapKey => $value) {
            if ($mapKey === '' || !is_string($value) || $value === '') {
                throw new RuleSpecShapeException($key);
            }

            $values[$mapKey] = $value;
        }

        return $values;
    }

    /**
     * Список целых. Нет ключа — пустой список.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return array<int, int> Числа.
     *
     * @throws RuleSpecShapeException Если элемент не int.
     */
    public static function intList(array|JsonObject $document, string $key): array
    {
        $numbers = [];
        foreach (self::list($document, $key) as $value) {
            if (!is_int($value)) {
                throw new RuleSpecShapeException($key);
            }

            $numbers[] = $value;
        }

        return $numbers;
    }

    /**
     * Ключ есть и значение не null.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return bool true, если значение задано.
     */
    private static function present(array|JsonObject $document, string $key): bool
    {
        if ($document instanceof JsonObject) {
            return $document->offsetExists($key) && $document[$key] !== null;
        }

        return array_key_exists($key, $document) && $document[$key] !== null;
    }

    /**
     * Значение ключа или null, если ключа нет.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return mixed Значение или null.
     */
    private static function optional(array|JsonObject $document, string $key): mixed
    {
        if (!self::present($document, $key)) {
            return null;
        }

        return $document[$key];
    }
}
