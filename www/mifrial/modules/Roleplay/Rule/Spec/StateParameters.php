<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StatePeriodicity;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Разбор схемы параметров состояния.
 */
final class StateParameters
{
    /**
     * Закрытые типы параметра.
     */
    private const TYPES = [
        'int',
        'bool',
        'string',
        'holder',
        'damage_type',
        'periodicity',
        'decay',
        'dimensional',
        'duration',
        'code',
    ];

    /**
     * Список параметров.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, StateParameter> Параметры.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function list(array $document): array
    {
        $parameters = [];
        foreach (SpecShape::list($document, 'parameters') as $row) {
            $parameters[] = self::one($row);
        }

        return $parameters;
    }

    /**
     * Один параметр.
     *
     * @param mixed $row Строка.
     *
     * @return StateParameter Параметр.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function one(mixed $row): StateParameter
    {
        $row = SpecShape::requireMap($row, 'parameters');
        $code = SpecShape::string($row, 'code');
        if ($code === '') {
            throw new RuleSpecShapeException('code');
        }

        $type = SpecShape::string($row, 'type');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuleSpecShapeException('type');
        }

        $hasDefault = array_key_exists('default', $row);
        $maxChoices = SpecShape::optionalInt($row, 'max_choices');
        if ($maxChoices !== null && $type !== 'code') {
            throw new RuleSpecShapeException('max_choices');
        }

        return new StateParameter(
            $code,
            $type,
            $hasDefault,
            $hasDefault ? self::defaultOf($type, $row['default']) : null,
            SpecShape::optionalInt($row, 'min'),
            SpecShape::optionalInt($row, 'max'),
            SpecShape::bool($row, 'required'),
            $maxChoices,
        );
    }

    /**
     * Дефолт по типу.
     *
     * @param string $type Тип.
     * @param mixed $value Значение.
     *
     * @return mixed Дефолт.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function defaultOf(string $type, mixed $value): mixed
    {
        if ($value === null) {
            if (in_array($type, ['holder', 'decay', 'duration', 'dimensional', 'code'], true)) {
                return null;
            }

            throw new RuleSpecShapeException('default');
        }

        return match ($type) {
            'int', 'duration' => is_int($value) ? $value : throw new RuleSpecShapeException('default'),
            'bool' => is_bool($value) ? $value : throw new RuleSpecShapeException('default'),
            'string', 'damage_type' => is_string($value) ? $value : throw new RuleSpecShapeException('default'),
            'holder' => self::holder($value),
            'periodicity' => self::periodicity(SpecShape::requireMap($value, 'default')),
            'decay' => StateDecayShapes::parse(SpecShape::requireMap($value, 'default')),
            'dimensional' => DimensionalNumbers::pair(SpecShape::requireMap($value, 'default'), 'default'),
            'code' => SpecShape::stringList(['default' => $value], 'default'),
            default => throw new RuleSpecShapeException('type'),
        };
    }

    /**
     * Держатель.
     *
     * @param mixed $value Значение.
     *
     * @return array{kind: string, id: int} Держатель.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function holder(mixed $value): array
    {
        $holder = SpecShape::requireMap($value, 'default');
        $kind = SpecShape::string($holder, 'kind');
        $id = SpecShape::int($holder, 'id');
        if ($kind === '' || $id < 1) {
            throw new RuleSpecShapeException('default');
        }

        return ['kind' => $kind, 'id' => $id];
    }

    /**
     * Периодичность из объекта.
     *
     * @param array<string, mixed> $row Объект.
     *
     * @return StatePeriodicity Периодичность.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function periodicity(array $row): StatePeriodicity
    {
        if (SpecShape::string($row, 'kind') !== 'literal') {
            throw new RuleSpecShapeException('kind');
        }

        $step = SpecShape::string($row, 'step');

        return new StatePeriodicity(SpecShape::int($row, 'value'), $step);
    }

    /**
     * Параметр по коду.
     *
     * @param array<int, StateParameter> $parameters Параметры.
     * @param string $code Код.
     *
     * @return StateParameter|null Параметр или null.
     */
    public static function find(array $parameters, string $code): ?StateParameter
    {
        foreach ($parameters as $parameter) {
            if ($parameter->getCode() === $code) {
                return $parameter;
            }
        }

        return null;
    }

    /**
     * Размерное значение дефолта.
     *
     * @param StateParameter $parameter Параметр.
     *
     * @return DimensionalNumber|null Число или null.
     */
    public static function dimensionalDefault(StateParameter $parameter): ?DimensionalNumber
    {
        $default = $parameter->getDefault();

        return $default instanceof DimensionalNumber ? $default : null;
    }
}
