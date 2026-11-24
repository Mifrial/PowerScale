<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Service;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\GteCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\ScalarCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\StatePresentCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\AddScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ClampScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\FloorDivScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\IfScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\MaxScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\MinScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\MultiplyScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\StateFieldScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\StateTotalScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\SubtractScalar;

/**
 * Коды состояний, которые читает скалярная формула.
 *
 * Нужен графу тиков и проверкам публикации: `state_field` без кода — чтение
 * текущей строки и ссылкой на другое состояние не является.
 */
final class ScalarStateReferences
{
    /**
     * Коды состояний формулы.
     *
     * @param ScalarFormula $node Узел.
     *
     * @return array<int, string> Коды без повторов.
     */
    public static function codes(ScalarFormula $node): array
    {
        return array_values(array_unique(self::walk($node)));
    }

    /**
     * Обход узла.
     *
     * @param ScalarFormula $node Узел.
     *
     * @return array<int, string> Коды.
     */
    private static function walk(ScalarFormula $node): array
    {
        if ($node instanceof StateFieldScalar) {
            return $node->getStateCode() === null ? [] : [$node->getStateCode()];
        }

        if ($node instanceof StateTotalScalar) {
            return [$node->getStateCode()];
        }

        if (
            $node instanceof AddScalar
            || $node instanceof SubtractScalar
            || $node instanceof MultiplyScalar
            || $node instanceof MinScalar
            || $node instanceof MaxScalar
        ) {
            return self::items($node->getItems());
        }

        if ($node instanceof FloorDivScalar) {
            return [...self::walk($node->getDividend()), ...self::walk($node->getDivisor())];
        }

        if ($node instanceof ClampScalar) {
            $codes = self::walk($node->getValue());
            if ($node->getMin() !== null) {
                $codes = [...$codes, ...self::walk($node->getMin())];
            }

            if ($node->getMax() !== null) {
                $codes = [...$codes, ...self::walk($node->getMax())];
            }

            return $codes;
        }

        if ($node instanceof IfScalar) {
            $codes = [
                ...self::condition($node->getCondition()),
                ...self::walk($node->getThen()),
                ...self::walk($node->getElse()),
            ];

            return $codes;
        }

        return [];
    }

    /**
     * Обход списка.
     *
     * @param array<int, ScalarFormula> $items Узлы.
     *
     * @return array<int, string> Коды.
     */
    private static function items(array $items): array
    {
        $codes = [];
        foreach ($items as $item) {
            $codes = [...$codes, ...self::walk($item)];
        }

        return $codes;
    }

    /**
     * Обход условия.
     *
     * @param ScalarCondition $condition Условие.
     *
     * @return array<int, string> Коды.
     */
    private static function condition(ScalarCondition $condition): array
    {
        if ($condition instanceof StatePresentCondition) {
            return [$condition->getStateCode()];
        }

        if ($condition instanceof GteCondition) {
            return [
                ...self::walk($condition->getLeft()),
                ...self::walk($condition->getRight()),
            ];
        }

        return [];
    }
}
