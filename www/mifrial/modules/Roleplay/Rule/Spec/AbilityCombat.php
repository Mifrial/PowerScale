<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\DodgeRangedPenalty;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\AttackHit;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\AutoHit;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\HitResolution;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\NoneHit;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\KnownAttackDefense;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\NextCastDifficulty;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\PushSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChain;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChargeCap;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChargeCapStep;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellSaturation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellTouch;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgrade;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeScope;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeSteps;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeRange;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeResourceSpend;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StrikeUpgrade;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StrikeUpgradeMode;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Боевые поля способности. Это контракт правила, не расчёт боя.
 */
final class AbilityCombat
{
    /**
     * Доставка попадания. Нет ключа — null.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return HitResolution|null Доставка или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function hit(array $document): ?HitResolution
    {
        $hit = SpecShape::object($document, 'hit_resolution');
        if ($hit === null) {
            return null;
        }

        $type = SpecShape::string($hit, 'type');

        return match ($type) {
            'none' => new NoneHit(),
            'attack' => new AttackHit(),
            'auto' => new AutoHit(SpecShape::int($hit, 'rating')),
            default => throw new RuleSpecShapeException('hit_resolution'),
        };
    }

    /**
     * Толчок.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return PushSpec|null Толчок или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function push(array $document): ?PushSpec
    {
        $push = SpecShape::object($document, 'push');
        if ($push === null) {
            return null;
        }

        return new PushSpec(
            SpecShape::optionalString($push, 'pool') ?? '',
            SpecShape::optionalString($push, 'damage') ?? '',
            SpecShape::string($push, 'profiles'),
            self::divisors($push),
            SpecShape::optionalString($push, 'block_profiles') ?? 'any',
            SpecShape::optionalString($push, 'check') ?? 'check-push',
            SpecShape::optionalInt($push, 'damage_modifier') ?? -3,
            SpecShape::optionalInt($push, 'stability_bonus_cap') ?? 6,
        );
    }

    /**
     * Насыщение.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return SpellSaturation|null Насыщение или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function saturation(array $document): ?SpellSaturation
    {
        $row = SpecShape::object($document, 'spell_saturation');
        if ($row === null) {
            return null;
        }

        return new SpellSaturation(
            SpecShape::int($row, 'min_rating'),
            SpecShape::int($row, 'rating_per_step'),
            SpecShape::int($row, 'power_per_step'),
        );
    }

    /**
     * Следующая сложность.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return NextCastDifficulty|null Сложность или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function nextDifficulty(array $document): ?NextCastDifficulty
    {
        $row = SpecShape::object($document, 'next_cast_difficulty');
        if ($row === null) {
            return null;
        }

        return new NextCastDifficulty(
            SpecShape::int($row, 'min_remaining_rating'),
            SpecShape::int($row, 'delta'),
            SpecShape::optionalString($row, 'source_code'),
        );
    }

    /**
     * Касание.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return SpellTouch|null Касание или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function touch(array $document): ?SpellTouch
    {
        $row = SpecShape::object($document, 'spell_touch');
        if ($row === null) {
            return null;
        }

        return new SpellTouch(SpecShape::bool($row, 'weapon_damage'), SpecShape::int($row, 'attack_sr_bonus'));
    }

    /**
     * Защита от известной атаки.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return KnownAttackDefense|null Защита или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function knownDefense(array $document): ?KnownAttackDefense
    {
        $row = SpecShape::object($document, 'known_attack_defense');
        if ($row === null) {
            return null;
        }

        return new KnownAttackDefense(SpecShape::int($row, 'delta'), SpecShape::optionalString($row, 'source_code'));
    }

    /**
     * Штраф к эффективности уклонения от дальней атаки.
     *
     * Сейчас правило описывает только выстрел: `profile_type = shoot`.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return DodgeRangedPenalty|null Штраф или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function dodgePenalty(array $document): ?DodgeRangedPenalty
    {
        $row = SpecShape::object($document, 'dodge_ranged_penalty');
        if ($row === null) {
            return null;
        }

        return new DodgeRangedPenalty(
            SpecShape::string($row, 'profile_type'),
            DimensionalNumbers::required($row, 'distance'),
            SpecShape::int($row, 'delta'),
        );
    }

    /**
     * Улучшение заклинания.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return SpellUpgrade|null Улучшение или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function spellUpgrade(array $document): ?SpellUpgrade
    {
        $row = SpecShape::object($document, 'spell_upgrade');
        if ($row === null) {
            return null;
        }

        if (array_key_exists('effects', $row)) {
            return self::upgradePackage($row, $document);
        }

        return self::legacyUpgrade($row, $document);
    }

    /**
     * Пакетная форма улучшения.
     *
     * @param array<string, mixed> $row Строка улучшения.
     * @param array<string|int, mixed> $document Документ способности.
     *
     * @return SpellUpgrade Пакет.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function upgradePackage(array $row, array $document): SpellUpgrade
    {
        self::rejectKeys($row, self::legacyUpgradeKeys(), 'spell_upgrade');

        $activation = SpecShape::optionalString($row, 'activation') ?? 'cast';
        if ($activation !== 'cast' && $activation !== 'passive') {
            throw new RuleSpecShapeException('spell_upgrade.activation');
        }

        $effects = SpellCastEffects::read(
            $row,
            'effects',
            SpellCastEffects::MODE_UPGRADE,
            'spell_upgrade.effects',
        );
        if ($effects === []) {
            throw new RuleSpecShapeException('spell_upgrade.effects');
        }

        $steps = self::upgradeSteps($row);
        $scope = self::upgradeScope($row, $document);
        self::assertPackage($activation, $effects, $steps);

        return new SpellUpgrade($activation, $effects, $scope, $steps);
    }

    /**
     * Старая плоская форма: только чтение.
     *
     * @param array<string, mixed> $row Строка улучшения.
     * @param array<string|int, mixed> $document Документ способности.
     *
     * @return SpellUpgrade Пакет.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function legacyUpgrade(array $row, array $document): SpellUpgrade
    {
        self::rejectKeys($row, ['activation', 'scope', 'steps'], 'spell_upgrade');

        $penetration = SpecShape::optionalInt($row, 'resistance_penetration_per_step');
        $range = self::upgradeRange($row);
        if ($penetration !== null && $range !== null) {
            throw new RuleSpecShapeException('spell_upgrade.range');
        }

        $resourceSpend = self::upgradeResourceSpend($row);
        if ($resourceSpend !== null && ($penetration !== null || $range !== null)) {
            throw new RuleSpecShapeException('spell_upgrade.resource_spend');
        }

        $chargeCap = self::chargeCap($row);
        $chain = self::chain($row);
        $actionPoints = SpecShape::int($row, 'action_point_delta');
        $advantage = SpecShape::optionalInt($row, 'check_advantage');
        $advantageSource = SpecShape::optionalString($row, 'check_advantage_source');
        $statePermanence = SpecShape::bool($row, 'state_permanence');

        $effects = [];
        if ($actionPoints !== 0) {
            $effects[] = new SpellCastEffect('action_points', $actionPoints);
        }

        if ($advantage !== null && $advantage !== 0) {
            $effects[] = new SpellCastEffect('check_advantage', $advantage, false, $advantageSource);
        }

        if ($penetration !== null) {
            $effects[] = new SpellCastEffect('resistance_penetration', $penetration, true);
        }

        if ($range !== null) {
            $effects[] = new SpellCastEffect(
                'range',
                powerPerStep: $range->getPowerPerStep(),
                controlBase: $range->getControlBase(),
            );
        }

        if ($resourceSpend !== null) {
            $effects[] = new SpellCastEffect(
                'resource_spend',
                resourceKind: $resourceSpend->getResourceKind(),
                powerPerSpend: $resourceSpend->getPowerPerSpend(),
                controlPerSpend: $resourceSpend->getControlPerSpend(),
            );
        }

        if ($chain !== null) {
            $effects[] = new SpellCastEffect('chain', chain: $chain);
        }

        if ($chargeCap !== null) {
            $effects[] = new SpellCastEffect('charge_cap', chargeCap: $chargeCap);
        }

        if ($statePermanence) {
            $effects[] = new SpellCastEffect('state_permanence');
        }

        $activation = count($effects) === 1 && $effects[0]->getType() === 'charge_cap' ? 'passive' : 'cast';
        $anySpell = SpecShape::bool($row, 'any_spell');
        $parent = SpecShape::optionalString($document, 'parent_ability_code');
        $scope = new SpellUpgradeScope(
            self::legacySpellScope($anySpell, $parent),
            null,
            $anySpell || SpecShape::bool($row, 'any_path') ? 'any' : 'own',
            SpecShape::stringList($row, 'keyword_codes'),
        );
        $steps = $penetration === null ? null : new SpellUpgradeSteps(null, 1);

        return new SpellUpgrade($activation, $effects, $scope, $steps);
    }

    /**
     * Шаги пакета.
     *
     * @param array<string, mixed> $row Строка улучшения.
     *
     * @return SpellUpgradeSteps|null Шаги или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function upgradeSteps(array $row): ?SpellUpgradeSteps
    {
        $steps = SpecShape::object($row, 'steps');
        if ($steps === null) {
            return null;
        }

        self::assertKeys($steps, ['max', 'required_power_per_step'], 'spell_upgrade.steps');
        $max = SpecShape::optionalInt($steps, 'max');
        $power = SpecShape::optionalInt($steps, 'required_power_per_step') ?? 0;
        if (($max !== null && $max < 1) || $power < 0) {
            throw new RuleSpecShapeException('spell_upgrade.steps');
        }

        return new SpellUpgradeSteps($max, $power);
    }

    /**
     * Область применимости пакета.
     *
     * @param array<string, mixed> $row Строка улучшения.
     * @param array<string|int, mixed> $document Документ способности.
     *
     * @return SpellUpgradeScope Область.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function upgradeScope(array $row, array $document): SpellUpgradeScope
    {
        $parent = SpecShape::optionalString($document, 'parent_ability_code');
        $defaultSpell = $parent !== null && $parent !== '' ? 'parent' : 'any';
        $scope = SpecShape::object($row, 'scope');
        if ($scope === null) {
            return new SpellUpgradeScope($defaultSpell, null, 'own', []);
        }

        self::assertKeys($scope, ['spell', 'code', 'path', 'keywords'], 'spell_upgrade.scope');
        $spell = SpecShape::optionalString($scope, 'spell') ?? $defaultSpell;
        if (!in_array($spell, ['any', 'parent', 'code'], true)) {
            throw new RuleSpecShapeException('spell_upgrade.scope');
        }

        $code = SpecShape::optionalString($scope, 'code');
        if ($spell === 'code') {
            if ($code === null || $code === '') {
                throw new RuleSpecShapeException('spell_upgrade.scope');
            }
        } elseif ($code !== null) {
            throw new RuleSpecShapeException('spell_upgrade.scope');
        }

        $path = SpecShape::optionalString($scope, 'path') ?? 'own';
        if ($path !== 'any' && $path !== 'own') {
            throw new RuleSpecShapeException('spell_upgrade.scope');
        }

        if ($spell === 'parent' && ($parent === null || $parent === '')) {
            throw new RuleSpecShapeException('spell_upgrade.scope');
        }

        return new SpellUpgradeScope($spell, $code, $path, SpecShape::stringList($scope, 'keywords'));
    }

    /**
     * Ограничения активации и комбинации эффектов.
     *
     * @param string $activation cast или passive.
     * @param array<int, SpellCastEffect> $effects Эффекты.
     * @param SpellUpgradeSteps|null $steps Шаги.
     *
     * @return void
     *
     * @throws RuleSpecShapeException Если пакет некорректен.
     */
    private static function assertPackage(string $activation, array $effects, ?SpellUpgradeSteps $steps): void
    {
        $chargeCaps = 0;
        foreach ($effects as $effect) {
            if ($effect->getType() === 'charge_cap') {
                $chargeCaps += 1;
            }

            if (
                $effect->getType() === 'resistance_penetration'
                && $effect->isPerStep()
                && $steps === null
            ) {
                throw new RuleSpecShapeException('spell_upgrade.steps');
            }
        }

        if ($activation === 'passive') {
            if ($chargeCaps !== 1 || count($effects) !== 1) {
                throw new RuleSpecShapeException('spell_upgrade.effects');
            }

            return;
        }

        if ($chargeCaps !== 0) {
            throw new RuleSpecShapeException('spell_upgrade.effects');
        }
    }

    /**
     * Старая проверка заклинания.
     *
     * @param bool $anySpell Улучшение подходит к любому.
     * @param string|null $parent Родитель.
     *
     * @return string any или parent.
     */
    private static function legacySpellScope(bool $anySpell, ?string $parent): string
    {
        if ($anySpell) {
            return 'any';
        }

        return $parent !== null && $parent !== '' ? 'parent' : 'any';
    }

    /**
     * Отказ на ключи чужой формы.
     *
     * @param array<string, mixed> $row Строка.
     * @param array<int, string> $keys Запрещённые ключи.
     * @param string $path Путь ошибки.
     *
     * @return void
     *
     * @throws RuleSpecShapeException Если ключ есть.
     */
    private static function rejectKeys(array $row, array $keys, string $path): void
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row)) {
                throw new RuleSpecShapeException($path);
            }
        }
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
     * Поля старой плоской формы.
     *
     * @return array<int, string> Ключи.
     */
    private static function legacyUpgradeKeys(): array
    {
        return [
            'action_point_delta',
            'charge_cap',
            'check_advantage',
            'any_path',
            'resistance_penetration_per_step',
            'chain',
            'keyword_codes',
            'check_advantage_source',
            'range',
            'state_permanence',
            'any_spell',
            'resource_spend',
        ];
    }

    /**
     * Заём ресурса предмета за шаги улучшения.
     *
     * @param array<string, mixed> $row Строка улучшения.
     *
     * @return SpellUpgradeResourceSpend|null Форма или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function upgradeResourceSpend(array $row): ?SpellUpgradeResourceSpend
    {
        $resource = SpecShape::object($row, 'resource_spend');
        if ($resource === null) {
            return null;
        }

        $kind = SpecShape::string($resource, 'resource_kind');
        if ($kind !== 'item_mana') {
            throw new RuleSpecShapeException('spell_upgrade.resource_spend');
        }

        $power = SpecShape::int($resource, 'power_per_spend');
        $control = SpecShape::int($resource, 'control_per_spend');
        if ($power < 1 || $control > 0) {
            throw new RuleSpecShapeException('spell_upgrade.resource_spend');
        }

        return new SpellUpgradeResourceSpend($kind, $power, $control);
    }

    /**
     * Дальность улучшения каста.
     *
     * @param array<string, mixed> $row Строка улучшения.
     *
     * @return SpellUpgradeRange|null Форма или null.
     *
     * @throws RuleSpecShapeException Если форма чужая или шаги вырождены.
     */
    private static function upgradeRange(array $row): ?SpellUpgradeRange
    {
        $range = SpecShape::object($row, 'range');
        if ($range === null) {
            return null;
        }

        $powerStep = SpecShape::int($range, 'power_per_step');
        $control = SpecShape::int($range, 'control_base');
        if ($powerStep < 1 || $control < 0) {
            throw new RuleSpecShapeException('spell_upgrade.range');
        }

        return new SpellUpgradeRange($powerStep, $control);
    }

    /**
     * Улучшение удара.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return StrikeUpgrade|null Улучшение или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function strikeUpgrade(array $document): ?StrikeUpgrade
    {
        $row = SpecShape::object($document, 'strike_upgrade');
        if ($row === null) {
            return null;
        }

        $modes = [];
        foreach (SpecShape::list($row, 'modes') as $mode) {
            $mode = SpecShape::requireMap($mode, 'modes');

            $modes[] = new StrikeUpgradeMode(
                SpecShape::string($mode, 'code'),
                SpecShape::string($mode, 'label'),
                SpecShape::int($mode, 'injury_check_advantage'),
            );
        }

        return new StrikeUpgrade(
            SpecShape::string($row, 'exclusive_group'),
            $modes,
            SpecShape::bool($row, 'requires_physiology'),
        );
    }

    /**
     * Делители толчка.
     *
     * @param array<string, mixed> $push Толчок.
     *
     * @return array<string, int> Словарь.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function divisors(array $push): array
    {
        $source = SpecShape::object($push, 'posture_rating_divisor_by_damage_type') ?? [];
        $divisors = [];
        foreach ($source as $code => $value) {
            if (!is_int($value)) {
                throw new RuleSpecShapeException('posture_rating_divisor_by_damage_type');
            }

            $divisors[$code] = $value;
        }

        return $divisors;
    }

    /**
     * Потолок зарядов.
     *
     * @param array<string, mixed> $upgrade Улучшение.
     *
     * @return SpellChargeCap|null Потолок или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function chargeCap(array $upgrade): ?SpellChargeCap
    {
        $cap = SpecShape::object($upgrade, 'charge_cap');
        if ($cap === null) {
            return null;
        }

        $steps = [];
        foreach (SpecShape::list($cap, 'steps') as $step) {
            $step = SpecShape::requireMap($step, 'steps');

            $steps[] = new SpellChargeCapStep(
                SpecShape::int($step, 'min_experience'),
                SpecShape::optionalInt($step, 'cap'),
                SpecShape::optionalInt($step, 'per_experience'),
            );
        }

        return new SpellChargeCap(
            SpecShape::int($cap, 'base'),
            SpecShape::string($cap, 'experience_keyword_code'),
            $steps,
        );
    }

    /**
     * Цепь.
     *
     * @param array<string, mixed> $upgrade Улучшение.
     *
     * @return SpellChain|null Цепь или null.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function chain(array $upgrade): ?SpellChain
    {
        $chain = SpecShape::object($upgrade, 'chain');
        if ($chain === null) {
            return null;
        }

        return new SpellChain(
            SpecShape::int($chain, 'damage_size_per_hop'),
            DimensionalNumbers::required($chain, 'min'),
            SpecShape::string($chain, 'retarget'),
            SpecShape::string($chain, 'same_target'),
        );
    }
}
