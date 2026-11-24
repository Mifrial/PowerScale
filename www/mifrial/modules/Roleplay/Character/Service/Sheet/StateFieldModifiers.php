<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;

/**
 * Композиция state_modify: умножение/деление → сложение/вычитание → set →
 * clamp → floor.
 *
 * Деление копится рационально, floor применяется один раз в конце.
 */
final class StateFieldModifiers
{
    /**
     * Применяет цепочку операций к базе.
     *
     * @param array<int, array{operation: string, value: int, decay?: array<string, mixed>}> $operations Операции.
     * @param int $base База.
     * @param int|null $min Нижняя граница или null.
     * @param int|null $max Верхняя граница или null.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если операция неизвестна или деление на ноль.
     */
    public function apply(array $operations, int $base, ?int $min, ?int $max): int
    {
        $numerator = $base;
        $denominator = 1;
        $additions = 0;
        $set = null;
        foreach ($operations as $operation) {
            $value = $operation['value'];
            switch ($operation['operation']) {
                case 'multiply':
                    $numerator *= $value;
                    break;
                case 'divide':
                    if ($value === 0) {
                        throw new RuleInvalidException('state_modify: деление на ноль');
                    }

                    $denominator *= $value;
                    break;
                case 'add':
                    $additions += $value;
                    break;
                case 'subtract':
                    $additions -= $value;
                    break;
                case 'set':
                    $set = $value;
                    break;
                default:
                    throw new RuleInvalidException('state_modify: неизвестная операция');
            }
        }

        if ($set !== null) {
            $numerator = $set;
            $denominator = 1;
            $additions = 0;
        }

        $total = $numerator + $additions * $denominator;
        if ($min !== null && $total < $min * $denominator) {
            $total = $min * $denominator;
        }

        if ($max !== null && $total > $max * $denominator) {
            $total = $max * $denominator;
        }

        $floor = intdiv($total, $denominator);
        if ($total < 0 && $total % $denominator !== 0) {
            $floor--;
        }

        return $floor;
    }
}
