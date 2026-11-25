import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CheckAdvantageQuery } from '@/modules/Roleplay/Character/Dto/CheckAdvantageQuery';
import type { CharacteristicScopeModifier } from '@/modules/Roleplay/Character/Dto/CharacteristicScopeModifier';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';
import { aggregateSourceDeltasService, derivedCharacteristicService } from '@/modules/Roleplay/Rule/init';

export class AbilityCheckAdvantagesService {
  constructor(
    private readonly aggregate = aggregateSourceDeltasService,
    private readonly formula = new FormulaEvaluationService(),
    private readonly derived = derivedCharacteristicService,
  ) {}
  checkAdvantageModifiersFromAbilities(
    version: Pick<CharacterVersion, 'abilities'> | null | undefined,
    rules: Rule[],
    query?: CheckAdvantageQuery,
  ): AdvantageModifier[] {
    if (!version) return [];
    const checkCode =
      query?.kind === 'check' ? query.code : query?.kind === 'characteristic' ? query.checkCode : undefined;
    if (!checkCode) return [];
    const entries: AdvantageModifier[] = [];
    this.forEachApplicableGrant(version, rules, (grant, rule) => {
      if (grant.type !== 'check_advantage') return;
      if (!grant.check_codes.includes(checkCode) || grant.amount === 0) return;
      entries.push({
        source_code: grant.source_code ?? rule.code,
        source_label: rule.name,
        delta: grant.amount,
      });
    });

    return this.aggregate.aggregateSourceDeltas(entries);
  }

  checkEfficiencyDeltasFromAbilities(
    version: Pick<CharacterVersion, 'abilities'> | null | undefined,
    rules: Rule[],
    checkCode: string,
  ): { sourceCode: string; delta: number }[] {
    if (!version) return [];
    const deltas: { sourceCode: string; delta: number }[] = [];
    this.forEachApplicableGrant(version, rules, (grant, rule) => {
      if (grant.type !== 'check_efficiency') return;
      if (!grant.check_codes.includes(checkCode) || grant.amount === 0) return;
      deltas.push({ sourceCode: grant.source_code ?? rule.code, delta: grant.amount });
    });

    return deltas;
  }

  checkCharacteristicModifiersFromAbilities(
    version: Pick<CharacterVersion, 'abilities'> | null | undefined,
    rules: Rule[],
    checkCode: string,
    characteristicCode: string,
  ): CharacteristicScopeModifier[] {
    if (!version) return [];
    const entries = new Map<string, AdvantageModifier[]>();
    this.forEachApplicableGrant(version, rules, (grant, rule) => {
      if (grant.type !== 'characteristic_modify' || !grant.check_codes?.includes(checkCode)) return;
      const targets = this.derived.targetCodes(grant.characteristic_code, rules);
      if (!targets.some((target) => this.derived.dependsOn(characteristicCode, target, rules))) return;
      const ability = version.abilities.find((entry) => entry.ruleCode === rule.code);
      const delta = this.formulaValue(
        grant.amount,
        ability?.parameters ?? {},
        version.abilities,
        rules,
      );
      if (delta === 0) return;
      const sourceCode = grant.source_code ?? rule.code;
      for (const target of targets) {
        const rows = entries.get(target) ?? [];
        rows.push({ source_code: sourceCode, source_label: rule.name, delta });
        entries.set(target, rows);
      }
    });

    const result: CharacteristicScopeModifier[] = [];
    for (const [target, rows] of entries) {
      for (const entry of this.aggregate.aggregateSourceDeltas(rows)) {
        result.push({ ...entry, target_code: target });
      }
    }

    return result;
  }

  private forEachApplicableGrant(
    version: Pick<CharacterVersion, 'abilities'>,
    rules: Rule[],
    visit: (grant: Grant, rule: Rule) => void,
  ): void {
    for (const ability of version.abilities) {
      if (ability.level < 1) continue;
      const rule = rules.find((entry) => entry.code === ability.ruleCode);
      if (!rule || rule.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec || spec.type === 'group') continue;
      for (const entry of spec.grants ?? []) {
        if (entry.level > ability.level) continue;
        for (const grant of entry.grants) {
          const permanent = grant.permanent !== false;
          if (!permanent && entry.level !== ability.level) continue;
          visit(grant, rule);
        }
      }
    }
  }

  private formulaValue(
    formula: ScalarFormula,
    parameters: CharacterVersion['abilities'][number]['parameters'],
    abilities: CharacterVersion['abilities'],
    rules: Rule[],
  ): number {
    const abilityLevels = new Map<string, number>();
    for (const ability of abilities) {
      const code = rules.find((rule) => rule.code === ability.ruleCode)?.code;
      if (code) abilityLevels.set(code, ability.level);
    }

    if (this.formula.readsCharacteristics(formula)) {
      throw new Error('Формула размера характеристики недоступна в контексте проверки');
    }

    return this.formula.evaluate(formula, {
      characteristicValues: new Map(),
      abilityLevels,
      parameterValues: (code) => this.parameterScalar(parameters?.[code]),
    });
  }

  private parameterScalar(raw: number | DimensionalNumberValue | undefined): number | undefined {
    if (typeof raw === 'number') return raw;
    if (raw?.size === 0) return raw.base;
    if (raw) throw new Error('Размерный параметр не входит в скалярную формулу');

    return undefined;
  }
}
