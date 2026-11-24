<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\State\CharacteristicDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CheckDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DimensionalDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\FixedDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateDecay;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Разбор узла decay.
 */
final class StateDecayShapes
{
    /**
     * Затухание из объекта.
     *
     * @param array<string, mixed> $decay Объект.
     *
     * @return StateDecay Узел.
     *
     * @throws RuleSpecShapeException Если kind чужой.
     */
    public static function parse(array $decay): StateDecay
    {
        $kind = SpecShape::string($decay, 'kind');

        return match ($kind) {
            'fixed' => new FixedDecay(SpecShape::int($decay, 'value')),
            'dimensional' => new DimensionalDecay(
                new DimensionalNumber(SpecShape::int($decay, 'base'), SpecShape::int($decay, 'size')),
            ),
            'characteristic' => new CharacteristicDecay(
                SpecShape::string($decay, 'characteristic_code'),
                SpecShape::int($decay, 'modifier'),
            ),
            'check' => new CheckDecay(SpecShape::string($decay, 'characteristic_code')),
            default => throw new RuleSpecShapeException('decay'),
        };
    }

    /**
     * Затухание из ключа документа.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return StateDecay|null Узел или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function optional(array $row, string $key = 'decay'): ?StateDecay
    {
        $decay = SpecShape::object($row, $key);

        return $decay === null ? null : self::parse($decay);
    }
}
