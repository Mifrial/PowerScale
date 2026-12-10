import type { Character } from '@/modules/Roleplay/Character/Dto/Character';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { CharacterKnowledgeSlot } from '@/modules/Roleplay/Character/Dto/CharacterKnowledgeSlot';
import type { CharacterDetail } from '@/modules/Roleplay/Character/Dto/CharacterDetail';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { SheetSection } from '@/modules/Roleplay/Character/Enum/SheetSection';
import type { CharacteristicValue } from '@/modules/Roleplay/Character/Dto/CharacteristicValue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { CharacteristicPurchase } from '@/modules/Roleplay/Character/Dto/Editor/CharacteristicPurchase';
import type { SpellSourcePowerValue } from '@/modules/Roleplay/Character/Dto/SpellSourcePowerValue';
import type { ItemStorageValue } from '@/modules/Roleplay/Character/Dto/ItemStorageValue';
import type { RuntimeDefenseValue } from '@/modules/Roleplay/Character/Dto/RuntimeDefenseValue';
import type { ResourceLimitBonus } from '@/modules/Roleplay/Character/Dto/ResourceLimitBonus';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { CharacterSenseValue } from '@/modules/Roleplay/Character/Dto/CharacterSenseValue';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { SenseStatus } from '@/modules/Roleplay/Rule/Enum/SenseStatus';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CharacterAppearanceService } from '@/modules/Roleplay/Character/Service/CharacterAppearanceService';
import type { CharacterBuildService } from '@/modules/Roleplay/Character/Service/CharacterBuildService';
import type { CharacterEditorService } from '@/modules/Roleplay/Character/Service/CharacterEditorService';
import { CharacterApiError } from '@/modules/Roleplay/Character/Service/CharacterApiError';

/**
 * Плоский JSON PHP character.get / character.getList / game.getSheets → DTO наброска.
 */
export class CharacterHttpViewService {
  constructor(
    private readonly builds: CharacterBuildService,
    private readonly editor: CharacterEditorService,
    private readonly appearances: CharacterAppearanceService,
  ) {}

  detailOf(payload: unknown): CharacterDetail {
    const record = this.recordOf(payload);
    if (this.hasNestedCharacter(record)) {
      return payload as CharacterDetail;
    }
    const character = this.listItemOf(record);
    const choices = this.recordOf(record.choices);
    const sheet = this.recordOf(record.sheet);

    return {
      character,
      version: this.versionOf({
        name: character.name,
        spaceCode: character.spaceCode,
        rulesRevision: character.rulesRevision,
        choices,
        sheet,
      }),
      actualVersion: this.intOf(record.actualVersion, 1),
      discussionChatId: null,
      previousVersion: null,
      visibleSections: Array.isArray(record.visibleSections) ? (record.visibleSections as SheetSection[]) : undefined,
    };
  }

  migratedDetailOf(payload: unknown): CharacterDetail {
    const record = this.recordOf(payload);
    if (record.kind === 'conflicts') {
      throw new CharacterApiError('CHARACTER_INVALID', this.conflictMessagesOf(record.problems));
    }

    return this.detailOf(payload);
  }

  listItemOf(row: unknown): Character {
    const record = this.recordOf(row);
    const active = record.active === true;
    const status = record.status === 'draft' || record.status === 'ready' ? record.status : active ? 'ready' : 'draft';
    const choices = this.recordOf(record.choices);

    return {
      id: this.intOf(record.id),
      name: this.stringOf(record.name) || this.stringOf(choices.name),
      status,
      active,
      ownerId: this.intOf(record.ownerId),
      ownerName: this.stringOf(record.ownerName),
      raceId: typeof record.raceId === 'number' ? record.raceId : null,
      raceLabel: this.nullableStringOf(record.raceLabel),
      gameId: typeof record.gameId === 'number' ? record.gameId : null,
      gameName: this.nullableStringOf(record.gameName),
      spaceId: this.intOf(record.spaceId),
      spaceCode: this.stringOf(record.spaceCode),
      rulesRevision: this.intOf(record.revision ?? record.rulesRevision),
      shortDescription: this.nullableStringOf(choices.shortDescription ?? record.shortDescription),
      currentPoints: { os: 0, ol: 0, or: null },
      visibility: [],
      discussionChatId: typeof record.discussionChatId === 'number' ? record.discussionChatId : null,
    };
  }

  versionOf(input: {
    name: string;
    spaceCode: string;
    rulesRevision: number;
    choices: Record<string, unknown>;
    sheet: Record<string, unknown>;
  }): CharacterVersion {
    const limits = this.recordOf(input.choices.limits);
    const purchases = this.purchasesOf(input.choices.characteristicPurchases, input.sheet.characteristicPurchases);

    return {
      name: this.stringOf(input.choices.name) || input.name,
      shortDescription: this.nullableStringOf(input.choices.shortDescription),
      fullDescription: this.nullableStringOf(input.choices.fullDescription),
      spaceCode: input.spaceCode,
      rulesRevision: this.intOf(input.choices.revision, input.rulesRevision),
      raceRuleCode: this.nullableStringOf(input.choices.raceCode ?? input.choices.raceRuleCode ?? input.choices.race),
      characteristics:
        this.liveCharacteristicsOf(input.sheet.characteristics) ??
        this.characteristicsOf(input.sheet.characteristicPurchases, purchases),
      characteristicPurchases: purchases,
      resources: this.resourcesOf(input.sheet.resources),
      abilities: this.abilitiesOf(input.choices.abilities),
      points: {
        osSpent: this.intOf(input.sheet.characteristicPurchaseOs),
        olSpent: 0,
        olTotal: 0,
        orSpent: 0,
        orTotal: typeof limits.or === 'number' ? limits.or : null,
      },
      money: this.intOf(input.sheet.money),
      ageYears: typeof input.choices.ageYears === 'number' ? input.choices.ageYears : null,
      height: this.nullableDimOf(input.sheet.height) ?? this.nullableDimOf(input.choices.height),
      appearance: this.appearances.parse(input.choices.appearance ?? input.sheet.appearance),
      inventory: this.inventoryOf(input.choices.inventory),
      states: this.statesFromSheet(input.sheet.states),
      stateFields: this.stateFieldsOf(input.sheet.stateFields),
      senses: this.sensesOf(input.sheet.senses),
      customRules: Array.isArray(input.choices.customRules)
        ? (input.choices.customRules as CharacterVersion['customRules'])
        : [],
      budgets: {
        osTotal: typeof limits.os === 'number' ? limits.os : null,
        moneyBudget: typeof limits.money === 'number' ? limits.money : null,
      },
      sourcePowers: this.sourcePowersOf(input.sheet.sourcePowers),
      items: this.itemsOf(input.sheet.items),
      runtimeDefense: this.runtimeDefenseOf(input.sheet.runtimeDefense),
    };
  }

  /**
   * Снимок membership PHP: `{ name, rulesRevision, choices, sheet }`, не CharacterVersion.
   */
  versionFromStored(raw: unknown): CharacterVersion | null {
    if (raw === null || raw === undefined || typeof raw !== 'object' || Array.isArray(raw)) return null;
    const record = raw as Record<string, unknown>;
    if (Array.isArray(record.characteristics)) return raw as CharacterVersion;

    return this.versionOf({
      name: this.stringOf(record.name),
      spaceCode: this.stringOf(record.spaceCode),
      rulesRevision: this.intOf(record.rulesRevision ?? record.revision),
      choices: this.recordOf(record.choices),
      sheet: this.recordOf(record.sheet),
    });
  }

  /**
   * Mock-режим досчитывает лист редактором. PHP-режим отдаёт уже посчитанный sheet.
   */
  materialize(
    version: CharacterVersion,
    spaceId: number,
    rules: Rule[],
    keywords: readonly Keyword[] = [],
  ): CharacterVersion {
    if (rules.length === 0) return version;

    const built = this.editor.toVersion(
      this.builds.fromVersion(version, spaceId, rules),
      rules,
      {
        osTotal: version.budgets?.osTotal ?? null,
        orTotal: version.points.orTotal,
        moneyBudget: version.budgets?.moneyBudget ?? null,
      },
      [...keywords],
    );

    // Рантайм хранилищ (`sheet.items`) и эффективная мощь источников
    // (`sheet.sourcePowers`) не входят в сборку из choices. Без них карточка
    // после материализации теряет ману, Объём и мощь кристалла.
    return {
      ...built,
      ...(version.items ? { items: version.items } : {}),
      ...(version.sourcePowers ? { sourcePowers: version.sourcePowers } : {}),
      ...(version.runtimeDefense ? { runtimeDefense: version.runtimeDefense } : {}),
    };
  }

  /**
   * Материализация листа без сброса текущего значения ресурсов (ОД в бою / PHP current).
   */
  materializeKeepingRuntime(
    version: CharacterVersion,
    spaceId: number,
    rules: Rule[],
    keywords: readonly Keyword[] = [],
  ): CharacterVersion {
    if (rules.length === 0) return version;

    try {
      const built = this.materialize(version, spaceId, rules, keywords);

      return {
        ...built,
        states: version.states,
        resources: this.withStoredCurrent(built.resources, version.resources),
        ...(version.runtimeDefense ? { runtimeDefense: version.runtimeDefense } : {}),
      };
    } catch {
      return version;
    }
  }

  private withStoredCurrent(built: ResourceValue[], stored: ResourceValue[]): ResourceValue[] {
    const currentByCode = new Map(stored.map((row) => [row.ruleCode, row.current]));

    return built.map((row) => {
      const current = currentByCode.get(row.ruleCode);

      return current === undefined ? row : { ...row, current };
    });
  }

  private hasNestedCharacter(record: Record<string, unknown>): boolean {
    return record.character !== null && typeof record.character === 'object' && 'version' in record;
  }

  private purchasesOf(choicesRaw: unknown, sheetRaw: unknown): CharacteristicPurchase[] {
    const byCode = new Map<string, CharacteristicPurchase>();
    for (const row of [...this.purchaseRows(sheetRaw), ...this.purchaseRows(choicesRaw)]) {
      byCode.set(row.characteristicCode, row);
    }

    return [...byCode.values()];
  }

  private purchaseRows(raw: unknown): CharacteristicPurchase[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((row) => {
      const record = this.recordOf(row);
      const characteristicCode = this.stringOf(record.characteristicCode);
      const cost = this.intOf(record.cost);
      if (!characteristicCode) return [];

      return [{ characteristicCode, cost }];
    });
  }

  private liveCharacteristicsOf(raw: unknown): CharacteristicValue[] | null {
    if (!Array.isArray(raw)) return null;

    return raw.flatMap((row) => {
      const record = this.recordOf(row);
      const code = this.stringOf(record.characteristicCode || record.ruleCode);
      if (!code) return [];
      const modifiers = Array.isArray(record.modifiers)
        ? record.modifiers.flatMap((entry) => {
            const item = this.recordOf(entry);
            const source = this.stringOf(item.sourceRuleCode);
            const scope = this.stringOf(item.scope);

            return [
              {
                sourceRuleCode: source || null,
                sourceLabel: null,
                delta: this.intOf(item.delta),
                target: code,
                scope: scope || null,
              },
            ];
          })
        : [];

      return [
        {
          ruleCode: code,
          base: this.dimOf(record.base ?? record.value),
          modifiers,
          ...(record.value === undefined ? {} : { value: this.dimOf(record.value) }),
          ...(typeof record.delta === 'number' ? { delta: record.delta } : {}),
        },
      ];
    });
  }

  private characteristicsOf(sheetRaw: unknown, purchases: CharacteristicPurchase[]): CharacteristicValue[] {
    const values = new Map<string, CharacteristicValue>();
    if (Array.isArray(sheetRaw)) {
      for (const row of sheetRaw) {
        const record = this.recordOf(row);
        const code = this.stringOf(record.characteristicCode);
        if (!code || record.value === undefined) continue;
        values.set(code, { ruleCode: code, base: this.dimOf(record.value), modifiers: [] });
      }
    }
    for (const purchase of purchases) {
      if (!values.has(purchase.characteristicCode)) {
        values.set(purchase.characteristicCode, {
          ruleCode: purchase.characteristicCode,
          base: { base: 0, size: 0 },
          modifiers: [],
        });
      }
    }

    return [...values.values()];
  }

  private resourcesOf(raw: unknown): ResourceValue[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((row) => {
      const record = this.recordOf(row);
      const code = this.stringOf(record.ruleCode);
      if (!code) return [];
      const current = this.dimOf(record.current);
      const bonuses = this.resourceBonusesOf(record.bonuses);

      return [{ ruleCode: code, current, base: this.dimOf(record.base ?? record.current), bonuses }];
    });
  }

  private resourceBonusesOf(raw: unknown): ResourceLimitBonus[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((row) => {
      const record = this.recordOf(row);
      const delta = this.intOf(record.delta);
      if (delta === 0) return [];

      return [
        {
          sourceRuleCode: this.nullableStringOf(record.sourceRuleCode),
          sourceLabel: this.nullableStringOf(record.sourceLabel),
          delta,
        },
      ];
    });
  }

  private abilitiesOf(raw: unknown): CharacterAbility[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((row) => {
      const record = this.recordOf(row);
      const ruleCode = this.stringOf(record.ruleCode);
      if (!ruleCode) return [];

      const ability: CharacterAbility = { ruleCode, level: this.intOf(record.level, 1) };
      const domain = this.stringOf(record.domain);
      const domainCode = this.stringOf(record.domainCode);
      if (domain) ability.domain = domain;
      if (domainCode) ability.domainCode = domainCode;
      const fieldCode = this.stringOf(record.fieldCode);
      if (fieldCode) ability.fieldCode = fieldCode;
      const slots = this.knowledgeSlotsOf(record.slots);
      if (slots) ability.slots = slots;
      if (typeof record.zone === 'string') ability.zone = record.zone;
      const costShares = this.costSharesOf(record.costShares);
      if (costShares) ability.costShares = costShares;
      if (record.gifted === true) ability.gifted = true;
      const parameters = this.parametersOf(record.parameters);
      if (parameters) ability.parameters = parameters;
      const targets = this.targetsOf(record.targets);
      if (targets) ability.targets = targets;

      return [ability];
    });
  }

  private costSharesOf(raw: unknown): CharacterAbility['costShares'] | undefined {
    if (!Array.isArray(raw)) return undefined;
    const shares = raw.flatMap((row) => {
      const record = this.recordOf(row);
      const zoneCode = this.stringOf(record.zoneCode);
      if (!zoneCode) return [];
      const ruleCode = this.stringOf(record.ruleCode);

      return [{ zoneCode, ...(ruleCode ? { ruleCode } : {}) }];
    });

    return shares.length > 0 ? shares : undefined;
  }

  private knowledgeSlotsOf(raw: unknown): Record<string, CharacterKnowledgeSlot> | null {
    if (raw === null || raw === undefined) return null;
    const record = this.recordOf(raw);
    const slots: Record<string, CharacterKnowledgeSlot> = {};
    for (const [key, value] of Object.entries(record)) {
      const slot = this.recordOf(value);
      const code = this.nullableStringOf(slot.code);
      const text = this.stringOf(slot.text);
      if (code === null && text === '') continue;
      slots[key] = { code, text };
    }

    return Object.keys(slots).length > 0 ? slots : null;
  }

  private inventoryOf(raw: unknown): InventoryItem[] {
    if (!Array.isArray(raw)) return [];

    return raw.flatMap((row) => {
      const record = this.recordOf(row);
      const custom = this.recordOf(record.custom);
      const id = this.intOf(record.id);
      if (id <= 0) return [];

      const parameters = this.dimensionalParametersOf(record.parameters);
      const payload = this.payloadOf(record.payload);
      const grantedBy = this.recordOf(record.grantedBy);
      const grantedByCode = this.stringOf(grantedBy.ruleCode);

      return [
        {
          id,
          ruleCode: this.nullableStringOf(record.ruleCode),
          quantity: this.intOf(record.quantity, 1),
          equipped: record.equipped === true,
          occupyHands: typeof record.occupyHands === 'number' ? record.occupyHands : undefined,
          name: this.nullableStringOf(custom.name),
          description: this.nullableStringOf(custom.description),
          modifierRuleCodes: Array.isArray(record.modifiers)
            ? record.modifiers.filter((code): code is string => typeof code === 'string')
            : undefined,
          ...(parameters ? { parameters } : {}),
          ...(payload ? { payload } : {}),
          ...(grantedByCode !== '' ? { grantedBy: { ruleCode: grantedByCode } } : {}),
        },
      ];
    });
  }

  /** Цели формы способности: код цели → id строки инвентаря. */
  private targetsOf(raw: unknown): Record<string, number> | undefined {
    if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const targets: Record<string, number> = {};
    for (const [code, value] of Object.entries(this.recordOf(raw))) {
      const id = typeof value === 'number' ? value : Number(value);
      if (Number.isInteger(id) && id > 0) targets[code] = id;
    }

    return Object.keys(targets).length > 0 ? targets : undefined;
  }

  /** Размерные параметры экземпляра предмета. */
  private dimensionalParametersOf(raw: unknown): Record<string, DimensionalNumberValue> | undefined {
    if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const parameters: Record<string, DimensionalNumberValue> = {};
    for (const [code, value] of Object.entries(this.recordOf(raw))) {
      if (value !== null && typeof value === 'object' && !Array.isArray(value)) {
        parameters[code] = this.dimOf(value);
      }
    }

    return Object.keys(parameters).length > 0 ? parameters : undefined;
  }

  /** Выборы экземпляра предмета: Объём и записи заклинаний. */
  private payloadOf(raw: unknown): Record<string, unknown> | undefined {
    if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const payload = this.recordOf(raw);

    return Object.keys(payload).length > 0 ? payload : undefined;
  }

  /** Предметы-хранилища магии из sheet. */
  private itemsOf(raw: unknown): ItemStorageValue[] | undefined {
    if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const rows: ItemStorageValue[] = [];
    for (const value of Object.values(this.recordOf(raw))) {
      const record = this.recordOf(value);
      const inventoryId = this.intOf(record.inventoryId);
      const ruleCode = this.stringOf(record.ruleCode);
      if (inventoryId <= 0 || ruleCode === '') continue;
      rows.push({
        inventoryId,
        ruleCode,
        isSource: record.isSource !== false,
        maxPower: this.dimOf(this.recordOf(record.maxPower)),
        volume: this.intOf(record.volume),
        occupied: this.intOf(record.occupied),
        mana: this.intOf(record.mana),
        manaMax: this.intOf(record.manaMax),
      });
    }

    return rows.length > 0 ? rows : undefined;
  }

  /** Временные слои защиты из sheet.runtimeDefense. */
  private runtimeDefenseOf(raw: unknown): RuntimeDefenseValue[] | undefined {
    if (!Array.isArray(raw)) return undefined;
    const rows: RuntimeDefenseValue[] = [];
    for (const row of raw) {
      const record = this.recordOf(row);
      const sourceCode = this.stringOf(record.sourceCode);
      if (sourceCode === '') continue;
      const targetItemCode = this.stringOf(record.targetItemCode);
      rows.push({
        sourceCode,
        value: this.dimOf(this.recordOf(record.value)),
        ...(targetItemCode !== '' ? { targetItemCode } : {}),
      });
    }

    return rows.length > 0 ? rows : undefined;
  }

  /** Эффективная мощь источников из sheet. */
  private sourcePowersOf(raw: unknown): SpellSourcePowerValue[] | undefined {
    if (!Array.isArray(raw)) return undefined;
    const rows: SpellSourcePowerValue[] = [];
    for (const row of raw) {
      const record = this.recordOf(row);
      const inventoryId = this.intOf(record.inventoryId);
      const ruleCode = this.stringOf(record.ruleCode);
      const characteristicCode = this.stringOf(record.characteristicCode);
      if (inventoryId <= 0 || ruleCode === '' || characteristicCode === '') continue;
      const base = this.recordOf(record.base);
      const value = this.recordOf(record.value);
      const contributions = Array.isArray(record.contributions)
        ? record.contributions.flatMap((entry) => {
            const item = this.recordOf(entry);
            const sourceRuleCode = this.stringOf(item.sourceRuleCode);
            const delta = this.intOf(item.delta);

            return sourceRuleCode === '' ? [] : [{ sourceRuleCode, delta }];
          })
        : [];

      rows.push({
        inventoryId,
        ruleCode,
        characteristicCode,
        base: this.dimOf(base),
        bonus: this.intOf(record.bonus),
        value: this.dimOf(value),
        contributions,
      });
    }

    return rows.length > 0 ? rows : undefined;
  }

  private parametersOf(raw: unknown): CharacterAbility['parameters'] | undefined {
    if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const parameters: Record<string, DimensionalNumberValue | number> = {};
    for (const [code, value] of Object.entries(this.recordOf(raw))) {
      if (typeof value === 'number') parameters[code] = value;
      else if (value !== null && typeof value === 'object') parameters[code] = this.dimOf(value);
    }

    return Object.keys(parameters).length > 0 ? parameters : undefined;
  }

  sensesOf(raw: unknown): CharacterSenseValue[] {
    if (!Array.isArray(raw)) return [];
    const statuses = new Set<SenseStatus>(['precise', 'imprecise', 'vague', 'absent']);
    const senses: CharacterSenseValue[] = [];
    for (const row of raw) {
      if (row === null || typeof row !== 'object' || Array.isArray(row)) continue;
      const record = row as Record<string, unknown>;
      const status = this.stringOf(record.status);
      if (!statuses.has(status as SenseStatus) || status === 'absent') continue;
      const radius = this.dimOf(record.radius);
      senses.push({
        ruleCode: this.stringOf(record.ruleCode),
        value: this.intOf(record.value),
        modifiers: Array.isArray(record.modifiers)
          ? record.modifiers.flatMap((modifier) => {
              if (modifier === null || typeof modifier !== 'object') return [];
              const entry = modifier as Record<string, unknown>;

              return [
                {
                  sourceRuleCode: this.stringOf(entry.sourceRuleCode),
                  sourceLabel: null,
                  delta: this.intOf(entry.delta),
                  target: this.stringOf(record.ruleCode),
                  scope: null,
                },
              ];
            })
          : [],
        status: status as SenseStatus,
        radius,
        ...(typeof record.treatAsGoodDownTo === 'string'
          ? { treatAsGoodDownTo: record.treatAsGoodDownTo as CharacterSenseValue['treatAsGoodDownTo'] }
          : {}),
      });
    }

    return senses;
  }

  statesFromSheet(raw: unknown): CharacterStateValue[] {
    return Array.isArray(raw) ? raw.map((row) => this.stateFromSheet(row)) : [];
  }

  private stateFromSheet(row: unknown): CharacterStateValue {
    const record = this.recordOf(row);
    const id = this.stateIdOf(record.id);
    const parameters = this.objectOf(record.parameters);

    return {
      ...(id !== undefined ? { id } : {}),
      stateRuleCode: this.stringOf(record.stateRuleCode),
      ...(typeof record.value === 'number' ? { value: record.value } : {}),
      ...this.dimensionalStateValue(record),
      ...(parameters ? { parameters } : {}),
      ...(typeof record.sourceRuleCode === 'string' ? { sourceRuleCode: record.sourceRuleCode } : {}),
      ...(record.runtime === true ? { runtime: true } : {}),
      ...(typeof record.runtimeId === 'string' ? { runtimeId: record.runtimeId } : {}),
      ...(typeof record.boundSustainId === 'string' ? { boundSustainId: record.boundSustainId } : {}),
      ...(typeof record.boundSourceKey === 'string' ? { boundSourceKey: record.boundSourceKey } : {}),
      ...(record.maim && typeof record.maim === 'object' ? { maim: record.maim as CharacterStateValue['maim'] } : {}),
    };
  }

  /** Эффективная проекция состояний из PHP-листа. */
  private stateFieldsOf(raw: unknown): CharacterVersion['stateFields'] {
    const record = this.objectOf(raw);
    if (!record) return undefined;
    const fields: NonNullable<CharacterVersion['stateFields']> = {};
    for (const [code, entry] of Object.entries(record)) {
      const value = this.objectOf(entry);
      const rows = Array.isArray(value?.rows) ? value.rows : [];
      const mapped = rows.flatMap((row) => {
        const item = this.objectOf(row);
        if (!item) return [];
        const parameters = this.objectOf(item.parameters) ?? {};
        const value = item.value;
        const field: NonNullable<CharacterVersion['stateFields']>[string]['rows'][number] = {
          stateRuleCode: code,
          parameters,
        };
        if (typeof item.id === 'number') field.id = item.id;
        if (item.runtime === true) field.runtime = true;
        if (typeof item.runtimeId === 'string') field.runtimeId = item.runtimeId;
        if (typeof item.sourceRuleCode === 'string') field.sourceRuleCode = item.sourceRuleCode;
        if (typeof item.boundSourceKey === 'string') field.boundSourceKey = item.boundSourceKey;
        if (typeof item.boundSustainId === 'string') field.boundSustainId = item.boundSustainId;
        if (item.derived === true) field.derived = true;
        if (item.suppressed === true) field.suppressed = true;
        if (typeof value === 'number') field.value = value;
        else if (value && typeof value === 'object') {
          const pair = value as { base?: unknown; size?: unknown };
          if (typeof pair.base === 'number' && typeof pair.size === 'number') {
            field.value = { base: pair.base, size: pair.size };
          }
        }
        if (typeof item.period === 'number') field.period = item.period;
        if (typeof item.damage === 'number') field.damage = item.damage;
        else if (item.damage && typeof item.damage === 'object') {
          const pair = item.damage as { base?: unknown; size?: unknown };
          if (typeof pair.base === 'number' && typeof pair.size === 'number') {
            field.damage = { base: pair.base, size: pair.size };
          }
        }
        if (item.decay && typeof item.decay === 'object') {
          field.decay = item.decay as NonNullable<typeof field.decay>;
        }
        if (typeof item.duration === 'number' || item.duration === null) field.duration = item.duration;

        return [field];
      });
      fields[code] = {
        rows: mapped,
        ...(typeof value?.total === 'number' ? { total: value.total } : {}),
      };
    }

    return fields;
  }

  private dimensionalStateValue(
    record: Record<string, unknown>,
  ): { dimensionalValue: CharacterStateValue['dimensionalValue'] } | Record<string, never> {
    const explicit = record.dimensionalValue;
    const nested = record.value;
    const source = explicit && typeof explicit === 'object' ? explicit : nested;
    if (source === null || typeof source !== 'object' || Array.isArray(source)) return {};
    const pair = source as Record<string, unknown>;
    if (typeof pair.base !== 'number' || typeof pair.size !== 'number') return {};

    return { dimensionalValue: { base: pair.base, size: pair.size } };
  }

  private objectOf(value: unknown): Record<string, unknown> | null {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return null;

    return value as Record<string, unknown>;
  }

  private stateIdOf(value: unknown): number | undefined {
    if (typeof value === 'number' && Number.isInteger(value) && value >= 1) return value;
    if (typeof value === 'string' && /^\d+$/.test(value)) {
      const id = Number(value);
      if (id >= 1) return id;
    }

    return undefined;
  }

  private dimOf(raw: unknown): DimensionalNumberValue {
    if (typeof raw === 'number') return { base: raw, size: 0 };
    const record = this.recordOf(raw);

    return { base: this.intOf(record.base), size: this.intOf(record.size) };
  }

  private nullableDimOf(raw: unknown): DimensionalNumberValue | null {
    if (typeof raw === 'number') return { base: raw, size: 0 };
    if (raw === null || typeof raw !== 'object') return null;
    const record = raw as Record<string, unknown>;
    if (typeof record.base !== 'number' || typeof record.size !== 'number') return null;

    return { base: record.base, size: record.size };
  }

  private recordOf(value: unknown): Record<string, unknown> {
    return value !== null && typeof value === 'object' ? (value as Record<string, unknown>) : {};
  }

  private intOf(value: unknown, fallback = 0): number {
    return typeof value === 'number' && Number.isFinite(value) ? value : fallback;
  }

  private stringOf(value: unknown): string {
    return typeof value === 'string' ? value : '';
  }

  private nullableStringOf(value: unknown): string | null {
    return typeof value === 'string' && value !== '' ? value : null;
  }

  private conflictMessagesOf(raw: unknown): string {
    if (!Array.isArray(raw)) return 'Character migration has conflicts';
    const messages = raw
      .map((row) => this.recordOf(row))
      .map((row) => this.stringOf(row.message))
      .filter((message) => message !== '');

    return messages.join('; ') || 'Character migration has conflicts';
  }
}
