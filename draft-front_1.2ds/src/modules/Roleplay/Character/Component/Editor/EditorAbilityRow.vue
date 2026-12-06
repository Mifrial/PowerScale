<script setup lang="ts">
import { computed, ref } from 'vue';
import ExpandableItem from '@/modules/Core/UI/Component/ExpandableItem.vue';
import LightChip from '@/modules/Core/UI/Component/light/LightChip.vue';
import LightButton from '@/modules/Core/UI/Component/light/LightButton.vue';
import { abilityTypeChipLabelService, parameterLimitName, resourceShortName } from '@/modules/Roleplay/Rule/init';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { EditorAbility } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbility';
import type { EditorAbilityParameter } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityParameter';
import type { EditorAbilityZone } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityZone';
import type { EditorAbilityInstance } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityInstance';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { ProcessStep } from '@/modules/Roleplay/Rule/Dto/Ability/ProcessStep';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';
import { useRuleDetailSlider } from '@/modules/Roleplay/Character/Composables/useRuleDetailSlider';
import { characterEditorService } from '@/modules/Roleplay/Character/Service/Instance/characterEditorService';
import { spellParamsViewService } from '@/modules/Roleplay/Character/Service/Instance/spellParamsViewService';
import DescriptionHtml from '@/modules/Core/UI/Component/DescriptionHtml.vue';
import EditorSpellParams from '@/modules/Roleplay/Character/Component/Editor/EditorSpellParams.vue';
import type { AbilityInstanceAddPayload } from '@/modules/Roleplay/Character/Dto/Editor/AbilityInstanceAddPayload';
import { knowledgeInstanceService } from '@/modules/Roleplay/Character/Service/Instance/knowledgeInstanceService';

const props = defineProps<{
  ability: EditorAbility;
  keywords: Keyword[];
  /** Общий каталог правил (для имён ресурсов в шагах процесса). */
  rules?: Rule[];
  /** Способность, недоступная для взятия (группа исчерпала лимит выбора). */
  lockedRuleCodes?: Set<string>;
  /** Зона цен способности (os/ol/or); по умолчанию «Основа». */
  zoneCode?: string;
  /** Подпись зоны в ценах («ОС»/«ОЛ»/«ОР»). */
  zoneLabel?: string;
  /** Доплата механики «Общие черты» за эту способность (ОС); 0/undefined — доплаты нет. */
  surchargeAmount?: number;
  /** Цена шага параметра из гранта purchase_extension; иначе — perUnit из зоны. */
  unitCost?: number;
  /** Причина блокировки шага вверх (показывается как подсказка). */
  stepUpDisabledReason?: string;
  /** Раскрыта ли панель (управляемое состояние — переживает ремаунты виртуализации). */
  open?: boolean;
  /** Каталог или экземпляр заклинания (отдельные строки списка). */
  spellRowKind?: 'catalog' | 'instance' | null;
  /** Показывать невыполненные требования ссылками с цепочкой покупки. */
  requirementLinks?: boolean;
}>();

const emit = defineEmits<{
  'set-level': [ruleCode: string, level: number];
  'set-parameter': [ruleCode: string, code: string, value: number | { base: number; size: number }];
  'add-instance': [ruleCode: string, domain: string, domainCode: string | null, extras?: AbilityInstanceAddPayload];
  'set-instance-level': [ruleCode: string, domain: string, level: number];
  'set-instance-domain': [ruleCode: string, oldDomain: string, newDomain: string, domainCode: string | null];
  'remove-instance': [ruleCode: string, domain: string, domainCode?: string | null];
  'set-ability-domain': [ruleCode: string, domain: string, domainCode: string | null];
  'update:open': [open: boolean];
  'show-requirements': [ability: EditorAbility];
}>();

const { openRule } = useRuleDetailSlider();

// Управляемое раскрытие строки: геттер от пропа, сеттер — в эмит (переживает ремаунты виртуализации).
const open = computed({
  get: () => props.open ?? false,
  set: (value: boolean) => emit('update:open', value),
});

function zoneOf(ability: EditorAbility): EditorAbilityZone | null {
  return ability.zones.find((zone) => zone.zoneCode === (props.zoneCode ?? 'os')) ?? null;
}

function zoneLabelOf(): string {
  if (props.zoneLabel) return props.zoneLabel;
  const labels: Record<string, string> = { os: 'ОС', ol: 'ОЛ', or: 'ОР' };

  return labels[props.zoneCode ?? 'os'] ?? props.zoneCode ?? 'ОС';
}

function spentOf(ability: EditorAbility): number {
  const zoneCode = props.zoneCode ?? 'os';

  return ability.spentByZone?.[zoneCode] ?? characterEditorService.spentInZone(ability, zoneCode);
}

function costKind(ability: EditorAbility): EditorAbilityZone['kind'] | null {
  return characterEditorService.costKind(ability, props.zoneCode ?? 'os');
}

function maxLevel(ability: EditorAbility): number {
  return zoneOf(ability)?.maxLevel ?? 0;
}

function nextLevelCost(ability: EditorAbility): number | null {
  const zone = zoneOf(ability);
  if (!zone) return null;
  const next = zone.levelCosts[ability.level];

  return next ?? null;
}

// Стоимость текущего уровня (освобождается при снятии уровня вниз).
function prevLevelCost(ability: EditorAbility): number | null {
  const zone = zoneOf(ability);
  if (!zone || ability.level <= 0) return null;

  return zone.levelCosts[ability.level - 1] ?? null;
}

function canRaise(ability: EditorAbility): boolean {
  const zone = zoneOf(ability);
  if (!zone) return false;
  if (props.lockedRuleCodes?.has(ability.ruleCode)) return false;
  const next = ability.level + 1;
  if (next > zone.maxLevel) return false;

  // Взятие уровня N подразумевает владение уровнями 1..N: продвижение возможно,
  // только если выполнены требования всех уровней вплоть до следующего.
  return ability.levels.filter((entry) => entry.level <= next).every((entry) => entry.met);
}

// Для array-чипов: доступен любой уровень не выше текущего (можно снять) либо уровень, для которого
// выполнены требования всех уровней вплоть до него (взятие уровня N подразумевает владение уровнями 1..N).
function chipEnabled(ability: EditorAbility, level: number): boolean {
  if (level <= displayLevel(ability)) return true;
  if (props.lockedRuleCodes?.has(ability.ruleCode)) return false;

  return ability.levels.filter((entry) => entry.level <= level).every((entry) => entry.met);
}

// Для array: клик по текущему уровню снимает способность до 0, по любому другому — ставит его.
function setArrayLevel(ability: EditorAbility, level: number): void {
  emit('set-level', ability.ruleCode, level === displayLevel(ability) ? 0 : level);
}

function keywordName(ability: EditorAbility, keywordId: number): string {
  return props.keywords.find((keyword) => keyword.id === keywordId)?.name ?? `#${keywordId}`;
}

function typeLabel(ability: EditorAbility): string | null {
  return abilityTypeChipLabelService.label(ability.type, props.keywords, ability.keywordIds, props.rules ?? []);
}

// Имя ресурса по коду (action-points → «Очки действий»), как в AbilityCard.
function resourceName(code: string): string {
  const entry = props.rules?.find((rule) => rule.code === code && rule.type === 'resource');

  return entry?.name ?? code;
}

function stepCostLabel(cost: ProcessStep['costs'][number]): string {
  if (typeof cost.amount !== 'number' && 'type' in cost.amount && cost.amount.type === 'turn') {
    return `${cost.amount.count} ${cost.amount.count === 1 ? 'ход' : 'хода'}`;
  }

  let amount: string;
  if (typeof cost.amount === 'number') {
    amount = String(cost.amount);
  } else if ('type' in cost.amount) {
    amount = 'сколько есть';
  } else {
    amount = new DimensionalNumber(cost.amount).toString();
  }
  const short = resourceShortName(cost.resource_code);

  return short ? `${amount} ${short}` : `${resourceName(cost.resource_code)}: ${amount}`;
}

const DOMAIN_LABELS: Record<string, string> = {
  language: 'Язык',
  culture: 'Культура',
  region: 'Регион',
  subject: 'Субъект',
  species: 'Вид',
  instrument: 'Инструмент',
  'communication-check': 'Тип проверки',
  'magic-path': 'Путь',
};

/** Подпись поля домена множественного навыка (без значения): «Язык», «Вид» и т.п. */
function domainBaseLabel(ability: EditorAbility): string {
  return ability.domainRef ? (DOMAIN_LABELS[ability.domainRef] ?? ability.domainRef) : 'Домен';
}

/** Код правила словаря для значения домена; null — свободный текст. */
function domainCodeFor(value: string): string | null {
  return props.ability.domainOptions.find((option) => option.name === value)?.code ?? null;
}

// --- Экземпляры множественного навыка ---

/** Значение нового домена в форме добавления (не сохраняется до клика «+»). */
const pendingDomain = ref('');
const pendingKnowledgeField = ref('');
const pendingKnowledgeSlot = ref('');

/** Имена из словаря домена (опции VCombobox: выбор из справочника или свой текст). */
const domainNames = computed(() => props.ability.domainOptions.map((option) => option.name));

/** Стоимость первого уровня экземпляра (кнопка «+ N ОР» формы добавления). */
function nextAddCost(ability: EditorAbility): number {
  return ability.nextInstanceCost ?? zoneOf(ability)?.levelCosts[0] ?? 0;
}

const knowledgeFieldItems = knowledgeInstanceService.fieldSelectItems();

const knowledgeSlotNames = computed(() =>
  knowledgeInstanceService.slotOptions(pendingKnowledgeField.value, props.rules ?? []).map((option) => option.name),
);

const knowledgeSlotLabel = computed(() => knowledgeInstanceService.slotInputLabel(pendingKnowledgeField.value));

function pendingKnowledgeSlots(): Record<string, { code: string | null; text: string }> | null {
  return knowledgeInstanceService.composeSlots(
    pendingKnowledgeField.value,
    pendingKnowledgeSlot.value,
    props.rules ?? [],
  );
}

function canAddKnowledgeInstance(): boolean {
  if (props.lockedRuleCodes?.has(props.ability.ruleCode)) return false;
  if (props.ability.derived) return false;
  const fieldCode = pendingKnowledgeField.value;
  const slots = pendingKnowledgeSlots();
  if (!fieldCode || !slots || !knowledgeInstanceService.slotsFilled(fieldCode, slots)) return false;
  if (knowledgeInstanceService.hasFieldDuplicate(props.ability.instances, fieldCode, slots)) return false;

  return props.ability.levels[0]?.met ?? true;
}

function addKnowledgeInstance(): void {
  const fieldCode = pendingKnowledgeField.value;
  const slots = pendingKnowledgeSlots();
  if (!fieldCode || !slots) return;
  const label = knowledgeInstanceService.label(fieldCode, slots);
  const key = knowledgeInstanceService.primarySlotKey(fieldCode);
  emit('add-instance', props.ability.ruleCode, label, slots[key]?.code ?? null, { fieldCode, slots });
  pendingKnowledgeField.value = '';
  pendingKnowledgeSlot.value = '';
}

/** Доступно добавление экземпляра: непустое значение, не дубль, не заблокировано, уровень 1 доступен.
 *  Для экземплярных улучшений домен ограничен экземплярами родителя (свободный текст запрещён). */
function canAddInstance(): boolean {
  if (props.ability.knowledge) return canAddKnowledgeInstance();
  const pending = (pendingDomain.value ?? '').trim();
  if (!pending) return false;
  if (props.ability.instances.some((instance) => instance.domain === pending)) return false;
  if (props.lockedRuleCodes?.has(props.ability.ruleCode)) return false;
  if (props.ability.derived) return false;
  if (props.ability.multiple && props.ability.parentCode !== null) {
    if (!props.ability.domainOptions.some((option) => option.name === pending)) return false;
  }

  return props.ability.levels[0]?.met ?? true;
}

function addInstance(): void {
  if (props.ability.knowledge) {
    addKnowledgeInstance();

    return;
  }
  const value = (pendingDomain.value ?? '').trim();
  if (!value) return;
  emit('add-instance', props.ability.ruleCode, value, domainCodeFor(value));
  pendingDomain.value = '';
}

function isSpellCatalogRow(): boolean {
  // Карточка изучения в рамках пути (domain_ref = magic-path) изучается через выбор пути,
  // даже если у неё нет экземпляров (одиночная карточка пути). Расовое заклинание без
  // domain_ref покупается напрямую, как обычная черта.
  if (isInstanceRow()) return false;

  return props.ability.domainRef === 'magic-path';
}

/** Одиночная карточка пути: путь выбирается при изучении и хранится в самой записи. */
function isSinglePathCard(ability: EditorAbility): boolean {
  return !ability.multiple && ability.domainRef === 'magic-path';
}

function isCatalogRow(): boolean {
  return props.spellRowKind === 'catalog';
}

function isInstanceRow(): boolean {
  return props.spellRowKind === 'instance';
}

const rowInstance = computed(() => props.ability.instances[0] ?? null);

const spellParams = computed(() => {
  const spec = props.rules?.find((rule) => rule.code === props.ability.ruleCode)?.spec as AbilitySpec | undefined;
  if (spec?.type !== 'spell') return null;

  return spellParamsViewService.view(spec, turnResourceCode());
});

const pathDialogOpen = ref(false);

const unusedSpellPaths = computed(() => {
  const currentDomain = props.ability.multiple ? null : (props.ability.domainCode ?? null);

  return props.ability.domainOptions
    .filter(
      (option) =>
        !props.ability.instances.some(
          (instance) => instance.domain === option.name || instance.domainCode === option.code,
        ) &&
        (currentDomain === null || option.code !== currentDomain),
    )
    .map((option) => ({
      code: option.code,
      name: option.name,
      cost: option.cost ?? nextAddCost(props.ability),
    }));
});

function canLearnSpell(): boolean {
  if (!isSpellCatalogRow()) return false;
  if (props.lockedRuleCodes?.has(props.ability.ruleCode)) return false;
  if (props.ability.derived) return false;
  // Одиночная карточка пути уже изучена: путь хранится в самой записи, а не в instances.
  if (!props.ability.multiple && props.ability.level > 0) return false;
  if (!(props.ability.levels[0]?.met ?? true)) return false;

  return unusedSpellPaths.value.length > 0;
}

function learnSpell(): void {
  const available = unusedSpellPaths.value;
  if (available.length === 1) {
    emit('add-instance', props.ability.ruleCode, available[0].name, available[0].code);

    return;
  }
  if (available.length > 1) pathDialogOpen.value = true;
}

/** Причина, по которой заклинание нельзя изучить (null — можно). */
function spellLearnBlockedReason(ability: EditorAbility): string | null {
  if (canLearnSpell()) return null;
  if (props.lockedRuleCodes?.has(ability.ruleCode)) return 'Группа исчерпала лимит выбора';
  if (ability.derived) return 'Уровень вычисляется автоматически';
  if (!ability.multiple && ability.level > 0) return 'Уже изучено';
  if (!(ability.levels[0]?.met ?? true)) return ability.levels[0]?.reason ?? 'Требования не выполнены';
  if (unusedSpellPaths.value.length === 0) {
    return ability.domainOptions.length === 0
      ? 'Нет открытого пути изучения: проверьте требования и опыт пути'
      : 'Все доступные пути уже изучены';
  }

  return 'Изучение сейчас недоступно';
}

function onSpellPathSelect(name: string, code: string | null): void {
  emit('add-instance', props.ability.ruleCode, name, code);
}

/** Видимая причина, почему карточку пути нельзя изучить (null — можно или это не карточка пути). */
function studyPathNotice(ability: EditorAbility): string | null {
  if (!isSpellCatalogRow() || ability.derived) return null;
  if (displayLevel(ability) > 0) return null;

  return canLearnSpell() ? null : spellLearnBlockedReason(ability);
}

/** Стоимость следующего уровня конкретного экземпляра. */
function instanceNextCost(ability: EditorAbility, instance: EditorAbilityInstance): number {
  return zoneOf(ability)?.levelCosts[instance.level] ?? 0;
}

/** Можно ли повысить уровень экземпляра: не потолок, не заблокировано, требования уровня выполнены
 *  (пер-экземплярные levels — has_ability домен-скоупировано, «Письменность того же языка»). */
function canRaiseInstance(ability: EditorAbility, instance: EditorAbilityInstance): boolean {
  if (props.lockedRuleCodes?.has(ability.ruleCode)) return false;
  const next = instance.level + 1;
  if (next > maxLevel(ability)) return false;

  return instance.levels.filter((entry) => entry.level <= next).every((entry) => entry.met);
}

/** Причина невыполненных требований следующего уровня экземпляра (null — уровень достижим/потолок). */
function instanceBlockedReason(instance: EditorAbilityInstance): string | null {
  if (instance.level >= maxLevel(props.ability)) return null;

  return instance.levels[instance.level]?.reason ?? null;
}

/** Первый невыполненный уровень способности. */
function unmetLevelOf(ability: EditorAbility) {
  return ability.levels.find((entry) => !entry.met) ?? null;
}

/** Причина, по которой следующий уровень сейчас не купить (null — можно или потолок). */
function purchaseBlockedReason(ability: EditorAbility): string | null {
  if (canRaise(ability)) return null;
  const next = ability.level + 1;
  if (next > maxLevel(ability)) return `Достигнут максимальный уровень (${maxLevel(ability)})`;

  return unmetLevelOf(ability)?.reason ?? 'Требования не выполнены';
}

/** Причина, по которой конкретный уровень массива сейчас не взять. */
function chipBlockedReason(ability: EditorAbility, level: number): string | null {
  if (chipEnabled(ability, level)) return null;

  return ability.levels.filter((entry) => entry.level <= level && !entry.met)[0]?.reason ?? 'Требования не выполнены';
}

function showRequirementChain(ability: EditorAbility): void {
  emit('show-requirements', ability);
}

/** Можно ли понизить уровень экземпляра (ниже 1 — только удаление через «×»). */
function canLowerInstance(instance: EditorAbilityInstance): boolean {
  return instance.level > 1;
}

function setInstanceLevel(instance: EditorAbilityInstance, level: number): void {
  emit('set-instance-level', props.ability.ruleCode, instance.domain, level);
}

function forgetSpellInstance(): void {
  const instance = props.ability.instances[0];
  if (!instance || instance.bound) return;
  emit('remove-instance', props.ability.ruleCode, instance.domain, instance.domainCode);
}

// --- Домен одиночной способности (domain_ref без multiple) ---

/** VCombobox одиночного домена: очистка отдаёт null — приводим к пустой строке (снимает домен). */
function onDomainEdit(value: string | null): void {
  const next = value ?? '';
  emit('set-ability-domain', props.ability.ruleCode, next, domainCodeFor(next));
}

// Автоматическая способность (даётся расой/видом бесплатно) считается взятой на уровне 1,
// хотя в черновике не хранится: не давать «0», который трактуется как «не взята».
function displayLevel(ability: EditorAbility): number {
  return ability.automatic ? 1 : ability.level;
}

// Выбранная способность (уровень > 0 или бесплатная) подсвечивается бледно-голубым.
function isChosen(ability: EditorAbility): boolean {
  if (isCatalogRow()) return false;

  return ability.automatic || ability.level > 0;
}

// --- Параметрические способности (kind 'parameter') ---

function paramOf(ability: EditorAbility): EditorAbilityParameter | null {
  return ability.parameters[0] ?? null;
}

function paramValue(param: EditorAbilityParameter): number {
  return param.value.base;
}

function paramMax(param: EditorAbilityParameter): number {
  return param.max.base;
}

function paramMin(param: EditorAbilityParameter): number {
  return Math.max(param.min.base, 1);
}

// Нижняя граница степпера: авто-значение расы (докупка сверх него) либо минимум параметра.
// Для параметров с отрицательным диапазоном (Врождённая Сила X) минимум — отрицательный.
function paramFloor(ability: EditorAbility, param: EditorAbilityParameter): number {
  if (ability.automatic) return param.freeValue;

  return param.min.base;
}

function canStepUp(ability: EditorAbility, param: EditorAbilityParameter): boolean {
  if (props.stepUpDisabledReason) return false;
  if (param.steps.length) {
    const index = param.steps.findIndex((step) => sameStep(step.value, param.value));

    return index >= 0 ? index < param.steps.length - 1 : paramValue(param) < paramMax(param);
  }
  if (param.freeValue > 0 && ability.automatic && paramValue(param) >= param.freeValue) {
    return paramValue(param) < paramMax(param);
  }
  const v = paramValue(param);

  return v <= 0 ? paramMin(param) <= paramMax(param) : v < paramMax(param);
}

function canStepDown(ability: EditorAbility, param: EditorAbilityParameter): boolean {
  if (param.steps.length) {
    const index = param.steps.findIndex((step) => sameStep(step.value, param.value));

    return index > 0;
  }

  return paramValue(param) > paramFloor(ability, param);
}

function sameStep(a: { base: number; size?: number }, b: { base: number; size?: number }): boolean {
  return a.base === b.base && (a.size ?? 0) === (b.size ?? 0);
}

function stepUp(ability: EditorAbility, param: EditorAbilityParameter): void {
  const v = paramValue(param);
  if (param.steps.length) {
    const index = param.steps.findIndex((step) => sameStep(step.value, param.value));
    const next = param.steps[index + 1];
    if (next) emit('set-parameter', ability.ruleCode, param.code, next.value);

    return;
  }
  // Отрицательное X: шаг вверх идёт к 0 и выше (не прыгает на первый положительный).
  const next = v < 0 ? Math.min(v + 1, paramMax(param)) : v <= 0 ? paramMin(param) : Math.min(v + 1, paramMax(param));
  emit('set-parameter', ability.ruleCode, param.code, next);
}

function stepDown(ability: EditorAbility, param: EditorAbilityParameter): void {
  const v = paramValue(param);
  if (param.steps.length) {
    const index = param.steps.findIndex((step) => sameStep(step.value, param.value));
    const prev = param.steps[index - 1];
    if (prev) emit('set-parameter', ability.ruleCode, param.code, prev.value);

    return;
  }
  const floor = paramFloor(ability, param);
  const next = v <= floor ? 0 : v - 1;
  emit('set-parameter', ability.ruleCode, param.code, next);
}

// Цена шага параметра: таблица цен по значению (parameter_table) или цена за единицу.
function stepPrice(param: EditorAbilityParameter, from: number, to: number): number {
  if (param.costs) {
    const fromCost = param.steps.find((step) => step.value.base === from)?.cost;
    const toCost = param.steps.find((step) => step.value.base === to)?.cost;

    return (toCost ?? param.costs[String(to)] ?? 0) - (fromCost ?? param.costs[String(from)] ?? 0);
  }

  return props.unitCost ?? param.perUnit;
}

function stepDownCost(param: EditorAbilityParameter): number {
  const index = param.steps.findIndex((step) => sameStep(step.value, param.value));
  if (index <= 0) return 0;

  return param.steps[index].cost - param.steps[index - 1].cost;
}

function stepUpCost(param: EditorAbilityParameter): number {
  const index = param.steps.findIndex((step) => sameStep(step.value, param.value));
  if (index >= 0 && param.steps[index + 1]) return param.steps[index + 1].cost - param.steps[index].cost;

  const value = paramValue(param);

  return stepPrice(param, value, value + 1);
}

function stepDownTitle(ability: EditorAbility, param: EditorAbilityParameter): string {
  const v = paramValue(param);
  if (param.steps.length) {
    const index = param.steps.findIndex((step) => sameStep(step.value, param.value));

    return index > 0 ? 'Уменьшить X' : '';
  }
  const floor = paramFloor(ability, param);
  if (v <= floor) return '';

  if (v > 0 && v <= paramMin(param)) return 'Снять способность';

  return v > 0 ? 'Уменьшить X' : 'Увеличить X';
}

function stepUpTitle(ability: EditorAbility, param: EditorAbilityParameter): string {
  const v = paramValue(param);
  if (param.steps.length) {
    const index = param.steps.findIndex((step) => sameStep(step.value, param.value));
    const next = param.steps[index + 1];
    if (!next) return '';
    const paid = next.cost - (param.steps[index]?.cost ?? 0);

    return `Уровень X=${new DimensionalNumber(next.value).toString()}: ${paid} ${zoneLabelOf()}`;
  }
  if (v > 0) {
    const paid = stepPrice(param, v, v + 1);
    if (param.freeValue > 0 && ability.automatic && v >= param.freeValue) {
      return `Докупка до X+1: ${paid} ${zoneLabelOf()}`;
    }

    return `Уровень X+1: ${paid} ${zoneLabelOf()}`;
  }

  if (v < 0) return `Увеличить X: ${stepPrice(param, v, v + 1)} ${zoneLabelOf()}`;

  if (param.costs) return `Взять: ${param.costs[String(paramMin(param))] ?? 0} ${zoneLabelOf()}`;

  return `Взять: ${paramMin(param) * (props.unitCost ?? param.perUnit)} ${zoneLabelOf()}`;
}

function levelChipLabel(ability: EditorAbility): string {
  if (isCatalogRow()) {
    return ability.instances.length > 0 ? `${ability.instances.length} экземпляров` : '';
  }
  if (isInstanceRow()) return `${displayLevel(ability)} из ${maxLevel(ability)}`;
  if (ability.multiple) return `${ability.instances.length} экземпляров`;
  if (ability.parameters.length > 1) {
    const used = ability.parameters.reduce((sum, param) => sum + paramValue(param), 0);

    return `пул ${used} из ${maxLevel(ability)}`;
  }
  const param = paramOf(ability);
  if (param) {
    if (param.steps.length) return `X = ${stepLabel(param)}`;

    return `X = ${paramValue(param)}`;
  }
  if (ability.gifted) return `уровень ${displayLevel(ability)}`;

  return `${displayLevel(ability)} из ${maxLevel(ability)}`;
}

/** Имя с потолком расы: «Сопротивление магии X» → «Сопротивление магии до 2». */
function displayName(ability: EditorAbility): string {
  const param = paramOf(ability);
  if (param?.cappedByRace) return parameterLimitName(ability.name, { [param.code]: param.max });

  return ability.name;
}

function turnResourceCode(): string {
  return (
    props.rules?.find((candidate) => {
      if (candidate.type !== 'resource') return false;
      const spec = candidate.spec as ResourceSpec | undefined;

      return spec?.auto_add === true;
    })?.code ?? ''
  );
}

function actionOdCostLabel(ability: EditorAbility): string | null {
  if (ability.type !== 'action') return null;

  const spec = props.rules?.find((rule) => rule.code === ability.ruleCode)?.spec as AbilitySpec | undefined;
  if (spec?.type !== 'action') return null;

  const costs = spec.action_components.filter(
    (component): component is Extract<(typeof spec.action_components)[number], { type: 'resource' }> =>
      component.type === 'resource' && turnResourceCode() !== '' && component.resource_code === turnResourceCode(),
  );
  if (costs.length === 0) return null;
  const resourceRule = props.rules?.find((rule) => rule.code === costs[0]?.resource_code && rule.type === 'resource');
  const resourceSpec = resourceRule?.spec as ResourceSpec | undefined;
  const isDimensional = resourceSpec?.is_dimensional ?? false;
  const formatAmount = (amount: (typeof costs)[number]['amount']): string => {
    if (typeof amount === 'number') return String(amount);
    if ('type' in amount) return 'макс. доступное';
    if (!isDimensional) return String(amount.base);

    return new DimensionalNumber(amount).toString();
  };
  if (costs.length === 1) {
    const amount = costs[0].amount;

    return `${formatAmount(amount)} ОД`;
  }

  let total = new DimensionalNumber({ base: 0, size: 0 });
  for (const cost of costs) {
    if (typeof cost.amount === 'object' && 'type' in cost.amount) return 'макс. доступное ОД';
    const amount =
      typeof cost.amount === 'number' || !isDimensional
        ? { base: typeof cost.amount === 'number' ? cost.amount : cost.amount.base, size: 0 }
        : cost.amount;
    total = total.add(new DimensionalNumber(amount));
  }

  return `${total.toString()} ОД`;
}

/** Подпись параметра: «авто N · до M» для расовой автоматической, «X = N · до M» для покупной. */
function paramLabel(ability: EditorAbility, param: EditorAbilityParameter): string {
  const value = paramValue(param);
  const display = param.steps.length ? stepLabel(param) : String(value);
  const base = `${param.label}: +${display}`;
  const suffix = param.cappedByRace ? ` · до ${paramMax(param)}` : '';
  if (param.freeValue > 0) return `авто ${param.freeValue}${suffix}`;

  return `${base}${suffix}`;
}

/** Строковое представление текущего шага табличной цены (размерное значение: 3↓, 5, 3↑). */
function stepLabel(param: EditorAbilityParameter): string {
  const current = param.steps.find((step) => sameStep(step.value, param.value));
  if (current) return new DimensionalNumber(current.value).toString();

  return String(paramValue(param));
}
</script>

<template>
  <ExpandableItem v-model="open" class="ability-row" :class="{ 'chosen-ability': isChosen(ability) }">
    <template #title>
      <div class="d-flex align-center ga-2 w-100">
        <LightButton
          class="ability-row__slider-btn"
          title="Открыть правило"
          aria-label="Открыть правило"
          @click.stop="openRule(ability.ruleCode)"
        >
          <i class="mdi mdi-open-in-new" aria-hidden="true" />
        </LightButton>
        <span class="font-weight-medium">{{ displayName(ability) }}</span>
        <LightChip v-if="isInstanceRow()">{{ ability.domain || 'Домен не выбран' }}</LightChip>
        <LightChip v-if="isSinglePathCard(ability) && displayLevel(ability) > 0">
          {{ ability.domain || 'Путь не выбран' }}
        </LightChip>
        <LightChip v-if="typeLabel(ability)">{{ typeLabel(ability) }}</LightChip>
        <LightChip v-if="actionOdCostLabel(ability)">{{ actionOdCostLabel(ability) }}</LightChip>
        <LightChip v-if="ability.racial" color="primary">расовая</LightChip>
        <LightChip v-if="ability.automatic" color="secondary">авто</LightChip>
        <LightChip v-if="ability.gifted" color="secondary">дар</LightChip>
        <LightChip v-if="ability.multiple && !isCatalogRow() && !isInstanceRow()" variant="outlined">
          множественный
        </LightChip>
        <LightChip v-if="!isCatalogRow()" variant="outlined">{{ spentOf(ability) }} {{ zoneLabelOf() }}</LightChip>

        <div class="ability-row__spacer" />
        <LightChip v-if="zoneOf(ability) && levelChipLabel(ability)">{{ levelChipLabel(ability) }}</LightChip>
        <LightChip
          v-if="props.surchargeAmount && props.surchargeAmount > 0"
          color="warning"
          title="Доплата за общую черту (3-я и последующие)"
        >
          +{{ props.surchargeAmount }} {{ zoneLabelOf() }}
        </LightChip>
        <div
          v-if="
            !ability.derived &&
            (costKind(ability) === 'parameter' || costKind(ability) === 'parameter_table') &&
            ability.parameters.length <= 1
          "
          class="d-flex align-center ga-1"
        >
          <template v-if="paramOf(ability)">
            <LightButton
              :disabled="!canStepDown(ability, paramOf(ability)!)"
              :title="stepDownTitle(ability, paramOf(ability)!)"
              @click.stop="stepDown(ability, paramOf(ability)!)"
            >
              <i class="mdi mdi-minus" aria-hidden="true" />
            </LightButton>
            <span class="text-caption text-medium-emphasis">
              {{ paramLabel(ability, paramOf(ability)!) }}
            </span>
            <v-tooltip :disabled="!props.stepUpDisabledReason" location="top" max-width="360">
              <template #activator="{ props: tipProps }">
                <span v-bind="tipProps">
                  <LightButton
                    :disabled="!canStepUp(ability, paramOf(ability)!)"
                    :title="props.stepUpDisabledReason ?? stepUpTitle(ability, paramOf(ability)!)"
                    @click.stop="stepUp(ability, paramOf(ability)!)"
                  >
                    <i class="mdi mdi-plus" aria-hidden="true" />
                  </LightButton>
                </span>
              </template>
              {{ props.stepUpDisabledReason }}
            </v-tooltip>
          </template>
          <span v-else class="text-caption text-medium-emphasis">—</span>
        </div>
        <div
          v-else-if="!ability.derived && !ability.multiple && !isSpellCatalogRow() && costKind(ability) === 'array'"
          class="d-flex align-center ga-1"
        >
          <v-tooltip
            v-for="(cost, index) in zoneOf(ability)!.levelCosts"
            :key="index"
            :disabled="chipEnabled(ability, index + 1)"
            location="top"
            max-width="360"
          >
            <template #activator="{ props: tipProps }">
              <span v-bind="tipProps">
                <LightButton
                  :active="index + 1 === displayLevel(ability)"
                  :disabled="!chipEnabled(ability, index + 1)"
                  :title="chipBlockedReason(ability, index + 1) ?? `${index + 1} уровень: ${cost} ${zoneLabelOf()}`"
                  @click.stop="setArrayLevel(ability, index + 1)"
                >
                  {{ cost }} {{ zoneLabelOf() }}
                </LightButton>
              </span>
            </template>
            {{ chipBlockedReason(ability, index + 1) }}
          </v-tooltip>
        </div>
        <div v-else-if="isSpellCatalogRow() && !ability.derived" class="d-flex align-center ga-1">
          <LightButton
            v-if="isSinglePathCard(ability) && ability.level > 0"
            :title="`Забыть карточку пути «${ability.domain ?? ''}»`"
            @click.stop="emit('set-level', ability.ruleCode, 0)"
          >
            <i class="mdi mdi-close" aria-hidden="true" /> Забыть
          </LightButton>
          <v-tooltip v-else :disabled="canLearnSpell()" location="top" max-width="360">
            <template #activator="{ props: tipProps }">
              <span v-bind="tipProps">
                <LightButton
                  :disabled="!canLearnSpell()"
                  :title="spellLearnBlockedReason(ability) ?? 'Изучить заклинание'"
                  @click.stop="learnSpell"
                >
                  <i class="mdi mdi-plus" aria-hidden="true" /> {{ nextAddCost(ability) }} {{ zoneLabelOf() }}
                </LightButton>
              </span>
            </template>
            {{ spellLearnBlockedReason(ability) }}
          </v-tooltip>
        </div>
        <div v-else-if="isInstanceRow() && rowInstance" class="d-flex align-center ga-1">
          <LightButton
            :disabled="!canLowerInstance(rowInstance)"
            title="Понизить уровень"
            @click.stop="setInstanceLevel(rowInstance, rowInstance.level - 1)"
          >
            <i class="mdi mdi-minus" aria-hidden="true" />
          </LightButton>
          <LightButton
            :disabled="!canRaiseInstance(ability, rowInstance)"
            :title="
              instanceBlockedReason(rowInstance) ??
              `Уровень ${rowInstance.level + 1}: ${instanceNextCost(ability, rowInstance)} ${zoneLabelOf()}`
            "
            @click.stop="setInstanceLevel(rowInstance, rowInstance.level + 1)"
          >
            <i class="mdi mdi-plus" aria-hidden="true" /> {{ instanceNextCost(ability, rowInstance) }}
            {{ zoneLabelOf() }}
          </LightButton>
          <LightButton
            class="ability-row__slider-btn"
            :disabled="props.ability.instances[0]?.bound === true"
            :title="
              props.ability.instances[0]?.bound ? 'Снимается вместе с навыком, который дал слот' : 'Забыть экземпляр'
            "
            aria-label="Забыть экземпляр"
            @click.stop="forgetSpellInstance"
          >
            <i class="mdi mdi-close" aria-hidden="true" />
          </LightButton>
        </div>
        <div
          v-else-if="!ability.derived && !ability.multiple && costKind(ability) === 'progression'"
          class="d-flex align-center ga-1"
        >
          <LightButton
            :disabled="ability.automatic || ability.level === 0"
            :title="ability.automatic ? 'Автоматическая способность' : 'Снять уровень'"
            @click.stop="emit('set-level', ability.ruleCode, ability.level - 1)"
          >
            {{ prevLevelCost(ability) ?? 0 }} {{ zoneLabelOf() }} · <i class="mdi mdi-minus" aria-hidden="true" />
          </LightButton>
          <v-tooltip :disabled="canRaise(ability)" location="top" max-width="360">
            <template #activator="{ props: tipProps }">
              <span v-bind="tipProps">
                <LightButton
                  :disabled="ability.automatic || !canRaise(ability)"
                  :title="
                    canRaise(ability)
                      ? nextLevelCost(ability) !== null
                        ? `Уровень ${ability.level + 1}: ${nextLevelCost(ability)} ${zoneLabelOf()}`
                        : undefined
                      : (purchaseBlockedReason(ability) ?? undefined)
                  "
                  @click.stop="emit('set-level', ability.ruleCode, ability.level + 1)"
                >
                  <i class="mdi mdi-plus" aria-hidden="true" /> {{ nextLevelCost(ability) ?? 0 }} {{ zoneLabelOf() }}
                </LightButton>
              </span>
            </template>
            {{ purchaseBlockedReason(ability) }}
          </v-tooltip>
        </div>
      </div>
    </template>

    <div class="ability-row__body">
      <EditorSpellParams v-if="spellParams" :params="spellParams" />
      <DescriptionHtml
        v-if="ability.description"
        :html="ability.description"
        class="text-body-2 body-description"
        @open-rule="openRule"
      />
      <p v-else class="text-body-2 body-description">—</p>
      <div v-if="ability.parameters.length > 1" class="d-flex flex-column ga-1 mb-2">
        <div v-for="param in ability.parameters" :key="param.code" class="d-flex align-center ga-1 flex-wrap">
          <span class="text-body-2">{{ paramLabel(ability, param) }}</span>
          <div class="d-flex align-center ga-1">
            <LightButton
              :disabled="!canStepDown(ability, param)"
              :title="stepDownTitle(ability, param)"
              @click.stop="stepDown(ability, param)"
            >
              − {{ stepDownCost(param) }} {{ zoneLabelOf() }}
            </LightButton>
            <LightButton
              :disabled="!canStepUp(ability, param)"
              :title="props.stepUpDisabledReason ?? stepUpTitle(ability, param)"
              @click.stop="stepUp(ability, param)"
            >
              + {{ stepUpCost(param) }} {{ zoneLabelOf() }}
            </LightButton>
          </div>
          <span v-if="param.description" class="text-caption text-medium-emphasis">{{ param.description }}</span>
        </div>
      </div>
      <div
        v-if="!ability.multiple && ability.levels.some((level) => !level.met)"
        class="text-caption text-medium-emphasis mb-1"
        :title="unmetLevelOf(ability)?.reason ?? ''"
      >
        <span>Требования:</span>
        <span class="ml-1">{{ unmetLevelOf(ability)?.reason }}</span>
        <v-btn
          v-if="requirementLinks"
          size="x-small"
          variant="text"
          class="ml-1"
          @click.stop="showRequirementChain(ability)"
        >
          Цепочка
        </v-btn>
      </div>
      <div v-else-if="studyPathNotice(ability)" class="text-caption text-medium-emphasis mb-1">
        <span>Изучение:</span>
        <span class="ml-1">{{ studyPathNotice(ability) }}</span>
      </div>
      <div
        v-if="!ability.multiple && ability.domainRef && ability.domainRef !== 'magic-path' && displayLevel(ability) > 0"
        class="ability-row__domain"
      >
        <v-combobox
          :model-value="ability.domain ?? ''"
          :items="domainNames"
          :label="domainBaseLabel(ability)"
          class="ability-instance__field"
          density="compact"
          hide-details
          hide-no-data
          clearable
          placeholder="Выберите тип проверки общения"
          @update:model-value="onDomainEdit"
        />
      </div>
      <div v-if="ability.type === 'process' && ability.processSteps.length" class="body-steps">
        <div class="text-subtitle-2 mb-1">Шаги</div>
        <ol>
          <li v-for="step in ability.processSteps" :key="step.code">
            <div class="d-flex align-center ga-1">
              <span class="font-weight-medium">{{ step.name }}</span>
              <span v-if="step.costs.length" class="text-caption text-medium-emphasis">
                · {{ step.costs.map((cost) => stepCostLabel(cost)).join(', ') }}
              </span>
            </div>
            <p class="text-body-2 body-step-description">{{ step.description }}</p>
          </li>
        </ol>
      </div>
      <div v-if="ability.multiple && open && isCatalogRow() && !isSpellCatalogRow()" class="ability-row__instances">
        <div class="ability-instance ability-instance--add">
          <template v-if="ability.knowledge">
            <v-select
              v-model="pendingKnowledgeField"
              :items="knowledgeFieldItems"
              label="Тип знания"
              class="ability-instance__field"
              density="compact"
              hide-details
            />
            <v-combobox
              v-model="pendingKnowledgeSlot"
              :items="knowledgeSlotNames"
              :label="knowledgeSlotLabel"
              class="ability-instance__field"
              density="compact"
              hide-details
              hide-no-data
              clearable
              placeholder="Справочник или свой текст"
            />
          </template>
          <v-combobox
            v-else
            v-model="pendingDomain"
            :items="domainNames"
            :label="domainBaseLabel(ability)"
            class="ability-instance__field"
            density="compact"
            hide-details
            hide-no-data
            clearable
            placeholder="Новый домен: из справочника или свой текст"
          />
          <LightButton :disabled="!canAddInstance()" title="Добавить экземпляр" @click.stop="addInstance">
            <i class="mdi mdi-plus" aria-hidden="true" /> {{ nextAddCost(ability) }} {{ zoneLabelOf() }}
          </LightButton>
        </div>
      </div>
      <div v-if="ability.keywordIds.length" class="d-flex align-center ga-2 flex-wrap body-keywords">
        <span class="text-caption text-medium-emphasis">Признаки:</span>
        <LightChip v-for="keywordId in ability.keywordIds" :key="keywordId" variant="outlined">
          {{ keywordName(ability, keywordId) }}
        </LightChip>
      </div>
      <!-- Вложенные способности-«Улучшения» (дерево внутри тела родителя). -->
      <slot name="nested" />
    </div>
    <EditorSpellPathDialog v-model="pathDialogOpen" :options="unusedSpellPaths" @select="onSpellPathSelect" />
  </ExpandableItem>
</template>

<style scoped>
/* Лёгкий бордер по всем сторонам каждого итема списка. */
.ability-row {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

/* Шапка строки: минимальная высота, отступы как у прежней панели. */
:deep(.expandable-item__trigger) {
  min-height: 48px;
  padding: 0 16px;
}

/* Выбранная способность — еле заметная бледно-голубая заливка из темы (primaryLight). */
.chosen-ability {
  background-color: rgb(var(--v-theme-primaryLight));
}

/* Тело: отступы под контент. */
.ability-row__body {
  padding: 8px 16px 16px;
}

/* Спейсер, выталкивающий кнопки цен вправо. */
.ability-row__spacer {
  flex: 1 1 auto;
}

/* Признаки — внизу тела, отделены лёгким верхним бордером. */
.body-keywords {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

/* Компактная кнопка-иконка слева от названия (без боковых полей). */
.ability-row__slider-btn {
  min-width: 24px;
  padding: 0 4px;
}

/* Шаги процесса — отдельный блок между описанием и признаками. */
.body-steps {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.body-steps ol {
  margin: 0;
  padding-left: 20px;
}

.body-steps p {
  margin: 0 0 8px;
}

/* Переносы строк внутри описаний (текс моков содержит \n для абзацев). */
.body-description,
.body-step-description {
  white-space: pre-line;
}

/* Блок экземпляров множественного навыка: отделён от описания лёгким верхним бордером. */
.ability-row__instances {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  display: flex;
  flex-direction: column;
  gap: 8px;
}

/* Домен одиночной способности (domain_ref без multiple): поле выбора между описанием и признаками. */
.ability-row__domain {
  margin-top: 12px;
  max-width: 420px;
}

/* Экземпляр: колонка из строки управления и заметки о требованиях. */
.ability-instance {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

/* Строка управления экземпляра: домен (поле) + уровень + кнопки на одной линии. */
.ability-instance__controls {
  display: flex;
  align-items: flex-end;
  gap: 8px;
}

/* Кнопки и чип уровня экземпляра — в высоту компактного комбобокса домена. */
.ability-instance__controls :deep(.light-btn),
.ability-instance__controls :deep(.light-chip) {
  height: 40px;
}

/* Поле домена (VCombobox) — занимает свободное место, прижимает кнопки вправо. */
.ability-instance__field {
  flex: 1 1 auto;
  min-width: 0;
}

/* Заметка о невыполненных требованиях следующего уровня экземпляра. */
.ability-instance__note {
  padding-left: 2px;
}

/* Форма добавления нового экземпляра — строка «поле + кнопка» в пунктирной рамке. */
.ability-instance--add {
  display: flex;
  flex-direction: row;
  align-items: flex-end;
  gap: 8px;
  padding: 8px;
  border: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
}

.ability-instance--add :deep(.light-btn) {
  height: 40px;
}
</style>
