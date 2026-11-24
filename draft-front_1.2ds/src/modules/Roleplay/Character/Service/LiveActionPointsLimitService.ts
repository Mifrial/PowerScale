import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';
import type { ResourceLimitOverview } from '@/modules/Roleplay/Character/Dto/Overview/ResourceLimitOverview';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/Service/Instance/stateRuntimeEffectsService';
import { aggregateSourceDeltasService } from '@/modules/Roleplay/Rule/init';

type SourceEntry = { source_code: string | null; delta: number };

export class LiveActionPointsLimitService {
  private readonly formula = new FormulaEvaluationService();

  /**
   * Лимит авто-ресурса (ОД): base спеки + формулы от текущих характеристик + дары,
   * не являющиеся adjustments, + эффекты состояний. Floor 0.
   */
  liveAutoResourceLimit(
    resource: ResourceValue,
    version: CharacterVersion,
    rules: Rule[],
    characteristicValues: Map<string, DimensionalNumberValue>,
    resourceCode: string,
  ): number {
    const rule = rules.find((item) => item.code === resource.ruleCode);
    const spec = rule?.spec as ResourceSpec | undefined;
    if (!spec?.auto_add || !spec.limit) return Math.max(0, this.storedResourceLimit(resource));

    const context = this.formulaContext(version, rules, characteristicValues);
    const entries: SourceEntry[] = [];
    const adjustmentSourceIds = new Set<string | null>();
    for (const adjustment of spec.limit.adjustments) {
      const source = rules.find((item) => item.code === adjustment.source_code);
      if (source) adjustmentSourceIds.add(source.code);
      entries.push({
        source_code: source?.code ?? adjustment.source_code ?? null,
        delta: this.formula.evaluate(adjustment.value, context),
      });
    }
    for (const bonus of resource.bonuses) {
      if (adjustmentSourceIds.has(bonus.sourceRuleCode)) continue;
      entries.push({ source_code: bonus.sourceRuleCode, delta: bonus.delta });
    }
    const rawBase = spec.limit.base;
    const base = typeof rawBase === 'number' ? rawBase : rawBase.base;
    const effects = stateRuntimeEffectsService.accumulateStateEffects(
      version.states,
      rules,
      version,
      this.materializedStateCodes(resource),
    );
    const stateDelta = effects.resourceLimitModify.get(resourceCode) ?? 0;
    if (stateDelta !== 0) entries.push({ source_code: null, delta: stateDelta });
    let limit = Math.max(0, base + aggregateSourceDeltasService.netSourceDelta(entries));
    const set = effects.resourceLimitSet.get(resourceCode);
    if (set !== undefined) limit = Math.max(0, set);

    return limit;
  }

  liveActionPointsLimit(
    version: CharacterVersion,
    rules: Rule[],
    characteristicValues: Map<string, DimensionalNumberValue>,
  ): number | null {
    const rule = rules.find((item) => {
      if (item.type !== 'resource') return false;
      const spec = item.spec as ResourceSpec | undefined;

      return spec?.auto_add === true;
    });
    if (!rule) return null;
    const resource = version.resources.find((item) => item.ruleCode === rule.code);
    if (!resource) return null;

    return this.liveAutoResourceLimit(resource, version, rules, characteristicValues, rule.code);
  }

  /** Лимит и те бонусы, из которых он собран. */
  liveAutoResourceView(
    version: CharacterVersion,
    rules: Rule[],
    characteristicValues: Map<string, DimensionalNumberValue>,
    resource: ResourceValue,
  ): { limit: number; bonuses: ResourceLimitOverview[] } | null {
    const rule = rules.find((item) => item.code === resource.ruleCode);
    const spec = rule?.spec as ResourceSpec | undefined;
    if (!rule || !spec?.auto_add || !spec.limit) return null;

    const context = this.formulaContext(version, rules, characteristicValues);
    const bonuses: ResourceLimitOverview[] = [];
    const adjustmentSourceIds = new Set<string | null>();
    for (const adjustment of spec.limit.adjustments) {
      const amount = this.formula.evaluate(adjustment.value, context);
      const source = rules.find((item) => item.code === adjustment.source_code);
      if (source) adjustmentSourceIds.add(source.code);
      if (amount !== 0) {
        bonuses.push({
          source: source?.name ?? adjustment.source_code ?? '',
          sourceRuleCode: source?.code ?? adjustment.source_code ?? null,
          sourceHref: null,
          delta: amount,
        });
      }
    }
    for (const bonus of resource.bonuses) {
      if (adjustmentSourceIds.has(bonus.sourceRuleCode) || bonus.delta === 0) continue;
      const source = bonus.sourceRuleCode === null ? null : rules.find((item) => item.code === bonus.sourceRuleCode);
      bonuses.push({
        source: source?.name ?? bonus.sourceLabel ?? bonus.sourceRuleCode ?? '',
        sourceRuleCode: bonus.sourceRuleCode,
        sourceHref: null,
        delta: bonus.delta,
      });
    }
    const rawBase = spec.limit.base;
    const base = typeof rawBase === 'number' ? rawBase : rawBase.base;
    const effects = stateRuntimeEffectsService.accumulateStateEffects(
      version.states,
      rules,
      version,
      this.materializedStateCodes(resource),
    );
    const stateDelta = effects.resourceLimitModify.get(rule.code) ?? 0;
    if (stateDelta !== 0) {
      bonuses.push({ source: 'От состояния', sourceRuleCode: null, sourceHref: null, delta: stateDelta });
    }
    const collapsed = this.collapseBonuses(bonuses);
    let limit = Math.max(0, base + collapsed.reduce((sum, bonus) => sum + bonus.delta, 0));
    const set = effects.resourceLimitSet.get(rule.code);
    if (set !== undefined) limit = Math.max(0, set);

    return { limit, bonuses: collapsed };
  }

  /** Один источник — сильнейший бонус и сильнейший штраф. */
  private collapseBonuses(bonuses: ResourceLimitOverview[]): ResourceLimitOverview[] {
    const entries = bonuses.map((bonus) => ({ ...bonus, source_code: bonus.sourceRuleCode }));
    const collapsed = aggregateSourceDeltasService.aggregateSourceDeltas(entries);

    return collapsed.map((entry) => ({
      source: entry.source,
      sourceRuleCode: entry.sourceRuleCode,
      sourceHref: entry.sourceHref,
      delta: entry.delta,
    }));
  }

  private storedResourceLimit(resource: ResourceValue): number {
    const entries = resource.bonuses.map((bonus) => ({ source_code: bonus.sourceRuleCode, delta: bonus.delta }));

    return Math.max(0, resource.base.base + aggregateSourceDeltasService.netSourceDelta(entries));
  }

  /**
   * Коды состояний, чей эффект уже материализован в бонусах строки сервером.
   *
   * Сервер считает `resource_limit_modify` в `bonuses` с источником-кодом
   * состояния. Повторно применять его по `stateFields` нельзя, иначе штраф
   * увечья и подобные удваиваются.
   */
  private materializedStateCodes(resource: ResourceValue): Set<string> {
    const codes = new Set<string>();
    for (const bonus of resource.bonuses) {
      if (bonus.sourceRuleCode) codes.add(bonus.sourceRuleCode);
    }

    return codes;
  }

  private abilityLevelsOf(version: CharacterVersion, rules: Rule[]): Map<string, number> {
    const levels = new Map<string, number>();
    for (const ability of version.abilities) {
      const rule = rules.find((item) => item.code === ability.ruleCode);
      if (!rule) continue;
      const current = levels.get(rule.code) ?? 0;
      if (ability.level > current) levels.set(rule.code, ability.level);
    }

    return levels;
  }

  private formulaContext(
    version: CharacterVersion,
    rules: Rule[],
    characteristicValues: Map<string, DimensionalNumberValue>,
  ): FormulaContext {
    return { characteristicValues, abilityLevels: this.abilityLevelsOf(version, rules) };
  }
}
