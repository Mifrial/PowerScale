<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellArea;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCharge;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDamage;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDamageStep;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDefenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDuration;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellEffectSource;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellSenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellStateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellValue;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Тело заклинания.
 */
final class SpellSpecs
{
    /**
     * Читает spell. Нет длительности — instant.
     *
     * @param array<string|int, mixed> $document Документ способности.
     *
     * @return SpellSpec Тело.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function read(array $document): SpellSpec
    {
        $spell = SpecShape::object($document, 'spell') ?? [];
        $targeting = SpecShape::optionalString($spell, 'targeting');

        return new SpellSpec(
            self::value($spell, 'power'),
            self::value($spell, 'control'),
            self::duration($spell),
            $targeting,
            self::damage($spell),
            self::charge($spell),
            self::effects($spell),
            SpecShape::bool($spell, 'resisted_by_magic'),
            self::area($spell, $targeting),
        );
    }

    /**
     * Площадь заклинания.
     *
     * @param array<string, mixed> $spell Тело.
     * @param string|null $targeting Выбор цели.
     *
     * @return SpellArea|null Площадь или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function area(array $spell, ?string $targeting): ?SpellArea
    {
        $area = SpecShape::object($spell, 'area');
        if ($targeting === 'area') {
            if ($area === null) {
                throw new RuleSpecShapeException('area');
            }
        } elseif ($area !== null) {
            throw new RuleSpecShapeException('targeting');
        }

        if ($area === null) {
            return null;
        }

        $shape = SpecShape::string($area, 'shape');
        if (!in_array($shape, SpellArea::SHAPES, true)) {
            throw new RuleSpecShapeException('area.shape');
        }

        $size = self::effectSource($area, 'size');
        if ($size === null) {
            throw new RuleSpecShapeException('area.size');
        }

        return new SpellArea($shape, $size);
    }

    /**
     * Мощь или контроль. Нет ключа — нули.
     *
     * @param array<string, mixed> $spell Тело.
     * @param string $key Ключ.
     *
     * @return SpellValue Значение.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function value(array $spell, string $key): SpellValue
    {
        $value = SpecShape::object($spell, $key);
        if ($value === null) {
            return new SpellValue(new DimensionalNumber(0, 0), null);
        }

        if (($value['type'] ?? null) === 'parameter') {
            return new SpellValue(null, SpecShape::string($value, 'parameter_code'));
        }

        return new SpellValue(DimensionalNumbers::pair($value, $key), null);
    }

    /**
     * Длительность.
     *
     * @param array<string, mixed> $spell Тело.
     *
     * @return SpellDuration Длительность.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function duration(array $spell): SpellDuration
    {
        $duration = SpecShape::object($spell, 'duration');
        if ($duration === null) {
            return new SpellDuration('instant', null, null, null, null);
        }

        $limit = SpecShape::object($duration, 'limit');

        return new SpellDuration(
            SpecShape::string($duration, 'type'),
            self::intOrNumber($limit, 'value'),
            $limit === null ? null : SpecShape::string($limit, 'unit'),
            self::intOrNumber($duration, 'action_cost'),
            array_key_exists('power', $duration) ? self::value($duration, 'power') : null,
        );
    }

    /**
     * Урон.
     *
     * @param array<string, mixed> $spell Тело.
     *
     * @return SpellDamage|null Урон или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function damage(array $spell): ?SpellDamage
    {
        $damage = SpecShape::object($spell, 'damage');
        if ($damage === null) {
            return null;
        }

        $falloff = SpecShape::object($damage, 'falloff');

        return new SpellDamage(
            SpecShape::string($damage, 'damage_type_code'),
            SpecShape::string($damage, 'experience_keyword_code'),
            self::steps($damage),
            $falloff === null ? null : SpecShape::int($falloff, 'free_ipari'),
            $falloff === null ? null : SpecShape::int($falloff, 'size_per_extra_ipari'),
            $falloff === null ? null : DimensionalNumbers::required($falloff, 'min'),
        );
    }

    /**
     * Ступени урона.
     *
     * @param array<string, mixed> $damage Урон.
     *
     * @return array<int, SpellDamageStep> Ступени.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function steps(array $damage): array
    {
        // Канон поля — power_modify_steps; steps читаем для старых фикстур.
        $rows = array_key_exists('power_modify_steps', $damage)
            ? SpecShape::list($damage, 'power_modify_steps')
            : SpecShape::list($damage, 'steps');

        $steps = [];
        foreach ($rows as $row) {
            $row = SpecShape::requireMap($row, 'power_modify_steps');

            $steps[] = new SpellDamageStep(SpecShape::int($row, 'min_experience'), SpecShape::int($row, 'modify'));
        }

        return $steps;
    }

    /**
     * Заряд.
     *
     * @param array<string, mixed> $spell Тело.
     *
     * @return SpellCharge|null Заряд или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function charge(array $spell): ?SpellCharge
    {
        $charge = SpecShape::object($spell, 'charge');
        if ($charge === null) {
            return null;
        }

        $spend = SpecShape::object($charge, 'spend') ?? [];
        $durations = SpecShape::stringList($spend, 'exclude_duration_types');
        if ($durations === []) {
            $durations = SpecShape::stringList($spend, 'excluded_durations');
        }

        $creationMax = SpecShape::string($spend, 'creation_max');
        if ($creationMax === '') {
            $creationMax = SpecShape::string($charge, 'creation_max');
        }

        return new SpellCharge(
            SpecShape::string($charge, 'state_code'),
            SpecShape::int($charge, 'grant'),
            SpecShape::int($charge, 'default_cap'),
            SpecShape::int($spend, 'action_points'),
            SpecShape::int($spend, 'amount'),
            SpecShape::string($spend, 'keyword_code'),
            $durations,
            $creationMax,
        );
    }

    /**
     * Эффекты заклинания.
     *
     * @param array<string, mixed> $spell Тело.
     *
     * @return array<int, SpellEffect> Эффекты.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function effects(array $spell): array
    {
        $effects = [];
        foreach (SpecShape::list($spell, 'effects') as $row) {
            $row = SpecShape::requireMap($row, 'effects');
            $type = SpecShape::string($row, 'type');
            $effects[] = match ($type) {
                'sense' => self::senseEffect($row),
                'state' => self::stateEffect($row),
                'defense' => self::defenseEffect($row),
                default => throw new RuleSpecShapeException('type'),
            };
        }

        return $effects;
    }

    /**
     * Эффект чувства.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return SpellSenseEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function senseEffect(array $row): SpellSenseEffect
    {
        $senseCode = SpecShape::string($row, 'sense_code');
        if ($senseCode === '') {
            throw new RuleSpecShapeException('sense_code');
        }

        return new SpellSenseEffect(
            $senseCode,
            SpecShape::optionalString($row, 'status'),
            self::effectSource($row, 'radius'),
            self::effectSource($row, 'value'),
        );
    }

    /**
     * Эффект состояния на цели.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return SpellStateEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function stateEffect(array $row): SpellStateEffect
    {
        $stateCode = SpecShape::string($row, 'state_code');
        if ($stateCode === '') {
            throw new RuleSpecShapeException('state_code');
        }

        return new SpellStateEffect(
            $stateCode,
            self::effectSource($row, 'value'),
            SpecShape::optionalInt($row, 'max'),
            SpecShape::object($row, 'parameters') ?? [],
            SpecShape::optionalString($row, 'source_rule_code'),
        );
    }

    /**
     * Эффект временного слоя защиты.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return SpellDefenseEffect Эффект.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function defenseEffect(array $row): SpellDefenseEffect
    {
        $sourceCode = SpecShape::string($row, 'source_code');
        if ($sourceCode === '') {
            throw new RuleSpecShapeException('source_code');
        }

        $value = self::effectSource($row, 'value');
        if ($value === null) {
            throw new RuleSpecShapeException('value');
        }

        $targetItemCode = SpecShape::optionalString($row, 'target_item_code');

        return new SpellDefenseEffect(
            $sourceCode,
            $value,
            $targetItemCode === '' ? null : $targetItemCode,
        );
    }

    /**
     * Источник величины эффекта. Нет ключа — null.
     *
     * @param array<string, mixed> $row Строка эффекта.
     * @param string $key Ключ.
     *
     * @return SpellEffectSource|null Источник или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function effectSource(array $row, string $key): ?SpellEffectSource
    {
        $source = SpecShape::object($row, $key);
        if ($source === null) {
            return null;
        }

        $from = SpecShape::string($source, 'from');
        if (!in_array($from, ['power', 'sustain_power', 'control', 'parameter'], true)) {
            throw new RuleSpecShapeException($key . '.from');
        }

        $parameterCode = SpecShape::optionalString($source, 'parameter_code');
        if ($from === 'parameter' && ($parameterCode === null || $parameterCode === '')) {
            throw new RuleSpecShapeException($key . '.parameter_code');
        }

        if ($from !== 'parameter' && $parameterCode !== null) {
            throw new RuleSpecShapeException($key . '.parameter_code');
        }

        return new SpellEffectSource(
            $from,
            $parameterCode,
            DimensionalNumbers::optional($source, 'reference'),
        );
    }

    /**
     * Целое или размерное число.
     *
     * @param array<string, mixed>|null $document Документ.
     * @param string $key Ключ.
     *
     * @return int|DimensionalNumber|null Значение или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function intOrNumber(?array $document, string $key): int|DimensionalNumber|null
    {
        if ($document === null || !array_key_exists($key, $document) || $document[$key] === null) {
            return null;
        }

        $value = $document[$key];
        if (is_int($value)) {
            return $value;
        }

        return DimensionalNumbers::pair(SpecShape::requireMap($value, $key), $key);
    }
}
