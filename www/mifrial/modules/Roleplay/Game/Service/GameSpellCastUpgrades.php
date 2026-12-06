<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterStudyPaths;
use Mifrial\Roleplay\Game\Dto\GameSpellCastAppliedUpgrade;
use Mifrial\Roleplay\Game\Dto\GameSpellCastInstrument;
use Mifrial\Roleplay\Game\Dto\GameSpellCastUpgradeResolution;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Mechanic\Dto\RollAdvantage;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilitySpellSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\AttackHit;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellChain;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgrade;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellUpgradeResourceSpend;
use Mifrial\Roleplay\Rule\Spec\SpellCastEffects;

/**
 * Разрешение улучшений каста по форме spell_upgrade.
 */
final class GameSpellCastUpgrades
{
    private readonly CharacterStudyPaths $paths;

    private readonly GameSpellChainHop $chain;

    /**
     * Создаёт разрешение улучшений.
     *
     * @return void
     */
    public function __construct()
    {
        $this->paths = new CharacterStudyPaths();
        $this->chain = new GameSpellChainHop();
    }

    /**
     * Проверяет выбранные улучшения и собирает их эффект.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param CharacterChoices $model Выборы кастера.
     * @param array<string, mixed> $abilityLevels Уровни способностей.
     * @param string $spellCode Заклинание.
     * @param string $pathCode Путь каста.
     * @param array<int, array{code: string, value: int|null, sourceKey?: string|null}> $selected Выбранные улучшения.
     * @param array<int, string>|null $recordedCodes Коды улучшений записи источника; null — каст по изученным.
     * @param GameSpellCastInstrument|null $instrument Выбранный инструмент.
     *
     * @return GameSpellCastUpgradeResolution Разрешение.
     *
     * @throws GameInvalidException Если улучшение чужое, неизученное, незаписанное или неподдержано.
     */
    public function resolve(
        CharacterRuleSlice $slice,
        CharacterChoices $model,
        array $abilityLevels,
        string $spellCode,
        string $pathCode,
        array $selected,
        ?array $recordedCodes = null,
        ?GameSpellCastInstrument $instrument = null,
    ): GameSpellCastUpgradeResolution {
        $applied = [];
        $advantages = [];
        $seen = [];
        foreach ($selected as $row) {
            $code = $row['code'];
            if (isset($seen[$code])) {
                throw new GameInvalidException('Game spell upgrade is selected twice');
            }

            $seen[$code] = true;
            $rule = $this->ruleOf($slice, $code);
            $spec = $this->specOf($rule);
            $upgrade = $this->upgradeOf($spec);
            if ($upgrade->isPassive()) {
                throw new GameInvalidException('Game spell upgrade is passive');
            }

            $chain = $this->effectOf($upgrade->getEffects(), 'chain')?->getChain();
            if ($chain instanceof SpellChain) {
                $this->chain->assertSupported($chain);
            }

            $parent = $spec->getBase()->getParentAbilityCode();
            if ($recordedCodes === null) {
                $this->assertLevel($abilityLevels, $code);
                $this->assertApplicable(
                    $slice,
                    $upgrade,
                    $parent,
                    $this->instancesOf($model, $code),
                    $spellCode,
                    $pathCode,
                );
            } else {
                $this->assertRecorded(
                    $slice,
                    $upgrade,
                    $recordedCodes,
                    $code,
                    $parent,
                    $spellCode,
                    $pathCode,
                    $this->maybeInstancesOf($model, $code),
                );
            }

            $value = $this->valueOf($upgrade, $row['value'] ?? null);
            $sourceKey = $row['sourceKey'] ?? null;
            if ($this->effectOf($upgrade->getEffects(), 'resource_spend') !== null) {
                if (!is_string($sourceKey) || $sourceKey === '') {
                    throw new GameInvalidException('Game spell borrow source is missing');
                }
            } elseif ($sourceKey !== null) {
                throw new GameInvalidException('Game spell borrow source is not allowed');
            }

            $applied[] = $this->appliedOf($rule, $upgrade, $value, $sourceKey);

            foreach ($upgrade->getEffects() as $effect) {
                if ($effect->getType() !== 'check_advantage' || $effect->getValue() === 0) {
                    continue;
                }

                $advantages[] = new RollAdvantage(
                    $effect->getSource() ?? $code,
                    $effect->getValue(),
                    $rule->getName(),
                );
            }
        }

        if ($instrument !== null) {
            $advantages = [...$advantages, ...$this->instrumentAdvantages($instrument)];
        }

        return new GameSpellCastUpgradeResolution($applied, $advantages, $instrument);
    }

    /**
     * Живая карточка улучшения.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код.
     *
     * @return CharacterResolvedRule Карточка.
     *
     * @throws GameInvalidException Если карточки нет или spec битый.
     */
    private function ruleOf(CharacterRuleSlice $slice, string $code): CharacterResolvedRule
    {
        $rule = $slice->findLive($code);
        if ($rule === null || $rule->isSpecBroken()) {
            throw new GameInvalidException('Game spell upgrade is unknown');
        }

        return $rule;
    }

    /**
     * Форма способности.
     *
     * @param CharacterResolvedRule $rule Карточка.
     *
     * @return AbilityWithBase Форма.
     *
     * @throws GameInvalidException Если форма карточки чужая.
     */
    private function specOf(CharacterResolvedRule $rule): AbilityWithBase
    {
        $spec = $rule->getSpec();
        if (!$spec instanceof AbilityWithBase) {
            throw new GameInvalidException('Game spell upgrade is invalid');
        }

        return $spec;
    }

    /**
     * Улучшение по форме карточки.
     *
     * @param AbilityWithBase $spec Форма способности.
     *
     * @return SpellUpgrade Улучшение.
     *
     * @throws GameInvalidException Если улучшения нет.
     */
    private function upgradeOf(AbilityWithBase $spec): SpellUpgrade
    {
        $upgrade = $spec->getBase()->getSpellUpgrade();
        if ($upgrade === null) {
            throw new GameInvalidException('Game spell upgrade is invalid');
        }

        return $upgrade;
    }

    /**
     * Первый эффект указанного типа.
     *
     * @param array<int, SpellCastEffect> $effects Эффекты.
     * @param string $type Тип.
     *
     * @return SpellCastEffect|null Эффект или null.
     */
    private function effectOf(array $effects, string $type): ?SpellCastEffect
    {
        foreach ($effects as $effect) {
            if ($effect->getType() === $type) {
                return $effect;
            }
        }

        return null;
    }

    /**
     * Уровень способности у кастера.
     *
     * @param array<string, mixed> $abilityLevels Уровни.
     * @param string $code Код.
     *
     * @return void
     *
     * @throws GameInvalidException Если уровня нет.
     */
    private function assertLevel(array $abilityLevels, string $code): void
    {
        $level = $abilityLevels[$code] ?? null;
        if (!is_int($level) || $level < 1) {
            throw new GameInvalidException('Game spell upgrade is not learned');
        }
    }

    /**
     * Улучшение записано в источнике и принадлежит этому заклинанию.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param SpellUpgrade $upgrade Улучшение.
     * @param array<int, string> $recordedCodes Коды записи.
     * @param string $code Код улучшения.
     * @param string|null $parent Родитель заклинания.
     * @param string $spellCode Заклинание каста.
     * @param string $pathCode Путь каста.
     * @param array<int, CharacterAbilityChoice> $instances Экземпляры, если изучено.
     *
     * @return void
     *
     * @throws GameInvalidException Если улучшения нет в записи или оно чужое.
     */
    private function assertRecorded(
        CharacterRuleSlice $slice,
        SpellUpgrade $upgrade,
        array $recordedCodes,
        string $code,
        ?string $parent,
        string $spellCode,
        string $pathCode,
        array $instances,
    ): void {
        if (!in_array($code, $recordedCodes, true)) {
            throw new GameInvalidException('Game spell upgrade is not recorded');
        }

        $this->assertSpellScope($slice, $upgrade, $parent, $instances, $spellCode, $pathCode);
        $this->assertSpellKeywords($slice, $upgrade, $spellCode);
        $this->assertRangeApplicable($slice, $upgrade, $spellCode);
    }

    /**
     * Экземпляры способности с ненулевым уровнем.
     *
     * @param CharacterChoices $model Выборы кастера.
     * @param string $code Код.
     *
     * @return array<int, CharacterAbilityChoice> Экземпляры.
     *
     * @throws GameInvalidException Если экземпляров нет.
     */
    private function instancesOf(CharacterChoices $model, string $code): array
    {
        $instances = [];
        foreach ($model->getAbilities() as $ability) {
            if ($ability->getRuleCode() === $code && $ability->getLevel() >= 1) {
                $instances[] = $ability;
            }
        }

        if ($instances === []) {
            throw new GameInvalidException('Game spell upgrade is not learned');
        }

        return $instances;
    }

    /**
     * Экземпляры способности, если они есть. Не требует изучения.
     *
     * @param CharacterChoices $model Выборы кастера.
     * @param string $code Код.
     *
     * @return array<int, CharacterAbilityChoice> Экземпляры.
     */
    private function maybeInstancesOf(CharacterChoices $model, string $code): array
    {
        $instances = [];
        foreach ($model->getAbilities() as $ability) {
            if ($ability->getRuleCode() === $code && $ability->getLevel() >= 1) {
                $instances[] = $ability;
            }
        }

        return $instances;
    }

    /**
     * Улучшение применимо к заклинанию и пути.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param SpellUpgrade $upgrade Улучшение.
     * @param string|null $parent Родитель заклинания.
     * @param array<int, CharacterAbilityChoice> $instances Экземпляры.
     * @param string $spellCode Заклинание.
     * @param string $pathCode Путь каста.
     *
     * @return void
     *
     * @throws GameInvalidException Если улучшение чужое.
     */
    private function assertApplicable(
        CharacterRuleSlice $slice,
        SpellUpgrade $upgrade,
        ?string $parent,
        array $instances,
        string $spellCode,
        string $pathCode,
    ): void {
        $this->assertSpellScope($slice, $upgrade, $parent, $instances, $spellCode, $pathCode);
        $this->assertSpellKeywords($slice, $upgrade, $spellCode);
        $this->assertRangeApplicable($slice, $upgrade, $spellCode);
    }

    /**
     * Проверка заклинания и пути по scope.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param SpellUpgrade $upgrade Улучшение.
     * @param string|null $parent Родитель.
     * @param array<int, CharacterAbilityChoice> $instances Экземпляры.
     * @param string $spellCode Заклинание.
     * @param string $pathCode Путь каста.
     *
     * @return void
     *
     * @throws GameInvalidException Если заклинание или путь чужие.
     */
    private function assertSpellScope(
        CharacterRuleSlice $slice,
        SpellUpgrade $upgrade,
        ?string $parent,
        array $instances,
        string $spellCode,
        string $pathCode,
    ): void {
        $scope = $upgrade->getScope();
        $spell = $scope === null
            ? ($parent !== null && $parent !== '' ? 'parent' : 'any')
            : $scope->getSpell();

        if ($spell === 'code') {
            if ($scope === null || $scope->getCode() !== $spellCode) {
                throw new GameInvalidException('Game spell upgrade belongs to another spell');
            }
        } elseif ($spell === 'parent') {
            if ($parent === null || $parent === '' || $parent !== $spellCode) {
                throw new GameInvalidException('Game spell upgrade belongs to another spell');
            }
        }

        if ($scope !== null && $scope->getPath() === 'any') {
            return;
        }

        if ($instances === []) {
            return;
        }

        foreach ($instances as $instance) {
            $domain = $instance->getDomainCode();
            if ($domain === '') {
                if ($spell === 'parent') {
                    return;
                }

                continue;
            }

            if ($this->paths->reaches($slice, $pathCode, $domain)) {
                return;
            }
        }

        throw new GameInvalidException('Game spell upgrade belongs to another path');
    }

    /**
     * Улучшение применимо только к заклинанию со всеми его признаками.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param SpellUpgrade $upgrade Улучшение.
     * @param string $spellCode Заклинание.
     *
     * @return void
     *
     * @throws GameInvalidException Если признак не совпал.
     */
    private function assertSpellKeywords(CharacterRuleSlice $slice, SpellUpgrade $upgrade, string $spellCode): void
    {
        $scope = $upgrade->getScope();
        $required = $scope === null ? [] : $scope->getKeywords();
        if ($required === []) {
            return;
        }

        $rule = $slice->findLive($spellCode);
        $keywords = $rule === null ? [] : $rule->getKeywordCodes();
        if (array_diff($required, $keywords) !== []) {
            throw new GameInvalidException('Game spell upgrade belongs to another school');
        }
    }

    /**
     * Дальность заменяет компонент касания: у заклинания он должен быть.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param SpellUpgrade $upgrade Улучшение.
     * @param string $spellCode Заклинание.
     *
     * @return void
     *
     * @throws GameInvalidException Если заклинание не доставляется касанием.
     */
    private function assertRangeApplicable(CharacterRuleSlice $slice, SpellUpgrade $upgrade, string $spellCode): void
    {
        if ($this->effectOf($upgrade->getEffects(), 'range') === null) {
            return;
        }

        $rule = $slice->findLive($spellCode);
        $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();
        if (
            !$spec instanceof AbilitySpellSpec
            || $spec->getSpell()->getTargeting() !== 'none'
            || !$spec->getBase()->getHitResolution() instanceof AttackHit
        ) {
            throw new GameInvalidException('Game spell upgrade range is not applicable');
        }
    }

    /**
     * Выбранное значение шага.
     *
     * @param SpellUpgrade $upgrade Улучшение.
     * @param int|null $value Значение из запроса.
     *
     * @return int Значение.
     *
     * @throws GameInvalidException Если значение недопустимо.
     */
    private function valueOf(SpellUpgrade $upgrade, ?int $value): int
    {
        $effects = $upgrade->getEffects();
        if (!SpellCastEffects::hasPerStep($effects)) {
            if ($value !== null && $value !== 0) {
                throw new GameInvalidException('Game spell upgrade value is not allowed');
            }

            return 0;
        }

        if ($value !== null && $value < 0) {
            throw new GameInvalidException('Game spell upgrade value is invalid');
        }

        $value ??= 1;
        if ($this->effectOf($effects, 'range') !== null && $value < 1) {
            throw new GameInvalidException('Game spell upgrade range is invalid');
        }

        $steps = $upgrade->getSteps();
        if ($steps !== null && $steps->getMax() !== null && $value > $steps->getMax()) {
            throw new GameInvalidException('Game spell upgrade value is invalid');
        }

        return $value;
    }

    /**
     * Запись применённого улучшения.
     *
     * @param CharacterResolvedRule $rule Карточка.
     * @param SpellUpgrade $upgrade Улучшение.
     * @param int $value Значение шага.
     * @param string|null $sourceKey Строка-источник заёма.
     *
     * @return GameSpellCastAppliedUpgrade Запись.
     */
    private function appliedOf(
        CharacterResolvedRule $rule,
        SpellUpgrade $upgrade,
        int $value,
        ?string $sourceKey = null,
    ): GameSpellCastAppliedUpgrade {
        $actionPoints = 0;
        $advantage = 0;
        $penetration = 0;
        $rangePower = 0;
        $control = 0;
        $range = false;
        $statePermanence = false;
        $chain = null;
        $resourceSpend = null;
        foreach ($upgrade->getEffects() as $effect) {
            switch ($effect->getType()) {
                case 'action_points':
                    $actionPoints += $effect->getValue();
                    break;
                case 'resistance_penetration':
                    $penetration += $effect->isPerStep()
                        ? $value * $effect->getValue()
                        : $effect->getValue();
                    break;
                case 'check_advantage':
                    $advantage += $effect->getValue();
                    break;
                case 'range':
                    $range = true;
                    $rangePower += $value * $effect->getPowerPerStep();
                    $control += $effect->getControlBase();
                    break;
                case 'resource_spend':
                    $resourceSpend = new SpellUpgradeResourceSpend(
                        $effect->getResourceKind(),
                        $effect->getPowerPerSpend(),
                        $effect->getControlPerSpend(),
                    );
                    break;
                case 'chain':
                    $chain = $effect->getChain();
                    break;
                case 'state_permanence':
                    $statePermanence = true;
                    break;
            }
        }

        $steps = $upgrade->getSteps();
        $requiredPower = $value * ($steps === null ? 0 : $steps->getRequiredPowerPerStep()) + $rangePower;

        return new GameSpellCastAppliedUpgrade(
            $rule->getCode(),
            $rule->getName(),
            $value,
            $actionPoints,
            $advantage,
            $penetration,
            $requiredPower,
            $chain,
            $control,
            $range,
            $statePermanence,
            $resourceSpend,
            $sourceKey,
        );
    }

    /**
     * Преимущества инструмента.
     *
     * @param GameSpellCastInstrument $instrument Инструмент.
     *
     * @return array<int, RollAdvantage> Список.
     */
    private function instrumentAdvantages(GameSpellCastInstrument $instrument): array
    {
        $advantages = [];
        foreach ($instrument->getEffects() as $effect) {
            if ($effect->getType() !== 'check_advantage' || $effect->getValue() === 0) {
                continue;
            }

            $advantages[] = new RollAdvantage(
                $effect->getSource() ?? $instrument->getCode(),
                $effect->getValue(),
                $instrument->getName(),
            );
        }

        return $advantages;
    }
}
