<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChain;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChargeCap;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChargeCapStep;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Типизированные эффекты улучшения каста или магического инструмента.
 */
final class SpellCastEffects
{
    /**
     * Режим улучшения: доступны все типы эффектов.
     */
    public const MODE_UPGRADE = 'upgrade';

    /**
     * Режим инструмента: только фиксированные эффекты предмета.
     */
    public const MODE_INSTRUMENT = 'instrument';

    /**
     * Типы, которые в одном пакете не повторяются.
     */
    private const UNIQUE_TYPES = [
        'range',
        'resource_spend',
        'chain',
        'charge_cap',
        'state_permanence',
    ];

    /**
     * Эффекты инструмента в первом срезе.
     */
    private const INSTRUMENT_TYPES = [
        'action_points',
        'resistance_penetration',
        'check_advantage',
        'state_permanence',
    ];

    /**
     * Список эффектов. Нет ключа — пустой список.
     *
     * @param array<string|int, mixed> $document Документ.
     * @param string $key Ключ списка.
     * @param string $mode Режим upgrade или instrument.
     * @param string $path Путь ошибки.
     *
     * @return array<int, SpellCastEffect> Эффекты.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function read(array $document, string $key, string $mode, string $path = ''): array
    {
        if (!array_key_exists($key, $document) || $document[$key] === null) {
            return [];
        }

        $path = $path === '' ? $key : $path;
        $effects = [];
        $seen = [];
        foreach (SpecShape::list($document, $key) as $row) {
            $effect = self::one(SpecShape::requireMap($row, $path), $mode, $path);
            self::remember($seen, $effect, $path);
            $effects[] = $effect;
        }

        return $effects;
    }

    /**
     * Один эффект.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $mode Режим upgrade или instrument.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function one(array $row, string $mode, string $path = 'effect'): SpellCastEffect
    {
        $type = SpecShape::string($row, 'type');
        if ($mode === self::MODE_INSTRUMENT) {
            if (!in_array($type, self::INSTRUMENT_TYPES, true)) {
                throw new RuleSpecShapeException($path);
            }

            if ($type === 'resistance_penetration' && ($row['per_step'] ?? false) !== false) {
                throw new RuleSpecShapeException($path);
            }
        }

        return match ($type) {
            'action_points' => self::actionPoints($row, $path),
            'resistance_penetration' => self::penetration($row, $path),
            'check_advantage' => self::advantage($row, $path),
            'range' => self::range($row, $path),
            'resource_spend' => self::resourceSpend($row, $path),
            'chain' => self::chain($row, $path),
            'charge_cap' => self::chargeCap($row, $path),
            'state_permanence' => self::statePermanence($row, $path),
            default => throw new RuleSpecShapeException($path),
        };
    }

    /**
     * Есть пошаговый эффект.
     *
     * @param array<int, SpellCastEffect> $effects Эффекты.
     *
     * @return bool true, если шаг влияет на величину.
     */
    public static function hasPerStep(array $effects): bool
    {
        foreach ($effects as $effect) {
            if (
                $effect->getType() === 'range'
                || $effect->getType() === 'resource_spend'
                || ($effect->getType() === 'resistance_penetration' && $effect->isPerStep())
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Один эффект action_points.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function actionPoints(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'value'], $path);

        return new SpellCastEffect('action_points', SpecShape::int($row, 'value'));
    }

    /**
     * Один эффект resistance_penetration.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function penetration(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'value', 'per_step', 'source'], $path);
        $value = SpecShape::int($row, 'value');
        if ($value <= 0) {
            throw new RuleSpecShapeException($path);
        }

        return new SpellCastEffect(
            'resistance_penetration',
            $value,
            self::optionalBool($row, 'per_step', $path),
            self::source($row, $path),
        );
    }

    /**
     * Один эффект check_advantage.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function advantage(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'value', 'source'], $path);

        return new SpellCastEffect(
            'check_advantage',
            SpecShape::int($row, 'value'),
            false,
            self::source($row, $path),
        );
    }

    /**
     * Один эффект range.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function range(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'power_per_step', 'control_base'], $path);
        $power = SpecShape::int($row, 'power_per_step');
        $control = SpecShape::int($row, 'control_base');
        if ($power < 1 || $control < 0) {
            throw new RuleSpecShapeException($path);
        }

        return new SpellCastEffect(
            'range',
            powerPerStep: $power,
            controlBase: $control,
        );
    }

    /**
     * Один эффект resource_spend.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function resourceSpend(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'resource_kind', 'power_per_spend', 'control_per_spend'], $path);
        if (SpecShape::string($row, 'resource_kind') !== 'item_mana') {
            throw new RuleSpecShapeException($path);
        }

        $power = SpecShape::int($row, 'power_per_spend');
        $control = SpecShape::int($row, 'control_per_spend');
        if ($power < 1 || $control > 0) {
            throw new RuleSpecShapeException($path);
        }

        return new SpellCastEffect(
            'resource_spend',
            resourceKind: 'item_mana',
            powerPerSpend: $power,
            controlPerSpend: $control,
        );
    }

    /**
     * Один эффект chain.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function chain(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'min', 'retarget', 'same_target', 'damage_size_per_hop'], $path);
        $chain = new SpellChain(
            SpecShape::int($row, 'damage_size_per_hop'),
            DimensionalNumbers::required($row, 'min'),
            SpecShape::string($row, 'retarget'),
            SpecShape::string($row, 'same_target'),
        );

        return new SpellCastEffect('chain', chain: $chain);
    }

    /**
     * Один эффект charge_cap.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function chargeCap(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type', 'base', 'steps', 'experience_keyword_code'], $path);
        $steps = [];
        foreach (SpecShape::list($row, 'steps') as $step) {
            $step = SpecShape::requireMap($step, $path);
            self::assertKeys($step, ['min_experience', 'cap', 'per_experience'], $path);
            $steps[] = new SpellChargeCapStep(
                SpecShape::int($step, 'min_experience'),
                SpecShape::optionalInt($step, 'cap'),
                SpecShape::optionalInt($step, 'per_experience'),
            );
        }

        $cap = new SpellChargeCap(
            SpecShape::int($row, 'base'),
            SpecShape::string($row, 'experience_keyword_code'),
            $steps,
        );

        return new SpellCastEffect('charge_cap', chargeCap: $cap);
    }

    /**
     * Один эффект state_permanence.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return SpellCastEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function statePermanence(array $row, string $path): SpellCastEffect
    {
        self::assertKeys($row, ['type'], $path);

        return new SpellCastEffect('state_permanence');
    }

    /**
     * Необязательный bool.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $key Ключ.
     * @param string $path Путь ошибки.
     *
     * @return bool Значение.
     *
     * @throws RuleSpecShapeException Если значение не bool.
     */
    private static function optionalBool(array $row, string $key, string $path): bool
    {
        if (!array_key_exists($key, $row) || $row[$key] === null) {
            return false;
        }

        $value = $row[$key];
        if (!is_bool($value)) {
            throw new RuleSpecShapeException($path);
        }

        return $value;
    }

    /**
     * Необязательный непустой источник.
     *
     * @param array<string, mixed> $row Строка.
     * @param string $path Путь ошибки.
     *
     * @return string|null Источник или null.
     *
     * @throws RuleSpecShapeException Если строка пустая.
     */
    private static function source(array $row, string $path): ?string
    {
        $source = SpecShape::optionalString($row, 'source');
        if ($source === '') {
            throw new RuleSpecShapeException($path);
        }

        return $source;
    }

    /**
     * Проверяет, что лишних полей нет.
     *
     * @param array<string, mixed> $row Строка.
     * @param array<int, string> $allowed Поля.
     * @param string $path Путь ошибки.
     *
     * @return void
     *
     * @throws RuleSpecShapeException Если поле лишнее.
     */
    private static function assertKeys(array $row, array $allowed, string $path): void
    {
        if (array_diff(array_keys($row), $allowed) !== []) {
            throw new RuleSpecShapeException($path);
        }
    }

    /**
     * Нескалярные эффекты не повторяются.
     *
     * @param array<string, true> $seen Уже встреченные.
     * @param SpellCastEffect $effect Эффект.
     * @param string $path Путь ошибки.
     *
     * @return void
     *
     * @throws RuleSpecShapeException Если эффект повторён.
     */
    private static function remember(array &$seen, SpellCastEffect $effect, string $path): void
    {
        $type = $effect->getType();
        if (!in_array($type, self::UNIQUE_TYPES, true)) {
            return;
        }

        if (isset($seen[$type])) {
            throw new RuleSpecShapeException($path);
        }

        $seen[$type] = true;
    }
}
