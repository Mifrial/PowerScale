<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, onUnmounted, ref, watch } from 'vue';
import { useChatChannel } from '@/modules/Messages/Chat/init';
import { useCombatChatThread } from '@/modules/Roleplay/Game/Composables/useCombatChatThread';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import {
  rollInitiative,
  orderInitiative,
  rollPoolDefaults,
  formatInitiativeOrderMessage,
} from '@/modules/Roleplay/Game/Utils/initiativeRoll';
import type { InitiativeRollMethod } from '@/modules/Roleplay/Game/Utils/initiativeRoll';
import { initiativeCharacteristics } from '@/modules/Roleplay/Game/Utils/initiativeCharacteristic';
import type { InitiativeCharacteristicView } from '@/modules/Roleplay/Game/Utils/initiativeCharacteristic';
import { ROLL_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ATTACHMENT_TYPE';
import { ROLL_DICE_COUNT_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_DICE_COUNT_MAX';
import { ROLL_DICE_COUNT_MIN } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_DICE_COUNT_MIN';
import { ROLL_EFFICIENCY_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_EFFICIENCY_MAX';
import { ROLL_EFFICIENCY_MIN } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_EFFICIENCY_MIN';
import { ROLL_ADV_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ADV_MAX';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import type { GameInitiativeParticipant } from '@/modules/Roleplay/Game/Dto/GameInitiative';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { GameParticipantCandidate } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidate';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameInitiative } from '@/modules/Roleplay/Game/Dto/GameInitiative';
import type { GameInitiativeRoll } from '@/modules/Roleplay/Game/Dto/GameInitiativeRoll';
import { combatChatSendService } from '@/modules/Roleplay/Game/Service/Instance/combatChatSendService';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gameInitiativeSpecService } from '@/modules/Roleplay/Game/Service/Instance/gameInitiativeSpecService';
import { gameInitiativeLaunchService } from '@/modules/Roleplay/Game/Service/Instance/gameInitiativeLaunchService';
import { initiativeCandidateService } from '@/modules/Roleplay/Game/Service/Instance/initiativeCandidateService';
import { gameInitiativeSheetPreviewService } from '@/modules/Roleplay/Game/Service/Instance/gameInitiativeSheetPreviewService';
import { characterHttpViewService } from '@/modules/Roleplay/Character/init';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import { bestiaryPickerSources } from '@/modules/Roleplay/Game/Utils/bestiaryPickerSources';

/** Динамический импорт: Game не тянет Component бестиария статически. */
const BestiaryPicker = defineAsyncComponent(() => import('@/modules/Roleplay/Bestiary/Component/BestiaryPicker.vue'));
/** Динамический импорт: слайдер НПС живёт рядом с вкладкой НПС. */
const NpcSelectSlider = defineAsyncComponent(
  () => import('@/modules/Roleplay/Game/Component/Detail/NpcSelectSlider.vue'),
);

/**
 * Окно проверки на инициативу (ТР §8 «Чат игры»): выбор участников (персонажи + НПС),
 * способ определения значения (характеристика / свободный бросок / фиксированное значение),
 * «Бросить инициативу» → порядок по убыванию, тай-брейк случайно; результаты — в чат,
 * шкала активируется на первом по инициативе.
 *
 * В режиме `join` то же окно добавляет участников в идущий бой: уже стоящие в шкале
 * скрыты, сервер сохраняет их места и бросает только новых.
 */
const props = defineProps<{
  open: boolean;
  gameId: number;
  spaceId: number;
  rules: Rule[];
  /** Механики ревизии (для бросков инициативы через RollEngine). */
  mechanics: Mechanic[];
  chatId: number | null;
  ensureSession?: (participantKeys?: CombatEntityKey[]) => Promise<void>;
  cachedProjections?: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  characters: GameCharacterMembership[];
  npcs: GameNpc[];
  sessionRunning: boolean;
  /** Кого отметить при открытии: состав сцены при старте боя или новые участники. */
  preselectKeys?: CombatEntityKey[] | null;
  /** Текущая сцена: бой привязывается к ней, сервер сам синхронизирует фигуры. */
  sceneId?: number | null;
  /** `join` — добавление в уже идущую шкалу, `start` — новый бой. */
  mode?: 'start' | 'join';
  /** Идущая шкала: её участники не выбираются и не бросают повторно. */
  joinScale?: GameInitiative | null;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  saved: [projections: GameRuntimeEntityProjection[], scale?: GameInitiative];
}>();

const chatStore = useChatChannel();
const combatThread = useCombatChatThread(() => props.gameId);
const sendChat = combatChatSendService.sendCombatChat(props.gameId);

interface DialogEntry {
  participant: GameInitiativeParticipant;
  version: CharacterVersion | null;
  method: InitiativeRollMethod;
  characteristicCode: string;
  modifier: number;
  /** characteristic/free: преимущества (>0) / помехи (<0). */
  adv: number;
  fixedValue: number | null;
  /** Свободный бросок: значения вводит ГМ (дефолты — из правила «Бросок» ревизии; грани — d6). */
  freeDiceCount: number;
  freeEfficiency: number;
  characteristicValues: Map<string, InitiativeCharacteristicView>;
  characteristicsReady: boolean;
}

interface CandidateOption {
  participant: GameInitiativeParticipant;
  version: CharacterVersion | null;
}

const entries = ref<DialogEntry[]>([]);
const selectedIds = ref<string[]>([]);
const candidateSummaries = ref<GameParticipantCandidate[]>([]);
const candidateQuery = ref('');
const candidateNextCursor = ref<string | null>(null);
const candidateLoading = ref(false);
const candidateError = ref<string | null>(null);
const runtimeProjections = new Map<CombatEntityKey, GameRuntimeEntityProjection>();
const phpSheets = new Map<CombatEntityKey, Record<string, unknown>>();
const projectionLoading = new Set<CombatEntityKey>();
const projectionLoadingCount = ref(0);
const searchSequence = ref(0);
let searchTimer: ReturnType<typeof setTimeout> | null = null;
let projectionRequest: Promise<void> | null = null;
const rolling = ref(false);
const error = ref<string | null>(null);
const pickerOpen = ref(false);
const pickerSources = ref<BestiaryPackPickerSource[]>([]);
const npcSelectOpen = ref(false);

async function loadPacks(): Promise<void> {
  try {
    pickerSources.value = bestiaryPickerSources(await getGameApi().getBestiaryPacks(props.gameId));
  } catch {
    pickerSources.value = [];
  }
}

async function openPicker(): Promise<void> {
  await loadPacks();
  pickerOpen.value = true;
}

async function spawnFromBestiary(data: SpawnBestiaryData): Promise<SpawnBestiaryResult> {
  return getGameApi().spawnBestiary(props.gameId, data);
}

async function onCreaturesSpawned(): Promise<void> {
  pickerOpen.value = false;
  await loadCandidates(candidateQuery.value);
}

function onNpcsSelected(candidates: GameParticipantCandidate[]): void {
  const existing = new Set(existingKeys.value);
  for (const candidate of candidates) {
    if (existing.has(candidate.entityKey)) continue;
    if (!candidateSummaries.value.some((item) => item.entityKey === candidate.entityKey)) {
      candidateSummaries.value = [...candidateSummaries.value, candidate];
    }
    if (!selectedIds.value.includes(candidate.entityKey)) {
      selectedIds.value = [...selectedIds.value, candidate.entityKey];
    }
    addEntry(candidate.entityKey);
  }
  if (candidates.length > 0) void hydrateSelectedEntries();
}

const poolDefaults = computed(() => rollPoolDefaults(props.rules));
const defaultCharacteristicCode = computed(() => gameInitiativeSpecService.defaultCharacteristicCode(props.rules));
const isJoin = computed(() => props.mode === 'join');
const existingKeys = computed<CombatEntityKey[]>(() =>
  (props.joinScale?.participants ?? []).map((participant) => participant.id as CombatEntityKey),
);

const candidates = computed<CandidateOption[]>(() =>
  candidateSummaries.value.map((candidate) => {
    const projection = runtimeProjections.get(candidate.entityKey);

    return {
      participant: {
        id: candidate.entityKey,
        name: candidate.name,
        kind: candidate.kind,
        entityId: candidate.id,
      },
      version: projection?.projectionLevel === 'full' ? projection.version : null,
    };
  }),
);

/**
 * Автокомплит — только персонажи; НПС выбираются отдельным слайдером.
 *
 * Уже выбранные НПС остаются в items, иначе чипы показывают сырой ключ
 * `npc:1` вместо имени.
 */
const candidateSelectItems = computed(() => {
  const existing = new Set(existingKeys.value);

  return candidates.value
    .filter(
      (candidate) =>
        !existing.has(candidate.participant.id as CombatEntityKey) &&
        (candidate.participant.kind === 'character' || selectedIds.value.includes(candidate.participant.id)),
    )
    .map((candidate) => ({
      value: candidate.participant.id,
      title: candidate.participant.name,
      kind: candidate.participant.kind,
    }));
});

watch(
  () => props.open,
  (open) => {
    if (open) {
      reset();
      void loadCandidates('');
    }
  },
);
onUnmounted(() => {
  if (searchTimer) clearTimeout(searchTimer);
});

/**
 * По умолчанию только допущенные персонажи. НПС ищутся в автокомплите и не отмечаются сами.
 * При добавлении в идущий бой ничего не отмечаем без явного предзаполнения.
 */
function defaultSelectedIds(): string[] {
  const existing = new Set(existingKeys.value);
  const preselected = (props.preselectKeys ?? []).filter((key) => !existing.has(key));
  if (preselected.length > 0) return preselected;
  if (isJoin.value) return [];

  return candidateSummaries.value
    .filter((candidate) => candidate.kind === 'character')
    .map((candidate) => candidate.entityKey);
}

/**
 * Предзаполненный состав приходит и НПС, которых автокомплит не перечисляет:
 * без кандидата строка броска для них не создастся.
 */
function seedPreselectedCandidates(): void {
  const existing = new Set(existingKeys.value);
  const seeded = initiativeCandidateService.preselected(
    (props.preselectKeys ?? []).filter((key) => !existing.has(key)),
    props.characters,
    props.npcs,
  );
  for (const candidate of seeded) {
    if (!candidateSummaries.value.some((item) => item.entityKey === candidate.entityKey)) {
      candidateSummaries.value = [...candidateSummaries.value, candidate];
    }
  }
}

function reset(): void {
  entries.value = [];
  selectedIds.value = [];
  candidateSummaries.value = [];
  candidateQuery.value = '';
  candidateNextCursor.value = null;
  candidateLoading.value = false;
  candidateError.value = null;
  runtimeProjections.clear();
  phpSheets.clear();
  for (const [entityKey, projection] of Object.entries(props.cachedProjections ?? {})) {
    if (projection.projectionLevel === 'full') {
      runtimeProjections.set(entityKey as CombatEntityKey, projection);
    }
  }
  projectionLoading.clear();
  projectionLoadingCount.value = 0;
  if (searchTimer) {
    clearTimeout(searchTimer);
    searchTimer = null;
  }
  rolling.value = false;
  error.value = null;
}

function candidateOf(id: string): CandidateOption | null {
  return candidates.value.find((candidate) => candidate.participant.id === id) ?? null;
}

function characterRosterCandidates(): GameParticipantCandidate[] {
  return props.characters
    .filter((membership) => membership.membershipStatus !== 'left')
    .map((membership) => ({
      entityKey: `character:${membership.characterId}` as CombatEntityKey,
      kind: 'character' as const,
      id: membership.characterId,
      name: membership.characterName,
      status: 'active' as const,
      availability: 'admissible' as const,
    }));
}

async function phpRosterCandidates(query: string): Promise<GameParticipantCandidate[]> {
  const needle = query.trim().toLocaleLowerCase();
  const existing = new Set(existingKeys.value);

  return characterRosterCandidates().filter(
    (candidate) =>
      !existing.has(candidate.entityKey) && (needle === '' || candidate.name.toLocaleLowerCase().includes(needle)),
  );
}

async function loadCandidates(query: string, append = false): Promise<void> {
  const sequence = searchSequence.value + 1;
  searchSequence.value = sequence;
  candidateLoading.value = true;
  candidateError.value = null;
  try {
    const result = gamePhpMode.isEnabled()
      ? {
          items: await phpRosterCandidates(query),
          nextCursor: null as string | null,
        }
      : await getGameApi().getParticipantCandidates({
          gameId: props.gameId,
          query,
          cursor: append ? (candidateNextCursor.value ?? undefined) : undefined,
          limit: 50,
        });
    if (searchSequence.value !== sequence) return;
    const selectedKeys = new Set(selectedIds.value);
    const next = append
      ? [...candidateSummaries.value]
      : candidateSummaries.value.filter((candidate) => selectedKeys.has(candidate.entityKey));
    for (const candidate of result.items) {
      if (!next.some((item) => item.entityKey === candidate.entityKey)) next.push(candidate);
    }
    candidateSummaries.value = next;
    candidateNextCursor.value = result.nextCursor;
    if (!append && entries.value.length === 0) {
      selectedIds.value = defaultSelectedIds();
      seedPreselectedCandidates();
      await nextTick();
      await hydrateSelectedEntries();
    }
  } catch (caught) {
    if (searchSequence.value === sequence) {
      candidateError.value = caught instanceof Error ? caught.message : 'Не удалось загрузить участников';
    }
  } finally {
    if (searchSequence.value === sequence) candidateLoading.value = false;
  }
}

function onCandidateQueryChange(query: string): void {
  candidateQuery.value = query;
  if (searchTimer) clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    void loadCandidates(query);
  }, 250);
}

function onCandidateMenuChange(isOpen: boolean): void {
  if (!isOpen) void hydrateSelectedEntries();
}

function addEntry(id: string): void {
  if (existingKeys.value.includes(id as CombatEntityKey)) return;
  const candidate = candidateOf(id);
  if (!candidate || entries.value.some((entry) => entry.participant.id === id)) return;
  const projection = runtimeProjections.get(id as CombatEntityKey);
  const version = phpSheetVersion(projection) ?? candidate.version;
  const hasSheet = version !== null;
  const entry: DialogEntry = {
    participant: { ...candidate.participant },
    version,
    method: hasSheet ? 'characteristic' : 'free',
    characteristicCode: '',
    modifier: 0,
    adv: 0,
    fixedValue: null,
    freeDiceCount: poolDefaults.value.freeDiceCount,
    freeEfficiency: poolDefaults.value.efficiency,
    characteristicValues: new Map(),
    characteristicsReady: !hasSheet,
  };
  entries.value.push(entry);
  if (hasSheet) {
    // Мутации должны идти через прокси из reactive-массива, иначе Vue не увидит загрузку листа.
    const stored = entries.value.find((item) => item.participant.id === id);
    if (stored) void applyPhpSheetToEntry(stored);
  }
}

function removeEntry(id: string): void {
  selectedIds.value = selectedIds.value.filter((value) => value !== id);
}

// Синхронизация: мультиселект меняет selectedIds — блоки конфига строятся из entries.
watch(selectedIds, (ids) => {
  const idSet = new Set(ids);
  const kept = entries.value.filter((entry) => idSet.has(entry.participant.id));
  if (kept.length !== entries.value.length) entries.value = kept;
  for (const id of ids) {
    if (!kept.some((entry) => entry.participant.id === id)) addEntry(id);
  }
});

async function hydrateSelectedEntries(): Promise<void> {
  if (projectionRequest) {
    await projectionRequest;

    return;
  }
  const requestedKeys = selectedIds.value.filter((id): id is CombatEntityKey => id.includes(':'));
  const missingKeys = requestedKeys.filter((key) => !projectionLoading.has(key) && needsSheetHydration(key));
  if (missingKeys.length === 0) return;

  for (const key of missingKeys) projectionLoading.add(key);
  projectionLoadingCount.value = missingKeys.length;
  error.value = null;
  projectionRequest = (async () => {
    try {
      if (gamePhpMode.isEnabled()) {
        await hydratePhpSheets(missingKeys);
      } else {
        const result = await getGameApi().getRuntimeEntities(props.gameId, {
          entityKeys: missingKeys,
          projectionLevel: 'full',
        });
        for (const projection of result.projections) {
          runtimeProjections.set(projection.entityKey, projection);
          const entry = entries.value.find((candidate) => candidate.participant.id === projection.entityKey);
          if (!entry) continue;
          entry.version = projection.version;
          entry.characteristicsReady = projection.version === null;
          if (projection.version !== null) {
            entry.method = 'characteristic';
            await ensureCharacteristics(entry);
          }
        }
        if (result.missingEntityKeys.length > 0) {
          const missingNames = result.missingEntityKeys
            .map((key) => candidateSummaries.value.find((candidate) => candidate.entityKey === key)?.name ?? key)
            .join(', ');
          error.value = `Не удалось загрузить листы: ${missingNames}`;
        }
      }
    } catch (caught) {
      error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить выбранные листы';
    } finally {
      for (const key of missingKeys) projectionLoading.delete(key);
      projectionLoadingCount.value = 0;
    }
  })();
  try {
    await projectionRequest;
  } finally {
    projectionRequest = null;
  }
}

function isProjectionLoading(entry: DialogEntry): boolean {
  return projectionLoading.has(entry.participant.id as CombatEntityKey);
}

function needsSheetHydration(key: CombatEntityKey): boolean {
  const projection = runtimeProjections.get(key);
  if (projection?.projectionLevel !== 'full') return true;
  if (!gamePhpMode.isEnabled()) return false;

  return phpSheetVersion(projection) === null;
}

function phpSheetVersion(projection: GameRuntimeEntityProjection | undefined): CharacterVersion | null {
  const version = projection?.version ?? null;
  if (version === null || version.characteristicPurchases === undefined) return null;

  return version;
}

async function hydratePhpSheets(keys: CombatEntityKey[]): Promise<void> {
  const pack = await getGameApi().getSheets({
    gameId: props.gameId,
    keys: keys.map((key) => {
      const parsed = combatCardModelService.parseCombatEntityKey(key);

      return { type: parsed.kind, id: parsed.id };
    }),
  });
  for (const sheet of pack.sheets) {
    const key = `${sheet.type}:${sheet.id}` as CombatEntityKey;
    const version = characterHttpViewService.versionOf({
      name: sheet.name,
      spaceCode: '',
      rulesRevision: sheet.rulesRevision ?? 0,
      choices: sheet.choices,
      sheet: sheet.sheet,
    });
    phpSheets.set(key, sheet.sheet);
    runtimeProjections.set(key, {
      entityKey: key,
      kind: sheet.type,
      id: sheet.id,
      actualVersion: sheet.actualVersion,
      actualSpaceCode: null,
      actualRulesRevision: sheet.rulesRevision ?? null,
      source: sheet.type === 'npc' ? 'npcActual' : 'characterActual',
      summary: { name: sheet.name, shortDescription: null },
      projectionLevel: 'full',
      version,
      visibleSections: [],
    });
  }
  if (pack.missing.length > 0) {
    const missingNames = pack.missing
      .map((row) => {
        const key = `${row.type}:${row.id}`;

        return candidateSummaries.value.find((candidate) => candidate.entityKey === key)?.name ?? key;
      })
      .join(', ');
    error.value = `Не удалось загрузить листы: ${missingNames}`;
  }
  const loadedKeys = new Set(pack.sheets.map((sheet) => `${sheet.type}:${sheet.id}`));
  for (const entry of entries.value) {
    if (loadedKeys.has(entry.participant.id)) {
      await applyPhpSheetToEntry(entry);
    }
  }
}

async function applyPhpSheetToEntry(entry: DialogEntry): Promise<void> {
  const key = entry.participant.id as CombatEntityKey;
  const version = phpSheetVersion(runtimeProjections.get(key)) ?? entry.version;
  if (version === null) return;
  entry.version = version;
  entry.characteristicsReady = false;
  await ensureCharacteristics(entry);
  if (entry.characteristicValues.size === 0) {
    const sheet = phpSheets.get(key);
    if (sheet) {
      entry.characteristicValues = gameInitiativeSheetPreviewService.viewsOf(sheet, props.rules);
    }
  }
  pickCharacteristicCode(entry);
  entry.method = entry.characteristicValues.size > 0 ? 'characteristic' : 'free';
}

async function ensureCharacteristics(entry: DialogEntry): Promise<void> {
  if (!entry.version || entry.characteristicsReady) return;
  try {
    const map = await initiativeCharacteristics(entry.version, props.spaceId, props.rules);
    entry.characteristicValues = map;
  } catch {
    entry.characteristicValues = new Map();
  } finally {
    entry.characteristicsReady = true;
  }
}

function pickCharacteristicCode(entry: DialogEntry): void {
  const def = defaultCharacteristicCode.value;
  if (def !== '' && entry.characteristicValues.has(def)) {
    entry.characteristicCode = def;

    return;
  }
  if (entry.characteristicCode !== '' && entry.characteristicValues.has(entry.characteristicCode)) return;
  entry.characteristicCode = entry.characteristicValues.keys().next().value ?? '';
}

function valueLabel(view: InitiativeCharacteristicView | undefined): string {
  return view ? new DimensionalNumber(view.value).toString() : '';
}

function characteristicItems(entry: DialogEntry): { code: string; name: string; valueLabel: string }[] {
  return [...entry.characteristicValues.values()].map((view) => ({
    code: view.code,
    name: view.name,
    valueLabel: valueLabel(view),
  }));
}

/** Методы для участника: характеристика доступна только при заполненном листе (version). */
function methodItems(entry: DialogEntry): { value: InitiativeRollMethod; title: string }[] {
  const items: { value: InitiativeRollMethod; title: string }[] = [
    { value: 'free', title: 'Свободный бросок' },
    { value: 'fixed', title: 'Фиксированное значение' },
  ];
  if (entry.characteristicValues.size > 0) {
    items.unshift({ value: 'characteristic', title: 'Характеристика' });
  }

  return items;
}

function serverRolls(): GameInitiativeRoll[] {
  const allowOverride = gameInitiativeSpecService.isCharacteristicOverrideAllowed(props.rules);

  return entries.value.map((entry) => {
    const parsed = combatCardModelService.parseCombatEntityKey(entry.participant.id as CombatEntityKey);
    if (entry.method === 'free') {
      return {
        type: parsed.kind,
        id: parsed.id,
        method: 'free' as const,
        diceCount: entry.freeDiceCount,
        ...(entry.adv !== 0 ? { advantage: entry.adv } : {}),
      };
    }

    if (entry.method === 'fixed') {
      return {
        type: parsed.kind,
        id: parsed.id,
        method: 'fixed' as const,
        value: { base: entry.fixedValue ?? 0, size: 0 },
      };
    }

    return {
      type: parsed.kind,
      id: parsed.id,
      method: 'characteristic' as const,
      ...(allowOverride && entry.characteristicCode !== '' ? { characteristicCode: entry.characteristicCode } : {}),
    };
  });
}

async function rollOnServer(): Promise<void> {
  const names = new Map(entries.value.map((entry) => [entry.participant.id, entry.participant.name]));
  const launched = await gameInitiativeLaunchService.launch(
    getGameApi(),
    props.gameId,
    props.sessionRunning,
    serverRolls(),
    names,
    props.sceneId ?? null,
  );
  emit('saved', [...runtimeProjections.values()], launched.scale);
  emit('update:open', false);
}

/**
 * Добавление в идущую шкалу: прежние участники сохраняют места, сервер
 * бросает инициативу только новым выбранным способом.
 */
async function joinOnServer(): Promise<void> {
  const base = props.joinScale;
  if (!base) {
    error.value = 'Шкала инициативы не загружена';

    return;
  }
  const participants = [...base.participants, ...entries.value.map((entry) => entry.participant)];
  const saved = await getGameApi().saveInitiative(
    props.gameId,
    { ...base, active: true, participants },
    undefined,
    serverRolls(),
  );
  emit('saved', [...runtimeProjections.values()], saved);
  emit('update:open', false);
}

async function roll(): Promise<void> {
  if (entries.value.length === 0) {
    error.value = 'Выберите хотя бы одного участника';
    rolling.value = false;

    return;
  }
  await hydrateSelectedEntries();
  if (!gamePhpMode.isEnabled()) {
    const unresolvedEntries = entries.value.filter(
      (entry) => runtimeProjections.get(entry.participant.id as CombatEntityKey)?.projectionLevel !== 'full',
    );
    if (unresolvedEntries.length > 0) {
      error.value = `Не удалось загрузить листы: ${unresolvedEntries.map((entry) => entry.participant.name).join(', ')}`;

      return;
    }
  }
  for (const entry of entries.value) {
    if (
      entry.method === 'characteristic' &&
      (entry.characteristicCode === '' || !entry.characteristicValues.get(entry.characteristicCode))
    ) {
      error.value = `Нет значения «${entry.characteristicCode}» у ${entry.participant.name}`;
      rolling.value = false;

      return;
    }
    if (entry.method === 'fixed' && entry.fixedValue === null) {
      error.value = `Укажите фиксированное значение для ${entry.participant.name}`;
      rolling.value = false;

      return;
    }
    if (entry.method === 'free' && (entry.freeDiceCount < 1 || entry.freeEfficiency < 1)) {
      error.value = `Проверьте параметры свободного броска для ${entry.participant.name}`;
      rolling.value = false;

      return;
    }
  }

  rolling.value = true;
  error.value = null;
  try {
    if (isJoin.value) {
      await joinOnServer();

      return;
    }
    if (gamePhpMode.isEnabled()) {
      await rollOnServer();

      return;
    }

    const rollEntries = entries.value.map((entry) => ({
      participant: entry.participant,
      method: entry.method,
      characteristicCode: entry.method === 'characteristic' ? entry.characteristicCode : undefined,
      characteristicValue:
        entry.method === 'characteristic' ? entry.characteristicValues.get(entry.characteristicCode)?.value : undefined,
      modifier: entry.method === 'characteristic' ? entry.modifier : undefined,
      adv: entry.method === 'free' ? entry.adv : entry.method === 'characteristic' ? entry.adv : undefined,
      fixedValue: entry.method === 'fixed' ? (entry.fixedValue ?? undefined) : undefined,
      dieFaces: poolDefaults.value.dieFaces,
      efficiency: entry.method === 'free' ? entry.freeEfficiency : poolDefaults.value.efficiency,
      freeDiceCount: entry.method === 'free' ? entry.freeDiceCount : poolDefaults.value.freeDiceCount,
    }));
    const results = rollInitiative(rollEntries, undefined, props.rules, props.mechanics);
    const ordered = orderInitiative(results);

    await props.ensureSession?.(ordered.map((item) => item.id as CombatEntityKey));
    try {
      await getGameApi().saveInitiative(props.gameId, {
        gameId: props.gameId,
        active: true,
        participants: ordered,
        activeIndex: 0,
        round: 1,
        updatedAt: '',
      });
    } catch {
      // PHP бой уже открыт startBattle; шкала инициативы на P4 не пишется этим action.
    }

    if (props.chatId !== null) {
      const round = combatThread.beginRound();
      await chatStore.postSystemMessage(`Новый раунд: 1`, props.chatId, 'highlighted', round);
      const rolled = results.filter((result) => result.result !== null);
      combatThread.beginInitiative();
      if (rolled.length > 0) {
        await sendChat(
          'Проверка на инициативу',
          rolled.map((result) => ({ type: ROLL_ATTACHMENT_TYPE, payload: result.result })),
          props.chatId,
          { kind: 'gm' },
        );
      }
      await sendChat(formatInitiativeOrderMessage(results, ordered), [], props.chatId, { kind: 'gm' });
      combatThread.endInitiative();
      const first = ordered[0];
      if (first) {
        const turn = combatThread.beginTurn();
        await chatStore.postSystemMessage(`Ходит ${first.name}`, props.chatId, 'default', turn);
      }
    }

    emit('saved', [...runtimeProjections.values()]);
    emit('update:open', false);
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось провести проверку на инициативу';
  } finally {
    rolling.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="720" @update:model-value="emit('update:open', $event)">
    <v-card>
      <v-card-title class="text-subtitle-1 d-flex align-center">
        <v-icon icon="mdi-format-list-numbered" class="mr-2" />
        {{ isJoin ? 'Добавить в инициативу' : 'Проверка на инициативу' }}
        <v-spacer />
        <v-btn size="small" variant="tonal" prepend-icon="mdi-account-group" @click="openPicker">
          Создать существо
        </v-btn>
        <v-btn
          size="small"
          variant="tonal"
          prepend-icon="mdi-folder-account-outline"
          class="ml-2"
          @click="npcSelectOpen = true"
        >
          Выбрать НПС
        </v-btn>
      </v-card-title>
      <v-card-text>
        <v-autocomplete
          v-model="selectedIds"
          :items="candidateSelectItems"
          item-title="title"
          item-value="value"
          v-model:search="candidateQuery"
          multiple
          chips
          closable-chips
          clearable
          hide-no-data
          density="compact"
          variant="outlined"
          label="Участники"
          class="mb-3"
          :loading="candidateLoading"
          @update:search="onCandidateQueryChange"
          @update:menu="onCandidateMenuChange"
        >
        </v-autocomplete>
        <v-btn
          v-if="candidateNextCursor"
          size="small"
          variant="text"
          :loading="candidateLoading"
          :disabled="candidateLoading"
          @click="loadCandidates(candidateQuery, true)"
        >
          Загрузить ещё участников
        </v-btn>
        <v-alert v-if="candidateError" type="error" variant="tonal" density="compact" class="mb-3">
          {{ candidateError }}
          <v-btn size="small" variant="text" @click="loadCandidates(candidateQuery)">Повторить</v-btn>
        </v-alert>

        <div v-for="entry in entries" :key="entry.participant.id" class="initiative-dialog-entry">
          <div class="d-flex align-center ga-2 mb-1">
            <span class="text-body-2 font-weight-medium">{{ entry.participant.name }}</span>
            <v-spacer />
            <v-select
              :model-value="entry.method"
              :items="methodItems(entry)"
              item-title="title"
              item-value="value"
              density="compact"
              variant="underlined"
              hide-details
              class="initiative-dialog-method"
              @update:model-value="entry.method = $event as InitiativeRollMethod"
            />
            <v-btn icon variant="text" size="x-small" title="Убрать" @click="removeEntry(entry.participant.id)">
              <v-icon size="16">mdi-close</v-icon>
            </v-btn>
          </div>

          <div
            v-if="!entry.version && entry.characteristicValues.size === 0"
            class="text-caption text-medium-emphasis mb-1"
          >
            <span v-if="isProjectionLoading(entry)">Загрузка листа участника…</span>
            <span v-else>Нет листа участника с характеристиками. Доступны свободный и фиксированный броски.</span>
          </div>

          <div v-if="entry.method === 'characteristic'" class="initiative-dialog-config">
            <v-select
              :model-value="entry.characteristicCode"
              :items="characteristicItems(entry)"
              item-title="name"
              item-subtitle="valueLabel"
              item-value="code"
              density="compact"
              variant="outlined"
              hide-details
              label="Характеристика"
              :disabled="!entry.characteristicsReady"
              @update:model-value="entry.characteristicCode = $event as string"
            />
            <ClampedNumberField
              v-model="entry.modifier"
              :min="-20"
              :max="20"
              density="compact"
              hide-details
              label="Модификатор"
            />
            <ClampedNumberField
              v-model="entry.adv"
              :min="-ROLL_ADV_MAX"
              :max="ROLL_ADV_MAX"
              density="compact"
              hide-details
              label="Преим./помехи"
            />
          </div>

          <div v-if="entry.method === 'free'" class="initiative-dialog-config">
            <ClampedNumberField
              v-model="entry.freeDiceCount"
              :min="ROLL_DICE_COUNT_MIN"
              :max="ROLL_DICE_COUNT_MAX"
              density="compact"
              hide-details
              label="Кубы"
            />
            <ClampedNumberField
              v-model="entry.freeEfficiency"
              :min="ROLL_EFFICIENCY_MIN"
              :max="ROLL_EFFICIENCY_MAX"
              density="compact"
              hide-details
              label="Сложность"
            />
            <ClampedNumberField
              v-model="entry.adv"
              :min="-ROLL_ADV_MAX"
              :max="ROLL_ADV_MAX"
              density="compact"
              hide-details
              label="Преим./помехи"
            />
          </div>

          <div v-if="entry.method === 'fixed'" class="initiative-dialog-config">
            <ClampedNumberField
              :model-value="entry.fixedValue ?? 0"
              :min="0"
              :max="100"
              density="compact"
              hide-details
              label="Фиксированное значение"
              @update:model-value="entry.fixedValue = $event"
            />
          </div>
        </div>

        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-3">
          <div class="d-flex align-center ga-2">
            <span>{{ error }}</span>
            <v-btn size="small" variant="text" @click="hydrateSelectedEntries">Повторить</v-btn>
          </div>
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn
          color="primary"
          variant="tonal"
          prepend-icon="mdi-dice-d6"
          :loading="rolling"
          :disabled="entries.length === 0 || candidateLoading || projectionLoadingCount > 0"
          @click="roll"
        >
          {{ isJoin ? 'Добавить и бросить' : 'Бросить инициативу' }}
        </v-btn>
        <v-btn variant="text" @click="emit('update:open', false)">Отмена</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <BestiaryPicker
    v-if="pickerOpen"
    v-model:open="pickerOpen"
    :game-id="props.gameId"
    :spawn-creature="spawnFromBestiary"
    :packs="pickerSources"
    @spawned="onCreaturesSpawned"
  />

  <NpcSelectSlider v-if="npcSelectOpen" v-model:open="npcSelectOpen" :game-id="props.gameId" @select="onNpcsSelected" />
</template>

<style scoped>
.initiative-dialog-entry {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  padding: 8px 10px;
  margin-bottom: 8px;
}
.initiative-dialog-method {
  max-width: 220px;
}
.initiative-dialog-config {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 6px;
  align-items: flex-start;
}
.initiative-dialog-config :deep(.v-select) {
  flex: 1 1 200px;
  min-width: 160px;
}
.initiative-dialog-config :deep(.v-number-input) {
  flex: 1 1 160px;
  min-width: 130px;
  max-width: 220px;
}
</style>
