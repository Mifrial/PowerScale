import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GamePhpBattleMark } from '@/modules/Roleplay/Game/Dto/GamePhpBattleMark';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { CombatStateOption } from '@/modules/Roleplay/Game/Dto/CombatStateOption';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterPoisonValue } from '@/modules/Roleplay/Character/Dto/CharacterPoisonValue';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { PoisonSpec } from '@/modules/Roleplay/Rule/Dto/Poison/PoisonSpec';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import { WOUND_STATE_CODE } from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';
import { ADVANTAGE_SOURCE_LABELS } from '@/modules/Roleplay/Rule/Constant/ADVANTAGE_SOURCE';
import type { CharacterOverview } from '@/modules/Roleplay/Character/Dto/Overview/CharacterOverview';
import type { CombatMasterySection } from '@/modules/Roleplay/Character/Dto/Overview/CombatMasterySection';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';

import { characterOverviewService, stateParametersService } from '@/modules/Roleplay/Character/init';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { woundInstanceService } from '@/modules/Roleplay/Game/Service/Instance/woundInstanceService';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';

import type { CombatEntityKind } from '@/modules/Roleplay/Game/Enum/CombatEntityKind';
import type { CombatCardModel } from '@/modules/Roleplay/Game/Dto/CombatCardModel';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { CombatStateRow } from '@/modules/Roleplay/Game/Dto/CombatStateRow';
import type { CombatStateLinkedAction } from '@/modules/Roleplay/Game/Dto/CombatStateLinkedAction';
import type { QuickRollRecord } from '@/modules/Roleplay/Game/Dto/QuickRollRecord';
export class CombatCardModelService {
  parseCombatEntityKey(key: CombatEntityKey): { kind: CombatEntityKind; id: number } {
    if (key.startsWith('npc:')) return { kind: 'npc', id: Number(key.slice(4)) };

    return { kind: 'character', id: Number(key.slice(10)) };
  }

  combatEntityName(key: CombatEntityKey, memberships: GameCharacterMembership[], npcs: GameNpc[]): string {
    const { kind, id } = this.parseCombatEntityKey(key);
    if (kind === 'npc') return npcs.find((npc) => npc.id === id)?.name ?? '';

    return memberships.find((membership) => membership.characterId === id)?.characterName ?? '';
  }

  /** CD-6: права правки — ГМ (любой) или владелец approved-персонажа; НПС — только ГМ. */
  combatCardCanEdit(
    key: CombatEntityKey,
    canEdit: boolean,
    currentUserId: number | null,
    memberships: GameCharacterMembership[],
  ): boolean {
    if (canEdit) return true;
    const { kind, id } = this.parseCombatEntityKey(key);
    if (kind !== 'character' || currentUserId === null) return false;
    const membership = memberships.find((item) => item.characterId === id);

    return membership?.characterOwnerId === currentUserId && membership.membershipStatus === 'active';
  }

  combatCardModel(
    key: CombatEntityKey,
    memberships: GameCharacterMembership[],
    npcs: GameNpc[],
    canEdit: boolean,
    currentUserId: number | null,
    overlay: GameCombatOverlay | null,
    runtimeProjection: GameRuntimeEntityProjection | null = null,
    liveVersion: CharacterVersion | null = null,
  ): CombatCardModel {
    const { kind, id } = this.parseCombatEntityKey(key);
    const membership = kind === 'character' ? memberships.find((item) => item.characterId === id) : undefined;
    const projectedCharacterVersion =
      kind === 'character' && runtimeProjection?.kind === 'character' && runtimeProjection.projectionLevel === 'full'
        ? runtimeProjection.version
        : null;
    const hasProjectedCharacter =
      kind === 'character' && runtimeProjection?.kind === 'character' && runtimeProjection.projectionLevel === 'full';
    const hasProjectedNpc =
      kind === 'npc' && runtimeProjection?.kind === 'npc' && runtimeProjection.projectionLevel === 'full';
    const projectedNpcVersion =
      kind === 'npc' && runtimeProjection?.kind === 'npc' && runtimeProjection.projectionLevel === 'full'
        ? runtimeProjection.version
        : null;
    const baseVersion =
      liveVersion ??
      (kind === 'npc'
        ? hasProjectedNpc
          ? projectedNpcVersion
          : (npcs.find((npc) => npc.id === id)?.version ?? null)
        : hasProjectedCharacter
          ? projectedCharacterVersion
          : (membership?.approvedCharacterVersion ?? null));
    const effectiveVersion = baseVersion;

    return {
      kind,
      entityId: id,
      entityKey: key,
      name: this.combatEntityName(key, memberships, npcs),
      version: baseVersion,
      overlay,
      effectiveVersion,
      canEdit: this.combatCardCanEdit(key, canEdit, currentUserId, memberships),
    };
  }

  /**
   * Подпись метки боя: «2 помехи на проверки защиты от попадания от X до конца его хода (обстоятельства)».
   *
   * `value` — дельта кубов: отрицательная даёт помехи, положительная — преимущества.
   */
  battleMarkText(mark: GamePhpBattleMark, attackerName: string): string {
    const amount = Math.abs(mark.value);
    const effect =
      mark.value < 0
        ? `${amount} ${this.plural(amount, 'помеха', 'помехи', 'помех')}`
        : `${amount} ${this.plural(amount, 'преимущество', 'преимущества', 'преимуществ')}`;
    const source = mark.source_label ?? ADVANTAGE_SOURCE_LABELS[mark.source_code] ?? mark.source_code;
    const suffix = source ? ` (${source.charAt(0).toLowerCase()}${source.slice(1)})` : '';

    return `${effect} на проверки защиты от попадания от ${attackerName} до конца его хода${suffix}`;
  }

  private plural(amount: number, one: string, few: string, many: string): string {
    const mod10 = amount % 10;
    const mod100 = amount % 100;
    if (mod10 === 1 && mod100 !== 11) return one;
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 10 || mod100 >= 20)) return few;

    return many;
  }

  poisonName(state: CharacterStateValue, rules: Rule[]): string {
    const poisonRuleCode = stateParametersService.poisonValue(state, rules).poisonRuleCode;
    const rule = poisonRuleCode ? rules.find((candidate) => candidate.code === poisonRuleCode) : null;

    return rule?.name ?? 'Отравление';
  }

  private maimUnitShort(unit: NonNullable<CharacterStateValue['maim']>['healUnit']): string {
    if (unit === 'days') return 'дн.';
    if (unit === 'decades') return 'дек.';
    if (unit === 'months') return 'мес.';

    return 'лет';
  }

  /**
   * Полный срок увечья на тайле: интервал −1 × сила (или «пост.»).
   * Пустая строка, если срока нет.
   */
  maimTotalDurationLabel(state: CharacterStateValue): string {
    const maim = state.maim;
    if (!maim) return '';
    if (maim.permanent) return 'пост.';
    if (maim.healTotal == null || !maim.healUnit) return '';
    const total = maim.healTotal * Math.max(0, state.value ?? 0);

    return `${total} ${this.maimUnitShort(maim.healUnit)}`;
  }

  /** Подпись одной записи увечья на карточке (сила + срок + флаги). */
  maimStateLabel(state: CharacterStateValue): string {
    const strength = String(state.value ?? 0);
    const maim = state.maim;
    if (!maim) return strength;
    const bits = [strength];
    if (maim.permanent) bits.push('пост.');
    else if (maim.healTotal != null && maim.healUnit)
      bits.push(`${maim.healTotal} ${this.maimUnitShort(maim.healUnit)}`);
    if (maim.disfiguring) bits.push('обезобр.');
    if (maim.lethal) bits.push('смерт.');

    return bits.join(' · ');
  }

  private stateSummary(
    entries: CharacterStateValue[],
    spec: StateSpec | null,
    rules: Rule[],
    projectedTotal?: number,
  ): string | null {
    if (spec === null) return null;
    if (entries.some((entry) => stateParametersService.isPoisonState(entry, rules))) {
      return entries.map((entry) => this.poisonName(entry, rules)).join(', ');
    }
    if (entries.some((entry) => entry.maim)) {
      return entries.map((entry) => this.maimStateLabel(entry)).join('; ');
    }
    if (entries.some((entry) => woundInstanceService.isWound(entry))) {
      return entries.map((entry) => woundInstanceService.summaryLabel(entry)).join('; ');
    }
    if (spec.value_type === 'number') {
      if (spec.aggregation === 'sum' && typeof projectedTotal === 'number') return String(projectedTotal);
      const values = entries.map((entry) => entry.value ?? 0);
      if (spec.aggregation === 'set') return String(values[values.length - 1] ?? 0);
      if (spec.aggregation === 'sum') return String(values.reduce((acc, value) => acc + value, 0));

      return values.join(', ');
    }
    if (spec.value_type === 'dimensional') {
      if (spec.damage_remainder === true) {
        return entries
          .reduce(
            (total, entry) => total.add(new DimensionalNumber(entry.dimensionalValue ?? { base: 0, size: 0 })),
            new DimensionalNumber({ base: 0, size: 0 }),
          )
          .toString();
      }

      return entries
        .map((entry) => (entry.dimensionalValue ? new DimensionalNumber(entry.dimensionalValue).toString() : ''))
        .filter(Boolean)
        .join(', ');
    }

    return null;
  }

  /** Строки состояний боевой карточки: группировка записей по правилу (порядок сохранён). */
  combatStateRows(
    states: CharacterStateValue[],
    rules: Rule[],
    stateFields?: CharacterVersion['stateFields'],
  ): CombatStateRow[] {
    const groups = new Map<string, { indices: number[]; entries: CharacterStateValue[] }>();
    states.forEach((state, index) => {
      const group = groups.get(state.stateRuleCode) ?? { indices: [], entries: [] };
      group.indices.push(index);
      group.entries.push(state);
      groups.set(state.stateRuleCode, group);
    });

    return Array.from(groups.entries()).map(([ruleCode, group]) => {
      const rule = rules.find((candidate) => candidate.code === ruleCode);
      const spec = rule?.type === 'state' ? (rule.spec as StateSpec) : null;

      return {
        ruleCode,
        code: rule?.code ?? '',
        name: rule?.name ?? ruleCode,
        iconCode: spec?.icon_code ?? null,
        valueType: spec?.value_type ?? 'flag',
        aggregation: spec?.aggregation ?? 'independent',
        indices: group.indices,
        poison: group.entries.some((entry) => stateParametersService.isPoisonState(entry, rules)),
        summary: this.stateSummary(group.entries, spec, rules, stateFields?.[ruleCode]?.total),
        linkedActions: this.linkedStateActions(spec, rules),
      };
    });
  }

  /**
   * Текущее Истощение участника боя (число или null). Правило ищется в ревизии игры по коду
   * 'exhaustion' (state, number, sum); суммируются записи состояния. Показатель выводится
   * только при итоге > 0 («есть истощение»).
   */
  combatExhaustion(
    states: CharacterStateValue[],
    rules: Rule[],
    stateFields?: CharacterVersion['stateFields'],
  ): number | null {
    const rule = attackDamageService.exhaustionRule(rules);
    if (!rule) return null;
    const projected = stateFields?.[rule.code]?.total;
    if (typeof projected === 'number') return projected > 0 ? projected : null;
    const entries = states.filter((state) => state.stateRuleCode === rule.code);
    if (entries.length === 0) return null;
    const total = entries.reduce((sum, entry) => sum + (entry.value ?? 0), 0);

    return total > 0 ? total : null;
  }

  /**
   * Суммарная сила увечий участника. Правило ищется по флагу maim; суммируются все записи.
   * Показывается только при итоге > 0.
   */
  combatMaim(states: CharacterStateValue[], rules: Rule[]): number | null {
    const rule = attackDamageService.maimRule(rules);
    if (!rule) return null;
    const entries = states.filter((state) => state.stateRuleCode === rule.code);
    if (entries.length === 0) return null;
    const total = entries.reduce((sum, entry) => sum + (entry.value ?? 0), 0);

    return total > 0 ? total : null;
  }

  /** Есть ли у участника состояние-маркер смерти. Правило ищется по флагу death. */
  combatDead(states: CharacterStateValue[], rules: Rule[]): boolean {
    const rule = rules.find((candidate) => {
      if (candidate.type !== 'state') return false;
      const spec = candidate.spec as StateSpec | undefined;

      return spec?.death === true;
    });
    if (!rule) return false;

    return states.some((state) => state.stateRuleCode === rule.code && (state.value === undefined || state.value > 0));
  }

  /** Первый ресурс с auto_add. Нет такого — пула действий нет. */
  turnResourceRule(rules: Rule[]): Rule | null {
    return (
      rules.find((candidate) => {
        if (candidate.type !== 'resource') return false;
        const spec = candidate.spec as ResourceSpec | undefined;

        return spec?.auto_add === true;
      }) ?? null
    );
  }

  /** Текущие ОД и лимит (базовые пункты). Нет авто-ресурса — null. */
  combatActionPoints(version: CharacterVersion, rules: Rule[]): { current: number; max: number } | null {
    const rule = this.turnResourceRule(rules);
    if (!rule) return null;
    const resource = characterOverviewService
      .sheetSummary(version, rules)
      .resources.find((item) => item.ruleCode === rule.code);
    if (!resource) return null;

    const max = Math.max(0, resource.max.base);

    return { current: Math.min(resource.current.base, max), max };
  }

  statePickerOptions(rules: Rule[]): CombatStateOption[] {
    return rules
      .filter((rule) => rule.type === 'state')
      .map((rule) => {
        const spec = rule.spec as StateSpec | undefined;

        return {
          ruleCode: rule.code,
          code: rule.code,
          name: rule.name,
          iconCode: spec?.icon_code ?? null,
          valueType: spec?.value_type ?? 'flag',
          aggregation: spec?.aggregation ?? 'independent',
        };
      });
  }

  /** Все кандидаты в быстрые броски обзора: характеристики + статы и оружия секций боя.
   *  Оружие помечается секцией («ББ:»/«ДБ:»), чтобы различать одинаковое оружие ближнего/дальнего боя. */
  quickRollRecords(overview: CharacterOverview): QuickRollRecord[] {
    const records: QuickRollRecord[] = overview.characteristics.map((characteristic) => ({
      ruleCode: characteristic.ruleCode,
      name: characteristic.shortName ?? characteristic.name,
      value: characteristic.value,
      valueLabel: characteristic.valueLabel,
    }));

    const sections: { section: CombatMasterySection | null; name: string; prefix: string }[] = [
      { section: overview.combat?.melee ?? null, name: 'Ближний бой', prefix: 'ББ' },
      { section: overview.combat?.ranged ?? null, name: 'Дальний бой', prefix: 'ДБ' },
    ];
    for (const { section, name, prefix } of sections) {
      if (!section) continue;
      records.push({
        ruleCode: section.stat.ruleCode,
        name,
        value: section.stat.value,
        valueLabel: section.stat.valueLabel,
      });
      for (const weapon of section.weapons) {
        records.push({
          ruleCode: weapon.ruleCode,
          name: `${prefix}: ${weapon.shortName ?? weapon.name}`,
          value: weapon.value,
          valueLabel: weapon.valueLabel,
        });
      }
    }

    return records;
  }

  /** Резолюция макросов быстрых бросков (CD-8): ruleCode → запись кандидатов.
   *  Сохраняет порядок записей; неизвестные ruleCode отбрасываются. */
  resolveQuickRollRecords(ruleCodes: string[], records: QuickRollRecord[]): QuickRollRecord[] {
    const byId = new Map(records.map((record) => [record.ruleCode, record]));

    return ruleCodes
      .map((ruleCode) => byId.get(ruleCode))
      .filter((record): record is QuickRollRecord => record !== undefined);
  }

  poisonRuleOptions(rules: Rule[]): { ruleCode: string; name: string }[] {
    return rules.filter((rule) => rule.type === 'poison').map((rule) => ({ ruleCode: rule.code, name: rule.name }));
  }

  /** Яд, который накладывает это состояние; иначе первый яд пространства. */
  poisonRuleCodeForState(rules: Rule[], stateCode: string): string | null {
    const match = rules.find(
      (rule) => rule.type === 'poison' && (rule.spec as PoisonSpec | undefined)?.target_state_code === stateCode,
    );

    return match?.code ?? this.poisonRuleOptions(rules)[0]?.ruleCode ?? null;
  }

  poisonValueFromRule(rules: Rule[], poisonRuleCode: string | null): CharacterPoisonValue {
    const rule = poisonRuleCode
      ? rules.find((item) => item.code === poisonRuleCode && item.type === 'poison')
      : undefined;
    if (!rule) {
      return { poisonRuleCode: null, strength: { base: 1, size: 0 } };
    }
    const spec = rule.spec as PoisonSpec | undefined;

    return {
      poisonRuleCode: rule.code,
      damage_type_code: spec?.damage_type_code,
      strength: spec?.default_strength ?? { base: 1, size: 0 },
      periodicity: spec?.default_periodicity,
      decay: spec?.default_decay,
      delay: spec?.default_delay ?? 0,
    };
  }

  resolvedPoisonValue(state: CharacterStateValue, rules: Rule[]): CharacterPoisonValue {
    return stateParametersService.poisonValue(state, rules);
  }

  resolvedPoisonStrength(state: CharacterStateValue, rules: Rule[]): DimensionalNumberValue | null {
    return this.resolvedPoisonValue(state, rules).strength ?? null;
  }

  /** Значение по умолчанию для нового состояния из пикера (number → 1, dimensional → 1с0). */
  defaultStateEntry(option: CombatStateOption, rules: Rule[] = []): Omit<CharacterStateValue, 'stateRuleCode'> {
    const spec = stateParametersService.stateSpec(rules, option.code);
    const poisonTick = spec
      ? (spec.ticks ?? []).find((tick) => tick.type === 'damage_over_time' && tick.damage.kind === 'parameter')
      : undefined;
    if (poisonTick) {
      const code = this.poisonRuleCodeForState(rules, option.code);
      const value = this.poisonValueFromRule(rules, code);

      return {
        ...(value.poisonRuleCode ? { sourceRuleCode: value.poisonRuleCode } : {}),
        parameters: stateParametersService.poisonParameters(value),
      };
    }
    if (spec?.maim) {
      return { value: 1, maim: { permanent: false, healTotal: 1, healUnit: 'months' } };
    }
    if (option.code === WOUND_STATE_CODE) {
      return { value: 1, parameters: { ...woundInstanceService.emptyWound() } };
    }
    if (option.valueType === 'dimensional') return { dimensionalValue: { base: 1, size: 0 } };
    if (option.valueType === 'number') return { value: 1 };

    return {};
  }

  /** Действия из спеки состояния: коды, которые ещё есть в ревизии. */
  linkedStateActions(spec: StateSpec | null | undefined, rules: Rule[]): CombatStateLinkedAction[] {
    return (spec?.action_codes ?? []).flatMap((code) => {
      const rule = rules.find((candidate) => candidate.code === code && candidate.type === 'ability');

      return rule ? [{ code: rule.code, name: rule.name }] : [];
    });
  }
}
