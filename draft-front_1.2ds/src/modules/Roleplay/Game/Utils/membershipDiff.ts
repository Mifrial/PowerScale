import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacteristicValue } from '@/modules/Roleplay/Character/Dto/CharacteristicValue';
import type { CharacteristicModifier } from '@/modules/Roleplay/Character/Dto/CharacteristicModifier';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { CharacterSenseValue } from '@/modules/Roleplay/Character/Dto/CharacterSenseValue';
import type { CustomRuleEntry } from '@/modules/Roleplay/Character/Dto/CustomRuleEntry';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { CharacteristicNumber } from '@/modules/Roleplay/Rule/Value/CharacteristicNumber';
import type { CharacterDiff } from '@/modules/Roleplay/Character/Dto/CharacterDiff';
import { characterDiffService, characterOverviewService } from '@/modules/Roleplay/Character/init';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

export type DiffKind = 'added' | 'removed' | 'changed' | 'unchanged';

/** Строка изменения: label — имя элемента/поля, before/after — человекочитаемые значения. */
export interface DiffChange {
  key: string;
  label: string;
  kind: DiffKind;
  before: string;
  after: string;
  /** Структурированные данные для UI (например, модификаторы характеристики — для попапа). */
  detail?: unknown;
  /** Модификаторы исходного состояния — для попапа по колонке «до». */
  beforeDetail?: unknown;
}

/** Настройки представления diff: полный список и ограничение секциями. */
export interface MembershipDiffOptions {
  /** Добавлять строки без изменений (для полного сравнения «до/после»). */
  includeUnchanged?: boolean;
  /** Оставить только указанные секции. */
  sections?: DiffSectionKey[];
}

/** Детали характеристики для попапа: итог, база, модификаторы (с именами). */
export interface CharacteristicDiffDetail {
  value: string;
  base: string;
  modifiers: { name: string; delta: number; scope: string | null }[];
}

/** Детали ресурса для попапа: значение, лимит, база лимита, бонусы (с именами). */
export interface ResourceDiffDetail {
  current: string;
  limit: string;
  base: string;
  bonuses: { name: string; delta: number }[];
}

export type DiffSectionKey =
  'characteristics' | 'resources' | 'abilities' | 'inventory' | 'states' | 'senses' | 'customRules';

/** Секция списка листа: по-элементные изменения (не по количеству). */
export interface DiffSection {
  key: DiffSectionKey;
  label: string;
  changes: DiffChange[];
}

export interface MembershipDiff {
  /** Доступность baseline/actual для UI; отсутствующий actual не является пустым diff. */
  availability?: CharacterDiff['availability'];
  /** Скалярные поля (имя, раса, возраст, очки, деньги, описания). */
  scalars: DiffChange[];
  /** Списки листа: характеристики/ресурсы/способности/инвентарь/состояния/чувства. */
  sections: DiffSection[];
}

function dim(value: DimensionalNumberValue): string {
  return DimensionalNumber.from(value).toString();
}

/** Итог характеристики как в движке: база + Σ дельт не-условных модификаторов. */
function characteristicValue(characteristic: CharacteristicValue): DimensionalNumberValue {
  const delta = characteristic.modifiers
    .filter((modifier) => modifier.scope === null || modifier.scope === undefined)
    .reduce((sum, modifier) => sum + modifier.delta, 0);

  return CharacteristicNumber.from(characteristic.base).modifyWith(delta).value;
}

function characteristicLabel(characteristic: CharacteristicValue): string {
  return characteristic.ruleCode;
}

function characteristicRender(characteristic: CharacteristicValue): string {
  return dim(characteristicValue(characteristic));
}

function characteristicDetail(
  characteristic: CharacteristicValue,
  resolve: (ruleCode: string) => string,
): CharacteristicDiffDetail {
  return {
    value: dim(characteristicValue(characteristic)),
    base: dim(characteristic.base),
    modifiers: characteristic.modifiers.map((modifier) => ({
      name: modifierName(modifier, resolve),
      delta: modifier.delta,
      scope: modifier.scope,
    })),
  };
}

function modifierName(modifier: CharacteristicModifier, resolve: (ruleCode: string) => string): string {
  if (modifier.sourceLabel) return modifier.sourceLabel;

  return modifier.sourceRuleCode ? resolve(modifier.sourceRuleCode) : 'источник';
}

function resourceLabel(resource: ResourceValue): string {
  return resource.ruleCode;
}

function storedResourceLimit(resource: ResourceValue): DimensionalNumberValue {
  const bonuses = resource.bonuses.reduce((sum, bonus) => sum + bonus.delta, 0);

  return bonuses === 0 ? resource.base : DimensionalNumber.from(resource.base).modify(bonuses).value;
}

function resourceBars(
  version: CharacterVersion | null,
  rules: Rule[],
): Map<string, { current: string; limit: string; base: string }> {
  const bars = new Map<string, { current: string; limit: string; base: string }>();
  if (!version || rules.length === 0) {
    return bars;
  }

  for (const resource of characterOverviewService.sheetSummary(version, rules).resources) {
    bars.set(resource.ruleCode, {
      current: resource.currentLabel,
      limit: resource.maxLabel,
      base: resource.baseLabel,
    });
  }

  return bars;
}

function resourceRender(
  resource: ResourceValue,
  bars: Map<string, { current: string; limit: string; base: string }>,
): string {
  const live = bars.get(resource.ruleCode);
  if (live) {
    return `${live.current} из ${live.limit}`;
  }

  return `${dim(resource.current)} из ${dim(storedResourceLimit(resource))}`;
}

function resourceDetail(
  resource: ResourceValue,
  resolve: (ruleCode: string) => string,
  bars: Map<string, { current: string; limit: string; base: string }>,
): ResourceDiffDetail {
  const live = bars.get(resource.ruleCode);
  const limit = live?.limit ?? dim(storedResourceLimit(resource));

  return {
    current: live?.current ?? dim(resource.current),
    limit,
    base: live?.base ?? dim(resource.base),
    bonuses: resource.bonuses.map((bonus) => ({
      name: bonus.sourceLabel ?? (bonus.sourceRuleCode ? resolve(bonus.sourceRuleCode) : 'источник'),
      delta: bonus.delta,
    })),
  };
}

function abilityKey(ability: CharacterAbility): string {
  return ability.domain !== undefined && ability.domain !== null
    ? `${ability.ruleCode}|${ability.domain}`
    : ability.ruleCode;
}

function abilityLabel(ability: CharacterAbility): string {
  return abilityKey(ability);
}

function paramValue(value: DimensionalNumberValue | number): string {
  return typeof value === 'number' ? String(value) : dim(value);
}

function abilityRender(ability: CharacterAbility): string {
  const parameters = ability.parameters ?? {};
  const hasParameters = Object.keys(parameters).length > 0;
  const parts: string[] = [];
  // Параметрические способности (напр. «Врождённая Сила X»): уровень — заглушка (всегда 1), показываем параметры.
  if (!hasParameters) parts.push(`ур. ${ability.level}`);
  if (ability.zone) parts.push(`зона ${ability.zone}`);
  if (hasParameters) {
    parts.push(
      Object.entries(parameters)
        .map(([key, value]) => `${key}=${paramValue(value)}`)
        .join(', '),
    );
  }
  if (ability.gifted) parts.push('(дар)');

  return parts.join(' · ');
}

function pointsLabel(version: CharacterVersion | null): string {
  if (!version) return '—';
  const parts = [`ОС ${version.points.osSpent}`];
  parts.push(`ОЛ ${version.points.olSpent}/${version.points.olTotal}`);
  const or =
    version.points.orTotal === null
      ? String(version.points.orSpent)
      : `${version.points.orSpent}/${version.points.orTotal}`;
  parts.push(`ОР ${or}`);

  return parts.join(' · ');
}

function moneyLabel(version: CharacterVersion | null): string {
  return version ? `${version.money} гм` : '—';
}

function budgetsLabel(version: CharacterVersion | null): string {
  if (!version?.budgets) return '—';

  return `ОС ${version.budgets.osTotal ?? '—'} · Деньги ${version.budgets.moneyBudget ?? '—'}`;
}

function inventoryKey(item: InventoryItem): string {
  return `${item.ruleCode}|${item.id}`;
}

function inventoryLabel(item: InventoryItem): string {
  return item.ruleCode ?? `custom:${item.id}`;
}

function inventoryRender(item: InventoryItem): string {
  const parts = [`×${item.quantity}`];
  if (item.equipped) parts.push('экипировано');
  if (item.note) parts.push(`«${item.note}»`);

  return parts.join(', ');
}

function stateKey(state: CharacterStateValue, index: number): string {
  return `${state.stateRuleCode}|${index}`;
}

function stateLabel(state: CharacterStateValue): string {
  return state.stateRuleCode;
}

function stateRender(state: CharacterStateValue): string {
  if (state.sourceRuleCode) return `источник: ${state.sourceRuleCode}`;
  if (state.dimensionalValue) return dim(state.dimensionalValue);
  if (state.value !== undefined) return String(state.value);
  const parameters = state.parameters ?? {};
  const persistent = Object.fromEntries(Object.entries(parameters).filter(([code]) => code !== 'heldBy'));
  if (Object.keys(persistent).length > 0) return JSON.stringify(persistent);

  return 'активно';
}

function senseLabel(sense: CharacterSenseValue): string {
  return sense.ruleCode;
}

function senseRender(sense: CharacterSenseValue): string {
  return `${sense.value}; ${sense.status}; ${DimensionalNumber.from(sense.radius).toString()}`;
}

function customRuleKey(entry: CustomRuleEntry): string {
  return String(entry.id);
}

function customRuleLabel(entry: CustomRuleEntry): string {
  return entry.name;
}

function customRuleRender(entry: CustomRuleEntry): string {
  const status = entry.status === 'deprecated' ? 'устарело' : 'активно';
  const text = entry.description?.trim() ? entry.description : status;
  if (entry.description?.trim()) return `${status} · ${text}`;

  return status;
}

/** По-элементный diff двух списков листа по ключу (added/removed/changed), стабильная сортировка по label. */
function diffList<T>(
  active: T[],
  pending: T[],
  keyOf: (item: T, index: number) => string,
  labelOf: (item: T) => string,
  renderOf: (item: T) => string,
  detailOf?: (item: T) => unknown,
  semanticSection: CharacterDiff['changes'][number]['section'] = 'states',
  semanticChanges: CharacterDiff['changes'] = [],
  includeUnchanged = false,
): DiffChange[] {
  const activeMap = new Map(active.map((item, index) => [keyOf(item, index), item]));
  const pendingMap = new Map(pending.map((item, index) => [keyOf(item, index), item]));
  const keys = new Set([...activeMap.keys(), ...pendingMap.keys()]);
  const changes: DiffChange[] = [];
  for (const key of keys) {
    const activeItem = activeMap.get(key);
    const pendingItem = pendingMap.get(key);
    if (activeItem === undefined && pendingItem !== undefined) {
      if (!semanticChangeExists(semanticChanges, semanticSection, key)) continue;
      changes.push({
        key,
        label: labelOf(pendingItem),
        kind: 'added',
        before: '—',
        after: renderOf(pendingItem),
        detail: detailOf?.(pendingItem),
      });
    } else if (activeItem !== undefined && pendingItem === undefined) {
      if (!semanticChangeExists(semanticChanges, semanticSection, key)) continue;
      changes.push({
        key,
        label: labelOf(activeItem),
        kind: 'removed',
        before: renderOf(activeItem),
        after: '—',
        detail: detailOf?.(activeItem),
      });
    } else if (activeItem !== undefined && pendingItem !== undefined) {
      const before = renderOf(activeItem);
      const after = renderOf(pendingItem);
      const semanticItemChanges = semanticChangesFor(semanticChanges, semanticSection, key);
      if (semanticItemChanges.length > 0) {
        const semanticChange = semanticItemChanges[0];
        const beforeLabel = before === after ? semanticValueLabel(semanticChange.before, semanticSection) : null;
        const afterLabel = before === after ? semanticValueLabel(semanticChange.after, semanticSection) : null;
        changes.push({
          key,
          label: labelOf(pendingItem),
          kind: 'changed',
          before: beforeLabel ?? before,
          after: afterLabel ?? after,
          detail: detailOf?.(pendingItem),
          beforeDetail: detailOf?.(activeItem),
        });
      } else if (includeUnchanged) {
        changes.push({
          key,
          label: labelOf(pendingItem),
          kind: 'unchanged',
          before,
          after,
          detail: detailOf?.(pendingItem),
          beforeDetail: detailOf?.(activeItem),
        });
      }
    }
  }

  return changes.sort((a, b) => a.label.localeCompare(b.label));
}

const SCALARS: { key: string; label: string; render: (version: CharacterVersion | null) => string }[] = [
  { key: 'name', label: 'Имя', render: (version) => version?.name ?? '—' },
  { key: 'shortDescription', label: 'Краткое описание', render: (version) => version?.shortDescription ?? '—' },
  { key: 'fullDescription', label: 'Полное описание', render: (version) => version?.fullDescription ?? '—' },
  { key: 'race', label: 'Раса', render: (version) => version?.raceRuleCode ?? '—' },
  { key: 'age', label: 'Возраст', render: (version) => (version?.ageYears == null ? '—' : String(version.ageYears)) },
  { key: 'points', label: 'Очки', render: pointsLabel },
  { key: 'money', label: 'Деньги', render: moneyLabel },
  { key: 'budgets', label: 'Лимиты создания', render: budgetsLabel },
  { key: 'ethnicityCode', label: 'Код этничности', render: (version) => version?.ethnicityCode ?? '—' },
  { key: 'ethnicityText', label: 'Этничность', render: (version) => version?.ethnicityText ?? '—' },
  { key: 'nativeLanguageCode', label: 'Код родного языка', render: (version) => version?.nativeLanguageCode ?? '—' },
  { key: 'nativeLanguageText', label: 'Родной язык', render: (version) => version?.nativeLanguageText ?? '—' },
];

function semanticChangeExists(
  changes: CharacterDiff['changes'],
  section: CharacterDiff['changes'][number]['section'],
  key: string,
): boolean {
  return semanticChangesFor(changes, section, key).length > 0;
}

function semanticChangesFor(
  changes: CharacterDiff['changes'],
  section: CharacterDiff['changes'][number]['section'],
  key: string,
): CharacterDiff['changes'] {
  const semanticKey = section === 'states' ? key.split('|')[0] : key;

  return changes.filter(
    (change) => change.section === section && (change.key === semanticKey || change.key.startsWith(`${semanticKey}#`)),
  );
}

/**
 * Подпись семантического значения, когда рендер строки не показал отличий.
 * Для характеристик и ресурсов сырой объект нечитаем — оставляем рендер.
 */
function semanticValueLabel(value: unknown, section: CharacterDiff['changes'][number]['section']): string | null {
  if (value === null) return '—';
  if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') return String(value);
  if (section === 'characteristics' || section === 'resources') return null;

  return JSON.stringify(value) ?? '—';
}

function scalarChanges(
  active: CharacterVersion | null,
  pending: CharacterVersion | null,
  semanticChanges: CharacterDiff['changes'],
): DiffChange[] {
  const result: (DiffChange | null)[] = SCALARS.map((field) => {
    const before = field.render(active);
    const after = field.render(pending);
    const semanticKey = field.key === 'race' ? 'raceRuleCode' : field.key === 'age' ? 'ageYears' : field.key;
    if (!semanticChangeExists(semanticChanges, 'scalars', semanticKey)) return null;

    return {
      key: field.key,
      label: field.label,
      kind: active === null ? 'added' : 'changed',
      before,
      after,
    };
  });

  return result.filter((change): change is DiffChange => change !== null);
}

/**
 * Diff двух состояний листа персонажа в игре (модерация, ТР §7.8): по-элементное сравнение
 * списков листа + скалярные поля. Первая подача (active null) — всё помечается 'added'.
 * `resolve` резолвит ruleCode в имя (имена из ревизий); label'ы содержат ruleCode.
 */
export function membershipDiff(
  active: CharacterVersion | null,
  pending: CharacterVersion | null,
  resolve: (ruleCode: string) => string = (ruleCode) => ruleCode,
  rules: Rule[] = [],
  options: MembershipDiffOptions = {},
): MembershipDiff {
  const characterDiff = characterDiffService.getCharacterDiff(active, pending);
  const activeResourceBars = resourceBars(active, rules);
  const pendingResourceBars = resourceBars(pending, rules);
  const includeUnchanged = options.includeUnchanged === true;
  const sections: DiffSection[] = [
    {
      key: 'characteristics',
      label: 'Характеристики',
      changes: diffList(
        active?.characteristics ?? [],
        pending?.characteristics ?? [],
        (item) => item.ruleCode,
        characteristicLabel,
        characteristicRender,
        (item) => characteristicDetail(item, resolve),
        'characteristics',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
    {
      key: 'resources',
      label: 'Ресурсы',
      changes: diffList(
        active?.resources ?? [],
        pending?.resources ?? [],
        (item) => item.ruleCode,
        resourceLabel,
        (item) => resourceRender(item, pending?.resources.includes(item) ? pendingResourceBars : activeResourceBars),
        (item) =>
          resourceDetail(item, resolve, pending?.resources.includes(item) ? pendingResourceBars : activeResourceBars),
        'resources',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
    {
      key: 'abilities',
      label: 'Способности',
      changes: diffList(
        active?.abilities ?? [],
        pending?.abilities ?? [],
        abilityKey,
        abilityLabel,
        abilityRender,
        undefined,
        'abilities',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
    {
      key: 'inventory',
      label: 'Инвентарь',
      changes: diffList(
        active?.inventory ?? [],
        pending?.inventory ?? [],
        inventoryKey,
        inventoryLabel,
        inventoryRender,
        undefined,
        'inventory',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
    {
      key: 'states',
      label: 'Состояния',
      changes: diffList(
        active?.states ?? [],
        pending?.states ?? [],
        stateKey,
        stateLabel,
        stateRender,
        undefined,
        'states',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
    {
      key: 'senses',
      label: 'Чувства',
      changes: diffList(
        active?.senses ?? [],
        pending?.senses ?? [],
        (item) => item.ruleCode,
        senseLabel,
        senseRender,
        undefined,
        'senses',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
    {
      key: 'customRules',
      label: 'Уникальные правила',
      changes: diffList(
        active?.customRules ?? [],
        pending?.customRules ?? [],
        customRuleKey,
        customRuleLabel,
        customRuleRender,
        undefined,
        'customRules',
        characterDiff.changes,
        includeUnchanged,
      ),
    },
  ];

  const allowed = options.sections ? new Set(options.sections) : null;

  return {
    availability: characterDiff.availability,
    scalars: scalarChanges(active, pending, characterDiff.changes),
    sections: sections.filter(
      (section) => section.changes.length > 0 && (allowed === null || allowed.has(section.key)),
    ),
  };
}

/** Нет видимых изменений листа (ревизия/spaceCode в diff не входят). Первая подача — не пустая. */
export function isEmptyMembershipDiff(diff: MembershipDiff): boolean {
  if (diff.availability === 'missingActual' || diff.availability === 'missingBoth') return false;

  const changed = (changes: DiffChange[]): boolean => changes.some((change) => change.kind !== 'unchanged');

  return !changed(diff.scalars) && diff.sections.some((section) => changed(section.changes)) === false;
}
