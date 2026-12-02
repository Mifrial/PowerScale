<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\MovementAxisDistance;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Вилка дистанции движения через формулы ревизии.
 *
 * Нижняя и верхняя границы считаются в шагах персонажа, поэтому контекст
 * обязан нести `currentMovementStep`.
 */
final class GameMovementBounds
{
    /**
     * Создаёт оценку.
     *
     * @param IFormulaEvaluations $formulas Обход формул.
     *
     * @return void
     */
    public function __construct(private readonly IFormulaEvaluations $formulas)
    {
    }

    /**
     * Нижняя и верхняя границы оси.
     *
     * @param MovementAxisDistance $axis Вилка.
     * @param FormulaContext $context Контекст с шагом.
     *
     * @return array{min: DimensionalNumber, max: DimensionalNumber} Границы.
     *
     * @throws RuleInvalidException Если формула не считается.
     */
    public function range(MovementAxisDistance $axis, FormulaContext $context): array
    {
        return [
            'min' => $this->formulas->evaluateDimensional($axis->getMin(), $context),
            'max' => $this->formulas->evaluateDimensional($axis->getMax(), $context),
        ];
    }

    /**
     * Дистанция укладывается в вилку с учётом включённости границ.
     *
     * @param MovementAxisDistance $axis Вилка.
     * @param DimensionalNumber $distance Дистанция.
     * @param FormulaContext $context Контекст с шагом.
     *
     * @return bool true, если укладывается.
     *
     * @throws RuleInvalidException Если формула не считается.
     */
    public function allows(
        MovementAxisDistance $axis,
        DimensionalNumber $distance,
        FormulaContext $context,
    ): bool {
        $range = $this->range($axis, $context);
        $min = $distance->compare($range['min']);
        $max = $distance->compare($range['max']);

        return ($min > 0 || ($min === 0 && $axis->isMinInclusive()))
            && ($max < 0 || ($max === 0 && $axis->isMaxInclusive()));
    }
}
