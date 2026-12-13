<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Race\AgeRange;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyBaseSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyItemOverride;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyPlanItem;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyPlanSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceAbilityRef;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceCharacteristic;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceHeight;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RacePurchaseLevel;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\SpeciesSpec;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Раса и вид.
 */
final class RaceSpecs
{
    /**
     * Раса.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return RaceSpec Spec.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function race(array $document): RaceSpec
    {
        $bodyPlan = self::bodyPlanRef($document);

        return new RaceSpec(
            SpecShape::optionalString($document, 'parent_race_code'),
            SpecShape::int($document, 'cost_os'),
            self::characteristics($document),
            self::abilities($document),
            DimensionalNumbers::optional($document, 'movement_step'),
            $bodyPlan['code'],
            $bodyPlan['specified'],
            self::bodyItemOverrides($document),
            self::height($document),
        );
    }

    /**
     * Вид.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return SpeciesSpec Spec.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function species(array $document): SpeciesSpec
    {
        $bodyPlan = self::bodyPlanRef($document);

        return new SpeciesSpec(
            SpecShape::optionalString($document, 'parent_race_code'),
            self::abilities($document),
            self::ages($document),
            $bodyPlan['code'],
            $bodyPlan['specified'],
            self::bodyItemOverrides($document),
            self::height($document),
        );
    }

    /**
     * Шаблон тела.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return BodyPlanSpec Spec.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function bodyPlan(array $document): BodyPlanSpec
    {
        $items = [];
        foreach (SpecShape::list($document, 'items') as $row) {
            $row = SpecShape::requireMap($row, 'items');
            $items[] = new BodyPlanItem(
                SpecShape::string($row, 'item_code'),
                SpecShape::int($row, 'quantity'),
            );
        }

        return new BodyPlanSpec($items, self::bodyBase($document));
    }

    /**
     * База шаблона тела.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return BodyBaseSpec|null База или null, если ключа нет.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function bodyBase(array $document): ?BodyBaseSpec
    {
        $value = SpecShape::object($document, 'base');
        if ($value === null) {
            return null;
        }

        $shape = SpecShape::string($value, 'shape');
        if (!in_array($shape, [BodyBaseSpec::SHAPE_ELLIPSE, BodyBaseSpec::SHAPE_CAPSULE], true)) {
            throw new RuleSpecShapeException('base.shape');
        }

        $width = self::positiveDimension($value, 'base.width');
        $depth = self::positiveDimension($value, 'base.depth');
        $length = DimensionalNumbers::optional($value, 'length');
        $orientation = SpecShape::optionalString($value, 'orientation') ?? BodyBaseSpec::ORIENTATION_FIXED;
        if (!in_array($orientation, [BodyBaseSpec::ORIENTATION_FIXED, BodyBaseSpec::ORIENTATION_FACING], true)) {
            throw new RuleSpecShapeException('base.orientation');
        }

        $angle = SpecShape::optionalInt($value, 'angle');
        if ($angle !== null && ($angle < 0 || $angle > 359)) {
            throw new RuleSpecShapeException('base.angle');
        }

        if ($orientation === BodyBaseSpec::ORIENTATION_FACING) {
            if ($angle !== null) {
                throw new RuleSpecShapeException('base.angle');
            }
        } else {
            $angle ??= 0;
        }

        if ($shape === BodyBaseSpec::SHAPE_CAPSULE) {
            if ($length === null || $depth->compare($width) !== 0 || $length->compare($depth) < 0) {
                throw new RuleSpecShapeException('base.length');
            }
        } elseif ($length !== null) {
            throw new RuleSpecShapeException('base.length');
        }

        return new BodyBaseSpec($shape, $width, $depth, $length, $orientation, $angle);
    }

    /**
     * Положительное линейное число базы.
     *
     * @param array<string|int, mixed> $document База.
     * @param string $key Ключ.
     *
     * @return DimensionalNumber Число.
     *
     * @throws RuleSpecShapeException Если число нулевое или отрицательное.
     */
    private static function positiveDimension(array $document, string $key): DimensionalNumber
    {
        $value = DimensionalNumbers::required($document, substr($key, strlen('base.')));
        if ($value->compare(new DimensionalNumber(0, 0)) <= 0) {
            throw new RuleSpecShapeException($key);
        }

        return $value;
    }

    /**
     * Ключ `body_plan_code`: отсутствует, null или код.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array{code: string|null, specified: bool} Значение и признак ключа.
     *
     * @throws RuleSpecShapeException Если значение не строка и не null.
     */
    private static function bodyPlanRef(array $document): array
    {
        if (!SpecShape::defined($document, 'body_plan_code')) {
            return ['code' => null, 'specified' => false];
        }

        $value = $document['body_plan_code'];
        if ($value !== null && !is_string($value)) {
            throw new RuleSpecShapeException('body_plan_code');
        }

        return ['code' => is_string($value) && $value !== '' ? $value : null, 'specified' => true];
    }

    /**
     * Диапазон роста: `{min, avg, max}` из размерных чисел.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return RaceHeight|null Диапазон или null, если ключа нет.
     *
     * @throws RuleSpecShapeException Если форма чужая или границы не по порядку.
     */
    private static function height(array $document): ?RaceHeight
    {
        $value = SpecShape::object($document, 'height');
        if ($value === null) {
            return null;
        }

        $min = DimensionalNumbers::pair(
            SpecShape::requireMap($value['min'] ?? null, 'height.min'),
            'height.min',
        );
        $average = DimensionalNumbers::pair(
            SpecShape::requireMap($value['avg'] ?? null, 'height.avg'),
            'height.avg',
        );
        $max = DimensionalNumbers::pair(
            SpecShape::requireMap($value['max'] ?? null, 'height.max'),
            'height.max',
        );
        if ($min->compare($average) > 0 || $average->compare($max) > 0) {
            throw new RuleSpecShapeException('height');
        }

        return new RaceHeight($min, $average, $max);
    }

    /**
     * Отклонения от шаблона тела.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, BodyItemOverride> Строки.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function bodyItemOverrides(array $document): array
    {
        $overrides = [];
        foreach (SpecShape::list($document, 'body_item_overrides') as $row) {
            $row = SpecShape::requireMap($row, 'body_item_overrides');
            $overrides[] = new BodyItemOverride(
                SpecShape::string($row, 'item_code'),
                SpecShape::int($row, 'quantity'),
            );
        }

        return $overrides;
    }

    /**
     * Характеристики.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, RaceCharacteristic> Строки.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function characteristics(array $document): array
    {
        $rows = [];
        foreach (SpecShape::list($document, 'characteristics') as $row) {
            $rows[] = self::characteristic($row);
        }

        return $rows;
    }

    /**
     * Одна характеристика.
     *
     * @param mixed $row Строка.
     *
     * @return RaceCharacteristic Характеристика.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function characteristic(mixed $row): RaceCharacteristic
    {
        $row = SpecShape::requireMap($row, 'characteristics');

        return new RaceCharacteristic(
            SpecShape::string($row, 'characteristic_code'),
            SpecShape::string($row, 'mode'),
            DimensionalNumbers::characteristic($row, 'base'),
            self::purchase($row),
        );
    }

    /**
     * Лестница закупки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return array<int, RacePurchaseLevel> Ступени.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function purchase(array $row): array
    {
        $levels = [];
        foreach (SpecShape::list($row, 'purchase') as $level) {
            $levels[] = self::level($level);
        }

        return $levels;
    }

    /**
     * Ступень закупки.
     *
     * @param mixed $level Строка.
     *
     * @return RacePurchaseLevel Ступень.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function level(mixed $level): RacePurchaseLevel
    {
        $level = SpecShape::requireMap($level, 'purchase');

        return new RacePurchaseLevel(
            SpecShape::int($level, 'cost'),
            DimensionalNumbers::characteristic($level, 'value'),
        );
    }

    /**
     * Ссылки способностей.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, RaceAbilityRef> Ссылки.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function abilities(array $document): array
    {
        $refs = [];
        foreach (SpecShape::list($document, 'abilities') as $row) {
            $refs[] = self::ability($row);
        }

        return $refs;
    }

    /**
     * Одна ссылка.
     *
     * @param mixed $row Строка.
     *
     * @return RaceAbilityRef Ссылка.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function ability(mixed $row): RaceAbilityRef
    {
        $row = SpecShape::requireMap($row, 'abilities');

        return new RaceAbilityRef(
            SpecShape::string($row, 'ability_code'),
            SpecShape::bool($row, 'automatic'),
            self::parameters($row),
        );
    }

    /**
     * Параметры ссылки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return array<string, DimensionalNumber> Словарь.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function parameters(array $row): array
    {
        $parameters = SpecShape::object($row, 'parameters') ?? [];
        $values = [];
        foreach ($parameters as $code => $value) {
            $values[$code] = DimensionalNumbers::pair(SpecShape::requireMap($value, 'parameters'), 'parameters');
        }

        return $values;
    }

    /**
     * Таблица лет.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, AgeRange> Диапазоны.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function ages(array $document): array
    {
        $ranges = [];
        foreach (SpecShape::list($document, 'age_years') as $row) {
            $ranges[] = self::age($row);
        }

        return $ranges;
    }

    /**
     * Один диапазон.
     *
     * @param mixed $row Строка.
     *
     * @return AgeRange Диапазон.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function age(mixed $row): AgeRange
    {
        $row = SpecShape::requireMap($row, 'age_years');

        return new AgeRange(
            SpecShape::string($row, 'age'),
            SpecShape::int($row, 'ageStart'),
            SpecShape::int($row, 'ageEnd'),
        );
    }
}
