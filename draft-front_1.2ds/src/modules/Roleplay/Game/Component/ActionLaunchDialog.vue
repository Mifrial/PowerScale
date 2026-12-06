<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { ProcessStep } from '@/modules/Roleplay/Rule/Dto/Ability/ProcessStep';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type {
  HorizontalMovementDirection,
  VerticalMovementDirection,
} from '@/modules/Roleplay/Rule/Dto/Ability/MovementOperation';
import type { ActionOperationRequest } from '@/modules/Roleplay/Game/Dto/ActionOperationRequest';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CombatActionOption } from '@/modules/Roleplay/Game/Utils/combatActions';
import type { ActionLaunchHint } from '@/modules/Roleplay/Game/Dto/ActionLaunchHint';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { actionOperationResolutionService, getGameApi } from '@/modules/Roleplay/Game/init';
import { resolveLaunchLoad } from '@/modules/Roleplay/Game/Utils/launchLoadState';
import {
  characterOverviewService,
  characterHandsService,
  movementContextService,
} from '@/modules/Roleplay/Character/init';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import { lastStrikeService } from '@/modules/Roleplay/Game/Service/Instance/lastStrikeService';
import { strikeManeuverService } from '@/modules/Roleplay/Game/Service/Instance/strikeManeuverService';
import { actionExecutionService } from '@/modules/Roleplay/Game/Service/Instance/actionExecutionService';
import {
  asActionAbilitySpec,
  asProcessAbilitySpec,
  findRuleByRef,
  actionRefEquals,
  resourceCosts,
  turnResourceCode,
} from '@/modules/Roleplay/Game/Utils/combatActions';
import { processSessionService } from '@/modules/Roleplay/Game/Service/Instance/processSessionService';
import type { ChatSpeaker } from '@/modules/Messages/Chat/Dto/ChatSpeaker';
import { combatChatSendService } from '@/modules/Roleplay/Game/Service/Instance/combatChatSendService';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import WoundActionLaunchFields from '@/modules/Roleplay/Game/Component/WoundActionLaunchFields.vue';
import CombatEntitySelect from '@/modules/Roleplay/Game/Component/CombatEntitySelect.vue';
import { MOVEMENT_DIRECTION_LABELS } from '@/modules/Roleplay/Game/Constant/Movement/MOVEMENT_DIRECTION_LABELS';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { woundActionLaunchService } from '@/modules/Roleplay/Game/Service/Instance/woundActionLaunchService';
import { actionLaunchCatalogService } from '@/modules/Roleplay/Game/Service/Instance/actionLaunchCatalogService';
import { woundInstanceService } from '@/modules/Roleplay/Game/Service/Instance/woundInstanceService';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { gamePhpCommandService } from '@/modules/Roleplay/Game/Service/Instance/gamePhpCommandService';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';
import { committedActionService } from '@/modules/Roleplay/Game/Service/Instance/committedActionService';
import { committedActionFlowService } from '@/modules/Roleplay/Game/Service/Instance/committedActionFlowService';
import { actionStateChoicesService } from '@/modules/Roleplay/Game/Service/Instance/actionStateChoicesService';
import { concomitantRiderViewService } from '@/modules/Roleplay/Game/Service/Instance/concomitantRiderViewService';
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import ActionStateChoicesFields from '@/modules/Roleplay/Game/Component/ActionStateChoicesFields.vue';

const props = defineProps<{
  open: boolean;
  gameId: number;
  chatId: number | null;
  characters: GameCharacterMembership[];
  npcs: GameNpc[];
  rules: Rule[];
  mechanics: Mechanic[];
  canEdit: boolean;
  currentUserId: number | null;
  activeSpeakerKey: string | null;
  launchHint?: ActionLaunchHint | null;
  runtimeProjections?: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  /** Проверяемая сцена: движение идёт с карты, а не из окна действий. */
  movementFromMap?: boolean;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  settled: [];
  'overlay-changed': [];
  'launch-process-step': [payload: { session: ProcessSession; stepCode: string; attack: AttackOverview }];
  'process-aborted': [payload: { entityKey: CombatEntityKey; name: string }];
}>();

const overlays = ref<GameCombatOverlay[]>([]);
const pendingEffectsByEntity = ref<Record<CombatEntityKey, PendingActionEffect[]>>({});
const processSessionsByEntity = ref<Record<CombatEntityKey, ProcessSession>>({});
const committedSessionsByEntity = ref<Record<CombatEntityKey, CommittedActionSession>>({});
/** Живые сопутствующие действия текущего исполнителя из контекста боя. */
const riders = ref<ConcomitantRider[]>([]);
/** Выбранные коды каталога состояний при объявлении действия. */
const chosenStateCodes = ref<Record<string, Record<string, string[]>>>({});
const stretchConfirmOpen = ref(false);
const stretchAccepted = ref(false);
const debtOpened = ref(false);
const selectedRuleId = ref<string | null>(null);
const selectedProcessStepCode = ref<string | null>(null);
const selectedProcessAttackKey = ref<string | null>(null);
const chosenActionOdCost = ref(0);
const showReactions = ref(false);
const busy = ref(false);
const error = ref<string | null>(null);
const loadPhase = ref<'loading' | 'error' | 'incomplete' | 'ready'>('loading');
const loadError = ref<string | null>(null);
const stretchReloadPending = ref(false);
let loadGeneration = 0;
let loadAbort: AbortController | null = null;
const selectedHorizontalDirection = ref<HorizontalMovementDirection | null>(null);
const selectedVerticalDirection = ref<VerticalMovementDirection | null>(null);
const horizontalDistance = ref<DimensionalNumberValue | null>(null);
const verticalDistance = ref<DimensionalNumberValue | null>(null);
const woundTargetKey = ref<CombatEntityKey | null>(null);
const woundIndices = ref<number[]>([]);
const currentSpeed = ref<CurrentSpeed>({
  horizontal: { stepsPerActionPoint: 0, direction: null },
  vertical: { stepsPerActionPoint: 0, direction: null },
});
const sendChat = combatChatSendService.sendCombatChat(props.gameId);

const actorKey = computed<CombatEntityKey | null>(() => {
  const key = props.activeSpeakerKey;

  return key && key !== 'gm' ? (key as CombatEntityKey) : null;
});

const actorVersion = computed(() => {
  if (!actorKey.value) return null;
  const overlay = overlays.value.find((item) => item.entityKey === actorKey.value) ?? null;

  return combatCardModelService.combatCardModel(
    actorKey.value,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlay,
    props.runtimeProjections?.[actorKey.value] ?? null,
  ).effectiveVersion;
});

const { keywords, fetchTags } = useKeywords();

onMounted(() => {
  void fetchTags();
});

const actorOverview = computed(() =>
  actorVersion.value ? characterOverviewService.build(actorVersion.value, props.rules, keywords.value) : null,
);
const actorMovementStep = computed(() =>
  movementContextService.resolveMovementStep(actorVersion.value ?? undefined, props.rules),
);

const actions = computed<CombatActionOption[]>(() =>
  actionLaunchCatalogService.listOptions({
    rules: props.rules,
    currentSpeed: currentSpeed.value,
    actorVersion: actorVersion.value,
    woundOverlay: overlays.value.find((item) => item.entityKey === woundTargetKey.value) ?? null,
    hideMovement: props.movementFromMap === true,
  }),
);

const visibleActions = computed(() => actions.value.filter((action) => action.isReaction === showReactions.value));
const activeProcess = computed(() => (actorKey.value ? processSessionsByEntity.value[actorKey.value] : undefined));
const activeCommitted = computed(() =>
  actorKey.value ? (committedSessionsByEntity.value[actorKey.value] ?? null) : null,
);
const processRule = computed(() =>
  activeProcess.value ? (findRuleByRef(props.rules, activeProcess.value.processRuleCode) ?? null) : null,
);
const processRuleSpec = computed(() => (processRule.value ? asProcessAbilitySpec(processRule.value) : null));
const isConcomitantProcess = computed(() => processRuleSpec.value?.concomitant === true);
const canStopActiveProcess = computed(() => {
  const session = activeProcess.value;
  if (!session) return false;

  return processSessionService.planNormalInterrupt(processRuleSpec.value, session.currentStepCode, processRule.value)
    .allowed;
});
const selectableActions = computed(() => {
  if (activeCommitted.value && !gamePhpMode.isEnabled()) {
    return visibleActions.value.filter((action) => action.combatAction === 'wait');
  }
  if (!activeProcess.value) return visibleActions.value;

  return visibleActions.value.filter(
    (action) => !action.isProcess || actionRefEquals(action, activeProcess.value?.processRuleCode, props.rules),
  );
});
const selectedAction = computed(
  () =>
    selectableActions.value.find(
      (action) => action.ruleCode === selectedRuleId.value || action.code === selectedRuleId.value,
    ) ?? null,
);
const selectedActionRule = computed(() => findRuleByRef(props.rules, selectedAction.value?.code) ?? null);
const stateChoiceGroups = computed(() =>
  actionStateChoicesService.list({
    rule: selectedActionRule.value,
    rules: props.rules,
    version: actorVersion.value,
  }),
);
/** У карточки объявлен выбор кодов, но каталог/параметр не находятся — объявлять нечего. */
const stateChoicesBroken = computed(() => {
  const spec = selectedActionRule.value?.spec;
  const effects = spec && 'action_effects' in spec ? spec.action_effects : undefined;
  const declared =
    Array.isArray(effects) &&
    effects.some((effect) => effect.type === 'apply_state' && Object.keys(effect.choices ?? {}).length > 0);

  return declared && stateChoiceGroups.value.length === 0;
});
const stateChoicesIncomplete = computed(
  () =>
    stateChoicesBroken.value ||
    (stateChoiceGroups.value.length > 0 &&
      !actionStateChoicesService.complete(stateChoiceGroups.value, chosenStateCodes.value)),
);
const selectedRider = computed(() => {
  const action = selectedAction.value;

  return action ? (riders.value.find((rider) => rider.actionCode === action.code) ?? null) : null;
});
const selectedRiderProgressLabel = computed(() => {
  const rider = selectedRider.value;
  if (!rider) return '';

  return rider.required > 0 ? `набрано ${rider.progress} из ${rider.required}` : `набрано ${rider.progress}`;
});
const selectedRiderCodesLabel = computed(() => {
  const rider = selectedRider.value;
  if (!rider) return '';

  return concomitantRiderViewService.rows([rider], props.rules)[0]?.codesLabel ?? '';
});
const actorSnapshot = computed(() =>
  lastStrikeService.snapshotOf(actorKey.value ? (pendingEffectsByEntity.value[actorKey.value] ?? []) : []),
);
const followUpTargetKey = ref<CombatEntityKey | null>(null);
const needsFollowUpTarget = computed(
  () =>
    actionEffectService.requiresPreviousAttack(selectedActionRule.value) ||
    strikeManeuverService.isManeuver(selectedActionRule.value),
);
const followUpExclude = computed(() =>
  lastStrikeService.excludeForSelect(selectedActionRule.value, actorSnapshot.value, actorKey.value, [
    ...props.characters.map((membership) => `character:${membership.characterId}`),
    ...props.npcs.map((npc) => `npc:${npc.id}`),
  ]),
);
function isActionItemDisabled(item: CombatActionOption): boolean {
  if (actionPointsLimit.value < 1 && item.combatAction !== 'wait') return true;
  if (gamePhpMode.isEnabled() && activeCommitted.value) return true;
  // Живой попутчик этой карточки ещё копит прогресс — повторное объявление запрещено.
  if (riders.value.some((rider) => rider.actionCode === item.code)) return true;
  const spec = asActionAbilitySpec(findRuleByRef(props.rules, item.code));
  const requiredHands = characterHandsService.getRequiredHands(spec?.action_components);
  if (requiredHands > characterHandsService.getRemainingHands(actorVersion.value?.inventory ?? [], props.rules))
    return true;
  const allowed = lastStrikeService.followUpTargetKeys(findRuleByRef(props.rules, item.code), actorSnapshot.value);
  if (allowed !== null && allowed.length === 0) return true;
  // Объявление сопутствующего действия бесплатно: его цена — цель по ОД, не платёж.
  if (item.isConcomitant) return false;
  if (item.isVariableCost) return false;
  if (item.odCost <= actionPoints.value) return false;

  return !committedActionService.canStretch(item);
}

const selectedActionOdCost = computed(() => {
  const action = selectedAction.value;
  if (!action) return 0;
  if (woundActionLaunchService.isBandage(action.code)) {
    const overlay = overlays.value.find((item) => item.entityKey === woundTargetKey.value) ?? null;

    return woundActionLaunchService.bandageOd(actorVersion.value, overlay);
  }
  if (woundActionLaunchService.isSqueeze(action.code)) {
    return woundActionLaunchService.squeezeOd(woundIndices.value.length);
  }
  if (action.isVariableCost) return chosenActionOdCost.value;

  return action.odCost;
});
const stretchWarnText = computed(() => {
  const action = selectedAction.value;
  if (!action) return '';

  return committedActionService.warnText(action.name, selectedActionOdCost.value, actionPoints.value);
});
const processSteps = computed(() => {
  if (!selectedAction.value?.process) return [];
  const session =
    activeProcess.value && actionRefEquals(selectedAction.value, activeProcess.value.processRuleCode, props.rules)
      ? activeProcess.value
      : null;

  return processSessionService.visibleSteps(selectedAction.value.process, session);
});
const processAttacks = computed(() => {
  const action = selectedAction.value;
  if (!action?.process || !actorOverview.value) return [];
  const rule = processRule.value ?? findRuleByRef(props.rules, action.code);
  const keywordIds = rule?.keywordIds ?? [];
  const melee = keywordIds.includes(1);
  const ranged = keywordIds.includes(2);

  return actorOverview.value.attacks.filter(
    (attack) =>
      (!melee && !ranged) || (melee && attack.profileType === 'strike') || (ranged && attack.profileType !== 'strike'),
  );
});
const selectedProcessAttack = computed<AttackOverview | null>(
  () =>
    processAttacks.value.find(
      (attack) => `${attack.itemRuleCode}:${attack.profileType}` === selectedProcessAttackKey.value,
    ) ?? null,
);
const selectedProcessStep = computed(
  () => processSteps.value.find((step) => step.code === selectedProcessStepCode.value) ?? null,
);
const isStrikeStep = computed(() => {
  const step = selectedProcessStep.value;

  return step ? processSessionService.executionOf(step) === 'strike' : false;
});
const isDescriptiveStep = computed(() => {
  const step = selectedProcessStep.value;

  return step ? processSessionService.executionOf(step) === 'none' : false;
});
const isServerDescriptiveStep = computed(() => gamePhpMode.isEnabled() && isDescriptiveStep.value);
const selectedMovementOperations = computed(() => {
  if (isServerDescriptiveStep.value) return [];
  const operations = selectedAction.value?.isProcess
    ? selectedProcessStep.value?.operations
    : selectedAction.value?.operations;

  return operations?.filter((operation) => operation.type === 'movement') ?? [];
});
const isMovementProcess = computed(
  () =>
    selectedAction.value?.process?.steps.some((step) =>
      step.operations?.some((operation) => operation.type === 'movement'),
    ) ?? false,
);
const movementContext = computed(() => ({
  currentMovementStep: actorMovementStep.value,
  characteristicValues: new Map(
    actorOverview.value?.characteristics.flatMap((characteristic) => {
      const rule = props.rules.find((item) => item.code === characteristic.ruleCode);

      return rule ? [[rule.code, characteristic.value] as const] : [];
    }),
  ),
}));
const horizontalMovementBounds = computed(() => {
  const operation = selectedMovementOperations.value[0];

  return operation
    ? actionOperationResolutionService.movementBounds(operation, 'horizontal', movementContext.value)
    : null;
});
const verticalMovementBounds = computed(() => {
  const operation = selectedMovementOperations.value[0];

  return operation
    ? actionOperationResolutionService.movementBounds(operation, 'vertical', movementContext.value)
    : null;
});
const horizontalMovementMaxLabel = computed(() =>
  horizontalMovementBounds.value ? new DimensionalNumber(horizontalMovementBounds.value.max).toString() : null,
);
const verticalMovementMaxLabel = computed(() =>
  verticalMovementBounds.value ? new DimensionalNumber(verticalMovementBounds.value.max).toString() : null,
);
const movementInputError = computed(() => {
  const checks = [
    { value: horizontalDistance.value, bounds: horizontalMovementBounds.value, label: 'Горизонтальная' },
    { value: verticalDistance.value, bounds: verticalMovementBounds.value, label: 'Вертикальная' },
  ];
  for (const check of checks) {
    if (!check.value || !check.bounds) continue;
    const comparison = new DimensionalNumber(check.value).compare(new DimensionalNumber(check.bounds.max));
    if (comparison > 0) {
      return `${check.label} дистанция больше максимальной (${new DimensionalNumber(check.bounds.max).toString()})`;
    }
  }

  return null;
});
const horizontalDirectionOptions = computed(
  () =>
    selectedMovementOperations.value[0]?.allowedDirections.horizontal.map((value) => ({
      value,
      title: MOVEMENT_DIRECTION_LABELS[value],
    })) ?? [],
);
const verticalDirectionOptions = computed(
  () =>
    selectedMovementOperations.value[0]?.allowedDirections.vertical.map((value) => ({
      value,
      title: MOVEMENT_DIRECTION_LABELS[value],
    })) ?? [],
);
const actionPoints = computed(() => {
  if (!actorOverview.value) return 0;
  const resource = attackDamageService.actionPointsResource(actorOverview.value, props.rules);

  return resource?.current.base ?? 0;
});
const actionPointsLimit = computed(() => {
  if (!actorOverview.value) return 0;
  const resource = attackDamageService.actionPointsResource(actorOverview.value, props.rules);

  return resource?.max.base ?? 0;
});
const incapacitated = computed(() => actionPointsLimit.value < 1 && selectedAction.value?.combatAction !== 'wait');
const processStepApCost = computed(() => (selectedProcessStep.value ? stepCost(selectedProcessStep.value) : 0));
const processStepCostLabel = computed(() =>
  selectedProcessStep.value ? stepCostLabel(selectedProcessStep.value) : '',
);

function stepCost(step: ProcessStep): number {
  return processSessionService.stepCost(step, turnResourceCode(props.rules), actionPointsLimit.value);
}

function stepCostLabel(step: ProcessStep): string {
  const resource = turnResourceCode(props.rules);
  const turnCount = step.costs
    .filter((cost) => cost.resource_code === resource)
    .reduce((total, cost) => {
      const amount = cost.amount;
      if (typeof amount !== 'object' || !('type' in amount) || amount.type !== 'turn') return total;

      return total + amount.count;
    }, 0);
  const apLabel = `${stepCost(step)} ОД`;

  return turnCount > 0 ? `${turnCount} ${turnCount === 1 ? 'ход' : 'хода'} (${apLabel})` : apLabel;
}

function versionOf(key: CombatEntityKey): typeof actorVersion.value {
  const overlay = overlays.value.find((item) => item.entityKey === key) ?? null;

  return combatCardModelService.combatCardModel(
    key,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlay,
    props.runtimeProjections?.[key] ?? null,
  ).effectiveVersion;
}

const woundTargetVersion = computed(() => (woundTargetKey.value ? versionOf(woundTargetKey.value) : null));

function speakerFor(key: CombatEntityKey): ChatSpeaker {
  if (key.startsWith('npc:')) {
    const id = Number(key.slice(4));
    const npc = props.npcs.find((item) => item.id === id);

    return { kind: 'npc', npcId: id, npcName: npc?.name ?? 'НПС' };
  }
  const id = Number(key.slice(10));
  const character = props.characters.find((item) => item.characterId === id);

  return { kind: 'character', characterId: id, characterName: character?.characterName ?? 'Персонаж' };
}

function isAbortError(cause: unknown): boolean {
  return cause instanceof Error && cause.name === 'AbortError';
}

async function hydrate(): Promise<void> {
  loadAbort?.abort();
  const controller = new AbortController();
  loadAbort = controller;
  const generation = ++loadGeneration;
  loadPhase.value = 'loading';
  loadError.value = null;
  stretchReloadPending.value = false;
  const api = getGameApi();
  const signal = controller.signal;
  const actor = actorKey.value;
  riders.value = gamePhpBattleContext.ridersOf(actor);
  try {
    const reads: [
      Promise<GameCombatOverlay[]>,
      Promise<Record<CombatEntityKey, PendingActionEffect[]>>,
      Promise<Record<CombatEntityKey, ProcessSession>>,
      Promise<Record<CombatEntityKey, CommittedActionSession>>,
      Promise<CurrentSpeed | null>,
    ] = [
      api.getCombatOverlays(props.gameId, signal),
      api.getPendingActionEffects(props.gameId, signal),
      api.getProcessSessions(props.gameId, signal),
      api.getCommittedActionSessions(props.gameId, signal),
      actor ? api.getCurrentSpeed(props.gameId, actor, signal) : Promise.resolve(null),
    ];
    const [nextOverlays, nextPending, nextProcesses, nextCommitted, nextSpeed] = await Promise.all(reads);
    if (generation !== loadGeneration) return;
    const outcome = resolveLaunchLoad({
      overlays: { ok: true as const, value: nextOverlays },
      pending: { ok: true as const, value: nextPending },
      processes: { ok: true as const, value: nextProcesses },
      committed: { ok: true as const, value: nextCommitted },
      ...(nextSpeed ? { speed: { ok: true as const, value: nextSpeed } } : {}),
    });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;

      return;
    }
    overlays.value = outcome.values.overlays;
    pendingEffectsByEntity.value = outcome.values.pending;
    processSessionsByEntity.value = outcome.values.processes;
    committedSessionsByEntity.value = outcome.values.committed;
    if (nextSpeed) currentSpeed.value = nextSpeed;
    const activeProcessCode = activeProcess.value?.processRuleCode ?? null;
    const activeProcessAction = activeProcessCode
      ? selectableActions.value.find((action) => actionRefEquals(action, activeProcessCode, props.rules))
      : null;
    selectedRuleId.value =
      props.launchHint?.actionCode ?? activeProcessAction?.code ?? selectableActions.value[0]?.code ?? null;
    selectedProcessStepCode.value = null;
    selectedProcessAttackKey.value = null;
    loadPhase.value = !actorKey.value || !actorVersion.value ? 'incomplete' : 'ready';
  } catch (cause) {
    if (generation !== loadGeneration || isAbortError(cause)) return;
    const outcome = resolveLaunchLoad({ overlays: { ok: false as const, cause } });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;
    }
  }
}

function operationRequestsOf(): ActionOperationRequest[] {
  if (!selectedMovementOperations.value.length) return [];
  const request: NonNullable<ActionOperationRequest['movement']> = {};
  if (selectedHorizontalDirection.value && horizontalDistance.value) {
    request.horizontal = {
      direction: selectedHorizontalDirection.value,
      distance: horizontalDistance.value,
    };
  }
  if (selectedVerticalDirection.value && verticalDistance.value) {
    request.vertical = {
      direction: selectedVerticalDirection.value,
      distance: verticalDistance.value,
    };
  }

  return [{ movement: request }];
}

function otherResourceCosts() {
  const action = selectedAction.value;
  if (!action) return [];
  const spec = asActionAbilitySpec(findRuleByRef(props.rules, action.ruleCode));

  const pool = turnResourceCode(props.rules);

  return resourceCosts(spec?.action_components, action.isVariableCost ? chosenActionOdCost.value : 0, pool).filter(
    (cost) => cost.resourceCode !== pool && cost.amount > 0,
  );
}

function assertOtherResourceCosts(): void {
  const overview = actorOverview.value;
  for (const cost of otherResourceCosts()) {
    const resource = overview?.resources.find((item) => item.ruleCode === cost.resourceCode);
    const name = findRuleByRef(props.rules, cost.resourceCode)?.name ?? cost.resourceCode;
    if (!resource || resource.current.base < cost.amount) {
      throw new Error(`Недостаточно ${name}`);
    }
  }
}

async function payOtherResourceCosts(key: CombatEntityKey): Promise<void> {
  const overview = actorOverview.value;
  let pending = pendingEffectsByEntity.value[key] ?? [];
  let changed = false;
  for (const cost of otherResourceCosts()) {
    const resource = overview?.resources.find((item) => item.ruleCode === cost.resourceCode);
    if (!resource) continue;
    const next = attackDamageService.spendActionPoints(resource.current, cost.amount);
    await getGameApi().setCombatResource(props.gameId, key, resource.ruleCode, next);
    pending = actionEffectService.consumeResource(pending, cost.resourceCode, cost.amount);
    changed = true;
  }
  if (!changed) return;
  pendingEffectsByEntity.value = { ...pendingEffectsByEntity.value, [key]: pending };
  await getGameApi().setCombatActionEffects(props.gameId, key, pending);
}

async function interruptProcessBeforeAction(key: CombatEntityKey): Promise<void> {
  const session = activeProcess.value;
  if (!session || isConcomitantProcess.value) return;
  const rule = processRule.value;
  const interrupt = processSessionService.planNormalInterrupt(processRuleSpec.value, session.currentStepCode, rule);
  if (!interrupt.allowed) throw new Error('Текущий процесс нельзя прервать обычным способом');
  if (gamePhpMode.isEnabled()) {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) throw new Error('Бой ещё не известен');
    const result = await getGameApi().abortProcess({
      gameId: props.gameId,
      idempotencyKey: createRandomId(),
      battleId,
      expectedBattleVersion: gamePhpBattleContext.battleVersion,
      expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[key] ?? 1,
      mode: 'normal',
    });
    if (result.pendingActionEffects) {
      pendingEffectsByEntity.value = { ...result.pendingActionEffects };
    }
    if (typeof result.sheetVersion === 'number') {
      gamePhpBattleContext.rememberSheet(key, result.sheetVersion);
    }
  } else {
    await getGameApi().setProcessSession(props.gameId, key, null);
    pendingEffectsByEntity.value = {
      ...pendingEffectsByEntity.value,
      [key]: [...(pendingEffectsByEntity.value[key] ?? []), ...interrupt.completionEffects],
    };
  }
  emit('process-aborted', { entityKey: key, name: rule?.name ?? 'Процесс' });
  const nextProcesses = { ...processSessionsByEntity.value };
  delete nextProcesses[key];
  processSessionsByEntity.value = nextProcesses;
}

async function submit(): Promise<void> {
  const key = actorKey.value;
  const action = selectedAction.value;
  if (!key || !action) throw new Error('Выберите действие');
  if (action.isReaction) throw new Error('Реакция объявляется в окне боя, а не как обычное действие');
  if (incapacitated.value) throw new Error('Лимит ОД 0 — персонаж не может действовать. Передайте ход');
  if (gamePhpMode.isEnabled() && activeCommitted.value) {
    throw new Error(`Сначала доплатите долг ОД: осталось ${activeCommitted.value.remainingOd} — или сорвите действие`);
  }
  const speaker = speakerFor(key);
  const operationRequests = operationRequestsOf();
  if (movementInputError.value) throw new Error(movementInputError.value);
  if (woundActionLaunchService.isWoundAction(action.code)) {
    assertWoundActionReady(action.code);
    if (gamePhpMode.isEnabled()) {
      await interruptProcessBeforeAction(key);
      await applyWoundAction(action.code);

      return;
    }
  }
  if (action.isProcess) {
    const stepCode = selectedProcessStepCode.value;
    const attack = selectedProcessAttack.value;
    if (!action.process || !stepCode) throw new Error('Выберите шаг процесса');
    const session =
      activeProcess.value ?? processSessionService.start(props.gameId, key, action.ruleCode, action.process);
    const step = action.process.steps.find((item) => item.code === stepCode);
    if (!step) throw new Error('Шаг процесса не найден');
    const execution = processSessionService.executionOf(step);
    if (execution === 'none') throw new Error('Шаг без исполнения пока нельзя объявить');
    if (gamePhpMode.isEnabled() && execution === 'action') {
      await applyDeclaredAction(processRule.value ?? actionRuleOf(action.ruleCode), {
        processRuleCode: action.ruleCode,
        processStepCode: stepCode,
      });

      return;
    }
    if (processStepApCost.value > actionPoints.value) throw new Error('Недостаточно ОД для шага процесса');
    if (step.operations?.length || isMovementProcess.value) {
      const version = versionOf(key);
      if (!version) throw new Error('Лист участника не найден');
      const resolution = await actionExecutionService.execute({
        gameId: props.gameId,
        entityKey: key,
        version,
        rule: processRule.value ?? actionRuleOf(action.ruleCode),
        action,
        rules: props.rules,
        mechanics: props.mechanics,
        pendingEffects: pendingEffectsByEntity.value[key] ?? [],
        actionPointCost: processStepApCost.value,
        attackerName: speaker.kind === 'character' ? speaker.characterName : 'НПС',
        chatId: props.chatId,
        speaker,
        sendChat,
        operations: step.operations ?? [],
        operationRequests,
        currentMovementStep: actorMovementStep.value,
        processRuleCode: action.ruleCode,
        processStepName: step.name,
      });
      const resolvedSession = processSessionService.resolveStep(
        session,
        action.process,
        stepCode,
        resolution.resolution.status === 'completed',
      );
      const nextSession = resolvedSession
        ? processSessionService.recordResolution(resolvedSession, resolution.resolution)
        : null;
      await getGameApi().setProcessSession(props.gameId, key, nextSession);
      pendingEffectsByEntity.value = {
        ...pendingEffectsByEntity.value,
        [key]: resolution.effects,
      };
      currentSpeed.value = await getGameApi().getCurrentSpeed(props.gameId, key);
      emit('overlay-changed');

      return;
    }
    if (!attack) throw new Error('Выберите профиль атаки');
    emit('launch-process-step', { session, stepCode, attack });
    emit('update:open', false);

    return;
  }
  const actionRule = findRuleByRef(props.rules, action.code);
  if (!actionRule) throw new Error('Правило действия не найдено в текущей ревизии');
  const actionOd = selectedActionOdCost.value;
  if (action.isVariableCost && actionOd <= 0) throw new Error('Нечего тратить: ОД уже потрачены');
  if (
    gamePhpMode.isEnabled() &&
    !action.isAttack &&
    !action.isProcess &&
    selectedMovementOperations.value.length === 0
  ) {
    await interruptProcessBeforeAction(key);
    await applyDeclaredAction(actionRule);

    return;
  }
  if (actionOd <= 0) throw new Error('Укажите количество ОД');
  if (
    (actionEffectService.requiresPreviousAttack(actionRule) || strikeManeuverService.isManeuver(actionRule)) &&
    !lastStrikeService.canFollowUp(actionRule, actorSnapshot.value, followUpTargetKey.value)
  ) {
    throw new Error('Противодействовать защите можно только сразу после атаки по этой цели');
  }
  if (activeCommitted.value && action.combatAction !== 'wait') {
    throw new Error('Сначала закончи или сорви текущее действие');
  }
  assertOtherResourceCosts();

  if (actionOd > actionPoints.value) {
    if (gamePhpMode.isEnabled() && woundActionLaunchService.isWoundAction(action.code)) {
      throw new Error('Недостаточно ОД для действия');
    }
    if (!committedActionService.canStretch(action) || actionPoints.value <= 0) {
      throw new Error('Недостаточно ОД для действия');
    }
    if (!stretchAccepted.value) {
      stretchConfirmOpen.value = true;

      return;
    }
    stretchAccepted.value = false;
    stretchConfirmOpen.value = false;
    if (woundActionLaunchService.isWoundAction(action.code)) {
      assertWoundActionReady(action.code);
    }
    const version = versionOf(key);
    if (!version) throw new Error('Лист участника не найден');
    await payOtherResourceCosts(key);
    await committedActionFlowService.begin({
      gameId: props.gameId,
      actorKey: key,
      version,
      rules: props.rules,
      action,
      totalOd: actionOd,
      available: actionPoints.value,
      targetKey: woundActionLaunchService.isWoundAction(action.code) ? woundTargetKey.value : key,
      stateIndices: [...woundIndices.value],
      chatId: props.chatId,
      speaker,
      sendChat,
    });
    try {
      committedSessionsByEntity.value = await getGameApi().getCommittedActionSessions(props.gameId);
    } catch (cause) {
      stretchReloadPending.value = true;
      throw cause instanceof Error ? cause : new Error('Не удалось обновить сессию действия');
    }
    emit('overlay-changed');

    return;
  }
  const version = versionOf(key);
  if (!version) throw new Error('Лист участника не найден');
  await payOtherResourceCosts(key);
  await interruptProcessBeforeAction(key);
  const pendingEffects = pendingEffectsByEntity.value[key] ?? [];
  if (action.combatAction === 'wait' && activeCommitted.value) {
    await committedActionFlowService.abort(
      props.gameId,
      activeCommitted.value,
      props.rules,
      props.chatId,
      speaker,
      sendChat,
    );
    const nextCommitted = { ...committedSessionsByEntity.value };
    delete nextCommitted[key];
    committedSessionsByEntity.value = nextCommitted;
  }

  const execution = await actionExecutionService.execute({
    gameId: props.gameId,
    entityKey: key,
    version,
    rule: actionRule,
    action,
    rules: props.rules,
    pendingEffects,
    actionPointCost: actionOd,
    followUpTargetKey: followUpTargetKey.value,
    attackerName:
      speaker.kind === 'character' ? speaker.characterName : speaker.kind === 'npc' ? speaker.npcName : 'Персонаж',
    chatId: props.chatId,
    speaker,
    sendChat,
    operations: action.operations,
    operationRequests,
    currentMovementStep: actorMovementStep.value,
    characteristicValues: new Map(
      actorOverview.value?.characteristics.flatMap((characteristic) => {
        const rule = props.rules.find((item) => item.code === characteristic.ruleCode);

        return rule ? [[rule.code, characteristic.value] as const] : [];
      }),
    ),
    mechanics: props.mechanics,
  });
  const effects = execution.effects;
  pendingEffectsByEntity.value = { ...pendingEffectsByEntity.value, [key]: effects };
  currentSpeed.value = await getGameApi().getCurrentSpeed(props.gameId, key);
  emit('overlay-changed');
  if (woundActionLaunchService.isWoundAction(action.code)) {
    await applyWoundAction(action.code);
  }
}

function assertWoundActionReady(code: string): void {
  const target = woundTargetKey.value;
  if (!target) throw new Error('Выберите цель');
  const version = versionOf(target);
  if (!version) throw new Error('Лист цели не найден');
  const actor = actorKey.value;
  if (!actor) throw new Error('Нет исполнителя');
  if (woundActionLaunchService.isBandage(code)) {
    const index = woundIndices.value[0];
    const state = index != null ? version.states[index] : undefined;
    if (
      state == null ||
      !woundInstanceService.canBandage(state, woundInstanceService.medicHasAid(actorVersion.value))
    ) {
      throw new Error('Эту рану сейчас нельзя перевязать');
    }

    return;
  }
  const indices = woundIndices.value;
  if (indices.length < 1 || indices.length > 2) throw new Error('Выберите одну или две раны');
  if (woundInstanceService.freeHands(actor, versionOf(actor)?.states ?? []) < indices.length) {
    throw new Error('Нет свободных рук для зажима');
  }
  for (const index of indices) {
    const state = version.states[index];
    if (!state || !woundInstanceService.canSqueeze(state)) throw new Error('Эту рану сейчас нельзя зажать');
  }
}

async function applyWoundAction(code: string): Promise<void> {
  const target = woundTargetKey.value;
  if (!target) return;
  const version = versionOf(target);
  if (!version) return;
  const actor = actorKey.value;
  if (!actor) return;
  if (gamePhpMode.isEnabled()) {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) throw new Error('Бой ещё не известен');
    const operation = woundActionLaunchService.isBandage(code) ? 'bandage' : 'hold';
    const indices = woundActionLaunchService.isBandage(code) ? [woundIndices.value[0]] : woundIndices.value;
    for (const index of indices) {
      const state = version.states[index ?? -1];
      if (!state?.id) throw new Error('У раны нет id листа');
      const actorParty = gamePhpCommandService.woundPartyOf(actor);
      await getGameApi().runAction({
        gameId: props.gameId,
        battleId,
        idempotencyKey: createRandomId(),
        expectedVersion: gamePhpBattleContext.battleVersion,
        action: {
          phase: 'declare',
          kind: 'wound',
          code,
          actor: { type: actorParty.kind, id: actorParty.id },
          context: {
            operation,
            target: gamePhpCommandService.woundPartyOf(target),
            stateId: state.id,
            expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[target] ?? 1,
          },
        },
      });
    }
    emit('overlay-changed');

    return;
  }
  if (woundActionLaunchService.isBandage(code)) {
    const index = woundIndices.value[0];
    const state = index != null ? version.states[index] : undefined;
    if (state == null) return;
    await getGameApi().replaceCombatState(
      props.gameId,
      target,
      index,
      woundInstanceService.applyBandage(state, woundInstanceService.medicHasAid(actorVersion.value)),
    );
    await getGameApi().setCombatWoundBandagedOnce(props.gameId, target, true);
    emit('overlay-changed');

    return;
  }
  for (const index of woundIndices.value) {
    const state = versionOf(target)?.states[index];
    if (!state) continue;
    await getGameApi().replaceCombatState(props.gameId, target, index, woundInstanceService.applySqueeze(state, actor));
    emit('overlay-changed');
  }
}

async function applyDeclaredAction(
  rule: Rule,
  process?: { processRuleCode: string; processStepCode: string },
): Promise<void> {
  const key = actorKey.value;
  if (!key) throw new Error('Нет исполнителя');
  const needsTarget = actionEffectService.requiresPreviousAttack(rule) || strikeManeuverService.isManeuver(rule);
  const target = needsTarget ? followUpTargetKey.value : null;
  if (needsTarget && !target) throw new Error('Выберите цель');
  const chosenAmounts =
    selectedAction.value?.isVariableCost === true && turnResourceCode(props.rules) !== ''
      ? { [turnResourceCode(props.rules)]: selectedActionOdCost.value }
      : {};
  const stateParameters = actionStateChoicesService.payload(stateChoiceGroups.value, chosenStateCodes.value);
  const battleId = gamePhpBattleContext.battleId;
  if (battleId === null) throw new Error('Бой ещё не известен');
  debtOpened.value = false;
  const result = await getGameApi().runAction({
    gameId: props.gameId,
    battleId,
    idempotencyKey: createRandomId(),
    expectedVersion: gamePhpBattleContext.battleVersion,
    action: {
      phase: 'declare',
      kind: 'action',
      code: rule.code,
      actor: gamePhpCommandService.participantOf(key),
      context: {
        expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[key] ?? 1,
        followUpTargetKey: target,
        chosenAmounts,
        ...(Object.keys(stateParameters).length ? { stateParameters } : {}),
        ...(process ? { processRuleCode: process.processRuleCode, processStepCode: process.processStepCode } : {}),
      },
    },
  });
  riders.value = gamePhpBattleContext.ridersOf(key);
  if (result.debt === true) {
    // Слот долга открыт: эффекта ещё нет, и объявлять следующее действие
    // нельзя. Сервер — источник истины о сумме, поэтому перечитываем слоты.
    debtOpened.value = true;
    committedSessionsByEntity.value = await getGameApi().getCommittedActionSessions(props.gameId);
    emit('overlay-changed');

    return;
  }
  pendingEffectsByEntity.value = {
    ...pendingEffectsByEntity.value,
    [key]: result.pendingActionEffects?.[key] ?? [],
  };
  emit('overlay-changed');
}

/** Доплата или срыв долга ОД текущего исполнителя. */
async function settleActionDebt(abort: boolean): Promise<void> {
  const key = actorKey.value;
  if (!key) return;
  busy.value = true;
  error.value = null;
  try {
    const result = await gamePhpCommandService.continueOrAbort(getGameApi(), props.gameId, key, abort);
    if (result.refused) {
      error.value = result.refused;

      return;
    }
    if (typeof result.sheetVersion === 'number') gamePhpBattleContext.rememberSheet(key, result.sheetVersion);
    committedSessionsByEntity.value = await getGameApi().getCommittedActionSessions(props.gameId);
    emit('overlay-changed');
    if (abort || result.opened === true) emit('settled');
    if (abort || result.opened === true || (result.remaining ?? 0) <= 0) emit('update:open', false);
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Не удалось закрыть долг ОД';
  } finally {
    busy.value = false;
  }
}

function actionRuleOf(ruleCode: string): Rule {
  const rule = props.rules.find((entry) => entry.code === ruleCode);
  if (!rule) throw new Error('Правило действия не найдено в текущей ревизии');

  return rule;
}

async function reloadStretchSession(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    committedSessionsByEntity.value = await getGameApi().getCommittedActionSessions(props.gameId);
    stretchReloadPending.value = false;
    emit('overlay-changed');
    emit('settled');
    emit('update:open', false);
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Не удалось обновить сессию действия';
  } finally {
    busy.value = false;
  }
}

async function submitSafe(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await submit();
    if (stretchConfirmOpen.value) return;
    if (debtOpened.value) {
      debtOpened.value = false;
      emit('overlay-changed');

      return;
    }
    emit('settled');
    emit('update:open', false);
  } catch (cause) {
    const message = cause instanceof Error ? cause.message : '';
    if (message === 'Game action debt is open') {
      error.value = 'Сначала доплатите долг ОД или сорвите действие';
    } else if (message === 'Game action points limit is zero') {
      error.value = 'Лимит ОД 0 — персонаж не может действовать. Передайте ход';
    } else if (message === 'Game action would leave no action points') {
      error.value = 'Это действие обнулит лимит ОД — персонаж не сможет выйти из состояния';
    } else {
      error.value = message || 'Не удалось выполнить действие';
    }
  } finally {
    busy.value = false;
  }
}

function confirmStretch(): void {
  stretchAccepted.value = true;
  stretchConfirmOpen.value = false;
  void submitSafe();
}

async function stopProcess(): Promise<void> {
  const key = actorKey.value;
  const process = activeProcess.value;
  if (!key || !process) return;
  const rule = processRule.value;
  if (!rule) return;
  const interrupt = processSessionService.planNormalInterrupt(processRuleSpec.value, process.currentStepCode, rule);
  if (!interrupt.allowed) {
    error.value = 'Текущий процесс нельзя прервать обычным способом';

    return;
  }

  busy.value = true;
  error.value = null;
  try {
    if (gamePhpMode.isEnabled()) {
      const battleId = gamePhpBattleContext.battleId;
      if (battleId === null) throw new Error('Бой ещё не известен');
      await getGameApi().abortProcess({
        gameId: props.gameId,
        idempotencyKey: createRandomId(),
        battleId,
        expectedBattleVersion: gamePhpBattleContext.battleVersion,
        expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[key] ?? 1,
        mode: 'normal',
      });
    } else {
      await getGameApi().setProcessSession(props.gameId, key, null);
      const pendingEffects = pendingEffectsByEntity.value[key] ?? [];
      const nextEffects = [...pendingEffects, ...interrupt.completionEffects];
      pendingEffectsByEntity.value = { ...pendingEffectsByEntity.value, [key]: nextEffects };
      await getGameApi().setCombatActionEffects(props.gameId, key, nextEffects);
    }
    const nextSessions = { ...processSessionsByEntity.value };
    delete nextSessions[key];
    processSessionsByEntity.value = nextSessions;
    emit('process-aborted', { entityKey: key, name: rule.name });
    emit('settled');
    emit('update:open', false);
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Не удалось прекратить процесс';
  } finally {
    busy.value = false;
  }
}

watch(
  () => props.open,
  (open) => {
    if (open) void hydrate();
  },
);

watch(selectedRuleId, () => {
  chosenStateCodes.value = {};
});

watch(showReactions, () => {
  if (
    !selectableActions.value.some(
      (action) => action.ruleCode === selectedRuleId.value || action.code === selectedRuleId.value,
    )
  ) {
    selectedRuleId.value = selectableActions.value[0]?.code ?? null;
  }
});

watch(selectedAction, (action) => {
  stretchAccepted.value = false;
  stretchConfirmOpen.value = false;
  chosenActionOdCost.value = action?.isVariableCost ? actionPoints.value : 0;
  const allowed = lastStrikeService.followUpTargetKeys(findRuleByRef(props.rules, action?.code), actorSnapshot.value);
  followUpTargetKey.value = allowed && allowed.length > 0 ? (allowed[0] as CombatEntityKey) : null;
  const hint = props.launchHint;
  if (hint && action?.code === hint.actionCode) {
    woundTargetKey.value = hint.targetKey;
    woundIndices.value = [hint.stateIndex];
  } else {
    woundTargetKey.value = actorKey.value;
    woundIndices.value = [];
  }
  if (!action?.isProcess || !action.process) {
    selectedProcessStepCode.value = null;
    selectedProcessAttackKey.value = null;

    return;
  }
  const movement = action.operations?.find((operation) => operation.type === 'movement');
  selectedHorizontalDirection.value = movement?.allowedDirections.horizontal[0] ?? null;
  selectedVerticalDirection.value = movement?.allowedDirections.vertical[0] ?? null;
  horizontalDistance.value = null;
  verticalDistance.value = null;
  selectedProcessStepCode.value =
    processSteps.value[0]?.code ?? action.process.start_step_code ?? action.process.steps[0]?.code ?? null;
  const attack = isStrikeStep.value ? processAttacks.value[0] : null;
  selectedProcessAttackKey.value = attack ? `${attack.itemRuleCode}:${attack.profileType}` : null;
});
watch(actionPoints, (points) => {
  if (selectedAction.value?.isVariableCost && chosenActionOdCost.value === 0) chosenActionOdCost.value = points;
});
watch(
  processSteps,
  (steps) => {
    if (!steps.some((step) => step.code === selectedProcessStepCode.value)) {
      selectedProcessStepCode.value = steps[0]?.code ?? null;
    }
  },
  { immediate: true },
);
watch(isStrikeStep, (strike) => {
  if (!strike) {
    selectedProcessAttackKey.value = null;

    return;
  }
  const known = processAttacks.value.some(
    (attack) => `${attack.itemRuleCode}:${attack.profileType}` === selectedProcessAttackKey.value,
  );
  if (!known) {
    const attack = processAttacks.value[0];
    selectedProcessAttackKey.value = attack ? `${attack.itemRuleCode}:${attack.profileType}` : null;
  }
});
watch(
  [selectedMovementOperations, horizontalMovementBounds, verticalMovementBounds],
  ([operations, horizontalBounds, verticalBounds]) => {
    const operation = operations[0];
    selectedHorizontalDirection.value = operation?.allowedDirections.horizontal[0] ?? null;
    selectedVerticalDirection.value = operation?.allowedDirections.vertical[0] ?? null;
    horizontalDistance.value = horizontalBounds?.max ?? null;
    verticalDistance.value = verticalBounds?.max ?? null;
  },
  { immediate: true },
);
</script>

<template>
  <v-dialog :model-value="open" max-width="460" @update:model-value="emit('update:open', $event)">
    <v-card>
      <v-card-title>Действие</v-card-title>
      <v-card-text>
        <div v-if="loadPhase === 'loading'" class="d-flex justify-center py-6">
          <v-progress-circular indeterminate />
        </div>
        <template v-else-if="loadPhase === 'error'">
          <v-alert type="error" variant="tonal" density="compact" class="mb-3">{{ loadError }}</v-alert>
          <v-btn variant="text" @click="hydrate">Повторить</v-btn>
        </template>
        <v-alert v-else-if="loadPhase === 'incomplete'" type="warning" variant="tonal" density="compact">
          Нет листа участника для этого действия.
        </v-alert>
        <template v-else>
          <v-alert
            v-if="activeCommitted && gamePhpMode.isEnabled()"
            type="info"
            variant="tonal"
            density="compact"
            class="mb-2"
            data-test="php-action-debt"
          >
            <div>Действие в долг ОД: осталось {{ activeCommitted.remainingOd }} из {{ activeCommitted.totalOd }}.</div>
            <div class="text-caption mt-1">
              Эффект наступит после полной оплаты. Доплатите в свой ход или сорвите действие.
            </div>
            <div class="d-flex flex-wrap align-center ga-2 mt-1">
              <v-btn
                v-if="activeCommitted.remainingOd > 0"
                variant="text"
                size="small"
                :disabled="busy || actionPoints <= 0"
                @click="settleActionDebt(false)"
              >
                Доплатить
              </v-btn>
              <v-btn variant="text" size="small" :disabled="busy" @click="settleActionDebt(true)">Сорвать</v-btn>
            </div>
          </v-alert>
          <v-alert v-if="incapacitated" type="warning" variant="tonal" density="compact" class="mb-2">
            Лимит ОД 0 — персонаж не может действовать. Передайте ход.
          </v-alert>
          <v-switch v-model="showReactions" label="Показывать реакции" density="compact" hide-details class="mb-2" />
          <v-autocomplete
            v-model="selectedRuleId"
            :items="selectableActions"
            item-title="name"
            item-value="ruleCode"
            label="Выберите действие"
            placeholder="Начните вводить название"
            no-data-text="Действия не найдены"
            clearable
            :disabled="busy || !actorKey || (gamePhpMode.isEnabled() && Boolean(activeCommitted))"
            :item-props="(item) => ({ disabled: isActionItemDisabled(item) })"
          >
            <template #item="{ props: itemProps, item }">
              <v-list-item
                v-bind="itemProps"
                :title="
                  item.raw.isProcess
                    ? `${item.raw.name} · процесс`
                    : item.raw.isConcomitant
                      ? `${item.raw.name} · цель ${item.raw.odCost} ОД`
                      : `${item.raw.name} · ${item.raw.isVariableCost ? 'выберите ОД' : `${item.raw.odCost} ОД`}`
                "
              />
            </template>
          </v-autocomplete>
          <v-alert v-if="selectedRider" type="info" variant="tonal" density="compact" class="mb-2">
            <div>Сопутствующее действие уже идёт: {{ selectedRiderProgressLabel }}.</div>
            <div v-if="selectedRiderCodesLabel" class="text-caption mt-1">Выбрано: {{ selectedRiderCodesLabel }}</div>
          </v-alert>
          <div v-if="activeCommitted && !gamePhpMode.isEnabled()" class="text-body-2 text-medium-emphasis mb-2">
            Незавершённое действие: осталось {{ activeCommitted.remainingOd }} ОД. Другие действия недоступны, кроме
            ожидания (срыв).
          </div>
          <WoundActionLaunchFields
            :action-code="selectedAction?.code ?? null"
            :target-key="woundTargetKey"
            :wound-indices="woundIndices"
            :actor-version="actorVersion"
            :target-version="woundTargetVersion"
            :characters="characters"
            :npcs="npcs"
            :disabled="busy"
            @update:target-key="woundTargetKey = $event"
            @update:wound-indices="woundIndices = $event"
          />
          <CombatEntitySelect
            v-if="needsFollowUpTarget"
            v-model="followUpTargetKey"
            label="Цель прошлой атаки"
            :characters="characters"
            :npcs="npcs"
            :exclude="followUpExclude"
            :disabled="busy"
          />
          <div v-if="activeProcess" class="text-body-2 text-medium-emphasis mb-2">
            Активный процесс: <strong>{{ processRule?.name ?? activeProcess.processRuleCode }}</strong
            >, текущий шаг — {{ activeProcess.currentStepCode }}
            <v-btn
              v-if="canStopActiveProcess"
              size="x-small"
              variant="text"
              color="warning"
              class="ml-1"
              :disabled="busy"
              @click="stopProcess"
            >
              Завершить
            </v-btn>
          </div>
          <ClampedNumberField
            v-if="selectedAction?.isVariableCost"
            :model-value="chosenActionOdCost"
            :min="1"
            :max="actionPoints"
            label="Количество ОД"
            hint="Можно потратить любое доступное количество ОД"
            persistent-hint
            density="compact"
            class="mb-2"
            :disabled="busy"
            @update:model-value="chosenActionOdCost = $event ?? 0"
          />
          <v-alert v-if="stateChoicesBroken" type="warning" variant="tonal" density="compact" class="mb-2">
            У действия объявлен выбор эффектов, но каталог состояния не найден — объявить нельзя.
          </v-alert>
          <ActionStateChoicesFields
            v-if="stateChoiceGroups.length"
            v-model="chosenStateCodes"
            :groups="stateChoiceGroups"
            :disabled="busy"
            class="mb-2"
          />
          <template v-if="selectedMovementOperations.length">
            <v-select
              v-if="horizontalDirectionOptions.length"
              v-model="selectedHorizontalDirection"
              :items="horizontalDirectionOptions"
              item-title="title"
              item-value="value"
              label="Горизонтальное направление"
              density="compact"
              class="mb-2"
            />
            <DimensionalNumberInput
              v-if="selectedHorizontalDirection"
              v-model="horizontalDistance"
              label="Горизонтальная дистанция"
              density="compact"
              class="mb-2"
            />
            <div v-if="horizontalMovementMaxLabel" class="text-caption text-medium-emphasis mb-2">
              Максимум: {{ horizontalMovementMaxLabel }}
            </div>
            <v-select
              v-if="verticalDirectionOptions.length"
              v-model="selectedVerticalDirection"
              :items="verticalDirectionOptions"
              item-title="title"
              item-value="value"
              label="Вертикальное направление"
              density="compact"
              class="mb-2"
            />
            <DimensionalNumberInput
              v-if="selectedVerticalDirection"
              v-model="verticalDistance"
              label="Вертикальная дистанция"
              density="compact"
              class="mb-2"
            />
            <div v-if="verticalMovementMaxLabel" class="text-caption text-medium-emphasis mb-2">
              Максимум: {{ verticalMovementMaxLabel }}
            </div>
          </template>
          <template v-if="selectedAction?.isProcess">
            <v-autocomplete
              v-model="selectedProcessStepCode"
              :items="processSteps"
              item-title="name"
              item-value="code"
              label="Следующий шаг"
              :disabled="busy"
              class="mb-2"
            >
              <template #item="{ props: itemProps, item }">
                <v-list-item v-bind="itemProps" :title="`${item.raw.name} · ${stepCostLabel(item.raw)}`" />
              </template>
            </v-autocomplete>
            <v-autocomplete
              v-if="isStrikeStep"
              v-model="selectedProcessAttackKey"
              :items="processAttacks"
              :item-title="(item) => `${item.itemName} · ${item.profileTypeLabel}`"
              :item-value="(item) => `${item.itemRuleCode}:${item.profileType}`"
              label="Профиль атаки"
              :disabled="busy"
            />
            <div class="text-body-2 text-medium-emphasis mb-2">Стоимость шага: {{ processStepCostLabel }}</div>
          </template>
          <div v-if="selectedAction?.effects?.length" class="text-body-2 text-medium-emphasis">
            <div v-for="(effect, index) in selectedAction.effects" :key="index">
              {{ actionEffectService.describe(effect) }}
            </div>
          </div>
          <v-alert v-if="movementInputError" type="error" variant="tonal" density="compact" class="mt-3">
            {{ movementInputError }}
          </v-alert>
          <v-alert v-else-if="error" type="error" variant="tonal" density="compact" class="mt-3">{{ error }}</v-alert>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="emit('update:open', false)">Отмена</v-btn>
        <v-btn
          color="primary"
          :loading="busy"
          :disabled="
            loadPhase !== 'ready' ||
            incapacitated ||
            stateChoicesIncomplete ||
            (!stretchReloadPending &&
              (!selectedAction ||
                !actorKey ||
                !!movementInputError ||
                (needsFollowUpTarget &&
                  !lastStrikeService.canFollowUp(selectedActionRule, actorSnapshot, followUpTargetKey))))
          "
          @click="stretchReloadPending ? reloadStretchSession() : submitSafe()"
        >
          {{ stretchReloadPending ? 'Обновить сессию' : 'Выполнить' }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <v-dialog v-model="stretchConfirmOpen" max-width="420" persistent>
    <v-card>
      <v-card-title>Не хватает ОД</v-card-title>
      <v-card-text>{{ stretchWarnText }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="stretchConfirmOpen = false">Отмена</v-btn>
        <v-btn color="primary" :loading="busy" @click="confirmStretch">Начать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
