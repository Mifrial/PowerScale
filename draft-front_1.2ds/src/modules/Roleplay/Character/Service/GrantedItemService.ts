import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { AbilityParameter } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityParameter';
import type { AbilitySpecBase } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { bodyPlanService } from '@/modules/Roleplay/Rule/init';
import { raceSpecService } from '@/modules/Roleplay/Rule/init';

type AbilityParameters = Record<string, DimensionalNumberValue | number>;

type GrantedBuild = {
  abilities: CharacterAbility[];
  inventory: InventoryItem[];
  /** Раса сборки: автоматические ссылки расы тоже дают предметы (`Даёт способности`). */
  raceRuleCode?: string | null;
};

/** Донор предмета: выбранная способность или автоматическая ссылка расы. */
interface Donor {
  level: number;
  /** Выбранные значения параметров (у ссылки расы — её automatic-значения). */
  parameters?: AbilityParameters;
  /** Бесплатная база расы: добирает параметры, которых нет в выбранном экземпляре. */
  fallback?: Record<string, DimensionalNumberValue>;
}

interface ItemBinding {
  donorCode: string;
  itemCode: string;
  quantity: number;
  parameters: Record<string, DimensionalNumberValue>;
  payload: Record<string, number>;
}

/** Минимум выборов для чтения грантов-модификаторов. */
interface ModifierBuild {
  abilities: CharacterAbility[];
  raceRuleCode?: string | null;
}

/** Запись заклинания, которую активный грант кладёт в предмет. */
interface RecordedBinding {
  donorCode: string;
  itemCode: string;
  spellCode: string;
}

/** Запись в payload: правило и донор, если запись выдана грантом. */
interface RecordedEntry {
  ruleCode: string;
  grantedBy?: { ruleCode: string };
  upgrades?: string[];
}

/** Материализует предметы из грантов способностей и держит их параметры в актуальном виде. */
export class GrantedItemService {
  /**
   * Кэш кодов модификаторов по идентичности набора способностей.
   *
   * Внутри одного обзора набор способностей — стабильный объект, поэтому обход
   * правил делается один раз на лист, а не на каждый предмет. Смена выбранных
   * способностей приходит новым массивом и сбрасывает кэш.
   */
  private readonly modifierCodesCache = new WeakMap<
    readonly CharacterAbility[],
    { rules: Rule[]; raceRuleCode: string | null; byItem: Map<string, string[]> }[]
  >();

  /** Автоматические расовые ссылки по одной и той же карте правил считаются один раз. */
  private readonly automaticParametersCache = new WeakMap<
    Map<string, Rule>,
    Map<string | null, Map<string, Record<string, DimensionalNumberValue>>>
  >();

  /**
   * Строки, полученные грантом предмета с привязкой параметров, создаются и обновляются
   * из живого параметра донора. Строка без активного донора удаляется.
   */
  apply<T extends GrantedBuild>(build: T, rules: Rule[]): T {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const bindings = this.bindings(build, byCode);
    const inventory = build.inventory.map((item) => ({ ...item }));

    let nextId = inventory.reduce((max, item) => Math.max(max, item.id), 0);
    const kept: InventoryItem[] = [];
    for (const item of inventory) {
      const donor = item.grantedBy?.ruleCode;
      if (!donor || bodyPlanService.isBodyDonor(donor)) {
        kept.push(item);
        continue;
      }
      const binding = bindings.find((entry) => entry.donorCode === donor && entry.itemCode === item.ruleCode);
      if (!binding) {
        continue;
      }
      const row: InventoryItem = {
        ...item,
        quantity: binding.quantity,
        equipped: true,
        ...(Object.keys(binding.payload).length > 0
          ? { payload: { ...(item.payload ?? {}), ...binding.payload } }
          : {}),
      };
      if (Object.keys(binding.parameters).length > 0) {
        row.parameters = binding.parameters;
      } else {
        delete row.parameters;
      }
      kept.push(row);
    }

    for (const binding of bindings) {
      if (kept.some((item) => item.grantedBy?.ruleCode === binding.donorCode && item.ruleCode === binding.itemCode)) {
        continue;
      }
      const existing = kept.find((item) => item.ruleCode === binding.itemCode && !item.grantedBy);
      if (existing) {
        existing.quantity = binding.quantity;
        existing.equipped = true;
        existing.grantedBy = { ruleCode: binding.donorCode };
        if (Object.keys(binding.parameters).length > 0) {
          existing.parameters = binding.parameters;
        } else {
          delete existing.parameters;
        }
        if (Object.keys(binding.payload).length > 0) {
          existing.payload = { ...(existing.payload ?? {}), ...binding.payload };
        }
        continue;
      }
      nextId += 1;
      kept.push({
        id: nextId,
        ruleCode: binding.itemCode,
        quantity: binding.quantity,
        equipped: true,
        grantedBy: { ruleCode: binding.donorCode },
        ...(Object.keys(binding.parameters).length > 0 ? { parameters: binding.parameters } : {}),
        ...(Object.keys(binding.payload).length > 0 ? { payload: binding.payload } : {}),
      });
    }

    const withItems = { ...build, inventory: kept };

    return { ...withItems, inventory: this.applyRecorded(build, byCode, withItems.inventory) };
  }

  /** Записи заклинаний: грант кладёт запись в предмет, снятие — убирает. */
  private applyRecorded(build: GrantedBuild, byCode: Map<string, Rule>, inventory: InventoryItem[]): InventoryItem[] {
    const records = this.recordedBindings(build, byCode);
    const byItem = new Map<string, RecordedBinding[]>();
    for (const record of records) {
      const list = byItem.get(record.itemCode) ?? [];
      list.push(record);
      byItem.set(record.itemCode, list);
    }

    return inventory.map((item) => {
      const active = byItem.get(item.ruleCode ?? '');
      if (!item.ruleCode || (!active && !Array.isArray(item.payload?.recorded_spells))) return item;
      const activeKeys = new Set((active ?? []).map((record) => `${record.donorCode}|${record.spellCode}`));
      const payload = { ...(item.payload ?? {}) };
      const raw = Array.isArray(payload.recorded_spells) ? payload.recorded_spells : [];
      const kept: RecordedEntry[] = [];
      const seen = new Set<string>();
      for (const entry of raw) {
        if (!entry || typeof entry !== 'object') continue;
        const row = entry as RecordedEntry;
        if (typeof row.ruleCode !== 'string' || row.ruleCode === '') continue;
        const donor = row.grantedBy?.ruleCode;
        if (typeof donor === 'string' && !activeKeys.has(`${donor}|${row.ruleCode}`)) continue;
        if (seen.has(row.ruleCode)) continue;
        seen.add(row.ruleCode);
        kept.push(row);
      }
      for (const record of active ?? []) {
        if (seen.has(record.spellCode)) continue;
        seen.add(record.spellCode);
        kept.push({ ruleCode: record.spellCode, grantedBy: { ruleCode: record.donorCode } });
      }
      if (kept.length === 0) {
        delete payload.recorded_spells;
      } else {
        payload.recorded_spells = kept;
      }

      return Object.keys(payload).length === 0 ? { ...item, payload: undefined } : { ...item, payload };
    });
  }

  /** Записи активных грантов `item_recorded_spell`. */
  private recordedBindings(build: GrantedBuild, byCode: Map<string, Rule>): RecordedBinding[] {
    const automatic = this.automaticParameters(build.raceRuleCode ?? null, byCode);
    const donors = new Map<string, Donor>();
    for (const [code, parameters] of automatic) {
      donors.set(code, { level: 1, parameters, fallback: parameters });
    }
    for (const ability of build.abilities) {
      if (ability.level < 1) continue;
      const current = donors.get(ability.ruleCode);
      if (current && ability.level < current.level) continue;
      donors.set(ability.ruleCode, {
        level: ability.level,
        parameters: ability.parameters,
        fallback: automatic.get(ability.ruleCode),
      });
    }

    const result: RecordedBinding[] = [];
    for (const [donorCode, donor] of donors) {
      const spec = byCode.get(donorCode)?.spec as AbilitySpecBase | undefined;
      if (!spec) continue;
      for (const block of spec.grants ?? []) {
        if (block.level > donor.level) continue;
        for (const grant of block.grants) {
          if (grant.type !== 'item_recorded_spell') continue;
          result.push({ donorCode, itemCode: grant.item_code, spellCode: grant.spell_code });
        }
      }
    }

    return result;
  }

  /** Коды item_modification активных способностей (выбранных и автоматических расовых). */
  modifierCodes(build: ModifierBuild, itemCode: string, rules: Rule[]): string[] {
    const raceRuleCode = build.raceRuleCode ?? null;
    const entries = this.modifierCodesCache.get(build.abilities);
    const cached = entries?.find((entry) => entry.rules === rules && entry.raceRuleCode === raceRuleCode);
    if (cached !== undefined) return cached.byItem.get(itemCode) ?? [];

    const byItem = this.collectModifierCodes(raceRuleCode, build.abilities, rules);
    const entry = { rules, raceRuleCode, byItem };
    this.modifierCodesCache.set(build.abilities, entries === undefined ? [entry] : [...entries, entry]);

    return byItem.get(itemCode) ?? [];
  }

  /** Один проход по грантам: коды модификаторов сразу по всем предметам листа. */
  private collectModifierCodes(
    raceRuleCode: string | null,
    abilities: CharacterAbility[],
    rules: Rule[],
  ): Map<string, string[]> {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const automatic = this.automaticParameters(raceRuleCode, byCode);
    const donors = new Map<string, number>();
    for (const code of automatic.keys()) {
      donors.set(code, 1);
    }
    for (const ability of abilities) {
      if (ability.level < 1) continue;
      donors.set(ability.ruleCode, Math.max(donors.get(ability.ruleCode) ?? 0, ability.level));
    }

    const byItem = new Map<string, string[]>();
    for (const [code, level] of donors) {
      const spec = byCode.get(code)?.spec as AbilitySpecBase | undefined;
      if (!spec) continue;
      for (const block of spec.grants ?? []) {
        if (block.level > level) continue;
        for (const grant of block.grants) {
          if (grant.type !== 'item_modification') continue;
          const codes = byItem.get(grant.item_code) ?? [];
          codes.push(grant.modifier_code);
          byItem.set(grant.item_code, codes);
        }
      }
    }
    for (const [code, codes] of byItem) {
      byItem.set(code, [...new Set(codes)]);
    }

    return byItem;
  }

  /** Привязки активных грантов: донор, предмет, количество и значения параметров. */
  private bindings(build: GrantedBuild, byCode: Map<string, Rule>): ItemBinding[] {
    const automatic = this.automaticParameters(build.raceRuleCode ?? null, byCode);
    const donors = new Map<string, Donor>();
    for (const [code, parameters] of automatic) {
      donors.set(code, { level: 1, parameters, fallback: parameters });
    }
    for (const ability of build.abilities) {
      if (ability.level < 1) continue;
      const current = donors.get(ability.ruleCode);
      if (current && ability.level < current.level) continue;
      donors.set(ability.ruleCode, {
        level: ability.level,
        parameters: ability.parameters,
        fallback: automatic.get(ability.ruleCode),
      });
    }

    const result: ItemBinding[] = [];
    for (const [code, donor] of donors) {
      const spec = byCode.get(code)?.spec as AbilitySpecBase | undefined;
      if (!spec) continue;
      for (const block of spec.grants ?? []) {
        if (block.level > donor.level) continue;
        for (const grant of block.grants) {
          if (grant.type !== 'item') continue;
          result.push(this.bindingOf(code, grant, spec, donor));
        }
      }
    }

    return result;
  }

  /** Автоматические ссылки расы: код способности → значения параметров дара. */
  private automaticParameters(
    raceRuleCode: string | null,
    byCode: Map<string, Rule>,
  ): Map<string, Record<string, DimensionalNumberValue>> {
    const cached = this.automaticParametersCache.get(byCode)?.get(raceRuleCode);
    if (cached !== undefined) return cached;

    const result = new Map<string, Record<string, DimensionalNumberValue>>();
    for (const ref of raceSpecService.automaticAbilities(raceRuleCode, byCode)) {
      result.set(ref.ability_code, ref.parameters ?? {});
    }
    const byRace = this.automaticParametersCache.get(byCode) ?? new Map();
    byRace.set(raceRuleCode, result);
    this.automaticParametersCache.set(byCode, byRace);

    return result;
  }

  /** Привязка гранта предмета: значения из выбранного экземпляра, затем база расы, затем default. */
  private bindingOf(
    donorCode: string,
    grant: Extract<Grant, { type: 'item' }>,
    spec: AbilitySpecBase,
    donor: Donor,
  ): ItemBinding {
    const parameters: Record<string, DimensionalNumberValue> = {};
    for (const [instanceCode, parameterCode] of Object.entries(grant.parameters ?? {})) {
      const value = this.parameterValue(donor, spec, parameterCode);
      if (value) parameters[instanceCode] = value;
    }
    const payload: Record<string, number> = {};
    for (const [key, parameterCode] of Object.entries(grant.payload ?? {})) {
      const value = this.parameterValue(donor, spec, parameterCode);
      if (value) payload[key] = DimensionalNumber.from(value).toNumber();
    }

    return { donorCode, itemCode: grant.item_code, quantity: grant.quantity ?? 1, parameters, payload };
  }

  /** Значение параметра: выбранное, automatic-база расы или default spec. */
  private parameterValue(donor: Donor, spec: AbilitySpecBase, code: string): DimensionalNumberValue | null {
    const chosen = donor.parameters?.[code];
    if (typeof chosen === 'number') return { base: chosen, size: 0 };
    if (chosen) return chosen;
    const fallback = donor.fallback?.[code];
    if (fallback) return fallback;
    const parameter = (spec.parameters ?? []).find((entry: AbilityParameter) => entry.code === code);
    if (!parameter) return null;
    const value = parameter.default;

    return typeof value === 'number' ? { base: value, size: 0 } : value;
  }
}

export const grantedItemService = new GrantedItemService();
