<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Service;

use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ActionCharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\GteCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\IsSetCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\IsTrueCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\ScalarCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\StatePresentCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ChangeSizeNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CurrentMovementStepNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalFormula;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\FixedNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\FromScalarNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\HeightNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\MaxDimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\MinDimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\AbilityLevelScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\AddScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\CharacteristicFloorDivScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\CharacteristicSizeGapScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\CharacteristicSizePositiveScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\CharacteristicSizeScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ClampScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\FixedScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\FloorDivScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\IfScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ItemManaScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\MaxScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\MinScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\MultiplyScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ParameterFloorDivScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ParameterScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\StateFieldScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\StateTotalScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\SubtractScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\TargetFieldScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ToScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\SizeGapTimesStepNode;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Считает скалярный узел в int и размерный узел в DimensionalNumber.
 */
final class FormulaEvaluations implements IFormulaEvaluations
{
    /**
     * Считает скалярный узел.
     *
     * @param ScalarFormula $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если узел неизвестен или вход узла недопустим.
     */
    public function evaluateScalar(ScalarFormula $node, FormulaContext $context): int
    {
        if ($node instanceof FixedScalar) {
            return $node->getValue();
        }

        if ($node instanceof ItemManaScalar) {
            return max(0, $context->getItemMana());
        }

        if ($node instanceof ParameterScalar || $node instanceof ParameterFloorDivScalar) {
            return $this->evaluateParameter($node, $context);
        }

        if ($node instanceof CharacteristicFloorDivScalar) {
            return $this->characteristicFloorDiv($node, $context);
        }

        if ($node instanceof StateFieldScalar) {
            return $this->fieldValue(
                $context->findStateField($node->getField(), $node->getStateCode()),
                'state_field',
            );
        }

        if ($node instanceof TargetFieldScalar) {
            return $this->fieldValue($context->findTargetField($node->getField()), 'target_field');
        }

        if ($node instanceof StateTotalScalar) {
            return $context->findStateTotal($node->getStateCode());
        }

        if ($node instanceof AddScalar) {
            return $this->sum($node->getItems(), $context);
        }

        if ($node instanceof SubtractScalar) {
            return $this->subtract($node->getItems(), $context);
        }

        if ($node instanceof MultiplyScalar) {
            return $this->multiply($node->getItems(), $context);
        }

        if ($node instanceof MinScalar) {
            return $this->minOrMax($node->getItems(), $context, true);
        }

        if ($node instanceof MaxScalar) {
            return $this->minOrMax($node->getItems(), $context, false);
        }

        if ($node instanceof FloorDivScalar) {
            return $this->floorDivNode($node, $context);
        }

        if ($node instanceof ClampScalar) {
            return $this->clamp($node, $context);
        }

        if ($node instanceof IfScalar) {
            return $this->test($node->getCondition(), $context)
                ? $this->evaluateScalar($node->getThen(), $context)
                : $this->evaluateScalar($node->getElse(), $context);
        }

        return $this->evaluateLevelOrSize($node, $context);
    }

    /**
     * Целое значение поля строки.
     *
     * @param mixed $value Значение поля.
     * @param string $label Имя узла.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если значение не скалярно.
     */
    private function fieldValue(mixed $value, string $label): int
    {
        if (is_int($value)) {
            return $value;
        }

        if ($value instanceof DimensionalNumber) {
            return $value->toInteger();
        }

        if (is_bool($value)) {
            throw new RuleInvalidException($label . ': bool читается через is_true');
        }

        throw new RuleInvalidException($label . ': значение не скалярно');
    }

    /**
     * Сумма.
     *
     * @param array<int, ScalarFormula> $items Слагаемые.
     * @param FormulaContext $context Контекст.
     *
     * @return int Число.
     */
    private function sum(array $items, FormulaContext $context): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $this->evaluateScalar($item, $context);
        }

        return $total;
    }

    /**
     * Левая свёртка вычитания.
     *
     * @param array<int, ScalarFormula> $items Уменьшаемое и вычитаемые.
     * @param FormulaContext $context Контекст.
     *
     * @return int Число.
     */
    private function subtract(array $items, FormulaContext $context): int
    {
        $total = $this->evaluateScalar($items[0], $context);
        foreach (array_slice($items, 1) as $item) {
            $total -= $this->evaluateScalar($item, $context);
        }

        return $total;
    }

    /**
     * Произведение.
     *
     * @param array<int, ScalarFormula> $items Множители.
     * @param FormulaContext $context Контекст.
     *
     * @return int Число.
     */
    private function multiply(array $items, FormulaContext $context): int
    {
        $total = 1;
        foreach ($items as $item) {
            $total *= $this->evaluateScalar($item, $context);
        }

        return $total;
    }

    /**
     * Минимум или максимум.
     *
     * @param array<int, ScalarFormula> $items Значения.
     * @param FormulaContext $context Контекст.
     * @param bool $minimum true — минимум.
     *
     * @return int Число.
     */
    private function minOrMax(array $items, FormulaContext $context, bool $minimum): int
    {
        $values = [];
        foreach ($items as $item) {
            $values[] = $this->evaluateScalar($item, $context);
        }

        return $minimum ? min($values) : max($values);
    }

    /**
     * Целое частное вниз.
     *
     * @param FloorDivScalar $node Узел.
     * @param FormulaContext $context Контекст.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если делитель равен нулю.
     */
    private function floorDivNode(FloorDivScalar $node, FormulaContext $context): int
    {
        $divisor = $this->evaluateScalar($node->getDivisor(), $context);
        if ($divisor === 0) {
            throw new RuleInvalidException('floor_div: делитель равен нулю');
        }

        return (int) floor($this->evaluateScalar($node->getDividend(), $context) / $divisor);
    }

    /**
     * Ограничение значения.
     *
     * @param ClampScalar $node Узел.
     * @param FormulaContext $context Контекст.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если нижняя граница больше верхней.
     */
    private function clamp(ClampScalar $node, FormulaContext $context): int
    {
        $value = $this->evaluateScalar($node->getValue(), $context);
        $min = $node->getMin() === null ? null : $this->evaluateScalar($node->getMin(), $context);
        $max = $node->getMax() === null ? null : $this->evaluateScalar($node->getMax(), $context);
        if ($min !== null && $max !== null && $min > $max) {
            throw new RuleInvalidException('clamp: нижняя граница больше верхней');
        }

        if ($min !== null) {
            $value = max($value, $min);
        }

        if ($max !== null) {
            $value = min($value, $max);
        }

        return $value;
    }

    /**
     * Проверяет условие.
     *
     * @param ScalarCondition $condition Условие.
     * @param FormulaContext $context Контекст.
     *
     * @return bool Значение.
     *
     * @throws RuleInvalidException Если условие неизвестно или поле чужое.
     */
    private function test(ScalarCondition $condition, FormulaContext $context): bool
    {
        if ($condition instanceof StatePresentCondition) {
            return $context->isStatePresent($condition->getStateCode());
        }

        if ($condition instanceof GteCondition) {
            return $this->evaluateScalar($condition->getLeft(), $context)
                >= $this->evaluateScalar($condition->getRight(), $context);
        }

        if ($condition instanceof IsSetCondition) {
            return $this->isParameterSet($condition->getField(), $context);
        }

        if ($condition instanceof IsTrueCondition) {
            return $this->isParameterTrue($condition->getField(), $context);
        }

        throw new RuleInvalidException('Неизвестное условие формулы');
    }

    /**
     * Параметр задан.
     *
     * @param string $field Поле `parameters.<code>`.
     * @param FormulaContext $context Контекст.
     *
     * @return bool Значение.
     *
     * @throws RuleInvalidException Если нет контекста параметров.
     */
    private function isParameterSet(string $field, FormulaContext $context): bool
    {
        $code = $this->parameterCode($field);
        $row = $context->getStateRow();
        if ($row !== null) {
            return $row->hasParameter($code);
        }

        if ($context->getParameters() === []) {
            throw new RuleInvalidException('is_set вне контекста параметров');
        }

        return $context->hasParameter($code);
    }

    /**
     * Bool-параметр истинен.
     *
     * @param string $field Поле `parameters.<code>`.
     * @param FormulaContext $context Контекст.
     *
     * @return bool Значение.
     *
     * @throws RuleInvalidException Если параметр не bool.
     */
    private function isParameterTrue(string $field, FormulaContext $context): bool
    {
        $code = $this->parameterCode($field);
        $row = $context->getStateRow();
        $value = $row !== null ? $row->findParameter($code) : $context->findParameter($code);
        if ($value === null) {
            return false;
        }

        if (!is_bool($value)) {
            throw new RuleInvalidException('is_true: параметр «' . $code . '» не bool');
        }

        return $value;
    }

    /**
     * Код параметра из поля.
     *
     * @param string $field Поле.
     *
     * @return string Код.
     *
     * @throws RuleInvalidException Если поле не parameters.<code>.
     */
    private function parameterCode(string $field): string
    {
        $prefix = 'parameters.';
        if (!str_starts_with($field, $prefix) || strlen($field) === strlen($prefix)) {
            throw new RuleInvalidException('Условие: поле «' . $field . '» не parameters.<code>');
        }

        return substr($field, strlen($prefix));
    }

    /**
     * Считает размерный узел.
     *
     * @param DimensionalFormula $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws RuleInvalidException Если узел неизвестен или характеристики нет.
     */
    public function evaluateDimensional(DimensionalFormula $node, FormulaContext $context): DimensionalNumber
    {
        return $this->walkDimensional($node, $context);
    }

    /**
     * Параметр или целая часть параметра.
     *
     * @param ParameterScalar|ParameterFloorDivScalar $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если параметра нет или делитель равен нулю.
     */
    private function evaluateParameter(ParameterScalar|ParameterFloorDivScalar $node, FormulaContext $context): int
    {
        $value = $context->findParameter($node->getParameterCode());
        if ($value === null) {
            throw new RuleInvalidException('Нет параметра «' . $node->getParameterCode() . '»');
        }

        if ($node instanceof ParameterScalar) {
            return $value * $node->getPerUnit();
        }

        return $this->floorQuotient($value, $node->getDivisor());
    }

    /**
     * Уровень, размер или to_scalar.
     *
     * @param ScalarFormula $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если узел неизвестен.
     */
    private function evaluateLevelOrSize(ScalarFormula $node, FormulaContext $context): int
    {
        if ($node instanceof AbilityLevelScalar) {
            return $this->abilityLevel($node, $context);
        }

        if ($node instanceof ToScalar) {
            return $this->walkDimensional($node->getValue(), $context)->toInteger();
        }

        return $this->evaluateSize($node, $context);
    }

    /**
     * Целое частное значения характеристики.
     *
     * @param CharacteristicFloorDivScalar $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если характеристики нет.
     */
    private function characteristicFloorDiv(CharacteristicFloorDivScalar $node, FormulaContext $context): int
    {
        $value = $context->findCharacteristic($node->getCharacteristicCode());
        if ($value === null) {
            throw new RuleInvalidException('Нет характеристики «' . $node->getCharacteristicCode() . '»');
        }

        return $this->floorQuotient($value->toInteger(), $node->getDivisor());
    }

    /**
     * Узел размера характеристики.
     *
     * @param ScalarFormula $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если узел неизвестен.
     */
    private function evaluateSize(ScalarFormula $node, FormulaContext $context): int
    {
        if ($node instanceof CharacteristicSizeScalar) {
            return $context->findCharacteristic($node->getCharacteristicCode())?->getSize() ?? 0;
        }

        if ($node instanceof CharacteristicSizePositiveScalar) {
            return max(0, $context->findCharacteristic($node->getCharacteristicCode())?->getSize() ?? 0);
        }

        if ($node instanceof CharacteristicSizeGapScalar) {
            return $this->sizeGap($node, $context);
        }

        throw new RuleInvalidException('Неизвестный узел формулы');
    }

    /**
     * Уровень способности. Нет множителя — 1, нет смещения — 0.
     *
     * @param AbilityLevelScalar $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     */
    private function abilityLevel(AbilityLevelScalar $node, FormulaContext $context): int
    {
        $level = $context->findAbilityLevel($node->getAbilityCode());

        return $level * ($node->getMultiplier() ?? 1) + ($node->getOffset() ?? 0);
    }

    /**
     * Число полных размеров, на которое from выше to. Нет одной из пар — 0.
     *
     * @param CharacteristicSizeGapScalar $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     */
    private function sizeGap(CharacteristicSizeGapScalar $node, FormulaContext $context): int
    {
        return $this->sizeGapOf(
            $node->getCharacteristicCodeFrom(),
            $node->getCharacteristicCodeTo(),
            $context,
        );
    }

    /**
     * Число полных размеров между характеристиками. Нет одной из пар — 0.
     *
     * @param string $fromCode Первая характеристика.
     * @param string $toCode Вторая характеристика.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return int Число.
     */
    private function sizeGapOf(string $fromCode, string $toCode, FormulaContext $context): int
    {
        $from = $context->findCharacteristic($fromCode);
        $to = $context->findCharacteristic($toCode);
        if ($from === null || $to === null) {
            return 0;
        }

        $step = CharacteristicNumber::BASE_MAX - CharacteristicNumber::BASE_MIN + 1;
        $delta = $from->getBase() + $step * $from->getSize() - ($to->getBase() + $step * $to->getSize());

        return intdiv($delta, $step);
    }

    /**
     * Размерный узел как пара.
     *
     * @param DimensionalFormula $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws RuleInvalidException Если узел неизвестен или характеристики нет.
     */
    private function walkDimensional(DimensionalFormula $node, FormulaContext $context): DimensionalNumber
    {
        if ($node instanceof FixedNode) {
            return new DimensionalNumber($node->getValue(), 0);
        }

        if ($node instanceof DimensionalNode) {
            return $node->getNumber();
        }

        if ($node instanceof FromScalarNode) {
            return new DimensionalNumber($this->evaluateScalar($node->getValue(), $context), 0);
        }

        if ($node instanceof CharacteristicNode || $node instanceof ActionCharacteristicNode) {
            return $this->walkCharacteristic($node, $context);
        }

        if ($node instanceof CurrentMovementStepNode) {
            return $this->movementStep($node->getMultiplier(), $context);
        }

        if ($node instanceof HeightNode) {
            return $context->getHeight() ?? throw new RuleInvalidException('height: рост не задан');
        }

        if ($node instanceof ChangeSizeNode) {
            $value = $this->walkDimensional($node->getExpression(), $context);

            return $value->withSize($value->getSize() + $node->getSizeDelta());
        }

        if ($node instanceof SizeGapTimesStepNode) {
            $steps = $node->getBaseSteps() + $node->getGapMultiplier() * $this->sizeGapOf(
                $node->getFromCode(),
                $node->getToCode(),
                $context,
            );

            return $this->movementStep($steps, $context);
        }

        if ($node instanceof MaxDimensionalNode) {
            return $this->extremumDimensional($node->getItems(), $context, false);
        }

        if ($node instanceof MinDimensionalNode) {
            return $this->extremumDimensional($node->getItems(), $context, true);
        }

        throw new RuleInvalidException('Неизвестный узел формулы');
    }

    /**
     * Наибольшая или наименьшая размерная формула списка.
     *
     * @param array<int, DimensionalFormula> $items Кандидаты.
     * @param FormulaContext $context Значения вызывающего.
     * @param bool $minimum true — минимум.
     *
     * @return DimensionalNumber Выбранная пара как есть.
     *
     * @throws RuleInvalidException Если список пуст или узел неизвестен.
     */
    private function extremumDimensional(array $items, FormulaContext $context, bool $minimum): DimensionalNumber
    {
        $best = null;
        foreach ($items as $item) {
            $value = $this->walkDimensional($item, $context);
            if ($best === null) {
                $best = $value;
                continue;
            }

            $compare = $value->compare($best);
            if ($minimum ? $compare < 0 : $compare > 0) {
                $best = $value;
            }
        }

        if ($best === null) {
            throw new RuleInvalidException('Пустой список размерной формулы max/min');
        }

        return $best;
    }

    /**
     * Шаг персонажа, умноженный на число шагов.
     *
     * @param int $steps Число шагов.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws RuleInvalidException Если шага в контексте нет.
     */
    private function movementStep(int $steps, FormulaContext $context): DimensionalNumber
    {
        $step = $context->getCurrentMovementStep();
        if ($step === null) {
            throw new RuleInvalidException('Нет шага движения в контексте формулы');
        }

        if ($steps === 0) {
            return new DimensionalNumber(0, 0);
        }

        return new DimensionalNumber($step->getBase() * $steps, $step->getSize());
    }

    /**
     * Характеристика или характеристика действия.
     *
     * @param CharacteristicNode|ActionCharacteristicNode $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws RuleInvalidException Если характеристики нет.
     */
    private function walkCharacteristic(
        CharacteristicNode|ActionCharacteristicNode $node,
        FormulaContext $context,
    ): DimensionalNumber {
        if ($node instanceof CharacteristicNode) {
            return $this->shiftCharacteristic(
                $context->findCharacteristic($node->getCharacteristicCode()),
                $node->getModifier(),
                $node->getCharacteristicCode(),
            );
        }

        return $this->walkAction($node, $context);
    }

    /**
     * Характеристика действия: база профиля или характеристика персонажа.
     *
     * @param ActionCharacteristicNode $node Узел.
     * @param FormulaContext $context Значения вызывающего.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws RuleInvalidException Если характеристики нет.
     */
    private function walkAction(ActionCharacteristicNode $node, FormulaContext $context): DimensionalNumber
    {
        $base = $context->findActionCharacteristic($node->getAction(), $node->getCharacteristic());
        $base ??= $context->findCharacteristic($node->getCharacteristic());
        $delta = $context->getActionCharacteristicModifier();
        foreach ($node->getModifiers() as $modifier) {
            $delta += $modifier->getDelta();
        }

        $modified = $this->shiftCharacteristic($base, $delta, $node->getCharacteristic());
        $multiplier = $node->getMultiplier();
        if ($multiplier === null || $multiplier === 0) {
            return $modified;
        }

        return new DimensionalNumber($modified->getBase() * $multiplier, $modified->getSize());
    }

    /**
     * Сдвигает базу по шкале характеристик.
     *
     * @param DimensionalNumber|null $base Пара.
     * @param int $delta Пункты.
     * @param string $code Код для отказа.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws RuleInvalidException Если пары нет.
     */
    private function shiftCharacteristic(?DimensionalNumber $base, int $delta, string $code): DimensionalNumber
    {
        if ($base === null) {
            throw new RuleInvalidException('Нет характеристики «' . $code . '»');
        }

        return $base->modify($delta);
    }

    /**
     * Целая часть частного вниз, как Math.floor.
     *
     * @param int $dividend Делимое.
     * @param int $divisor Делитель.
     *
     * @return int Частное.
     *
     * @throws RuleInvalidException Если делитель равен нулю.
     */
    private function floorQuotient(int $dividend, int $divisor): int
    {
        if ($divisor === 0) {
            throw new RuleInvalidException('Делитель parameter_floor_div равен 0');
        }

        $quotient = intdiv($dividend, $divisor);
        if ($dividend % $divisor !== 0 && ($dividend < 0) !== ($divisor < 0)) {
            return $quotient - 1;
        }

        return $quotient;
    }
}
