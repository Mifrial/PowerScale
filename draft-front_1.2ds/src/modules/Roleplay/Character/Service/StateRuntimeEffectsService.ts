import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { AccumulatedStateEffects } from '@/modules/Roleplay/Character/Dto/AccumulatedStateEffects';
import type { CheckAdvantageQuery } from '@/modules/Roleplay/Character/Dto/CheckAdvantageQuery';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import { CHARACTERISTIC_BASE_RANGE } from '@/modules/Roleplay/Character/Constant/CHARACTERISTIC_BASE_RANGE';
import { CharacteristicNumber } from '@/modules/Roleplay/Rule/Value/CharacteristicNumber';
import { ADVANTAGE_SOURCE_APPEARANCE } from '@/modules/Roleplay/Rule/Constant/ADVANTAGE_SOURCE';
import { aggregateSourceDeltasService, derivedCharacteristicService } from '@/modules/Roleplay/Rule/init';
import { stateEffectiveFieldsService } from '@/modules/Roleplay/Character/Service/Instance/stateEffectiveFieldsService';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { CharacteristicScopeModifier } from '@/modules/Roleplay/Character/Dto/CharacteristicScopeModifier';
import type { CharacteristicSpec } from '@/modules/Roleplay/Rule/Dto/CharacteristicSpec';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import { activeStateEffects } from '@/modules/Roleplay/Character/Utils/State/activeStateEffects';

type SourceDelta = { source_code: string | null; delta: number };

export class StateRuntimeEffectsService {
  constructor(
    private readonly aggregate = aggregateSourceDeltasService,
    private readonly derivedCharacteristics = derivedCharacteristicService,
  ) {}
  /** Характеристика — сама `root` или производная (formula min/max) от неё. */
  characteristicDependsOn(code: string, root: string, rules: Rule[], seen = new Set<string>()): boolean {
    return this.derivedCharacteristics.dependsOn(code, root, rules, seen);
  }

  /**
   * Scoped-дельты характеристик от состояний для проверки.
   *
   * Входят только эффекты с `check_codes`, содержащими код проверки, или с
   * `check_keywords`, пересекающимися с признаками проверки; плоские эффекты
   * уже посчитаны в листе. Дельта адресует `characteristic_code` эффекта и
   * операнды его формулы.
   */
  checkCharacteristicModifiersFromStates(
    version: CharacterVersion | null | undefined,
    rules: Rule[],
    checkCode: string,
    characteristicCode: string,
    keywords: readonly Keyword[] = [],
  ): CharacteristicScopeModifier[] {
    if (!version) return [];
    const checkKeywords = this.checkKeywordCodes(rules, checkCode, keywords);
    const entries = new Map<string, AdvantageModifier[]>();
    for (const state of this.effectiveStates(version, rules)) {
      const rule = this.ruleByCode(rules, state.stateRuleCode);
      const spec = this.specOf(rule);
      if (!rule || !spec) continue;
      const magnitude = this.stateMagnitude(state, spec);
      for (const effect of activeStateEffects(spec, state.parameters)) {
        if (
          effect.type !== 'characteristic_modify' ||
          !this.matchesCharacteristicScope(effect, checkCode, checkKeywords)
        )
          continue;
        const delta = this.scaledAmount(effect, magnitude);
        if (!delta) continue;
        const targets = this.derivedCharacteristics.targetCodes(effect.characteristic_code, rules);
        if (!targets.some((target) => this.characteristicDependsOn(characteristicCode, target, rules))) continue;
        const sourceCode = rule.code;
        for (const target of targets) {
          const rows = entries.get(target) ?? [];
          rows.push({
            source_code: sourceCode,
            source_label: this.advantageLabelOf(rule, sourceCode),
            delta,
          });
          entries.set(target, rows);
        }
      }
    }

    const result: CharacteristicScopeModifier[] = [];
    for (const [target, rows] of entries) {
      for (const entry of this.aggregate.aggregateSourceDeltas(rows)) {
        result.push({ ...entry, target_code: target });
      }
    }

    return result;
  }

  /**
   * Значение характеристики с scoped-дельтами проверки.
   *
   * Дельта ложится на базу и операнды формулы; производная пересчитывается
   * min/max. Плоская характеристика листа не меняется, агрегаты не
   * пересчитываются.
   */
  scopedCharacteristicValue(
    characteristicCode: string,
    values: ReadonlyMap<string, DimensionalNumberValue>,
    rules: Rule[],
    modifiers: readonly CharacteristicScopeModifier[],
  ): DimensionalNumberValue | null {
    const byTarget = new Map<string, number>();
    for (const modifier of modifiers) {
      byTarget.set(modifier.target_code, (byTarget.get(modifier.target_code) ?? 0) + modifier.delta);
    }

    const next = new Map(values);
    for (const [code, delta] of byTarget) {
      if (!delta) continue;
      const current = next.get(code);
      if (!current) continue;
      next.set(code, new CharacteristicNumber(current).modifyWith(delta).value);
    }

    const targets = new Set([...byTarget.keys(), characteristicCode]);

    return this.recomputeDerivedCharacteristicValues(next, rules, targets).get(characteristicCode) ?? null;
  }

  /** Величина записи: флаг → 1, число → value, размерное → toNumber. */
  stateMagnitude(state: CharacterStateValue, spec: StateSpec | null): number {
    if (!spec) return state.value ?? 1;
    if (spec.value_type === 'flag') return 1;
    if (spec.value_type === 'dimensional') {
      const value = state.dimensionalValue;
      if (!value) return 0;

      return new DimensionalNumber(value).toNumber();
    }

    return state.value ?? 0;
  }

  accumulateStateEffects(
    states: CharacterStateValue[],
    rules: Rule[],
    version?: CharacterVersion,
    excludedStateCodes?: ReadonlySet<string>,
  ): AccumulatedStateEffects {
    const characteristicEntries = new Map<string, SourceDelta[]>();
    const resourceEntries = new Map<string, SourceDelta[]>();
    const resourceLimitSet = new Map<string, number>();
    const derivedTargets = new Set<string>();

    const rows = version ? this.effectiveStates({ ...version, states }, rules) : states;
    for (const state of rows) {
      if (excludedStateCodes?.has(state.stateRuleCode)) continue;
      const rule = this.ruleByCode(rules, state.stateRuleCode);
      const spec = this.specOf(rule);
      if (!spec) continue;
      const magnitude = this.stateMagnitude(state, spec);
      for (const effect of activeStateEffects(spec, state.parameters)) {
        this.applyEffect(
          effect,
          magnitude,
          state.stateRuleCode,
          characteristicEntries,
          resourceEntries,
          resourceLimitSet,
          derivedTargets,
          rules,
        );
      }
    }

    return {
      characteristicDeltas: this.netEntries(characteristicEntries),
      resourceLimitModify: this.netEntries(resourceEntries),
      resourceLimitSet,
      derivedTargets,
    };
  }

  private netEntries(entries: Map<string, SourceDelta[]>): Map<string, number> {
    const result = new Map<string, number>();
    for (const [code, rows] of entries) {
      const net = this.aggregate.netSourceDelta(rows);
      if (net !== 0) result.set(code, net);
    }

    return result;
  }

  applyCharacteristicStateDeltas(
    values: Map<string, DimensionalNumberValue>,
    deltas: Map<string, number>,
  ): Map<string, DimensionalNumberValue> {
    const next = new Map(values);
    for (const [code, amount] of deltas) {
      if (!amount) continue;
      const current = next.get(code) ?? { base: 0, size: 0 };
      next.set(code, new DimensionalNumber(current).modify(amount, CHARACTERISTIC_BASE_RANGE).value);
    }

    return next;
  }

  sheetCharacteristicValues(version: CharacterVersion, rules: Rule[]): Map<string, DimensionalNumberValue> {
    const values = new Map<string, DimensionalNumberValue>();
    for (const characteristic of version.characteristics ?? []) {
      const rule = this.ruleByCode(rules, characteristic.ruleCode);
      if (!rule) continue;
      const delta = characteristic.modifiers.reduce((sum, modifier) => sum + modifier.delta, 0);
      const value =
        characteristic.value ??
        new DimensionalNumber(characteristic.base).modify(delta, CHARACTERISTIC_BASE_RANGE).value;
      values.set(rule.code, value);
    }

    return values;
  }

  effectiveCharacteristicValues(version: CharacterVersion, rules: Rule[]): Map<string, DimensionalNumberValue> {
    const effects = this.accumulateStateEffects(version.states, rules);
    const values = this.applyCharacteristicStateDeltas(
      this.sheetCharacteristicValues(version, rules),
      effects.characteristicDeltas,
    );
    if (effects.derivedTargets.size === 0) return values;

    return this.recomputeDerivedCharacteristicValues(values, rules, effects.derivedTargets);
  }

  /** Пересчитывает производные, на которые прямо нацелены эффекты состояния. */
  private recomputeDerivedCharacteristicValues(
    values: Map<string, DimensionalNumberValue>,
    rules: Rule[],
    targets: ReadonlySet<string>,
  ): Map<string, DimensionalNumberValue> {
    const next = new Map(values);
    const resolved = new Map<string, DimensionalNumberValue | null>();
    const resolving = new Set<string>();

    const valueOf = (code: string): DimensionalNumberValue | undefined => {
      if (resolved.has(code)) return resolved.get(code) ?? undefined;
      const rule = rules.find((item) => item.code === code && item.type === 'characteristic');
      const spec = this.characteristicSpecOf(rule);
      const formula = spec?.formula;
      if (!formula) {
        const value = next.get(code);
        resolved.set(code, value ?? null);

        return value;
      }
      if (resolving.has(code)) return next.get(code);
      resolving.add(code);
      const parsed = this.derivedCharacteristics.parseDerivedFormula(formula);
      const value = parsed
        ? this.derivedCharacteristics.evaluateDerivedValue(parsed, (component) => valueOf(component))
        : null;
      resolving.delete(code);
      if (value !== null) next.set(code, value);
      resolved.set(code, value);

      return value ?? next.get(code);
    };

    for (const code of targets) valueOf(code);

    return next;
  }

  checkAdvantageFromStates(
    version: CharacterVersion | null | undefined,
    rules: Rule[],
    query?: CheckAdvantageQuery,
  ): number {
    return this.checkAdvantageModifiers(version, rules, query).reduce((sum, entry) => sum + entry.delta, 0);
  }

  checkAdvantageModifiers(
    version: CharacterVersion | null | undefined,
    rules: Rule[],
    query?: CheckAdvantageQuery,
    fields?: StateFields,
  ): AdvantageModifier[] {
    if (!version) return [];
    const rows = fields ? this.statesFromFields(fields) : this.effectiveStates(version, rules);
    const entries: AdvantageModifier[] = [];
    for (const state of rows) {
      const rule = this.ruleByCode(rules, state.stateRuleCode);
      const spec = this.specOf(rule);
      if (!rule || !spec) continue;
      const magnitude = this.stateMagnitude(state, spec);
      for (const effect of activeStateEffects(spec, state.parameters)) {
        if (effect.type !== 'check_advantage') continue;
        if (!this.matchesCheckScope(effect, query, rules)) continue;
        const delta = this.clampedAmount(effect, this.scaledAmount(effect, magnitude));
        if (!delta) continue;
        const sourceCode = effect.source_code ?? rule.code;
        entries.push({
          source_code: sourceCode,
          source_label: this.advantageLabelOf(rule, sourceCode),
          delta,
        });
      }
    }

    return this.aggregate.aggregateSourceDeltas(entries);
  }

  /**
   * Общий матчер scoped-эффектов проверки: `check_advantage` и
   * `characteristic_modify` с `check_codes`.
   *
   * Без кодов и `includes_hit` эффект действует на все проверки, включая
   * попадание. Иначе `check_codes` и `characteristic_codes` объединяются по OR;
   * характеристика матчится по коду или производной (`formula` min/max).
   */
  matchesCheckScope(
    scope: { includes_hit?: boolean; check_codes?: string[]; characteristic_codes?: string[] },
    query: CheckAdvantageQuery | undefined,
    rules: Rule[],
  ): boolean {
    const checkCodes = scope.check_codes ?? [];
    const characteristicCodes = scope.characteristic_codes ?? [];
    if (!scope.includes_hit && checkCodes.length === 0 && characteristicCodes.length === 0) return true;
    if (!query) return false;
    if (query.kind === 'hit') return Boolean(scope.includes_hit);
    const checkCode = query.kind === 'check' ? query.code : query.checkCode;
    const characteristicCode = query.kind === 'check' ? query.characteristicCode : query.code;
    if (checkCode !== undefined && checkCodes.includes(checkCode)) return true;

    return (
      characteristicCode !== undefined &&
      characteristicCodes.some((root) => this.characteristicDependsOn(characteristicCode, root, rules))
    );
  }

  /** Признаки проверки кодами через каталог признаков. */
  private checkKeywordCodes(rules: Rule[], checkCode: string, keywords: readonly Keyword[]): string[] {
    const rule = rules.find((entry) => entry.code === checkCode && entry.type === 'check');
    const ids = rule?.keywordIds ?? [];
    if (ids.length === 0 || keywords.length === 0) return [];

    return keywords.filter((keyword) => ids.includes(keyword.id)).map((keyword) => keyword.code);
  }

  /**
   * characteristic_modify входит по коду или по признаку; стороны — OR.
   * Пустые оба списка — плоский эффект, уже в листе.
   */
  private matchesCharacteristicScope(
    effect: { check_codes?: string[]; check_keywords?: string[] },
    checkCode: string,
    checkKeywords: readonly string[],
  ): boolean {
    const codes = effect.check_codes ?? [];
    const scopeKeywords = effect.check_keywords ?? [];
    if (codes.length === 0 && scopeKeywords.length === 0) return false;
    if (codes.includes(checkCode)) return true;

    return scopeKeywords.some((code) => checkKeywords.includes(code));
  }

  /** Эффективные строки листа: проекция `stateFields`, иначе сырые states. */
  private effectiveStates(version: CharacterVersion, rules: Rule[]): CharacterStateValue[] {
    const fields =
      version.stateFields ??
      stateEffectiveFieldsService.build({
        rules,
        version,
        context: {
          characteristicValues: this.sheetCharacteristicValues(version, rules),
          abilityLevels: new Map(
            (version.abilities ?? []).map((ability) => [ability.ruleCode, ability.level] as const),
          ),
        },
      });

    return this.statesFromFields(fields);
  }

  /** Строки проекции без подавленных; производные участвуют. */
  private statesFromFields(fields: StateFields): CharacterStateValue[] {
    const states: CharacterStateValue[] = [];
    for (const [code, entry] of Object.entries(fields)) {
      for (const row of entry.rows) {
        if (row.suppressed === true) continue;
        states.push({
          stateRuleCode: code,
          ...(typeof row.value === 'number' ? { value: row.value } : {}),
          ...(row.value !== null && typeof row.value === 'object' ? { dimensionalValue: row.value } : {}),
          parameters: row.parameters,
        });
      }
    }

    return states;
  }

  private advantageLabelOf(rule: Rule, sourceCode: string): string {
    if (sourceCode === ADVANTAGE_SOURCE_APPEARANCE) return 'внешность';

    return `Состояние (${rule.name})`;
  }

  private characteristicSpecOf(rule: Rule | undefined): CharacteristicSpec | null {
    if (!rule || rule.type !== 'characteristic') return null;
    const spec = rule.spec as CharacteristicSpec | undefined;

    return spec?.type === 'characteristic' ? spec : null;
  }

  private specOf(rule: Rule | undefined): StateSpec | null {
    if (!rule || rule.type !== 'state') return null;

    return (rule.spec as StateSpec | undefined) ?? null;
  }

  private ruleByCode(rules: Rule[], id: string): Rule | undefined {
    return rules.find((rule) => rule.code === id);
  }

  private scaledAmount(effect: { amount: number; per_unit?: boolean; scale?: 'sign' }, magnitude: number): number {
    if (magnitude === 0) return 0;
    if (effect.scale === 'sign') return Math.sign(magnitude) * effect.amount;
    if (effect.per_unit) return effect.amount * magnitude;

    return effect.amount;
  }

  private clampedAmount(effect: { max_abs?: number }, delta: number): number {
    if (effect.max_abs === undefined) return delta;

    return Math.max(-effect.max_abs, Math.min(effect.max_abs, delta));
  }

  private penaltyTargets(code: string, rules: Rule[]): string[] {
    const spec = this.characteristicSpecOf(rules.find((item) => item.code === code && item.type === 'characteristic'));
    const parsed = spec?.formula ? this.derivedCharacteristics.parseDerivedFormula(spec.formula) : null;

    return parsed ? parsed.codes : [code];
  }

  private applyEffect(
    effect: StateEffect,
    magnitude: number,
    sourceCode: string,
    characteristicEntries: Map<string, SourceDelta[]>,
    resourceEntries: Map<string, SourceDelta[]>,
    resourceLimitSet: Map<string, number>,
    derivedTargets: Set<string>,
    rules: Rule[],
  ): void {
    if (effect.type === 'characteristic_modify') {
      const scoped =
        (effect.check_codes?.length ?? 0) > 0 ||
        (effect.check_keywords?.length ?? 0) > 0 ||
        (effect.damage_type_codes?.length ?? 0) > 0 ||
        (effect.damage_type_groups?.length ?? 0) > 0;
      if (scoped) return;
      const delta = this.scaledAmount(effect, magnitude);
      const targetRule = this.ruleByCode(rules, effect.characteristic_code);
      if (this.characteristicSpecOf(targetRule)?.formula) derivedTargets.add(effect.characteristic_code);
      for (const code of this.penaltyTargets(effect.characteristic_code, rules)) {
        const rows = characteristicEntries.get(code) ?? [];
        rows.push({ source_code: sourceCode, delta });
        characteristicEntries.set(code, rows);
      }

      return;
    }
    if (effect.type === 'resource_limit_modify') {
      const delta = this.scaledAmount(effect, magnitude);
      const rows = resourceEntries.get(effect.resource_code) ?? [];
      rows.push({ source_code: sourceCode, delta });
      resourceEntries.set(effect.resource_code, rows);

      return;
    }
    if (effect.type === 'resource_limit_set') {
      const previous = resourceLimitSet.get(effect.resource_code);
      const next = previous === undefined ? effect.value : Math.min(previous, effect.value);
      resourceLimitSet.set(effect.resource_code, next);
    }
  }
}
