<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityAggregate;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityBase;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\DerivedLevel;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ProcessCloseSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellSourcePower;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StudyPaths;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Общие поля способности.
 */
final class AbilityBases
{
    /**
     * Читает базу. Вложенные зоны и требования сохраняются как разобранные списки.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return AbilityBase База.
     *
     * @throws RuleSpecShapeException Если grants чужой формы.
     */
    public static function read(array $document): AbilityBase // phpcs:ignore MifrialCodingStandard.Metrics.MethodQuality.MethodTooLong -- конструктор AbilityBase перечисляет 47 полей.
    {
        return new AbilityBase(
            AbilityZones::read($document),
            AbilityRequirements::read($document),
            AbilityGrants::blocks($document),
            ActionEffects::list($document),
            AbilityParameters::read($document),
            SpecShape::optionalString($document, 'parent_ability_code'),
            SpecShape::optionalString($document, 'attack_mode'),
            SpecShape::optionalInt($document, 'min_total_action_cost'),
            SpecShape::optionalInt($document, 'strike_count'),
            SpecShape::bool($document, 'distinct_weapons'),
            SpecShape::bool($document, 'same_weapon'),
            SpecShape::optionalInt($document, 'min_weapons'),
            SpecShape::optionalInt($document, 'max_weapons'),
            SpecShape::bool($document, 'lift_parent_max_weapons'),
            SpecShape::optionalInt($document, 'max_targets'),
            SpecShape::optionalInt($document, 'wide_target_check_advantage'),
            SpecShape::optionalString($document, 'combat_action'),
            SpecShape::bool($document, 'peak_concentration'),
            SpecShape::bool($document, 'will_focus'),
            SpecShape::bool($document, 'long_tension'),
            SpecShape::bool($document, 'multiple'),
            SpecShape::optionalString($document, 'weapon_item_code'),
            SpecShape::optionalString($document, 'group_code'),
            SpecShape::optionalString($document, 'domain_ref'),
            SpecShape::optionalString($document, 'knowledge_template_field'),
            SpecShape::optionalString($document, 'parent_knowledge_field'),
            SpecShape::optionalInt($document, 'movement_step_size_delta'),
            SpecShape::optionalInt($document, 'base_size_delta'),
            AbilityCombat::hit($document),
            AbilityCombat::push($document),
            AbilityCombat::spellUpgrade($document),
            AbilityCombat::saturation($document),
            AbilityCombat::nextDifficulty($document),
            AbilityCombat::touch($document),
            AbilityTactics::cover($document),
            AbilityCombat::knownDefense($document),
            AbilityCombat::strikeUpgrade($document),
            self::aggregate($document),
            self::derivedLevel($document),
            AbilityCombat::dodgePenalty($document),
            DimensionalNumbers::optionalCharacteristic($document, 'dodge_efficiency'),
            SpecShape::optionalString($document, 'dodge_soak'),
            self::closesParentProcess($document),
            ReactionSpecs::read($document),
            AbilityTactics::maneuver($document),
            StrikeManeuverSpecs::read($document),
            StrikeManeuverSpecs::boost($document),
            self::study($document),
            self::spellSourcePower($document),
            SpecShape::bool($document, 'concomitant'),
            SceneVfx::list($document),
        );
    }

    /**
     * Бонус к мощи источника. Нет ключа — null.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return SpellSourcePower|null Бонус или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function spellSourcePower(array $document): ?SpellSourcePower
    {
        $row = SpecShape::object($document, 'spell_source_power');
        if ($row === null) {
            return null;
        }

        $scope = SpecShape::requireMap($row['scope'] ?? null, 'scope');
        $kind = SpecShape::string($scope, 'kind');
        $itemCode = null;
        $targetCode = null;
        if ($kind === 'item') {
            $itemCode = SpecShape::string($scope, 'item_code');
        } elseif ($kind === 'source') {
            $targetCode = SpecShape::string($scope, 'target_code');
        } elseif ($kind !== 'any' && $kind !== 'innate') {
            throw new RuleSpecShapeException('scope');
        }

        return new SpellSourcePower(
            $kind,
            $itemCode,
            $targetCode,
            SpecShape::bool($row, 'path_scoped'),
            Formulas::scalar($row, 'amount'),
        );
    }

    /**
     * Правило изучения в рамках пути. Нет ключа — null.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return StudyPaths|null Набор путей или null.
     *
     * @throws RuleSpecShapeException Если нет domain_ref или форма чужая.
     */
    private static function study(array $document): ?StudyPaths
    {
        $row = SpecShape::object($document, 'study');
        if ($row === null) {
            return null;
        }

        if ((SpecShape::optionalString($document, 'domain_ref') ?? '') === '') {
            throw new RuleSpecShapeException('study');
        }

        $paths = StudyPaths::optional($row, 'paths');
        if ($paths === null) {
            throw new RuleSpecShapeException('study');
        }

        return $paths;
    }

    /**
     * Закрытие процесса-родителя. Нет ключа — null, без родителя — ошибка.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return ProcessCloseSpec|null Описание или null.
     *
     * @throws RuleSpecShapeException Если нет parent_ability_code или форма чужая.
     */
    private static function closesParentProcess(array $document): ?ProcessCloseSpec
    {
        $row = SpecShape::object($document, 'closes_parent_process');
        if ($row === null) {
            return null;
        }

        $parent = SpecShape::optionalString($document, 'parent_ability_code');
        if ($parent === null || $parent === '') {
            throw new RuleSpecShapeException('closes_parent_process');
        }

        return new ProcessCloseSpec(
            ProcessCounters::readThresholds($row, 'requires_counters'),
            ProcessCounters::readStrikeModifier($row, 'strike'),
        );
    }

    /**
     * Агрегат. Нет ключа — null.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return \Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityAggregate|null Агрегат или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function aggregate(array $document): ?AbilityAggregate
    {
        $row = SpecShape::object($document, 'aggregate');
        if ($row === null) {
            return null;
        }

        return new AbilityAggregate(
            SpecShape::string($row, 'characteristic_code'),
            SpecShape::string($row, 'method_keyword'),
            SpecShape::intList($row, 'levels'),
        );
    }

    /**
     * Производный уровень. Нет ключа — null.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return \Mifrial\Roleplay\Rule\Dto\Spec\Ability\DerivedLevel|null Уровень или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function derivedLevel(array $document): ?DerivedLevel
    {
        $row = SpecShape::object($document, 'derived_level');
        if ($row === null) {
            return null;
        }

        return new DerivedLevel(
            SpecShape::string($row, 'source_keyword'),
            SpecShape::intList($row, 'thresholds'),
        );
    }
}
