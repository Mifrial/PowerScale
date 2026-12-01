<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { combatChatSendService } from '@/modules/Roleplay/Game/Service/Instance/combatChatSendService';

import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { resolveLaunchLoad } from '@/modules/Roleplay/Game/Utils/launchLoadState';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import { ROLL_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ATTACHMENT_TYPE';
import { ROLL_ADV_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ADV_MAX';
import { ROLL_DIE_FACES_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_DIE_FACES_MAX';
import { ROLL_DIE_FACES_MIN } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_DIE_FACES_MIN';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { CheckOfferProposal } from '@/modules/Roleplay/Game/Dto/CheckOfferProposal';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { ChatSpeaker } from '@/modules/Messages/Chat/Dto/ChatSpeaker';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { DiceRollSpec } from '@/modules/Roleplay/Game/Dto/DiceRollSpec';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { CharacteristicScopeModifier } from '@/modules/Roleplay/Character/Dto/CharacteristicScopeModifier';
import { checkRollService } from '@/modules/Roleplay/Game/Service/Instance/checkRollService';

import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/init';
import { itemCheckAdvantagesService } from '@/modules/Roleplay/Character/init';
import { abilityCheckAdvantagesService } from '@/modules/Roleplay/Character/init';
import { SIMPLE_CHECK_ZERO_DIFFICULTY } from '@/modules/Roleplay/Game/Constant/Check/SIMPLE_CHECK_ZERO_DIFFICULTY';

import { initiativeCharacteristics } from '@/modules/Roleplay/Game/Utils/initiativeCharacteristic';
import type { InitiativeCharacteristicView } from '@/modules/Roleplay/Game/Utils/initiativeCharacteristic';
import CombatEntitySelect from '@/modules/Roleplay/Game/Component/CombatEntitySelect.vue';
import ConcentrationTokenOption from '@/modules/Roleplay/Game/Component/ConcentrationTokenOption.vue';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import { concentrationTokenService } from '@/modules/Roleplay/Game/Service/Instance/concentrationTokenService';
import { knowledgeCheckLaunchService } from '@/modules/Roleplay/Game/Service/Instance/knowledgeCheckLaunchService';
import KnowledgeCheckLaunchFields from '@/modules/Roleplay/Game/Component/KnowledgeCheckLaunchFields.vue';
import { combatOverlayService } from '@/modules/Roleplay/Game/Service/Instance/combatOverlayService';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { gamePhpCommandService } from '@/modules/Roleplay/Game/Service/Instance/gamePhpCommandService';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';

import { checkResolutionService } from '@/modules/Roleplay/Rule/init';
import { checkLaunchService } from '@/modules/Roleplay/Rule/init';
import { aggregateSourceDeltasService } from '@/modules/Roleplay/Rule/init';
import { rollPoolDefaults } from '@/modules/Roleplay/Game/Utils/initiativeRoll';
import { ROLL_DICE_COUNT_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_DICE_COUNT_MAX';
import { ROLL_DICE_COUNT_MIN } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_DICE_COUNT_MIN';
import { ROLL_EFFICIENCY_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_EFFICIENCY_MAX';
import { ROLL_EFFICIENCY_MIN } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_EFFICIENCY_MIN';

/**
 * Запуск проверки: соло (ask / from_state / {0|0}) или pairwise-оферта.
 * Кубы совместной — только после accept. Инициатива и удар сюда не входят.
 */
const props = defineProps<{
  open: boolean;
  gameId: number;
  spaceId: number;
  chatId: number | null;
  characters: GameCharacterMembership[];
  npcs: GameNpc[];
  rules: Rule[];
  mechanics: Mechanic[];
  canEdit: boolean;
  currentUserId: number | null;
  activeSpeakerKey: string | null;
  resumeOffer: CheckOffer | null;
  /** Меню фигуры задаёт инициатора проверки; undefined — обычный запуск. */
  defaultInitiatorKey?: CombatEntityKey | null;
  /** Цель клика; null — проверка на себя (соло), undefined — без подстановки. */
  defaultOpponentKey?: CombatEntityKey | null;
  initiativeKeys?: string[];
  runtimeProjections?: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  ensureRuntimeProjection?: (entityKey: CombatEntityKey) => Promise<void>;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  settled: [];
  'offer-bound': [offerId: number | null];
}>();

const { keywords, fetchTags } = useKeywords();

onMounted(() => {
  void fetchTags();
});

const sendChat = combatChatSendService.sendCombatChat(props.gameId);

const overlays = ref<GameCombatOverlay[]>([]);
const loadPhase = ref<'loading' | 'error' | 'incomplete' | 'ready'>('loading');
const loadError = ref<string | null>(null);
let loadGeneration = 0;
let loadAbort: AbortController | null = null;
const checkCode = ref('');
const launchKind = ref<'solo' | 'pairwise'>('solo');
const initiatorKey = ref<CombatEntityKey | null>(null);
const opponentKey = ref<CombatEntityKey | null>(null);
const initiatorCharacteristic = ref<string | null>(null);
const opponentCharacteristic = ref<string | null>(null);
const initiatorAdv = ref(0);
const spendConcentration = ref(0);
const opponentSpendConcentration = ref(0);
const opponentAdv = ref(0);
const initiatorUseFree = ref(false);
const opponentUseFree = ref(false);
const initiatorFreeDice = ref(3);
const initiatorFreeSize = ref(0);
const initiatorFreeEfficiency = ref(3);
const opponentFreeDice = ref(3);
const opponentFreeSize = ref(0);
const opponentFreeEfficiency = ref(3);
const askBase = ref(0);
const askSize = ref(0);
const knowledgeFieldCode = ref('');
const knowledgeSlotText = ref('');
const knowledgeBand = ref(1);
const opponentTouched = ref(false);
const offer = ref<CheckOffer | null>(null);
const initiatorChars = ref<Map<string, InitiativeCharacteristicView>>(new Map());
const opponentChars = ref<Map<string, InitiativeCharacteristicView>>(new Map());
const busy = ref(false);
const error = ref<string | null>(null);

const checks = computed(() => checkLaunchService.launchableChecks(props.rules));
const checkItems = computed(() => checks.value.map((rule) => ({ value: rule.code, title: rule.name })));
const selectedCheck = computed(() => checks.value.find((rule) => rule.code === checkCode.value) ?? null);
const selectedSpec = computed(() => checkResolutionService.asCheckSpec(selectedCheck.value ?? undefined));

const canSolo = computed(() => (selectedCheck.value ? checkLaunchService.checkAllowsSolo(selectedCheck.value) : false));
const canPair = computed(() =>
  selectedCheck.value ? checkLaunchService.checkAllowsPairwise(selectedCheck.value) : false,
);
const overrideAllowed = computed(() => {
  if (!selectedSpec.value?.characteristic_code) return true;

  return selectedSpec.value.allow_characteristic_override === true;
});

const entityOptions = computed(() => {
  const characters = props.characters
    .filter((membership) => membership.membershipStatus === 'active')
    .map((membership) => ({
      value: `character:${membership.characterId}` as CombatEntityKey,
      title: membership.characterName,
    }));
  const npcs = props.npcs
    .filter((npc) => npc.status === 'active')
    .map((npc) => ({ value: `npc:${npc.id}` as CombatEntityKey, title: npc.name }));

  return [...characters, ...npcs];
});

const opponentOptions = computed(() => entityOptions.value.filter((item) => item.value !== initiatorKey.value));

const speakerEntity = computed<CombatEntityKey | null>(() => {
  const key = props.activeSpeakerKey;
  if (!key || key === 'gm') return null;

  return key as CombatEntityKey;
});

const lockedParticipants = computed(() => offer.value !== null);
const waitingOnOther = computed(() => {
  const current = offer.value;
  if (!current || current.status !== 'pending') return false;
  const actor = actorRole(current);

  return actor === null || current.waitingOn !== actor;
});
const myTurn = computed(() => {
  const current = offer.value;
  if (!current || current.status !== 'pending') return false;
  const actor = actorRole(current);

  return actor !== null && current.waitingOn === actor;
});
const formLocked = computed(() => lockedParticipants.value && !myTurn.value);
const initiatorBlockLocked = computed(() => offer.value !== null && actorRole(offer.value) !== 'initiator');
const opponentBlockLocked = computed(() => offer.value !== null && actorRole(offer.value) !== 'opponent');

const askDifficultyValue = computed<DimensionalNumberValue>({
  get: () => ({ base: askBase.value, size: askSize.value }),
  set: (value) => {
    askBase.value = value?.base ?? 0;
    askSize.value = value?.size ?? 0;
  },
});

const initiatorFreeValue = computed<DimensionalNumberValue>({
  get: () => ({ base: initiatorFreeDice.value, size: initiatorFreeSize.value }),
  set: (value) => {
    initiatorFreeDice.value = value?.base ?? ROLL_DICE_COUNT_MIN;
    initiatorFreeSize.value = value?.size ?? ROLL_DIE_FACES_MIN;
  },
});

const opponentFreeValue = computed<DimensionalNumberValue>({
  get: () => ({ base: opponentFreeDice.value, size: opponentFreeSize.value }),
  set: (value) => {
    opponentFreeDice.value = value?.base ?? ROLL_DICE_COUNT_MIN;
    opponentFreeSize.value = value?.size ?? ROLL_DIE_FACES_MIN;
  },
});

const fromState = computed(() => selectedSpec.value?.difficulty_input.kind === 'from_state');
const askDifficulty = computed(() => selectedSpec.value?.difficulty_input.kind === 'ask');

const isKnowledgeCheck = computed(() => knowledgeCheckLaunchService.isKnowledgeCheck(checkCode.value));

const knowledgeSituation = computed(() =>
  knowledgeCheckLaunchService.composeSituation(
    knowledgeFieldCode.value,
    knowledgeSlotText.value,
    knowledgeBand.value,
    props.rules,
  ),
);

const knowledgeAbilities = computed(() => modelOf(initiatorKey.value)?.effectiveVersion?.abilities ?? []);

const knowledgeHint = computed(() =>
  knowledgeCheckLaunchService.hint(
    knowledgeAbilities.value,
    knowledgeSituation.value,
    { base: askBase.value, size: askSize.value },
    props.rules,
  ),
);

const knowledgeHintText = computed(() => {
  const hint = knowledgeHint.value;
  if (!hint) return null;
  const raised = new DimensionalNumber(hint.raised).toString();
  const defense = hint.lawDefenseDelta > 0 ? ` · защита +${hint.lawDefenseDelta}` : '';

  return `уровень ${hint.level} · нехватка ${hint.shortage} · сложность ${raised}${defense}`;
});

function actingKey(current: CheckOffer): CombatEntityKey | null {
  if (props.canEdit) {
    return current.waitingOn === 'opponent' ? current.opponent : current.initiator;
  }
  if (speakerEntity.value !== null) return speakerEntity.value;

  return null;
}

function actorRole(current: CheckOffer): 'initiator' | 'opponent' | null {
  if (props.canEdit) {
    return current.waitingOn === 'opponent' ? 'opponent' : 'initiator';
  }
  if (speakerEntity.value === current.initiator) return 'initiator';
  if (speakerEntity.value === current.opponent) return 'opponent';

  return null;
}

function overlayOf(key: CombatEntityKey | null): GameCombatOverlay | null {
  if (!key) return null;

  return overlays.value.find((item) => item.entityKey === key) ?? null;
}

function modelOf(key: CombatEntityKey | null) {
  if (!key) return null;

  return combatCardModelService.combatCardModel(
    key,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlayOf(key),
    props.runtimeProjections?.[key] ?? null,
  );
}

function nameOf(key: CombatEntityKey | null): string {
  if (!key) return '';

  return combatCardModelService.combatEntityName(key, props.characters, props.npcs);
}

function charItems(map: Map<string, InitiativeCharacteristicView>) {
  const items = [...map.values()].map((view) => ({
    code: view.code,
    name: view.name,
    valueLabel: new DimensionalNumber(view.value).toString(),
  }));
  const resolved = checkResolutionService.resolveCheckCharacteristicCode(checkCode.value, props.rules);
  if (resolved && !map.has(resolved)) {
    const rule = props.rules.find((candidate) => candidate.code === resolved);
    items.unshift({
      code: resolved,
      name: rule?.name ?? resolved,
      valueLabel: 'нет на листе',
    });
  }

  return items;
}

const initiatorCharItems = computed(() => charItems(initiatorChars.value));
const opponentCharItems = computed(() => charItems(opponentChars.value));

async function loadChars(key: CombatEntityKey | null, target: typeof initiatorChars): Promise<void> {
  if (key) await props.ensureRuntimeProjection?.(key);
  const version = modelOf(key)?.effectiveVersion ?? null;
  if (!version) {
    target.value = new Map();

    return;
  }
  try {
    target.value = await initiativeCharacteristics(version, props.spaceId, props.rules);
  } catch {
    target.value = new Map();
  }
}

function defaultCharacteristic(map: Map<string, InitiativeCharacteristicView>): string | null {
  const resolved = checkResolutionService.resolveCheckCharacteristicCode(checkCode.value, props.rules);
  if (resolved) return resolved;
  const first = map.keys().next().value;

  return first ?? null;
}

function applyCheckKind(): void {
  if (canPair.value && !canSolo.value) launchKind.value = 'pairwise';
  else if (canSolo.value && !canPair.value) launchKind.value = 'solo';
}

function applyKnowledgeSuggestion(): void {
  if (!isKnowledgeCheck.value) return;
  if (knowledgeFieldCode.value || knowledgeSlotText.value) return;
  const suggestion = knowledgeCheckLaunchService.suggestSoleInstance(knowledgeAbilities.value);
  if (!suggestion) return;
  knowledgeFieldCode.value = suggestion.fieldCode;
  knowledgeSlotText.value = suggestion.slotText;
}

function proposal(): CheckOfferProposal {
  return {
    initiatorCharacteristic: initiatorUseFree.value ? null : initiatorCharacteristic.value,
    opponentCharacteristic: opponentUseFree.value ? null : opponentCharacteristic.value,
    initiatorAdv: initiatorAdv.value,
    opponentAdv: opponentAdv.value,
    initiatorFree: initiatorUseFree.value
      ? {
          diceCount: initiatorFreeDice.value,
          dieSize: initiatorFreeSize.value,
          efficiency: initiatorFreeEfficiency.value,
        }
      : null,
    opponentFree: opponentUseFree.value
      ? {
          diceCount: opponentFreeDice.value,
          dieSize: opponentFreeSize.value,
          efficiency: opponentFreeEfficiency.value,
        }
      : null,
    initiatorSpendConcentration: spendConcentration.value,
    opponentSpendConcentration: opponentSpendConcentration.value,
  };
}

function applyProposal(data: CheckOfferProposal): void {
  initiatorCharacteristic.value = data.initiatorCharacteristic;
  opponentCharacteristic.value = data.opponentCharacteristic;
  initiatorAdv.value = data.initiatorAdv;
  opponentAdv.value = data.opponentAdv;
  initiatorUseFree.value = data.initiatorCharacteristic === null;
  opponentUseFree.value = data.opponentCharacteristic === null;
  if (data.initiatorFree) {
    initiatorFreeDice.value = data.initiatorFree.diceCount;
    initiatorFreeSize.value = data.initiatorFree.dieSize;
    initiatorFreeEfficiency.value = data.initiatorFree.efficiency;
  }
  if (data.opponentFree) {
    opponentFreeDice.value = data.opponentFree.diceCount;
    opponentFreeSize.value = data.opponentFree.dieSize;
    opponentFreeEfficiency.value = data.opponentFree.efficiency;
  }
  opponentTouched.value = data.opponentCharacteristic !== data.initiatorCharacteristic;
  spendConcentration.value = concentrationTokenService.parseSpendAmount(data.initiatorSpendConcentration);
  opponentSpendConcentration.value = concentrationTokenService.parseSpendAmount(data.opponentSpendConcentration ?? 0);
}

async function hydrateNew(generation: number): Promise<void> {
  offer.value = null;
  error.value = null;
  opponentTouched.value = false;
  initiatorAdv.value = 0;
  opponentAdv.value = 0;
  spendConcentration.value = 0;
  opponentSpendConcentration.value = 0;
  askBase.value = 0;
  askSize.value = 0;
  knowledgeFieldCode.value = '';
  knowledgeSlotText.value = '';
  knowledgeBand.value = 1;
  const defaults = rollPoolDefaults(props.rules);
  initiatorFreeDice.value = defaults.freeDiceCount;
  opponentFreeDice.value = defaults.freeDiceCount;
  initiatorFreeEfficiency.value = defaults.efficiency;
  opponentFreeEfficiency.value = defaults.efficiency;
  initiatorFreeSize.value = defaults.dieFaces;
  opponentFreeSize.value = defaults.dieFaces;
  const root = checks.value.find((rule) => checkResolutionService.asCheckSpec(rule)?.ordinary_root === true);
  checkCode.value = root?.code ?? checks.value[0]?.code ?? '';
  // Меню фигуры передаёт готовую пару: инициатор — действующее лицо, оппонент — цель.
  const preferredInitiator =
    props.defaultInitiatorKey != null && entityOptions.value.some((item) => item.value === props.defaultInitiatorKey)
      ? props.defaultInitiatorKey
      : null;
  initiatorKey.value = preferredInitiator ?? speakerEntity.value ?? entityOptions.value[0]?.value ?? null;
  const preferredOpponent =
    props.defaultOpponentKey != null && opponentOptions.value.some((item) => item.value === props.defaultOpponentKey)
      ? props.defaultOpponentKey
      : null;
  opponentKey.value = preferredOpponent ?? opponentOptions.value[0]?.value ?? null;
  opponentTouched.value = props.defaultOpponentKey != null;
  applyCheckKind();
  if (props.defaultOpponentKey === null) {
    if (canSolo.value) launchKind.value = 'solo';
  } else if (preferredOpponent !== null && preferredOpponent !== initiatorKey.value && canPair.value) {
    launchKind.value = 'pairwise';
  }
  await loadChars(initiatorKey.value, initiatorChars);
  if (generation !== loadGeneration) return;
  initiatorUseFree.value = initiatorChars.value.size === 0;
  initiatorCharacteristic.value = defaultCharacteristic(initiatorChars.value);
  opponentCharacteristic.value = initiatorCharacteristic.value;
  await loadChars(opponentKey.value, opponentChars);
  if (generation !== loadGeneration) return;
  opponentUseFree.value = opponentChars.value.size === 0;
  if (!opponentTouched.value) opponentCharacteristic.value = initiatorCharacteristic.value;
  applyKnowledgeSuggestion();
}

async function hydrateOffer(current: CheckOffer, generation?: number): Promise<void> {
  offer.value = current;
  emit('offer-bound', current.id);
  error.value = null;
  checkCode.value = current.checkCode;
  launchKind.value = 'pairwise';
  initiatorKey.value = current.initiator;
  opponentKey.value = current.opponent;
  applyProposal(current.proposal);
  await loadChars(initiatorKey.value, initiatorChars);
  if (generation !== undefined && generation !== loadGeneration) return;
  await loadChars(opponentKey.value, opponentChars);
}

function isAbortError(cause: unknown): boolean {
  return cause instanceof Error && cause.name === 'AbortError';
}

async function hydrateContext(): Promise<void> {
  loadAbort?.abort();
  const controller = new AbortController();
  loadAbort = controller;
  const generation = ++loadGeneration;
  loadPhase.value = 'loading';
  loadError.value = null;
  try {
    const nextOverlays = await getGameApi().getCombatOverlays(props.gameId, controller.signal);
    if (generation !== loadGeneration) return;
    const outcome = resolveLaunchLoad({ overlays: { ok: true as const, value: nextOverlays } });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;

      return;
    }
    overlays.value = outcome.values.overlays;
    if (props.resumeOffer) await hydrateOffer(props.resumeOffer, generation);
    else await hydrateNew(generation);
    if (generation !== loadGeneration) return;
    const initiator = initiatorKey.value;
    const missingSheet = initiator !== null && modelOf(initiator)?.effectiveVersion == null;
    loadPhase.value = entityOptions.value.length === 0 || missingSheet ? 'incomplete' : 'ready';
  } catch (cause) {
    if (generation !== loadGeneration || isAbortError(cause)) return;
    const outcome = resolveLaunchLoad({ overlays: { ok: false as const, cause } });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;
    }
  }
}

watch(
  () => props.open,
  async (open) => {
    if (!open) return;
    await hydrateContext();
  },
);

watch(
  () => props.resumeOffer,
  async (current) => {
    if (!props.open || !current) return;
    await hydrateOffer(current);
  },
);

watch(checkCode, () => {
  if (offer.value) return;
  applyCheckKind();
  initiatorCharacteristic.value = defaultCharacteristic(initiatorChars.value);
  if (!opponentTouched.value) opponentCharacteristic.value = initiatorCharacteristic.value;
  applyKnowledgeSuggestion();
});

watch(initiatorKey, async (key) => {
  if (offer.value) return;
  await loadChars(key, initiatorChars);
  initiatorUseFree.value = initiatorChars.value.size === 0;
  initiatorCharacteristic.value = defaultCharacteristic(initiatorChars.value);
  if (!opponentTouched.value) opponentCharacteristic.value = initiatorCharacteristic.value;
  if (opponentKey.value === key) opponentKey.value = opponentOptions.value[0]?.value ?? null;
  applyKnowledgeSuggestion();
});

watch(knowledgeAbilities, () => {
  applyKnowledgeSuggestion();
});

watch(opponentKey, async (key) => {
  await loadChars(key, opponentChars);
  if (!offer.value) opponentUseFree.value = opponentChars.value.size === 0;
});

watch(initiatorCharacteristic, (code) => {
  if (!opponentTouched.value) opponentCharacteristic.value = code;
});

function scopedCharacteristicValue(
  view: InitiativeCharacteristicView,
  deltas: readonly CharacteristicScopeModifier[],
  map: Map<string, InitiativeCharacteristicView>,
  rules: Rule[],
): DimensionalNumberValue {
  if (deltas.length === 0) return view.value;
  const values = new Map<string, DimensionalNumberValue>();
  for (const [code, entry] of map) values.set(code, entry.value);

  return stateRuntimeEffectsService.scopedCharacteristicValue(view.code, values, rules, deltas) ?? view.value;
}

function poolSpec(
  key: CombatEntityKey | null,
  code: string | null,
  adv: number,
  map: Map<string, InitiativeCharacteristicView>,
  useFree: boolean,
  free: { diceCount: number; dieSize: number; efficiency: number },
  extraAdvantages: AdvantageModifier[] = [],
): DiceRollSpec {
  const query = checkCode.value
    ? ({
        kind: 'check',
        code: checkCode.value,
        ...(code ? { characteristicCode: code } : {}),
      } as const)
    : code
      ? ({ kind: 'characteristic', code } as const)
      : undefined;
  const version = modelOf(key)?.effectiveVersion;
  const stateAdv = stateRuntimeEffectsService.checkAdvantageModifiers(version, props.rules, query);
  const itemAdv = itemCheckAdvantagesService.checkAdvantageModifiersFromItems(
    version,
    props.rules,
    query,
    keywords.value,
  );
  const abilityAdv = abilityCheckAdvantagesService.checkAdvantageModifiersFromAbilities(version, props.rules, query);
  if (useFree || !code || !map.has(code)) {
    const defaults = rollPoolDefaults(props.rules);

    return {
      diceCount: Math.max(ROLL_DICE_COUNT_MIN, free.diceCount),
      dieFaces: defaults.dieFaces,
      efficiency: free.efficiency,
      advantages: [
        ...aggregateSourceDeltasService.advantageEntries(adv),
        ...stateAdv,
        ...itemAdv,
        ...abilityAdv,
        ...extraAdvantages,
      ],
      dieSize: free.dieSize,
      poolSize: free.dieSize,
      efficiencySize: 0,
      label: nameOf(key),
      actorKey: key ?? undefined,
    };
  }
  const view = map.get(code);
  if (!view) throw new Error(`Нет характеристики для ${nameOf(key)}`);
  const characteristicBonus = checkCode.value
    ? [
        ...stateRuntimeEffectsService.checkCharacteristicModifiersFromStates(
          version,
          props.rules,
          checkCode.value,
          code,
          keywords.value,
        ),
        ...abilityCheckAdvantagesService.checkCharacteristicModifiersFromAbilities(
          version,
          props.rules,
          checkCode.value,
          code,
        ),
      ]
    : [];
  const characteristicValue = scopedCharacteristicValue(view, characteristicBonus, map, props.rules);
  const spec = checkRollService.namedCheckSpec(
    `${nameOf(key)}: ${view.name}`,
    characteristicValue,
    adv,
    props.rules,
    key ?? undefined,
  );

  return { ...spec, advantages: [...spec.advantages, ...stateAdv, ...itemAdv, ...abilityAdv, ...extraAdvantages] };
}

function soloDifficulty(): DimensionalNumberValue {
  const input = selectedSpec.value?.difficulty_input;
  if (input?.kind === 'from_state') {
    const version = modelOf(initiatorKey.value)?.effectiveVersion;
    const states = version?.states ?? [];
    const value = combatCardModelService.combatExhaustion(states, props.rules, version?.stateFields);

    return { base: value ?? 0, size: 0 };
  }
  const asked =
    input?.kind === 'ask' && props.canEdit
      ? { base: askBase.value, size: askSize.value }
      : SIMPLE_CHECK_ZERO_DIFFICULTY;
  if (!isKnowledgeCheck.value) return asked;

  return knowledgeCheckLaunchService.raisedDifficulty(
    knowledgeAbilities.value,
    knowledgeSituation.value,
    asked,
    props.rules,
    knowledgeBand.value,
  );
}

const fromStateLabel = computed(() => {
  const difficulty = soloDifficulty();

  return new DimensionalNumber(difficulty).toString();
});

function speakerFor(key: CombatEntityKey | null): ChatSpeaker {
  const model = modelOf(key);
  if (!model) return { kind: 'gm' };

  return model.kind === 'character'
    ? { kind: 'character', characterId: model.entityId, characterName: model.name }
    : { kind: 'npc', npcId: model.entityId, npcName: model.name };
}

async function postRolls(text: string, payloads: unknown[]): Promise<void> {
  if (props.chatId === null) return;
  await sendChat(
    text,
    payloads.map((payload) => ({ type: ROLL_ATTACHMENT_TYPE, payload })),
    props.chatId,
    speakerFor(initiatorKey.value),
  );
}

function close(): void {
  emit('update:open', false);
}

async function applyConcentrationSpend(
  key: CombatEntityKey | null,
  characteristic: string | null,
  requested: unknown,
): Promise<number> {
  const amount = concentrationTokenService.parseSpendAmount(requested);
  if (amount < 1 || !key) return 0;
  const version = modelOf(key)?.effectiveVersion ?? null;
  const overlay = overlayOf(key);
  const cap = concentrationTokenService.maxSpend(version, overlay, props.rules, checkCode.value, characteristic);
  const spent = Math.min(amount, cap);
  if (!version || spent < 1) return 0;
  const next = await concentrationTokenService.spendToken(
    getGameApi(),
    props.gameId,
    key,
    version,
    overlay,
    props.rules,
    spent,
  );
  overlays.value = combatOverlayService.replaceCombatOverlay(overlays.value, next);
  spendConcentration.value = 0;

  return spent;
}

async function sheetVersionOf(key: CombatEntityKey): Promise<number> {
  const known = gamePhpBattleContext.sheetVersionByKey[key];
  if (typeof known === 'number' && known > 0) return known;
  const party = gamePhpCommandService.woundPartyOf(key);
  const sheets = await getGameApi().getSheets({ gameId: props.gameId, keys: [{ type: party.kind, id: party.id }] });
  const sheet = sheets.sheets.find((row) => row.type === party.kind && row.id === party.id);
  if (!sheet) throw new Error('Версия листа неизвестна');
  gamePhpBattleContext.rememberSheet(key, sheet.actualVersion);

  return sheet.actualVersion;
}

async function runSoloReal(): Promise<void> {
  const key = initiatorKey.value;
  if (!key) throw new Error('Выберите, кто бросает');
  const party = gamePhpCommandService.woundPartyOf(key);
  const check: {
    participant: { type: 'character' | 'npc'; id: number };
    ruleCode: string;
    askedDifficulty?: DimensionalNumberValue;
    concentration?: number;
  } = {
    participant: { type: party.kind, id: party.id },
    ruleCode: checkCode.value,
  };
  if (askDifficulty.value) check.askedDifficulty = soloDifficulty();
  const spend = concentrationTokenService.parseSpendAmount(spendConcentration.value);
  if (spend > 0) check.concentration = spend;
  await getGameApi().declareCheck({
    gameId: props.gameId,
    battleId: gamePhpBattleContext.battleId,
    idempotencyKey: createRandomId(),
    expectedSheetVersion: await sheetVersionOf(key),
    check,
  });
  spendConcentration.value = 0;
}

async function runSolo(): Promise<void> {
  if (!initiatorKey.value) throw new Error('Выберите, кто бросает');
  if (gamePhpMode.isEnabled()) {
    await runSoloReal();

    return;
  }
  const spent = await applyConcentrationSpend(
    initiatorKey.value,
    initiatorUseFree.value ? null : initiatorCharacteristic.value,
    spendConcentration.value,
  );
  const extra = [
    ...(spent > 0 ? [concentrationTokenService.tokenAdvantage(spent)] : []),
    ...knowledgeCheckLaunchService.lawDefenseAdvantages(
      knowledgeAbilities.value,
      isKnowledgeCheck.value ? knowledgeSituation.value : null,
      props.rules,
    ),
  ];
  const spec = poolSpec(
    initiatorKey.value,
    initiatorCharacteristic.value,
    initiatorAdv.value,
    initiatorChars.value,
    initiatorUseFree.value,
    {
      diceCount: initiatorFreeDice.value,
      dieSize: initiatorFreeSize.value,
      efficiency: initiatorFreeEfficiency.value,
    },
    extra,
  );
  const result = checkRollService.rollNamedCheck(
    spec,
    checkCode.value,
    soloDifficulty(),
    Math.random,
    props.rules,
    props.mechanics,
  );
  const completeness = isKnowledgeCheck.value
    ? knowledgeCheckLaunchService.completenessOf(
        knowledgeAbilities.value,
        knowledgeSituation.value,
        Boolean(result.check?.passed),
        props.rules,
      )
    : null;
  await postRolls(knowledgeCheckLaunchService.chatText(selectedCheck.value?.name ?? 'Проверка', completeness), [
    result,
  ]);
}

async function sendOffer(): Promise<void> {
  if (!initiatorKey.value || !opponentKey.value) throw new Error('Нужны оба участника');
  offer.value = await getGameApi().createCheckOffer(props.gameId, {
    checkCode: checkCode.value,
    initiator: initiatorKey.value,
    opponent: opponentKey.value,
    proposal: proposal(),
  });
  emit('offer-bound', offer.value.id);
}

async function revise(): Promise<void> {
  const current = offer.value;
  const actor = current ? actingKey(current) : null;
  if (!current || !actor) throw new Error('Нет оферты');
  offer.value = await getGameApi().reviseCheckOffer(current.id, actor, proposal(), props.gameId);
  emit('offer-bound', offer.value.id);
}

async function accept(): Promise<void> {
  const current = offer.value;
  if (!current) throw new Error('Нет оферты');
  const actor = actingKey(current) ?? current.opponent;
  const accepted = await getGameApi().acceptCheckOffer(current.id, actor, proposal(), props.gameId);
  if (gamePhpMode.isEnabled()) {
    offer.value = accepted;

    return;
  }
  const initiatorSpent = await applyConcentrationSpend(
    accepted.initiator,
    accepted.proposal.initiatorCharacteristic,
    accepted.proposal.initiatorSpendConcentration,
  );
  const left = poolSpec(
    accepted.initiator,
    accepted.proposal.initiatorCharacteristic,
    accepted.proposal.initiatorAdv,
    initiatorChars.value,
    accepted.proposal.initiatorCharacteristic === null,
    accepted.proposal.initiatorFree ?? {
      diceCount: initiatorFreeDice.value,
      dieSize: initiatorFreeSize.value,
      efficiency: initiatorFreeEfficiency.value,
    },
    initiatorSpent > 0 ? [concentrationTokenService.tokenAdvantage(initiatorSpent)] : [],
  );
  const right = poolSpec(
    accepted.opponent,
    accepted.proposal.opponentCharacteristic,
    accepted.proposal.opponentAdv,
    opponentChars.value,
    accepted.proposal.opponentCharacteristic === null,
    accepted.proposal.opponentFree ?? {
      diceCount: opponentFreeDice.value,
      dieSize: opponentFreeSize.value,
      efficiency: opponentFreeEfficiency.value,
    },
  );
  const rolled = checkRollService.rollJointCheck(
    left,
    right,
    accepted.checkCode,
    Math.random,
    props.rules,
    props.mechanics,
  );
  await postRolls(selectedCheck.value?.name ?? 'Проверка', [rolled.left, rolled.right]);
  offer.value = accepted;
}

async function cancel(): Promise<void> {
  const current = offer.value;
  if (!current) return;
  const actor = speakerEntity.value ?? current.initiator;
  await getGameApi().cancelCheckOffer(current.id, actor, props.gameId);
}

async function submit(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    if (launchKind.value === 'solo') {
      await runSolo();
      emit('settled');
      close();

      return;
    }
    if (!offer.value) {
      await sendOffer();
      emit('settled');

      return;
    }
    if (myTurn.value) {
      await accept();
      emit('settled');
      close();
    }
  } catch (e) {
    error.value = launchErrorMessage(e);
  } finally {
    busy.value = false;
  }
}

function launchErrorMessage(e: unknown): string {
  const message = e instanceof Error ? e.message : '';

  return (
    {
      'Game concentration amount is invalid': 'Недостаточно жетонов концентрации для такой траты',
      'Game concentration is not allowed': 'Эта проверка не может тратить жетоны концентрации',
    }[message] ??
    (message || 'Не удалось запустить проверку')
  );
}

async function submitRevise(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await revise();
    emit('settled');
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось вернуть оферту';
  } finally {
    busy.value = false;
  }
}

async function submitCancel(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await cancel();
    emit('settled');
    close();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось игнорировать проверку';
  } finally {
    busy.value = false;
  }
}

const primaryLabel = computed(() => {
  if (launchKind.value === 'solo') return 'Бросить';
  if (!offer.value) return 'На одобрение';
  if (myTurn.value) return 'Принять и бросить';

  return 'Ждём ответа';
});

const statusHint = computed(() => {
  const current = offer.value;
  if (!current || current.status !== 'pending') return null;
  const waitingName = current.waitingOn === 'opponent' ? nameOf(current.opponent) : nameOf(current.initiator);

  return waitingOnOther.value ? `Ждём ответа: ${waitingName}` : `Ваш ход: принять или вернуть правку`;
});
</script>

<template>
  <v-dialog :model-value="open" max-width="640" @update:model-value="emit('update:open', $event)">
    <v-card>
      <v-card-title class="text-subtitle-1 d-flex align-center">
        <v-icon icon="mdi-shield-check-outline" class="mr-2" />
        Проверка
      </v-card-title>
      <v-card-text>
        <div v-if="loadPhase === 'loading'" class="d-flex justify-center py-6">
          <v-progress-circular indeterminate />
        </div>
        <template v-else-if="loadPhase === 'error'">
          <v-alert type="error" variant="tonal" density="compact" class="mb-3">{{ loadError }}</v-alert>
          <v-btn variant="text" @click="hydrateContext">Повторить</v-btn>
        </template>
        <v-alert v-else-if="loadPhase === 'incomplete'" type="warning" variant="tonal" density="compact">
          Нет листа участника для этого действия.
        </v-alert>
        <template v-else>
          <v-autocomplete
            v-model="checkCode"
            :items="checkItems"
            item-title="title"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
            label="Проверка"
            class="mb-3"
            auto-select-first
            :disabled="lockedParticipants"
          />
          <v-btn-toggle
            v-if="canSolo && canPair && !lockedParticipants"
            v-model="launchKind"
            mandatory
            density="compact"
            color="primary"
            variant="outlined"
            class="mb-3"
          >
            <v-btn value="solo">Соло</v-btn>
            <v-btn value="pairwise">Совместная</v-btn>
          </v-btn-toggle>

          <CombatEntitySelect
            v-model="initiatorKey"
            label="Кто бросает"
            :characters="characters"
            :npcs="npcs"
            :initiative-keys="initiativeKeys"
            :disabled="lockedParticipants"
            class="mb-3"
          />

          <div class="check-launch-row">
            <v-btn-toggle
              :model-value="initiatorUseFree ? 'free' : 'characteristic'"
              density="compact"
              variant="outlined"
              color="primary"
              class="mb-0"
              mandatory
              :disabled="formLocked"
              @update:model-value="initiatorUseFree = $event === 'free' || initiatorChars.size === 0"
            >
              <v-btn value="characteristic" :disabled="initiatorChars.size === 0">Характеристика</v-btn>
              <v-btn value="free">Свободный пул</v-btn>
            </v-btn-toggle>
          </div>
          <div v-if="!initiatorUseFree" class="check-launch-row mt-2">
            <v-select
              v-model="initiatorCharacteristic"
              :items="initiatorCharItems"
              item-title="name"
              item-subtitle="valueLabel"
              item-value="code"
              density="compact"
              variant="outlined"
              hide-details
              label="Характеристика"
              :disabled="formLocked || (!overrideAllowed && !!selectedSpec?.characteristic_code)"
            />
            <ClampedNumberField
              v-model="initiatorAdv"
              :min="-ROLL_ADV_MAX"
              :max="ROLL_ADV_MAX"
              density="compact"
              hide-details
              label="Преим./помехи"
              :disabled="formLocked"
            />
          </div>
          <div v-else class="mt-2">
            <DimensionalNumberInput
              v-model="initiatorFreeValue"
              label="Кубы"
              :min="ROLL_DICE_COUNT_MIN"
              :max="ROLL_DICE_COUNT_MAX"
              :size-min="ROLL_DIE_FACES_MIN"
              :size-max="ROLL_DIE_FACES_MAX"
              :disabled="formLocked"
            />
            <div class="check-launch-row mt-2">
              <ClampedNumberField
                v-model="initiatorFreeEfficiency"
                :min="ROLL_EFFICIENCY_MIN"
                :max="ROLL_EFFICIENCY_MAX"
                density="compact"
                hide-details
                label="Эффективность"
                :disabled="formLocked"
              />
              <ClampedNumberField
                v-model="initiatorAdv"
                :min="-ROLL_ADV_MAX"
                :max="ROLL_ADV_MAX"
                density="compact"
                hide-details
                label="Преим./помехи"
                :disabled="formLocked"
              />
            </div>
          </div>
          <ConcentrationTokenOption
            v-model="spendConcentration"
            :version="modelOf(initiatorKey)?.effectiveVersion ?? null"
            :overlay="overlayOf(initiatorKey)"
            :rules="rules"
            :check-code="checkCode"
            :characteristic-code="initiatorUseFree ? null : initiatorCharacteristic"
            :disabled="formLocked || initiatorBlockLocked"
          />

          <KnowledgeCheckLaunchFields
            v-if="isKnowledgeCheck && launchKind === 'solo'"
            v-model:field-code="knowledgeFieldCode"
            v-model:slot-text="knowledgeSlotText"
            v-model:band="knowledgeBand"
            :rules="rules"
            :abilities="knowledgeAbilities"
            :hint-text="knowledgeHintText"
          />

          <template v-if="launchKind === 'solo'">
            <div v-if="fromState" class="text-caption text-medium-emphasis mt-3">Сложность: {{ fromStateLabel }}</div>
            <div v-else-if="askDifficulty && canEdit" class="mt-3">
              <DimensionalNumberInput
                v-model="askDifficultyValue"
                label="Сложность"
                :min="0"
                :max="40"
                :size-min="-3"
                :size-max="3"
              />
            </div>
            <div v-else class="text-caption text-medium-emphasis mt-3">Сложность {0|0}</div>
          </template>

          <template v-else>
            <CombatEntitySelect
              v-model="opponentKey"
              label="Оппонент"
              :characters="characters"
              :npcs="npcs"
              :initiative-keys="initiativeKeys"
              :exclude="initiatorKey ? [initiatorKey] : []"
              :disabled="lockedParticipants"
              class="mt-3 mb-3"
            />
            <div class="check-launch-row">
              <v-btn-toggle
                :model-value="opponentUseFree ? 'free' : 'characteristic'"
                density="compact"
                variant="outlined"
                color="primary"
                mandatory
                :disabled="formLocked"
                @update:model-value="opponentUseFree = $event === 'free' || opponentChars.size === 0"
              >
                <v-btn value="characteristic" :disabled="opponentChars.size === 0">Характеристика</v-btn>
                <v-btn value="free">Свободный пул</v-btn>
              </v-btn-toggle>
            </div>
            <div v-if="!opponentUseFree" class="check-launch-row mt-2">
              <v-select
                :model-value="opponentCharacteristic"
                :items="opponentCharItems"
                item-title="name"
                item-subtitle="valueLabel"
                item-value="code"
                density="compact"
                variant="outlined"
                hide-details
                label="Характеристика оппонента"
                :disabled="formLocked || (!overrideAllowed && !!selectedSpec?.characteristic_code)"
                @update:model-value="
                  opponentTouched = true;
                  opponentCharacteristic = $event as string;
                "
              />
              <ClampedNumberField
                v-model="opponentAdv"
                :min="-ROLL_ADV_MAX"
                :max="ROLL_ADV_MAX"
                density="compact"
                hide-details
                label="Преим./помехи"
                :disabled="formLocked"
              />
            </div>
            <div v-else class="mt-2">
              <DimensionalNumberInput
                v-model="opponentFreeValue"
                label="Кубы"
                :min="ROLL_DICE_COUNT_MIN"
                :max="ROLL_DICE_COUNT_MAX"
                :size-min="ROLL_DIE_FACES_MIN"
                :size-max="ROLL_DIE_FACES_MAX"
                :disabled="formLocked"
              />
              <div class="check-launch-row mt-2">
                <ClampedNumberField
                  v-model="opponentFreeEfficiency"
                  :min="ROLL_EFFICIENCY_MIN"
                  :max="ROLL_EFFICIENCY_MAX"
                  density="compact"
                  hide-details
                  label="Эффективность"
                  :disabled="formLocked"
                />
                <ClampedNumberField
                  v-model="opponentAdv"
                  :min="-ROLL_ADV_MAX"
                  :max="ROLL_ADV_MAX"
                  density="compact"
                  hide-details
                  label="Преим./помехи"
                  :disabled="formLocked"
                />
              </div>
            </div>
            <ConcentrationTokenOption
              v-if="offer !== null"
              v-model="opponentSpendConcentration"
              :version="modelOf(opponentKey)?.effectiveVersion ?? null"
              :overlay="overlayOf(opponentKey)"
              :rules="rules"
              :check-code="checkCode"
              :characteristic-code="opponentUseFree ? null : opponentCharacteristic"
              :disabled="formLocked || opponentBlockLocked"
            />
          </template>

          <v-alert v-if="statusHint" type="info" variant="tonal" density="compact" class="mt-3">{{
            statusHint
          }}</v-alert>
          <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-3">{{ error }}</v-alert>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-btn
          v-if="launchKind === 'pairwise' && offer"
          variant="text"
          color="error"
          :loading="busy"
          :disabled="loadPhase !== 'ready'"
          @click="submitCancel"
          >Игнорировать</v-btn
        >
        <v-spacer />
        <v-btn
          v-if="myTurn"
          variant="tonal"
          :loading="busy"
          :disabled="loadPhase !== 'ready' || formLocked"
          @click="submitRevise"
        >
          Вернуть правку
        </v-btn>
        <v-btn
          color="primary"
          variant="tonal"
          prepend-icon="mdi-dice-d6"
          :loading="busy"
          :disabled="
            loadPhase !== 'ready' || waitingOnOther || (launchKind === 'pairwise' && !opponentKey) || !initiatorKey
          "
          @click="submit"
        >
          {{ primaryLabel }}
        </v-btn>
        <v-btn variant="text" @click="close">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.check-launch-row {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  align-items: flex-start;
}
.check-launch-row :deep(.v-select) {
  flex: 1 1 220px;
  min-width: 180px;
}
.check-launch-row :deep(.v-number-input) {
  flex: 1 1 150px;
  min-width: 130px;
  max-width: 220px;
}
</style>
