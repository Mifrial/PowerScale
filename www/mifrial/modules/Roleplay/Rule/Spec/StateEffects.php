<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CharacteristicModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CheckAdvantageEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseSlotEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResistanceEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResourceLimitModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResourceLimitSetEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\SenseStatusEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Эффекты состояния.
 */
final class StateEffects
{
    /**
     * Список эффектов.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, StateEffect> Эффекты.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function list(array $document): array
    {
        $effects = [];
        foreach (SpecShape::list($document, 'effects') as $row) {
            $effects[] = self::one($row);
        }

        return $effects;
    }

    /**
     * Каталог эффектов по кодам выбора.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<string, array<int, StateEffect>> Коды и их эффекты.
     *
     * @throws RuleSpecShapeException Если ключ или список пусты.
     */
    public static function byCode(array $document): array
    {
        $map = SpecShape::object($document, 'effects_by_code');
        if ($map === null) {
            return [];
        }

        if ($map === []) {
            throw new RuleSpecShapeException('effects_by_code');
        }

        $catalog = [];
        foreach ($map as $code => $rows) {
            if ($code === '') {
                throw new RuleSpecShapeException('effects_by_code');
            }

            $items = $rows instanceof JsonObject ? $rows->getMembers() : $rows;
            if (!is_array($items) || !array_is_list($items) || $items === []) {
                throw new RuleSpecShapeException('effects_by_code');
            }

            $effects = [];
            foreach ($items as $row) {
                $effects[] = self::one($row);
            }

            $catalog[$code] = $effects;
        }

        return $catalog;
    }

    /**
     * Активные эффекты: базовые плюс выбранные коды из параметров.
     *
     * @param StateSpec $spec Карточка состояния.
     * @param array<string, mixed> $parameters Параметры экземпляра.
     *
     * @return array<int, StateEffect> Эффекты.
     */
    public static function active(StateSpec $spec, array $parameters): array
    {
        $effects = $spec->getEffects();
        $catalog = $spec->getEffectsByCode();
        foreach ($spec->getParameters() as $parameter) {
            if ($parameter->getType() !== 'code') {
                continue;
            }

            $value = $parameters[$parameter->getCode()] ?? null;
            if (!is_array($value) || !array_is_list($value)) {
                continue;
            }

            foreach ($value as $code) {
                if (!is_string($code) || $code === '' || !isset($catalog[$code])) {
                    continue;
                }

                foreach ($catalog[$code] as $effect) {
                    $effects[] = $effect;
                }
            }
        }

        return $effects;
    }

    /**
     * Один эффект.
     *
     * @param mixed $row Строка.
     *
     * @return StateEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function one(mixed $row): StateEffect
    {
        $row = SpecShape::requireMap($row, 'effects');

        return self::byType(SpecShape::string($row, 'type'), $row);
    }

    /**
     * Ветка эффекта.
     *
     * @param string $type Тип.
     * @param array<string, mixed> $row Строка.
     *
     * @return StateEffect Эффект.
     *
     * @throws RuleSpecShapeException Если тип неизвестен.
     */
    private static function byType(string $type, array $row): StateEffect
    {
        return match ($type) {
            'characteristic_modify' => new CharacteristicModifyEffect(
                SpecShape::string($row, 'characteristic_code'),
                SpecShape::int($row, 'amount'),
                SpecShape::bool($row, 'per_unit'),
                SpecShape::stringList($row, 'check_codes'),
                SpecShape::stringList($row, 'damage_type_codes'),
                SpecShape::stringList($row, 'damage_type_groups'),
                SpecShape::stringList($row, 'check_keywords'),
            ),
            'damage_over_time' => self::damage($row),
            'resource_limit_modify' => new ResourceLimitModifyEffect(
                SpecShape::string($row, 'resource_code'),
                SpecShape::int($row, 'amount'),
                SpecShape::bool($row, 'per_unit'),
            ),
            'resource_limit_set' => new ResourceLimitSetEffect(
                SpecShape::string($row, 'resource_code'),
                SpecShape::int($row, 'value'),
            ),
            'check_advantage' => self::check($row),
            'sense_status' => self::senseStatus($row),
            'state_modify' => StateModifies::effect($row),
            'resistance' => self::resistance($row),
            'defense' => self::defense($row),
            'defense_slot' => self::defenseSlot($row),
            default => throw new RuleSpecShapeException('effects'),
        };
    }

    /**
     * Сопротивление урону.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return ResistanceEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function resistance(array $row): ResistanceEffect
    {
        return new ResistanceEffect(
            self::code($row, 'damage_type_code'),
            self::dimensional($row, 'value'),
            self::code($row, 'source_code'),
            SpecShape::bool($row, 'protects_internal'),
            SpecShape::bool($row, 'per_unit'),
        );
    }

    /**
     * Слой защиты.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return DefenseEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function defense(array $row): DefenseEffect
    {
        $durability = SpecShape::optionalInt($row, 'durability');
        if ($durability !== null && $durability < 0) {
            throw new RuleSpecShapeException('durability');
        }

        return new DefenseEffect(
            self::dimensional($row, 'value'),
            $durability,
            self::code($row, 'source_code'),
            SpecShape::bool($row, 'protects_internal'),
            SpecShape::bool($row, 'per_unit'),
        );
    }

    /**
     * Слот защиты предмета.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return DefenseSlotEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function defenseSlot(array $row): DefenseSlotEffect
    {
        $durability = SpecShape::optionalInt($row, 'durability');
        if ($durability !== null && $durability < 0) {
            throw new RuleSpecShapeException('durability');
        }

        return new DefenseSlotEffect(
            self::code($row, 'target_item_code'),
            self::dimensional($row, 'value'),
            $durability,
            self::code($row, 'source_code'),
            SpecShape::bool($row, 'protects_internal'),
            SpecShape::bool($row, 'per_unit'),
        );
    }

    /**
     * Обязательный непустой код.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return string Код.
     *
     * @throws RuleSpecShapeException Если код пуст.
     */
    private static function code(array $row, string $key): string
    {
        $code = SpecShape::string($row, $key);
        if ($code === '') {
            throw new RuleSpecShapeException($key);
        }

        return $code;
    }

    /**
     * Размерная пара. Нет объекта — нули.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return DimensionalNumber Число.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function dimensional(array $row, string $key): DimensionalNumber
    {
        $value = SpecShape::object($row, $key);

        return $value === null ? new DimensionalNumber(0, 0) : DimensionalNumbers::pair($value, $key);
    }

    /**
     * Урон со временем.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return DamageOverTimeEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function damage(array $row): DamageOverTimeEffect
    {
        $damage = SpecShape::object($row, 'damage') ?? [];
        $period = SpecShape::object($row, 'periodicity');
        $kind = SpecShape::string($damage, 'kind');

        return new DamageOverTimeEffect(
            $kind,
            $kind === 'fixed' ? SpecShape::int($damage, 'amount') : 0,
            SpecShape::optionalString($row, 'damage_type_code'),
            $period === null ? null : SpecShape::int($period, 'value'),
            $period === null ? null : SpecShape::string($period, 'step'),
            self::decay($row),
        );
    }

    /**
     * Помеха проверки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return CheckAdvantageEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function check(array $row): CheckAdvantageEffect
    {
        return new CheckAdvantageEffect(
            SpecShape::int($row, 'amount'),
            SpecShape::bool($row, 'per_unit'),
            SpecShape::optionalString($row, 'scale'),
            SpecShape::bool($row, 'includes_hit'),
            SpecShape::stringList($row, 'characteristic_codes'),
            SpecShape::stringList($row, 'check_codes'),
            SpecShape::optionalString($row, 'source_code'),
            SpecShape::optionalInt($row, 'max_abs'),
        );
    }

    /**
     * Статус чувства.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return SenseStatusEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function senseStatus(array $row): SenseStatusEffect
    {
        $senseCode = SpecShape::string($row, 'sense_code');
        if ($senseCode === '') {
            throw new RuleSpecShapeException('sense_code');
        }

        $status = SpecShape::optionalString($row, 'status') ?? 'absent';
        if (!in_array($status, ['precise', 'imprecise', 'vague', 'absent'], true)) {
            throw new RuleSpecShapeException('status');
        }

        return new SenseStatusEffect($senseCode, $status);
    }

    /**
     * Затухание.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return StateDecay|null Узел или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function decay(array $row): ?StateDecay
    {
        return StateDecayShapes::optional($row);
    }
}
