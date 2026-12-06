<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ParameterCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckDifficulty;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRemoveTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateTickEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateValueStepTick;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Разбор тиков состояния.
 */
final class StateTicks
{
    /**
     * Упорядоченный список тиков.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, StateTickEffect> Тики.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function list(array $document): array
    {
        $ticks = [];
        foreach (SpecShape::list($document, 'ticks') as $row) {
            $ticks[] = self::one($row);
        }

        return $ticks;
    }

    /**
     * Каталог тиков по кодам выбора.
     *
     * Сейчас каталог несёт только `state_remove`: остальные тики привязаны
     * к состоянию целиком, а не к выбранному коду.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<string, array<int, StateTickEffect>> Коды и их тики.
     *
     * @throws RuleSpecShapeException Если ключ, список или тип тика чужие.
     */
    public static function byCode(array $document): array
    {
        $map = SpecShape::object($document, 'ticks_by_code');
        if ($map === null) {
            return [];
        }

        if ($map === []) {
            throw new RuleSpecShapeException('ticks_by_code');
        }

        $catalog = [];
        foreach ($map as $code => $rows) {
            if ($code === '') {
                throw new RuleSpecShapeException('ticks_by_code');
            }

            $items = $rows instanceof JsonObject ? $rows->getMembers() : $rows;
            if (!is_array($items) || !array_is_list($items) || $items === []) {
                throw new RuleSpecShapeException('ticks_by_code');
            }

            $ticks = [];
            foreach ($items as $row) {
                $tick = self::one($row);
                if (!$tick instanceof StateRemoveTick) {
                    throw new RuleSpecShapeException('ticks_by_code');
                }

                $ticks[] = $tick;
            }

            $catalog[$code] = $ticks;
        }

        return $catalog;
    }

    /**
     * Один тик.
     *
     * @param mixed $row Строка.
     *
     * @return StateTickEffect Тик.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function one(mixed $row): StateTickEffect
    {
        $row = SpecShape::requireMap($row, 'ticks');

        return match (SpecShape::string($row, 'type')) {
            'state_add' => new StateAddTick(
                self::stateCode($row, 'target_state_code'),
                Formulas::scalar($row, 'amount'),
                SpecShape::bool($row, 'per_unit'),
            ),
            'state_remove' => new StateRemoveTick(
                self::stateCode($row, 'target_state_code'),
                Formulas::scalar($row, 'amount'),
                SpecShape::bool($row, 'per_unit'),
            ),
            'state_raise' => new StateRaiseTick(
                self::stateCode($row, 'target_state_code'),
                SpecShape::int($row, 'every'),
                SpecShape::int($row, 'offset'),
            ),
            'state_value_step' => new StateValueStepTick(
                SpecShape::string($row, 'field'),
                Formulas::scalar($row, 'amount'),
                SpecShape::bool($row, 'remove_at_zero'),
            ),
            'parameter_check' => new ParameterCheckTick(
                self::checkCode($row, 'check_code'),
                self::stateCode($row, 'parameter'),
                SpecShape::string($row, 'on_success'),
                self::clampMax($row),
                Formulas::scalar($row, 'difficulty'),
            ),
            'state_check' => new StateCheckTick(
                self::checkCode($row, 'check_code'),
                self::stateCode($row, 'target_state_code'),
                SpecShape::int($row, 'at_least'),
                SpecShape::int($row, 'step'),
                self::difficulty($row),
                SpecShape::string($row, 'write'),
                SpecShape::string($row, 'when'),
            ),
            'damage_over_time' => self::damage($row),
            default => throw new RuleSpecShapeException('ticks'),
        };
    }

    /**
     * Периодический урон.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return DamageOverTimeTick Тик.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function damage(array $row): DamageOverTimeTick
    {
        $damage = SpecShape::object($row, 'damage');
        if ($damage === null) {
            throw new RuleSpecShapeException('damage');
        }

        $kind = SpecShape::string($damage, 'kind');
        if (!in_array($kind, ['value', 'fixed', 'parameter'], true)) {
            throw new RuleSpecShapeException('damage');
        }

        $period = SpecShape::object($row, 'periodicity');

        return new DamageOverTimeTick(
            $kind,
            $kind === 'parameter' ? self::stateCode($damage, 'parameter') : null,
            $kind === 'fixed' ? SpecShape::int($damage, 'amount') : 0,
            SpecShape::optionalString($row, 'damage_type_code'),
            $period === null ? null : StateParameters::periodicity($period),
            StateDecayShapes::optional($row),
        );
    }

    /**
     * Сложность проверки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return StateCheckDifficulty Сложность.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function difficulty(array $row): StateCheckDifficulty
    {
        $difficulty = SpecShape::object($row, 'difficulty');
        if ($difficulty === null) {
            throw new RuleSpecShapeException('difficulty');
        }

        $kind = SpecShape::string($difficulty, 'kind');
        if ($kind !== 'exponential') {
            throw new RuleSpecShapeException('difficulty');
        }

        return new StateCheckDifficulty($kind, SpecShape::int($difficulty, 'base'));
    }

    /**
     * Потолок параметра: value или число.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return string|int Значение.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function clampMax(array $row): string|int
    {
        if (!array_key_exists('clamp_max', $row)) {
            throw new RuleSpecShapeException('clamp_max');
        }

        $value = $row['clamp_max'];
        if (is_int($value) || $value === 'value') {
            return $value;
        }

        throw new RuleSpecShapeException('clamp_max');
    }

    /**
     * Непустой код.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return string Значение.
     *
     * @throws RuleSpecShapeException Если код пуст.
     */
    private static function stateCode(array $row, string $key): string
    {
        $code = SpecShape::string($row, $key);
        if ($code === '') {
            throw new RuleSpecShapeException($key);
        }

        return $code;
    }

    /**
     * Непустой код проверки.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return string Значение.
     *
     * @throws RuleSpecShapeException Если код пуст.
     */
    private static function checkCode(array $row, string $key): string
    {
        return self::stateCode($row, $key);
    }
}
