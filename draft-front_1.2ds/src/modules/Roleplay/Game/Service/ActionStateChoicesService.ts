import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';
import type { AbilityParameter } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityParameter';
import type { AbilitySpecBase } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase';
import type { StateParameter } from '@/modules/Roleplay/Rule/Dto/State/StateParameter';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import type { LineageGrantResolution } from '@/modules/Roleplay/Character/Dto/Lineage/LineageGrantResolution';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { formatStateEffectsService, raceSpecService, stateSpecQueryService } from '@/modules/Roleplay/Rule/init';
import { characterLineageGrantService } from '@/modules/Roleplay/Character/init';

/** Один код каталога `effects_by_code` с готовой подписью. */
export interface ActionStateChoiceOption {
  code: string;
  label: string;
}

/** Выбор кодов одного параметра состояния при объявлении действия. */
export interface ActionStateChoiceGroup {
  stateCode: string;
  stateName: string;
  parameterCode: string;
  /** Сколько кодов можно выбрать: потолок способности и состояния. */
  maxChoices: number;
  options: ActionStateChoiceOption[];
}

/** Вход разбора выбора кодов. */
export interface ActionStateChoiceInput {
  rule: Rule | null | undefined;
  rules: Rule[];
  version: CharacterVersion | null;
}

/**
 * Выбор кодов `apply_state.choices` при объявлении действия.
 *
 * Читает только форму карточки: каталог состояния, тип параметра и потолок.
 * Каталог фильтруется доступом родословной; потолок берётся из базы
 * (переопределение грантов, автоматическая ссылка расы/вида, экземпляр
 * способности, дефолт спеки), поверх которой ложатся относительные
 * `x_add`/`n_factor` — как в серверном рантайме.
 */
export class ActionStateChoicesService {
  list(input: ActionStateChoiceInput): ActionStateChoiceGroup[] {
    const { rule, rules, version } = input;
    const spec = rule?.spec as AbilitySpecBase | undefined;
    if (!spec?.concomitant) return [];
    const effects = this.actionEffects(rule);
    const byCode = new Map(rules.map((entry) => [entry.code, entry]));
    const nameByCode = (code: string): string => byCode.get(code)?.name ?? code;
    const lineage = characterLineageGrantService.resolve(rules, version);
    const groups: ActionStateChoiceGroup[] = [];
    const seen = new Set<string>();

    for (const effect of effects) {
      if (effect.type !== 'apply_state') continue;
      for (const [parameterCode, capCode] of Object.entries(effect.choices ?? {})) {
        const key = `${effect.state_code}:${parameterCode}`;
        if (seen.has(key)) continue;
        seen.add(key);
        const state = stateSpecQueryService.specByCode(rules, effect.state_code);
        const ruleOfState = byCode.get(effect.state_code);
        const parameter = this.codeParameter(state?.parameters, parameterCode);
        if (!state || !parameter) continue;
        const options = this.options(state.effects_by_code, state.ticks_by_code, nameByCode, rules).filter(
          (option) => lineage.codes === null || lineage.codes.includes(option.code),
        );
        if (options.length === 0) continue;
        const cap = this.capOf(rule, capCode, version, byCode, lineage);
        groups.push({
          stateCode: effect.state_code,
          stateName: ruleOfState?.name ?? effect.state_code,
          parameterCode,
          maxChoices: Math.max(0, Math.min(parameter.max_choices ?? options.length, cap ?? options.length)),
          options,
        });
      }
    }

    return groups;
  }

  /** Выбор игрока в форму запроса `stateParameters`. */
  payload(
    groups: ActionStateChoiceGroup[],
    chosen: Record<string, Record<string, string[]>>,
  ): Record<string, Record<string, string[]>> {
    const result: Record<string, Record<string, string[]>> = {};
    for (const group of groups) {
      const codes = chosen[group.stateCode]?.[group.parameterCode] ?? [];
      if (codes.length === 0) continue;
      result[group.stateCode] = { ...(result[group.stateCode] ?? {}), [group.parameterCode]: [...codes] };
    }

    return result;
  }

  /** Все группы набраны: выбран хотя бы один код и не больше потолка. */
  complete(groups: ActionStateChoiceGroup[], chosen: Record<string, Record<string, string[]>>): boolean {
    return groups.every((group) => {
      const count = chosen[group.stateCode]?.[group.parameterCode]?.length ?? 0;

      return group.maxChoices > 0 && count >= 1 && count <= group.maxChoices;
    });
  }

  /** Эффекты действия из спеки. */
  private actionEffects(rule: Rule | null | undefined): ActionEffect[] {
    const effects = rule?.spec && 'action_effects' in rule.spec ? rule.spec.action_effects : undefined;

    return Array.isArray(effects) ? effects : [];
  }

  /** Параметр состояния типа `code`. */
  private codeParameter(parameters: StateParameter[] | undefined, code: string): StateParameter | null {
    const parameter = parameters?.find((entry) => entry.code === code);

    return parameter?.type === 'code' ? parameter : null;
  }

  /** Коды каталога состояния с подписями из эффектов и тиков. */
  private options(
    effectsCatalog: Record<string, unknown> | undefined,
    ticksCatalog: Record<string, unknown> | undefined,
    nameByCode: (code: string) => string,
    rules: Rule[],
  ): ActionStateChoiceOption[] {
    const codes = [
      ...Object.keys(effectsCatalog ?? {}),
      ...Object.keys(ticksCatalog ?? {}).filter((code) => !(effectsCatalog && code in effectsCatalog)),
    ];

    return codes.map((code) => {
      const effects = effectsCatalog?.[code];
      const ticks = ticksCatalog?.[code];
      const effectList = Array.isArray(effects) ? (effects as StateEffect[]) : [];
      const tickList = Array.isArray(ticks) ? (ticks as StateTickEffect[]) : [];
      const labels = [
        ...effectList.map((effect) => formatStateEffectsService.stateEffectLabel(effect, nameByCode, rules)),
        ...tickList.map((tick) => formatStateEffectsService.stateTickLabel(tick, nameByCode)),
      ];

      return { code, label: labels.length > 0 ? labels.join('; ') : code };
    });
  }

  /** Потолок выбора: база (правка → ссылка расы → экземпляр → дефолт), затем относительные правки. */
  private capOf(
    rule: Rule | null | undefined,
    capCode: string,
    version: CharacterVersion | null,
    byCode: Map<string, Rule>,
    lineage: LineageGrantResolution,
  ): number | null {
    const override = this.lineageValue(lineage, capCode);
    const ref = raceSpecService
      .nearestAbilities(version?.raceRuleCode ?? null, byCode, true)
      .find((entry) => entry.ability_code === rule?.code);
    const refValue = this.numberOf(ref?.parameters?.[capCode]);

    const own = version?.abilities.find((ability) => ability.ruleCode === rule?.code)?.parameters?.[capCode];
    const ownValue = this.numberOf(own);

    const parameter = this.abilityParameter(rule, capCode);
    const base = override ?? refValue ?? ownValue ?? this.numberOf(parameter?.default);

    return this.applyLineageRelative(base, capCode, lineage);
  }

  /** Относительные правки родословной: `x_add` прибавляется, `n_factor` умножает. */
  private applyLineageRelative(base: number | null, capCode: string, lineage: LineageGrantResolution): number | null {
    if (capCode === 'x' && lineage.xAdd !== null) {
      return (base ?? 0) + lineage.xAdd;
    }
    if (capCode === 'n' && lineage.nFactor !== null) {
      return Math.max(1, (base ?? 1) * lineage.nFactor);
    }

    return base;
  }

  /** Определение параметра способности по коду. */
  private abilityParameter(rule: Rule | null | undefined, code: string): AbilityParameter | undefined {
    const spec = rule?.spec as AbilitySpecBase | undefined;
    const parameters = spec?.parameters;

    return parameters?.find((entry) => entry.code === code);
  }

  /** Переопределение параметра способности грантами родословной (`x`/`n`/`t`). */
  private lineageValue(lineage: LineageGrantResolution, code: string): number | null {
    switch (code) {
      case 'x':
        return lineage.x;
      case 'n':
        return lineage.n;
      case 't':
        return lineage.t;
      default:
        return null;
    }
  }

  /** Число из величины параметра. */
  private numberOf(value: unknown): number | null {
    if (typeof value === 'number') return value;
    if (value && typeof value === 'object' && 'base' in value && 'size' in value) {
      return DimensionalNumber.from(value as DimensionalNumberValue).toNumber();
    }

    return null;
  }
}
