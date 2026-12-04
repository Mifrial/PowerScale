<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ActionCharacteristicModifier;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ActionCharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\AddDimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\ChangeSizeNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\GteCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\IsSetCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\IsTrueCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\ScalarCondition;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\StatePresentCondition;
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
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\StepsNode;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Разбор размерной и скалярной формулы.
 */
final class Formulas
{
    /**
     * Размерная формула. Нет ключа — узел числа 0.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return DimensionalFormula Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function dimensional(array $document, string $key): DimensionalFormula
    {
        $value = SpecShape::object($document, $key);

        return $value === null ? new FixedNode(0) : self::dimensionalNode($value);
    }

    /**
     * Размерная формула или null, если ключа нет.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return DimensionalFormula|null Узел или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function optionalDimensional(array $document, string $key): ?DimensionalFormula
    {
        $value = SpecShape::object($document, $key);

        return $value === null ? null : self::dimensionalNode($value);
    }

    /**
     * Скалярная формула. Нет ключа — число 0. Голое число — то же.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ.
     *
     * @return ScalarFormula Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function scalar(array $document, string $key): ScalarFormula
    {
        if (!array_key_exists($key, $document) || $document[$key] === null) {
            return new FixedScalar(0);
        }

        $value = $document[$key];
        if (is_int($value)) {
            return new FixedScalar($value);
        }

        return self::scalarNode(SpecShape::requireMap($value, $key));
    }

    /**
     * Узел размерной формулы.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return DimensionalFormula Узел.
     *
     * @throws RuleSpecShapeException Если type чужой.
     */
    public static function dimensionalNode(array $node): DimensionalFormula
    {
        $type = SpecShape::string($node, 'type');

        return match ($type) {
            'fixed' => new FixedNode(SpecShape::int($node, 'value')),
            'dimensional' => new DimensionalNode(DimensionalNumbers::pair($node, 'dimensional')),
            'literal' => new DimensionalNode(DimensionalNumbers::required($node, 'value')),
            'steps' => self::steps($node),
            'current_movement_step' => new CurrentMovementStepNode(SpecShape::int($node, 'multiplier')),
            'height' => new HeightNode(),
            'size_gap_times_step' => new SizeGapTimesStepNode(
                SpecShape::string($node, 'characteristic_code_from'),
                SpecShape::string($node, 'characteristic_code_to'),
                SpecShape::int($node, 'base_steps'),
                SpecShape::int($node, 'gap_multiplier'),
            ),
            'change_size' => self::changeSize($node),
            'add' => self::addDimensional($node),
            'characteristic' => self::characteristicNode($node),
            'actionCharacteristic' => self::actionNode($node),
            'from_scalar' => new FromScalarNode(self::scalarAt($node, 'value')),
            'max' => new MaxDimensionalNode(self::dimensionalList($node, 'items')),
            'min' => new MinDimensionalNode(self::dimensionalList($node, 'items')),
            default => throw new RuleSpecShapeException('type'),
        };
    }

    /**
     * Непустой список размерных формул.
     *
     * @param array<string, mixed> $node Объект.
     * @param string $key Ключ.
     *
     * @return array<int, DimensionalFormula> Узлы.
     *
     * @throws RuleSpecShapeException Если список пуст или строка не объект.
     */
    private static function dimensionalList(array $node, string $key): array
    {
        $items = [];
        foreach (SpecShape::list($node, $key) as $item) {
            $items[] = self::dimensionalNode(SpecShape::requireMap($item, $key));
        }

        if ($items === []) {
            throw new RuleSpecShapeException($key);
        }

        return $items;
    }

    /**
     * Узел скалярной формулы.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return ScalarFormula Узел.
     *
     * @throws RuleSpecShapeException Если type чужой.
     */
    public static function scalarNode(array $node): ScalarFormula
    {
        $type = SpecShape::string($node, 'type');

        return match ($type) {
            'fixed' => new FixedScalar(SpecShape::int($node, 'value')),
            'item_mana' => new ItemManaScalar(),
            'parameter' => new ParameterScalar(
                SpecShape::string($node, 'parameter_code'),
                SpecShape::int($node, 'per_unit'),
            ),
            'parameter_floor_div' => self::floorDiv($node),
            'ability_level' => self::abilityLevel($node),
            'to_scalar' => new ToScalar(self::dimensional($node, 'value')),
            'characteristic_size' => new CharacteristicSizeScalar(SpecShape::string($node, 'characteristic_code')),
            'characteristic_size_positive' => new CharacteristicSizePositiveScalar(
                SpecShape::string($node, 'characteristic_code'),
            ),
            'characteristic_size_gap' => self::sizeGap($node),
            'characteristic_floor_div' => self::characteristicFloorDiv($node),
            'state_field' => new StateFieldScalar(
                self::optionalStateCode($node),
                self::field($node),
            ),
            'target_field' => new TargetFieldScalar(self::field($node)),
            'state_total' => new StateTotalScalar(self::stateCode($node, 'state_code')),
            'add' => new AddScalar(self::scalarList($node, 'items', 1)),
            'subtract' => new SubtractScalar(self::scalarList($node, 'items', 2)),
            'multiply' => new MultiplyScalar(self::scalarList($node, 'items', 1)),
            'min' => new MinScalar(self::scalarList($node, 'items', 1)),
            'max' => new MaxScalar(self::scalarList($node, 'items', 1)),
            'floor_div' => new FloorDivScalar(
                self::scalarAt($node, 'dividend'),
                self::scalarAt($node, 'divisor'),
            ),
            'clamp' => new ClampScalar(
                self::scalarAt($node, 'value'),
                self::optionalScalarAt($node, 'min'),
                self::optionalScalarAt($node, 'max'),
            ),
            'if' => new IfScalar(
                self::condition(SpecShape::requireMap($node['condition'] ?? null, 'condition')),
                self::scalarAt($node, 'then'),
                self::scalarAt($node, 'else'),
            ),
            default => throw new RuleSpecShapeException('type'),
        };
    }

    /**
     * Непустой список скалярных формул.
     *
     * @param array<string, mixed> $node Объект.
     * @param string $key Ключ.
     * @param int $minCount Минимум элементов.
     *
     * @return array<int, ScalarFormula> Узлы.
     *
     * @throws RuleSpecShapeException Если список пуст или короче минимума.
     */
    private static function scalarList(array $node, string $key, int $minCount): array
    {
        $items = [];
        foreach (SpecShape::list($node, $key) as $item) {
            $items[] = is_int($item)
                ? new FixedScalar($item)
                : self::scalarNode(SpecShape::requireMap($item, $key));
        }

        if (count($items) < $minCount) {
            throw new RuleSpecShapeException($key);
        }

        return $items;
    }

    /**
     * Обязательная скалярная формула по ключу.
     *
     * @param array<string, mixed> $node Объект.
     * @param string $key Ключ.
     *
     * @return ScalarFormula Узел.
     *
     * @throws RuleSpecShapeException Если ключа нет или форма чужая.
     */
    private static function scalarAt(array $node, string $key): ScalarFormula
    {
        if (!array_key_exists($key, $node) || $node[$key] === null) {
            throw new RuleSpecShapeException($key);
        }

        $value = $node[$key];
        if (is_int($value)) {
            return new FixedScalar($value);
        }

        return self::scalarNode(SpecShape::requireMap($value, $key));
    }

    /**
     * Необязательная скалярная формула по ключу.
     *
     * @param array<string, mixed> $node Объект.
     * @param string $key Ключ.
     *
     * @return ScalarFormula|null Узел или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function optionalScalarAt(array $node, string $key): ?ScalarFormula
    {
        if (!array_key_exists($key, $node) || $node[$key] === null) {
            return null;
        }

        return self::scalarAt($node, $key);
    }

    /**
     * Условие ветвления.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return ScalarCondition Условие.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function condition(array $node): ScalarCondition
    {
        return match (SpecShape::string($node, 'type')) {
            'is_set' => new IsSetCondition(self::parameterField($node)),
            'is_true' => new IsTrueCondition(self::parameterField($node)),
            'gte' => new GteCondition(self::scalarAt($node, 'left'), self::scalarAt($node, 'right')),
            'state_present' => new StatePresentCondition(self::stateCode($node, 'state_code')),
            default => throw new RuleSpecShapeException('condition'),
        };
    }

    /**
     * Поле строки состояния: value или parameters.<code>.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return string Поле.
     *
     * @throws RuleSpecShapeException Если поле чужое.
     */
    private static function field(array $node): string
    {
        $field = SpecShape::string($node, 'field');
        if ($field === 'value') {
            return $field;
        }

        if (str_starts_with($field, 'parameters.') && strlen($field) > strlen('parameters.')) {
            return $field;
        }

        throw new RuleSpecShapeException('field');
    }

    /**
     * Поле параметра для условий is_set/is_true.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return string Поле.
     *
     * @throws RuleSpecShapeException Если поле не parameters.<code>.
     */
    private static function parameterField(array $node): string
    {
        $field = self::field($node);
        if (!str_starts_with($field, 'parameters.')) {
            throw new RuleSpecShapeException('field');
        }

        return $field;
    }

    /**
     * Непустой код состояния.
     *
     * @param array<string, mixed> $node Объект.
     * @param string $key Ключ.
     *
     * @return string Код.
     *
     * @throws RuleSpecShapeException Если код пуст.
     */
    private static function stateCode(array $node, string $key): string
    {
        $code = SpecShape::string($node, $key);
        if ($code === '') {
            throw new RuleSpecShapeException($key);
        }

        return $code;
    }

    /**
     * Необязательный непустой код состояния.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return string|null Код или null.
     *
     * @throws RuleSpecShapeException Если код пуст.
     */
    private static function optionalStateCode(array $node): ?string
    {
        $code = SpecShape::optionalString($node, 'state_code');
        if ($code === '') {
            throw new RuleSpecShapeException('state_code');
        }

        return $code;
    }

    /**
     * Целое частное значения характеристики.
     *
     * @param array<string|int, mixed> $node Узел.
     *
     * @return CharacteristicFloorDivScalar Узел.
     *
     * @throws RuleSpecShapeException Если делитель не положительный.
     */
    private static function characteristicFloorDiv(array $node): CharacteristicFloorDivScalar
    {
        $divisor = SpecShape::int($node, 'divisor');
        if ($divisor <= 0) {
            throw new RuleSpecShapeException('divisor');
        }

        return new CharacteristicFloorDivScalar(
            SpecShape::string($node, 'characteristic_code'),
            $divisor,
        );
    }

    /**
     * Шаги: ноль — нулевая пара, иначе N шагов персонажа.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return DimensionalFormula Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function steps(array $node): DimensionalFormula
    {
        $count = SpecShape::int($node, 'count');

        return $count === 0
            ? new DimensionalNode(new DimensionalNumber(0, 0))
            : new StepsNode($count);
    }

    /**
     * Сдвиг размера вложенной размерной формулы.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return ChangeSizeNode Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function changeSize(array $node): ChangeSizeNode
    {
        return new ChangeSizeNode(self::dimensional($node, 'expression'), SpecShape::int($node, 'size_delta'));
    }

    /**
     * Сумма размерных формул.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return AddDimensionalNode Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function addDimensional(array $node): AddDimensionalNode
    {
        $parts = [];
        foreach (SpecShape::list($node, 'expressions') as $part) {
            $part = SpecShape::requireMap($part, 'expressions');

            $parts[] = self::dimensionalNode($part);
        }

        return new AddDimensionalNode($parts);
    }

    /**
     * Узел характеристики.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return CharacteristicNode Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function characteristicNode(array $node): CharacteristicNode
    {
        return new CharacteristicNode(
            SpecShape::string($node, 'characteristic_code'),
            SpecShape::int($node, 'modifier'),
        );
    }

    /**
     * Узел характеристики действия.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return ActionCharacteristicNode Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function actionNode(array $node): ActionCharacteristicNode
    {
        return new ActionCharacteristicNode(
            SpecShape::string($node, 'action'),
            SpecShape::string($node, 'characteristic'),
            self::optionalInt($node, 'multiplier'),
            self::modifiers($node),
        );
    }

    /**
     * Модификаторы действия.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return array<int, ActionCharacteristicModifier> Список.
     *
     * @throws RuleSpecShapeException Если строка чужая.
     */
    private static function modifiers(array $node): array
    {
        $rows = [];
        foreach (SpecShape::list($node, 'modifier') as $row) {
            $rows[] = self::modifier($row);
        }

        return $rows;
    }

    /**
     * Один модификатор.
     *
     * @param mixed $row Строка.
     *
     * @return ActionCharacteristicModifier Модификатор.
     *
     * @throws RuleSpecShapeException Если строка не объект.
     */
    private static function modifier(mixed $row): ActionCharacteristicModifier
    {
        $row = SpecShape::requireMap($row, 'modifier');

        return new ActionCharacteristicModifier(
            SpecShape::int($row, 'delta'),
            SpecShape::optionalString($row, 'source_code'),
            SpecShape::optionalString($row, 'source_label'),
        );
    }

    /**
     * Узел деления параметра.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return ParameterFloorDivScalar Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function floorDiv(array $node): ParameterFloorDivScalar
    {
        return new ParameterFloorDivScalar(
            SpecShape::string($node, 'parameter_code'),
            SpecShape::int($node, 'divisor'),
        );
    }

    /**
     * Узел уровня способности.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return AbilityLevelScalar Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function abilityLevel(array $node): AbilityLevelScalar
    {
        return new AbilityLevelScalar(
            SpecShape::string($node, 'ability_code'),
            self::optionalInt($node, 'multiplier'),
            self::optionalInt($node, 'offset'),
        );
    }

    /**
     * Разрыв размеров.
     *
     * @param array<string, mixed> $node Объект.
     *
     * @return CharacteristicSizeGapScalar Узел.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function sizeGap(array $node): CharacteristicSizeGapScalar
    {
        return new CharacteristicSizeGapScalar(
            SpecShape::string($node, 'characteristic_code_from'),
            SpecShape::string($node, 'characteristic_code_to'),
        );
    }

    /**
     * Необязательное целое.
     *
     * @param array<string, mixed> $node Объект.
     * @param string $key Ключ.
     *
     * @return int|null Число или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function optionalInt(array $node, string $key): ?int
    {
        return SpecShape::optionalInt($node, $key);
    }
}
