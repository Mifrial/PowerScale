import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { CHARACTERISTIC_BASE_RANGE } from '@/modules/Roleplay/Character/init';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import {
  actionEffectLabelService,
  aggregateSourceDeltasService,
  checkResolutionService,
  raceSpecService,
} from '@/modules/Roleplay/Rule/init';
import {
  ADVANTAGE_SOURCE_CIRCUMSTANCES,
  ADVANTAGE_SOURCE_LABELS,
} from '@/modules/Roleplay/Rule/Constant/ADVANTAGE_SOURCE';
import { characterHandsService } from '@/modules/Roleplay/Character/init';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';

export class ActionEffectService {
  effectsOf(rule: Rule | null | undefined): ActionEffect[] {
    const effects = rule?.spec && 'action_effects' in rule.spec ? rule.spec.action_effects : undefined;

    return effects ? [...effects] : [];
  }

  describe(effect: ActionEffect, sourceLabel?: string): string {
    return actionEffectLabelService.describe(effect, sourceLabel);
  }

  /** Подписи эффектов запуска атаки: действие, дети, удержание; только подходящие к профилю. */
  describeForLaunch(
    actionRule: Rule | null | undefined,
    actor: { inventory: InventoryItem[]; abilities: CharacterAbility[] } | null | undefined,
    attack:
      | {
          itemRuleCode: string;
          profileType: 'strike' | 'throw' | 'shoot';
          profileIndex?: number;
          damageTypeCode: string | null;
        }
      | null
      | undefined,
    rules: Rule[],
    selectedChildCodes: readonly string[] = [],
  ): string[] {
    const occupyHands =
      actor && attack
        ? characterHandsService.occupyHandsForAttack(
            actor.inventory,
            attack.itemRuleCode,
            attack.profileType,
            attack.profileIndex ?? 0,
            rules,
          )
        : 0;
    const context = { occupyHands, damageTypeCode: attack?.damageTypeCode ?? null };
    const lines: string[] = [];
    const pushEffect = (effect: ActionEffect, sourceLabel?: string): void => {
      if (
        effect.type === 'current_action_attack_characteristic_modifier' &&
        !this.matchesAttackContext(effect, context)
      ) {
        return;
      }
      lines.push(this.describe(effect, sourceLabel));
    };

    for (const effect of this.effectsOf(actionRule)) {
      pushEffect(effect);
    }
    const ownedCodes = (actor?.abilities ?? [])
      .filter((ability) => ability.level >= 1)
      .map((ability) => ability.ruleCode);
    for (const child of this.childAbilityRules(actionRule?.code, ownedCodes, rules)) {
      for (const effect of this.effectsOf(child)) {
        if (effect.type === 'action_modifier') {
          if (selectedChildCodes.includes(child.code)) pushEffect(effect, child.name);
          continue;
        }
        pushEffect(effect, child.name);
      }
    }
    const hitCheckCode = checkResolutionService.firstCheckCode(rules, 'hit_check');
    const actionCheckModifiers = hitCheckCode ? this.currentActionCheckModifiers(actionRule, hitCheckCode) : [];
    for (const owned of hitCheckCode ? this.ownedAbilityRules(ownedCodes, rules, actionRule?.code) : []) {
      for (const effect of this.effectsOf(owned)) {
        if (!this.isSourceDisadvantageReduction(effect, hitCheckCode, actionCheckModifiers)) continue;
        pushEffect(effect, owned.name);
      }
    }
    const grip = characterHandsService.gripBonus(occupyHands);
    if (grip) {
      lines.push(`+${grip} к силе удара (удержание)`);
    }

    return lines;
  }

  effectsChatSuffix(
    actionRule: Rule | null | undefined,
    actor: { inventory: InventoryItem[]; abilities: CharacterAbility[] } | null | undefined,
    attack:
      | {
          itemRuleCode: string;
          profileType: 'strike' | 'throw' | 'shoot';
          profileIndex?: number;
          damageTypeCode: string | null;
        }
      | null
      | undefined,
    rules: Rule[],
    selectedChildCodes: readonly string[] = [],
  ): string {
    const lines = this.describeForLaunch(actionRule, actor, attack, rules, selectedChildCodes);
    if (lines.length === 0) return '';

    return `\nЭффекты: ${lines.join('; ')}`;
  }

  /**
   * Подписи действующих эффектов, которые повлияют на следующую атаку.
   *
   * @param pendingEffects Действующие эффекты участника.
   * @param rules Правила ревизии.
   *
   * @returns Строки для блока эффектов запуска атаки.
   */
  pendingLaunchLines(pendingEffects: PendingActionEffect[], rules: Rule[]): string[] {
    const hitCheckCode = checkResolutionService.firstCheckCode(rules, 'hit_check');

    return pendingEffects.flatMap((pending) => {
      const effect = pending.effect;
      const applicable =
        effect.type === 'after_action_until_resource_spent_check_modifier'
          ? hitCheckCode !== '' && effect.check_codes.includes(hitCheckCode)
          : effect.type === 'next_action_attack_cost' ||
            effect.type === 'next_action_attack_accuracy' ||
            effect.type === 'next_action_attack_dodge_soak_from_reaction' ||
            effect.type === 'next_action_attack_score_adjust';
      if (!applicable) return [];
      const source = rules.find((rule) => rule.code === pending.sourceRuleCode)?.name ?? 'Временный эффект';

      return [`${source}: ${this.describe(effect)}`];
    });
  }

  currentAttackAccuracy(rule: Rule | null | undefined, component: 'strike' | 'throw' | 'shoot'): number {
    return this.effectsOf(rule)
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_attack_accuracy' }> =>
          effect.type === 'current_action_attack_accuracy' &&
          effect.scope.components.includes(component) &&
          this.scopeIncludesHit(effect.scope, 1),
      )
      .reduce((total, effect) => total + effect.delta, 0);
  }

  currentAttackReach(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
    movementStep: DimensionalNumberValue = { base: 1, size: 0 },
  ): number {
    const fraction = this.effectsOf(rule)
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_attack_reach' }> =>
          effect.type === 'current_action_attack_reach' &&
          effect.scope.components.includes(component) &&
          this.scopeIncludesHit(effect.scope, hitNumber),
      )
      .reduce((total, effect) => total + effect.step_fraction, 0);
    if (!fraction) return 0;

    return movementStep.base * 2 ** movementStep.size * fraction;
  }

  requiresPreviousAttack(rule: Rule | null | undefined): boolean {
    return this.effectsOf(rule).some((effect) => effect.type === 'require_previous_attack');
  }

  currentAttackActionCharacteristicModifier(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
    context?: {
      occupyHands?: number;
      damageTypeCode?: string | null;
      extraEffects?: ActionEffect[];
    },
  ): number {
    return aggregateSourceDeltasService.netSourceDelta(
      this.currentAttackActionCharacteristicEntries(rule, component, hitNumber, context),
    );
  }

  /** Вклады «силы удара» с источниками; нет источника — отдельная запись. */
  private currentAttackActionCharacteristicEntries(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber: number,
    context?: {
      occupyHands?: number;
      damageTypeCode?: string | null;
      extraEffects?: ActionEffect[];
    },
  ): { source_code: string | null; delta: number }[] {
    return [...this.effectsOf(rule), ...(context?.extraEffects ?? [])]
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_attack_characteristic_modifier' }> =>
          effect.type === 'current_action_attack_characteristic_modifier' &&
          effect.scope.components.includes(component) &&
          this.scopeIncludesHit(effect.scope, hitNumber) &&
          this.matchesAttackContext(effect, context),
      )
      .map((effect) => ({ source_code: effect.source_code ?? null, delta: effect.delta }));
  }

  childActionEffects(
    parentCode: string | null | undefined,
    ownedAbilityCodes: readonly string[],
    rules: Rule[],
  ): ActionEffect[] {
    return this.childAbilityRules(parentCode, ownedAbilityCodes, rules).flatMap((rule) => this.effectsOf(rule));
  }

  private childAbilityRules(
    parentCode: string | null | undefined,
    ownedAbilityCodes: readonly string[],
    rules: Rule[],
  ): Rule[] {
    if (!parentCode) return [];
    const owned = new Set(ownedAbilityCodes);
    const children: Rule[] = [];
    for (const rule of rules) {
      if (!owned.has(rule.code) || rule.type !== 'ability' || !rule.spec || !('parent_ability_code' in rule.spec)) {
        continue;
      }
      if (rule.spec.parent_ability_code !== parentCode) continue;
      children.push(rule);
    }

    return children;
  }

  private ownedAbilityRules(ownedAbilityCodes: readonly string[], rules: Rule[], skipCode?: string | null): Rule[] {
    const owned = new Set(ownedAbilityCodes);
    const found: Rule[] = [];
    for (const rule of rules) {
      if (!owned.has(rule.code) || rule.code === skipCode || rule.type !== 'ability') continue;
      found.push(rule);
    }

    return found;
  }

  private sourceNet(entries: AdvantageModifier[], sourceCode: string | undefined): number {
    const code = sourceCode ?? ADVANTAGE_SOURCE_CIRCUMSTANCES;

    return entries
      .filter((entry) => (entry.source_code ?? ADVANTAGE_SOURCE_CIRCUMSTANCES) === code)
      .reduce((total, entry) => total + entry.delta, 0);
  }

  private isSourceDisadvantageReduction(
    effect: ActionEffect,
    checkCode: string,
    current: AdvantageModifier[],
  ): effect is Extract<ActionEffect, { type: 'current_action_check_modifier' }> {
    if (
      effect.type !== 'current_action_check_modifier' ||
      !effect.check_codes.includes(checkCode) ||
      effect.delta <= 0
    ) {
      return false;
    }

    return this.sourceNet(current, effect.source_code) < 0;
  }

  actionModifierOptions(
    parentCode: string | null | undefined,
    ownedAbilityCodes: readonly string[],
    rules: Rule[],
  ): { rule: Rule; effect: Extract<ActionEffect, { type: 'action_modifier' }> }[] {
    const options: { rule: Rule; effect: Extract<ActionEffect, { type: 'action_modifier' }> }[] = [];
    for (const rule of this.childAbilityRules(parentCode, ownedAbilityCodes, rules)) {
      for (const effect of this.effectsOf(rule)) {
        if (effect.type === 'action_modifier') options.push({ rule, effect });
      }
    }

    return options;
  }

  currentAttackActionCharacteristicModifierForActor(
    actionRule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    actor: { inventory: InventoryItem[]; abilities: CharacterAbility[] } | null | undefined,
    attack:
      | {
          itemRuleCode: string;
          profileType: 'strike' | 'throw' | 'shoot';
          profileIndex?: number;
          damageTypeCode: string | null;
        }
      | null
      | undefined,
    rules: Rule[],
    hitNumber = 1,
    successRating?: number,
  ): number {
    const occupyHands =
      actor && attack
        ? characterHandsService.occupyHandsForAttack(
            actor.inventory,
            attack.itemRuleCode,
            attack.profileType,
            attack.profileIndex ?? 0,
            rules,
          )
        : 0;
    const entries = this.currentAttackActionCharacteristicEntries(actionRule, component, hitNumber, {
      occupyHands,
      damageTypeCode: attack?.damageTypeCode ?? null,
      extraEffects: this.childActionEffects(
        actionRule?.code,
        (actor?.abilities ?? []).filter((ability) => ability.level >= 1).map((ability) => ability.ruleCode),
        rules,
      ),
    });
    if (successRating !== undefined) {
      entries.push(...this.successRatingCharacteristicEntries(actionRule, successRating, component, hitNumber));
    }

    return aggregateSourceDeltasService.netSourceDelta(entries);
  }

  successRatingAttackCharacteristicModifier(
    rule: Rule | null | undefined,
    successRating: number,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
  ): number {
    return aggregateSourceDeltasService.netSourceDelta(
      this.successRatingCharacteristicEntries(rule, successRating, component, hitNumber),
    );
  }

  /** Вклады бонуса от РУ с источниками. */
  private successRatingCharacteristicEntries(
    rule: Rule | null | undefined,
    successRating: number,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
  ): { source_code: string | null; delta: number }[] {
    return this.effectsOf(rule)
      .filter(
        (
          effect,
        ): effect is Extract<ActionEffect, { type: 'current_action_attack_characteristic_from_success_rating' }> =>
          effect.type === 'current_action_attack_characteristic_from_success_rating' &&
          effect.scope.components.includes(component) &&
          this.scopeIncludesHit(effect.scope, hitNumber),
      )
      .map((effect) => {
        const step = effect.floor_div > 0 ? Math.floor(Math.max(0, successRating) / effect.floor_div) : 0;

        return { source_code: effect.source_code ?? null, delta: Math.min(effect.cap, step) };
      });
  }

  currentActionCheckModifier(rule: Rule | null | undefined, checkCode: string): number {
    return this.effectsOf(rule)
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_check_modifier' }> =>
          effect.type === 'current_action_check_modifier' && effect.check_codes.includes(checkCode),
      )
      .reduce((total, effect) => total + effect.delta, 0);
  }

  currentActionCheckModifiers(rule: Rule | null | undefined, checkCode: string): AdvantageModifier[] {
    return this.effectsOf(rule)
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_check_modifier' }> =>
          effect.type === 'current_action_check_modifier' && effect.check_codes.includes(checkCode),
      )
      .filter((effect) => effect.delta !== 0)
      .map((effect) => ({
        source_code: effect.source_code ?? ADVANTAGE_SOURCE_CIRCUMSTANCES,
        source_label: this.advantageSourceLabel(effect.source_code),
        delta: effect.delta,
      }));
  }

  /** Модификаторы действия плюс навыки, которые уменьшают уже висящую помеху того же источника. */
  currentActionCheckModifiersForActor(
    actionRule: Rule | null | undefined,
    actor: { abilities: CharacterAbility[] } | null | undefined,
    rules: Rule[],
    checkCode: string,
    extraModifiers: AdvantageModifier[] = [],
  ): AdvantageModifier[] {
    const fromAction = [...this.currentActionCheckModifiers(actionRule, checkCode), ...extraModifiers];
    const ownedCodes = (actor?.abilities ?? [])
      .filter((ability) => ability.level >= 1)
      .map((ability) => ability.ruleCode);
    const extras: AdvantageModifier[] = [];
    for (const owned of this.ownedAbilityRules(ownedCodes, rules, actionRule?.code)) {
      for (const effect of this.effectsOf(owned)) {
        if (!this.isSourceDisadvantageReduction(effect, checkCode, fromAction.concat(extras))) continue;
        extras.push({
          source_code: effect.source_code ?? ADVANTAGE_SOURCE_CIRCUMSTANCES,
          source_label: this.advantageSourceLabel(effect.source_code),
          delta: Math.min(effect.delta, -this.sourceNet(fromAction.concat(extras), effect.source_code)),
        });
      }
    }

    return [...fromAction, ...extras];
  }

  /**
   * Проверочные модификаторы пассивных способностей актора: купленные и автоматические расовые.
   * Контекст удара отсекает эффекты с `min_occupy_hands`.
   */
  passiveCheckModifiersForActor(
    actor: { abilities: CharacterAbility[]; raceRuleCode?: string | null } | null | undefined,
    rules: Rule[],
    checkCode: string,
    attackContext?: { occupyHands?: number },
  ): AdvantageModifier[] {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const owned = new Map<string, number>();
    for (const ability of actor?.abilities ?? []) {
      if (ability.level >= 1) owned.set(ability.ruleCode, ability.level);
    }
    for (const ref of raceSpecService.automaticAbilities(actor?.raceRuleCode ?? null, byCode)) {
      if ((owned.get(ref.ability_code) ?? 0) < 1) owned.set(ref.ability_code, 1);
    }

    const negatives: AdvantageModifier[] = [];
    const positives: AdvantageModifier[] = [];
    for (const code of owned.keys()) {
      const rule = byCode.get(code);
      if (!rule || rule.type !== 'ability') continue;
      for (const effect of this.effectsOf(rule)) {
        if (effect.type !== 'current_action_check_modifier') continue;
        if (!effect.check_codes.includes(checkCode) || effect.delta === 0) continue;
        if (effect.min_occupy_hands !== undefined && (attackContext?.occupyHands ?? 0) < effect.min_occupy_hands) {
          continue;
        }
        const entry = {
          source_code: effect.source_code ?? ADVANTAGE_SOURCE_CIRCUMSTANCES,
          source_label: this.advantageSourceLabel(effect.source_code),
          delta: effect.delta,
        };
        if (effect.delta < 0) negatives.push(entry);
        else positives.push(entry);
      }
    }

    const entries = [...negatives];
    for (const entry of positives) {
      const available = -this.sourceNet(entries, entry.source_code ?? undefined);
      if (available <= 0) continue;
      entries.push({ ...entry, delta: Math.min(entry.delta, available) });
    }

    return entries;
  }

  currentDodgeSoakCuts(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
  ): { sizeDelta: number; ignoreAtSr: number | null } {
    let sizeDelta = 0;
    let ignoreAtSr: number | null = null;
    for (const effect of this.effectsOf(rule)) {
      if (
        effect.type !== 'current_action_attack_dodge_soak' ||
        !effect.scope.components.includes(component) ||
        !this.scopeIncludesHit(effect.scope, hitNumber)
      ) {
        continue;
      }
      sizeDelta += effect.size_delta;
      if (effect.ignore_at_sr != null) {
        ignoreAtSr = ignoreAtSr == null ? effect.ignore_at_sr : Math.min(ignoreAtSr, effect.ignore_at_sr);
      }
    }

    return { sizeDelta, ignoreAtSr };
  }

  currentRollScoreAdjust(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
  ): { oneDelta: number; faceDelta: number } {
    return this.effectsOf(rule)
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_roll_score_adjust' }> =>
          effect.type === 'current_action_roll_score_adjust' &&
          effect.scope.components.includes(component) &&
          this.scopeIncludesHit(effect.scope, hitNumber),
      )
      .reduce(
        (total, effect) => ({
          oneDelta: total.oneDelta + effect.oneDelta,
          faceDelta: total.faceDelta + effect.faceDelta,
        }),
        { oneDelta: 0, faceDelta: 0 },
      );
  }

  currentRollFaceRemap(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
  ): { from: number; to: number }[] {
    return this.effectsOf(rule)
      .filter(
        (effect): effect is Extract<ActionEffect, { type: 'current_action_roll_face_remap' }> =>
          effect.type === 'current_action_roll_face_remap' &&
          effect.scope.components.includes(component) &&
          this.scopeIncludesHit(effect.scope, hitNumber),
      )
      .map((effect) => ({ from: effect.from, to: effect.to }));
  }

  pendingHitScoreAdjust(
    adjusts: readonly { targetKey: string | null; oneDelta: number; faceDelta: number }[],
    targetKey: string | null,
  ): { oneDelta: number; faceDelta: number } {
    return adjusts
      .filter((adjust) => adjust.targetKey === null || adjust.targetKey === targetKey)
      .reduce(
        (total, adjust) => ({
          oneDelta: total.oneDelta + adjust.oneDelta,
          faceDelta: total.faceDelta + adjust.faceDelta,
        }),
        { oneDelta: 0, faceDelta: 0 },
      );
  }

  mergeScoreAdjust(
    left: { oneDelta: number; faceDelta: number },
    right: { oneDelta: number; faceDelta: number },
  ): { oneDelta: number; faceDelta: number } {
    return { oneDelta: left.oneDelta + right.oneDelta, faceDelta: left.faceDelta + right.faceDelta };
  }

  currentDurabilityShave(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    hitNumber = 1,
    damageTypeCode: string | null = null,
  ): { enabled: boolean; shortExtraOnFirstOne: boolean } {
    const effect = this.effectsOf(rule).find(
      (item): item is Extract<ActionEffect, { type: 'current_action_durability_shave' }> =>
        item.type === 'current_action_durability_shave' &&
        item.scope.components.includes(component) &&
        this.scopeIncludesHit(item.scope, hitNumber),
    );
    if (!effect) return { enabled: false, shortExtraOnFirstOne: false };
    const types = effect.damage_type_codes ?? [];
    if (types.length > 0 && (damageTypeCode === null || !types.includes(damageTypeCode))) {
      return { enabled: false, shortExtraOnFirstOne: false };
    }

    return { enabled: true, shortExtraOnFirstOne: effect.short_extra_on_first_one };
  }

  requiredDamageTypeCodes(rule: Rule | null | undefined): string[] {
    const codes = new Set<string>();
    for (const effect of this.effectsOf(rule)) {
      if (effect.type !== 'current_action_durability_shave') continue;
      for (const code of effect.damage_type_codes ?? []) codes.add(code);
    }

    return [...codes];
  }

  applyCurrentAttackActionCharacteristicModifier(
    rule: Rule | null | undefined,
    component: 'strike' | 'throw' | 'shoot',
    value: DimensionalNumberValue,
    hitNumber = 1,
  ): DimensionalNumberValue {
    const delta = this.currentAttackActionCharacteristicModifier(rule, component, hitNumber);

    return new DimensionalNumber(value).modify(delta, CHARACTERISTIC_BASE_RANGE).value;
  }

  effectsAfterAction(
    rule: Rule | null | undefined,
    context: { targetKey?: string | null } = {},
  ): PendingActionEffect[] {
    return this.effectsOf(rule).flatMap((effect) => {
      if (
        effect.type !== 'next_action_attack_cost' &&
        effect.type !== 'next_action_attack_dodge_soak_from_reaction' &&
        effect.type !== 'after_action_until_resource_spent_check_modifier' &&
        effect.type !== 'next_action_attack_score_adjust' &&
        effect.type !== 'next_action_attack_accuracy'
      ) {
        return [];
      }
      if (
        (effect.type === 'next_action_attack_score_adjust' || effect.type === 'next_action_attack_accuracy') &&
        effect.same_target
      ) {
        if (!context.targetKey) return [];

        return [{ sourceRuleCode: rule?.code ?? '', effect: { ...effect, targetKey: context.targetKey } }];
      }

      return [{ sourceRuleCode: rule?.code ?? '', effect }];
    });
  }

  effectsAfterProcess(rule: Rule | null | undefined): PendingActionEffect[] {
    if (!rule || rule.type !== 'ability' || !rule.spec || !('type' in rule.spec) || rule.spec.type !== 'process')
      return [];

    return (rule.spec.process.completion_effects ?? []).map((effect) => ({
      sourceRuleCode: rule.code,
      effect,
    }));
  }

  resolveForSpellCast(
    pendingEffects: PendingActionEffect[],
    actionCost: number,
  ): {
    difficultyDelta: number;
    remainingEffects: PendingActionEffect[];
  } {
    let difficultyDelta = 0;
    const remainingEffects: PendingActionEffect[] = [];

    for (const pending of pendingEffects) {
      const effect = pending.effect;
      if (effect.type !== 'next_spell_cast_difficulty') {
        remainingEffects.push(pending);
        continue;
      }
      if (actionCost <= effect.max_total_action_cost) {
        difficultyDelta += effect.delta;
      }
    }

    return { difficultyDelta, remainingEffects };
  }

  spellCastPendingSignature(pendingEffects: PendingActionEffect[], actionCost: number): string | null {
    const pending = pendingEffects.find(
      (item) => item.effect.type === 'next_spell_cast_difficulty' && actionCost <= item.effect.max_total_action_cost,
    );
    if (!pending || pending.effect.type !== 'next_spell_cast_difficulty') return null;

    return `${pending.sourceRuleCode}:${pending.effect.delta}:${pending.effect.max_total_action_cost}`;
  }

  resolveForNextAction(
    pendingEffects: PendingActionEffect[],
    action: {
      isAttack: boolean;
      component: 'strike' | 'throw' | 'shoot';
      baseCost: number;
      hitNumber?: number;
      targetKeys?: string[];
    },
  ): {
    actionCostDelta: number;
    dodgeSoakFromReaction: boolean;
    hitScoreAdjusts: { targetKey: string | null; oneDelta: number; faceDelta: number }[];
    accuracyDelta: number;
    remainingEffects: PendingActionEffect[];
  } {
    const costDelta = pendingEffects
      .filter(
        (
          pending,
        ): pending is PendingActionEffect & {
          effect: Extract<ActionEffect, { type: 'next_action_attack_cost' }>;
        } => pending.effect.type === 'next_action_attack_cost' && action.isAttack,
      )
      .reduce((total, pending) => total + pending.effect.delta, 0);
    const finalCost = action.baseCost + costDelta;
    let dodgeSoakFromReaction = false;
    let accuracyDelta = 0;
    const hitScoreAdjusts: { targetKey: string | null; oneDelta: number; faceDelta: number }[] = [];
    const remainingEffects: PendingActionEffect[] = [];
    const hitNumber = action.hitNumber ?? 1;
    const targetKeys = action.targetKeys ?? [];

    for (const pending of pendingEffects) {
      const effect = pending.effect;
      if (
        effect.type === 'after_action_until_resource_spent_check_modifier' ||
        effect.type === 'prepared_defense_counter'
      ) {
        remainingEffects.push(pending);
        continue;
      }
      if (effect.type === 'last_strike_snapshot') {
        if (action.isAttack) remainingEffects.push(pending);
        continue;
      }
      if (effect.type === 'next_action_attack_score_adjust') {
        if (
          action.isAttack &&
          (!effect.same_target || (effect.targetKey != null && targetKeys.includes(effect.targetKey)))
        ) {
          hitScoreAdjusts.push({
            targetKey: effect.same_target ? (effect.targetKey ?? null) : null,
            oneDelta: effect.oneDelta,
            faceDelta: effect.faceDelta,
          });
        }
        continue;
      }
      if (effect.type === 'next_action_attack_cost') continue;
      if (effect.type === 'next_action_attack_accuracy') {
        if (
          action.isAttack &&
          effect.scope.components.includes(action.component) &&
          this.scopeIncludesHit(effect.scope, hitNumber) &&
          (!effect.same_target || (effect.targetKey != null && targetKeys.includes(effect.targetKey)))
        ) {
          accuracyDelta += effect.delta;
        }
        continue;
      }
      if (
        action.isAttack &&
        effect.type === 'next_action_attack_dodge_soak_from_reaction' &&
        effect.scope.components.includes(action.component) &&
        this.scopeIncludesHit(effect.scope, hitNumber) &&
        (effect.max_total_action_cost === undefined || finalCost <= effect.max_total_action_cost)
      ) {
        dodgeSoakFromReaction = true;
        continue;
      }
    }

    return {
      actionCostDelta: costDelta,
      dodgeSoakFromReaction,
      hitScoreAdjusts,
      accuracyDelta,
      remainingEffects,
    };
  }

  checkAdvantageDelta(pendingEffects: PendingActionEffect[], checkCode: string): number {
    return pendingEffects
      .filter(
        (
          pending,
        ): pending is PendingActionEffect & {
          effect: Extract<ActionEffect, { type: 'after_action_until_resource_spent_check_modifier' }>;
        } =>
          pending.effect.type === 'after_action_until_resource_spent_check_modifier' &&
          pending.effect.check_codes.includes(checkCode),
      )
      .reduce((total, pending) => total + pending.effect.delta, 0);
  }

  checkAdvantageModifiers(
    pendingEffects: PendingActionEffect[],
    checkCode: string,
    side: 'attacker' | 'defender' = 'attacker',
  ): AdvantageModifier[] {
    return pendingEffects
      .filter(
        (
          pending,
        ): pending is PendingActionEffect & {
          effect: Extract<ActionEffect, { type: 'after_action_until_resource_spent_check_modifier' }>;
        } =>
          pending.effect.type === 'after_action_until_resource_spent_check_modifier' &&
          pending.effect.check_codes.includes(checkCode),
      )
      .filter((pending) => {
        if (side === 'defender' && pending.effect.applies_to === 'attacker_hit') return false;

        return true;
      })
      .map((pending) => ({
        source_code: pending.effect.source_code ?? ADVANTAGE_SOURCE_CIRCUMSTANCES,
        source_label: this.advantageSourceLabel(pending.effect.source_code),
        delta: pending.effect.delta,
      }));
  }

  consumeResource(pendingEffects: PendingActionEffect[], resourceCode: string, amount: number): PendingActionEffect[] {
    if (amount <= 0) return pendingEffects;

    return pendingEffects.flatMap((pending) => {
      const effect = pending.effect;
      if (effect.type !== 'after_action_until_resource_spent_check_modifier' || effect.resource_code !== resourceCode) {
        return [pending];
      }
      const remaining = effect.amount - amount;
      if (remaining <= 0) return [];

      return [{ ...pending, effect: { ...effect, amount: remaining } }];
    });
  }

  afterDeclaredAction(
    pendingEffects: PendingActionEffect[],
    spentOd: number,
    action: {
      isAttack: boolean;
      component: 'strike' | 'throw' | 'shoot';
      baseCost: number;
    },
    resourceCode: string,
  ): PendingActionEffect[] {
    const resolved = this.resolveForNextAction(pendingEffects, action);

    return this.consumeResource(resolved.remainingEffects, resourceCode, spentOd);
  }

  private advantageSourceLabel(sourceCode: string | undefined): string {
    const code = sourceCode ?? ADVANTAGE_SOURCE_CIRCUMSTANCES;

    return ADVANTAGE_SOURCE_LABELS[code] ?? code;
  }

  private scopeIncludesHit(scope: { hit_count: number | 'all' }, hitNumber: number): boolean {
    return scope.hit_count === 'all' || hitNumber <= scope.hit_count;
  }

  private matchesAttackContext(
    effect: Extract<ActionEffect, { type: 'current_action_attack_characteristic_modifier' }>,
    context?: {
      occupyHands?: number;
      damageTypeCode?: string | null;
    },
  ): boolean {
    if (effect.min_occupy_hands !== undefined && (context?.occupyHands ?? 0) < effect.min_occupy_hands) {
      return false;
    }
    const types = effect.damage_type_codes;
    if (types && types.length > 0) {
      const damageTypeCode = context?.damageTypeCode;
      if (!damageTypeCode || !types.includes(damageTypeCode)) return false;
    }

    return true;
  }
}
