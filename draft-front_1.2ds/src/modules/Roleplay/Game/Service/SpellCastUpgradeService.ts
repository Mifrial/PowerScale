import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { GamePhpSpellCastUpgrade } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastUpgrade';
import type { SpellCastUpgradeOption } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastUpgradeOption';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { SpellCastEffect } from '@/modules/Roleplay/Rule/Dto/Ability/SpellCastEffect';
import type { SpellUpgrade } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgrade';
import type { SpellUpgradeScope } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgradeScope';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { magicStudyUnlockService } from '@/modules/Roleplay/Character/init';
import type { NormalizedSpellUpgrade } from '@/modules/Roleplay/Rule/init';
import { spellUpgradeNormalizer } from '@/modules/Roleplay/Rule/init';

/** Какие `spell_upgrade` можно отметить на этот каст. */
export class SpellCastUpgradeService {
  listApplicable(
    abilities: CharacterAbility[],
    pathCode: string | null,
    spellCode: string,
    rules: Rule[],
    keywords?: Keyword[],
  ): SpellCastUpgradeOption[] {
    const options: SpellCastUpgradeOption[] = [];
    const seen = new Set<string>();
    for (const ability of abilities) {
      if (ability.level < 1) {
        continue;
      }

      const rule = rules.find((entry) => entry.code === ability.ruleCode);
      const spec = this.upgradeSpec(rule);
      if (!rule || !spec) {
        continue;
      }
      if (spec.upgrade.activation !== 'cast') {
        continue;
      }
      if (!this.matches(spec, ability, pathCode, spellCode, rules)) {
        continue;
      }
      if (!this.matchesKeywords(spec.upgrade, spellCode, rules, keywords)) {
        continue;
      }
      if (this.effectOf(spec.upgrade, 'range') && !this.isTouchSpell(spellCode, rules)) {
        continue;
      }
      if (this.effectOf(spec.upgrade, 'resistance_penetration') && !this.spellUsesMagicResistance(spellCode, rules)) {
        continue;
      }
      if (spec.upgrade.effects.length === 0) {
        continue;
      }
      if (seen.has(rule.code)) {
        continue;
      }
      seen.add(rule.code);
      options.push({ ruleCode: rule.code, name: rule.name, upgrade: spec.upgrade });
    }

    return options;
  }

  /**
   * Улучшения, записанные в источнике под это заклинание: путь записей не требует
   * изученных экземпляров, состав берётся из `payload.recorded_spells[].upgrades`.
   */
  listRecorded(
    codes: readonly string[],
    spellCode: string,
    rules: Rule[],
    keywords?: Keyword[],
  ): SpellCastUpgradeOption[] {
    const options: SpellCastUpgradeOption[] = [];
    const seen = new Set<string>();
    for (const code of codes) {
      if (seen.has(code)) continue;
      const rule = rules.find((entry) => entry.code === code);
      const spec = this.upgradeSpec(rule);
      if (!rule || !spec) continue;
      if (spec.upgrade.activation !== 'cast') continue;
      if (!this.matchesSpellScope(spec.upgrade.scope, spec.parent, spellCode)) continue;
      if (!this.matchesKeywords(spec.upgrade, spellCode, rules, keywords)) continue;
      if (this.effectOf(spec.upgrade, 'range') && !this.isTouchSpell(spellCode, rules)) continue;
      if (this.effectOf(spec.upgrade, 'resistance_penetration') && !this.spellUsesMagicResistance(spellCode, rules)) {
        continue;
      }
      if (spec.upgrade.effects.length === 0) continue;
      seen.add(code);
      options.push({ ruleCode: rule.code, name: rule.name, upgrade: spec.upgrade });
    }

    return options;
  }

  /** Записанные улучшения, которые понимает серверный runtime. */
  listRuntimeRecorded(
    codes: readonly string[],
    spellCode: string,
    rules: Rule[],
    keywords?: Keyword[],
  ): SpellCastUpgradeOption[] {
    return this.listRecorded(codes, spellCode, rules, keywords).filter((option) => this.isRuntimeSupported(option));
  }

  /** Улучшения, которые понимает серверный runtime и можно отправить в real-каст. */
  listRuntimeApplicable(
    abilities: CharacterAbility[],
    pathCode: string | null,
    spellCode: string,
    rules: Rule[],
    keywords?: Keyword[],
  ): SpellCastUpgradeOption[] {
    return this.listApplicable(abilities, pathCode, spellCode, rules, keywords).filter((option) =>
      this.isRuntimeSupported(option),
    );
  }

  /** Runtime не выбирает пассивные пакеты; активные пакеты исполняются целиком. */
  isRuntimeSupported(option: SpellCastUpgradeOption): boolean {
    return option.upgrade.activation === 'cast' && !this.effectOf(option.upgrade, 'charge_cap');
  }

  /** Запрос улучшений: value уходит только для улучшения с шагами, sourceKey — для заёма. */
  requestOf(
    selected: SpellCastUpgradeOption[],
    values: Readonly<Record<string, number>>,
    sources: Readonly<Record<string, string>> = {},
  ): GamePhpSpellCastUpgrade[] {
    return selected.map((option) => {
      if (this.effectOf(option.upgrade, 'resource_spend')) {
        return {
          code: option.ruleCode,
          sourceKey: sources[option.ruleCode] ?? '',
          value: this.parameterValue(option, values),
        };
      }
      if (!spellUpgradeNormalizer.hasPerStep(option.upgrade)) {
        return { code: option.ruleCode };
      }

      return { code: option.ruleCode, value: this.parameterValue(option, values) };
    });
  }

  selectedOf(applicable: SpellCastUpgradeOption[], codes: string[]): SpellCastUpgradeOption[] {
    const chosen = new Set(codes);

    return applicable.filter((option) => chosen.has(option.ruleCode));
  }

  pruneSelected(applicable: SpellCastUpgradeOption[], codes: string[]): string[] {
    const allowed = new Set(applicable.map((option) => option.ruleCode));

    return codes.filter((code) => allowed.has(code));
  }

  /** Что улучшение даёт выбранное число шагов: для заёма — сдвиг мощи и контроля. */
  effectLabel(option: SpellCastUpgradeOption, parameterValue = 0): string {
    const bits: string[] = [];
    const spend = this.effectOf(option.upgrade, 'resource_spend');
    if (spend && spend.type === 'resource_spend') {
      const power = parameterValue * spend.power_per_spend;
      const control = parameterValue * spend.control_per_spend;
      if (power !== 0) bits.push(`+${power} к используемой мощи`);
      if (control !== 0) bits.push(`${control} к доступному контролю`);
    }
    const actionPoints = this.sumEffect(option.upgrade, 'action_points');
    if (actionPoints) {
      bits.push(`${actionPoints > 0 ? '+' : ''}${actionPoints} ОД`);
    }
    const advantage = this.sumEffect(option.upgrade, 'check_advantage');
    if (advantage) {
      bits.push(`${advantage > 0 ? '+' : ''}${advantage} к проверке`);
    }
    if (this.effectOf(option.upgrade, 'chain')) {
      bits.push('цепь');
    }
    const penetration = this.resistancePenetration([option], { [option.ruleCode]: parameterValue });
    if (penetration) {
      bits.push(`пробитие ${penetration}`);
    }
    if (this.effectOf(option.upgrade, 'range')) {
      bits.push(`дальность ${parameterValue} ипари`);
    }
    if (this.effectOf(option.upgrade, 'state_permanence')) {
      bits.push('состояние остаётся');
    }

    return bits.join(', ');
  }

  chipLabel(option: SpellCastUpgradeOption, parameterValue = 0): string {
    const bits: string[] = [];
    const actionPoints = this.sumEffect(option.upgrade, 'action_points');
    if (actionPoints) {
      bits.push(`+${actionPoints} ОД`);
    }
    if (this.sumEffect(option.upgrade, 'check_advantage')) {
      bits.push('преимущество');
    }
    if (this.effectOf(option.upgrade, 'chain')) {
      bits.push('цепь');
    }
    if (spellUpgradeNormalizer.hasPerStep(option.upgrade)) {
      bits.push(`х = ${parameterValue}`);
    }
    if (this.effectOf(option.upgrade, 'range')) {
      bits.push(`дальность ${parameterValue} ипари`);
    }
    if (this.effectOf(option.upgrade, 'resource_spend')) {
      bits.push(`заём × ${parameterValue}`);
    }
    if (this.effectOf(option.upgrade, 'state_permanence')) {
      bits.push('постоянно');
    }
    if (bits.length === 0) {
      return option.name;
    }

    return `${option.name} · ${bits.join(', ')}`;
  }

  actionPointDelta(selected: SpellCastUpgradeOption[]): number {
    return selected.reduce((sum, option) => sum + this.sumEffect(option.upgrade, 'action_points'), 0);
  }

  advantageModifiers(selected: SpellCastUpgradeOption[]): AdvantageModifier[] {
    return selected.flatMap((option) =>
      option.upgrade.effects
        .filter(
          (effect): effect is Extract<SpellCastEffect, { type: 'check_advantage' }> =>
            effect.type === 'check_advantage',
        )
        .filter((effect) => effect.value !== 0)
        .map((effect) => ({
          source_code: effect.source ?? option.ruleCode,
          source_label: option.name,
          delta: effect.value,
        })),
    );
  }

  requiredPowerDelta(selected: SpellCastUpgradeOption[], values: Readonly<Record<string, number>>): number {
    return selected.reduce((sum, option) => {
      const steps = option.upgrade.steps?.required_power_per_step ?? 0;
      const stepValue = spellUpgradeNormalizer.hasPerStep(option.upgrade) ? this.parameterValue(option, values) : 0;

      return sum + stepValue * steps + this.rangePowerDelta(option, values);
    }, 0);
  }

  requiredControlDelta(selected: SpellCastUpgradeOption[]): number {
    return selected.reduce((sum, option) => {
      const range = this.effectOf(option.upgrade, 'range');

      return sum + (range?.type === 'range' ? range.control_base : 0);
    }, 0);
  }

  /** Сдвиг используемой мощи от заёма: `power_per_spend × x`. */
  usedPowerDelta(selected: SpellCastUpgradeOption[], values: Readonly<Record<string, number>>): number {
    return selected.reduce((sum, option) => {
      const spend = this.effectOf(option.upgrade, 'resource_spend');

      return sum + this.parameterValue(option, values) * (spend?.type === 'resource_spend' ? spend.power_per_spend : 0);
    }, 0);
  }

  /** Сдвиг доступного контроля от заёма: `control_per_spend × x` (обычно отрицательный). */
  availableControlDelta(selected: SpellCastUpgradeOption[], values: Readonly<Record<string, number>>): number {
    return selected.reduce((sum, option) => {
      const spend = this.effectOf(option.upgrade, 'resource_spend');

      return (
        sum + this.parameterValue(option, values) * (spend?.type === 'resource_spend' ? spend.control_per_spend : 0)
      );
    }, 0);
  }

  /** Цена заёма: мощь до заёма × `x` × ходы. */
  borrowCost(
    power: { base: number; size: number } | null,
    steps: number,
    creationAp: number,
    turnApMax: number,
  ): number {
    if (!power || steps <= 0 || creationAp <= 0 || turnApMax <= 0) {
      return 0;
    }

    return power.base * 2 ** power.size * steps * Math.ceil(creationAp / turnApMax);
  }

  /** Дальность заменяет касание: каст становится целевым. */
  hasRange(selected: SpellCastUpgradeOption[]): boolean {
    return selected.some((option) => this.effectOf(option.upgrade, 'range') !== undefined);
  }

  /** Предел дальности выбранного улучшения: максимальное N среди дальних. */
  rangeLimit(selected: SpellCastUpgradeOption[], values: Readonly<Record<string, number>>): number | null {
    let limit: number | null = null;
    for (const option of selected) {
      if (!this.effectOf(option.upgrade, 'range')) continue;
      const value = this.parameterValue(option, values);
      limit = limit === null ? value : Math.max(limit, value);
    }

    return limit;
  }

  resistancePenetration(selected: SpellCastUpgradeOption[], values: Readonly<Record<string, number>>): number {
    return selected.reduce((sum, option) => {
      return (
        sum +
        option.upgrade.effects.reduce((total, effect) => {
          if (effect.type !== 'resistance_penetration') {
            return total;
          }

          return total + (effect.per_step === true ? this.parameterValue(option, values) * effect.value : effect.value);
        }, 0)
      );
    }, 0);
  }

  private rangePowerDelta(option: SpellCastUpgradeOption, values: Readonly<Record<string, number>>): number {
    const range = this.effectOf(option.upgrade, 'range');
    if (!range || range.type !== 'range') {
      return 0;
    }

    return this.parameterValue(option, values) * range.power_per_step;
  }

  private parameterValue(option: SpellCastUpgradeOption, values: Readonly<Record<string, number>>): number {
    if (!spellUpgradeNormalizer.hasPerStep(option.upgrade)) {
      return 0;
    }

    return Math.max(1, Math.floor(values[option.ruleCode] ?? 1));
  }

  private effectOf(upgrade: NormalizedSpellUpgrade, type: SpellCastEffect['type']): SpellCastEffect | undefined {
    return spellUpgradeNormalizer.effectOf(upgrade, type);
  }

  private sumEffect(upgrade: NormalizedSpellUpgrade, type: 'action_points' | 'check_advantage'): number {
    return upgrade.effects.reduce((sum, effect) => (effect.type === type ? sum + effect.value : sum), 0);
  }

  /** Дальность заменяет касание, поэтому нужен касательный способ доставки. */
  private isTouchSpell(spellCode: string, rules: Rule[]): boolean {
    const rule = rules.find((entry) => entry.code === spellCode && entry.type === 'ability');
    const spec = rule?.spec;
    if (!spec || typeof spec !== 'object' || !('type' in spec) || spec.type !== 'spell') return false;

    const targeting = spec.spell.targeting ?? (spec.hit_resolution?.type === 'auto' ? 'entity' : 'none');

    return targeting === 'none' && spec.hit_resolution?.type === 'attack';
  }

  /** Улучшение применимо только к заклинанию со всеми его признаками. */
  private matchesKeywords(
    upgrade: NormalizedSpellUpgrade,
    spellCode: string,
    rules: Rule[],
    keywords?: Keyword[],
  ): boolean {
    const required = upgrade.scope.keywords;
    if (required.length === 0 || !keywords || keywords.length === 0) {
      return true;
    }

    const rule = rules.find((entry) => entry.code === spellCode && entry.type === 'ability');
    if (!rule) {
      return false;
    }

    const byId = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const present = new Set(
      (rule.keywordIds ?? []).map((id) => byId.get(id)).filter((code): code is string => typeof code === 'string'),
    );

    return required.every((code) => present.has(code));
  }

  /** Пробитие сопротивления магии осмысленно только если заклинание с ним взаимодействует. */
  private spellUsesMagicResistance(spellCode: string, rules: Rule[]): boolean {
    const rule = rules.find((entry) => entry.code === spellCode && entry.type === 'ability');
    const spec = rule?.spec as AbilitySpec | undefined;
    if (!spec || spec.type !== 'spell') return true;

    const targeting = spec.spell.targeting ?? (spec.hit_resolution?.type === 'auto' ? 'entity' : 'none');
    // Целевое заклинание всегда проходит проверку сопротивления магии.
    if (targeting === 'entity') return true;

    // Заклинание касания без явной цели: пробитие работает по урону магического типа.
    const damageCode = spec.spell.damage?.damage_type_code;
    if (!damageCode) return false;
    const damageRule = rules.find((entry) => entry.code === damageCode && entry.type === 'damage_type');
    const damageSpec = damageRule?.spec as { modifies_spell_difficulty?: boolean } | undefined;

    return damageSpec?.modifies_spell_difficulty === true;
  }

  /** Привязка улучшения: конкретное заклинание, родитель или любой заклинание без проверки родителя. */
  private matches(
    spec: { parent: string | null; upgrade: NormalizedSpellUpgrade },
    ability: CharacterAbility,
    pathCode: string | null,
    spellCode: string,
    rules: Rule[],
  ): boolean {
    if (!this.matchesSpellScope(spec.upgrade.scope, spec.parent, spellCode)) {
      return false;
    }

    return this.upgradeOnPath(spec.upgrade.scope, ability, pathCode, rules, spec.parent);
  }

  private matchesSpellScope(scope: NormalizedSpellUpgrade['scope'], parent: string | null, spellCode: string): boolean {
    if (scope.spell === 'code') {
      return scope.code === spellCode;
    }
    if (scope.spell === 'parent') {
      return parent !== null && parent === spellCode;
    }

    return true;
  }

  /** Улучшение пути применимо к домену экземпляра или включённому пути. */
  private upgradeOnPath(
    scope: SpellUpgradeScope,
    ability: CharacterAbility,
    pathCode: string | null,
    rules: Rule[],
    parent: string | null,
  ): boolean {
    if (scope.path === 'any') {
      return true;
    }
    if (!ability.domainCode) {
      return parent !== null;
    }
    if (!pathCode) {
      return false;
    }

    return magicStudyUnlockService.coveredPathCodes(rules, pathCode).has(ability.domainCode);
  }

  private upgradeSpec(rule: Rule | undefined): {
    parent: string | null;
    upgrade: NormalizedSpellUpgrade;
  } | null {
    if (!rule || rule.type !== 'ability' || !rule.spec || typeof rule.spec !== 'object') {
      return null;
    }
    if (!('spell_upgrade' in rule.spec) || !rule.spec.spell_upgrade) {
      return null;
    }
    const parent = 'parent_ability_code' in rule.spec ? rule.spec.parent_ability_code : null;
    const normalizedParent = parent ?? null;

    return {
      parent: normalizedParent,
      upgrade: spellUpgradeNormalizer.normalize(rule.spec.spell_upgrade as SpellUpgrade, normalizedParent),
    };
  }
}
