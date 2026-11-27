<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\ChosenAmount;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\TurnAmount;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Количество ресурса в цене действия или шага процесса.
 *
 * Формы:
 * - целое число;
 * - размерное значение `{base, size}`;
 * - `{type: 'turn', count}` — N полных лимитов ресурса (для ОД — N ходов);
 * - `{type: 'chosen', max: 'available'}` — выбор игрока, только если разрешён.
 */
final class CostAmount
{
    /**
     * Читает количество.
     *
     * @param array<string, mixed> $row Строка с ключом amount.
     * @param bool $allowChosen Разрешить выбор игрока.
     *
     * @return int|DimensionalNumber|ChosenAmount|TurnAmount Количество.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function read(array $row, bool $allowChosen = false): int|DimensionalNumber|ChosenAmount|TurnAmount
    {
        $amount = $row['amount'] ?? 0;
        if (is_int($amount)) {
            return $amount;
        }

        $amount = SpecShape::requireMap($amount, 'amount');

        if (($amount['type'] ?? null) === 'chosen') {
            if (!$allowChosen) {
                throw new RuleSpecShapeException('amount');
            }

            return new ChosenAmount();
        }

        if (($amount['type'] ?? null) === 'turn') {
            $count = SpecShape::int($amount, 'count');
            if ($count < 1) {
                throw new RuleSpecShapeException('amount');
            }

            return new TurnAmount($count);
        }

        return DimensionalNumbers::pair($amount, 'amount');
    }
}
