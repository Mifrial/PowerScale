<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { AttackAction } from '@/modules/Roleplay/Game/Dto/AttackAction';
import type { AttackActionStrike } from '@/modules/Roleplay/Game/Dto/AttackActionStrike';
import type { AttackActionSlotDraft } from '@/modules/Roleplay/Game/Dto/AttackActionSlotDraft';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { GamePhpBattleMark } from '@/modules/Roleplay/Game/Dto/GamePhpBattleMark';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { CombatActionOption } from '@/modules/Roleplay/Game/Utils/combatActions';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import { resolveLaunchLoad } from '@/modules/Roleplay/Game/Utils/launchLoadState';
import {
  characterOverviewService,
  movementContextService,
  useAttackFavorites,
} from '@/modules/Roleplay/Character/init';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import { actionModifierService } from '@/modules/Roleplay/Game/Service/Instance/actionModifierService';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';
import type { GameActionModifier } from '@/modules/Roleplay/Game/Dto/GameActionModifier';
import ActionModifierList from '@/modules/Roleplay/Game/Component/ActionModifierList.vue';
import { attackActionSourceService } from '@/modules/Roleplay/Game/Service/Instance/attackActionSourceService';
import { lastStrikeService } from '@/modules/Roleplay/Game/Service/Instance/lastStrikeService';
import { pushProfileService } from '@/modules/Roleplay/Game/Service/Instance/pushProfileService';
import { processSessionService } from '@/modules/Roleplay/Game/Service/Instance/processSessionService';
import {
  asProcessAbilitySpec,
  asActionAbilitySpec,
  actionRefEquals,
  findRuleByRef,
} from '@/modules/Roleplay/Game/Utils/combatActions';
import { turnResourceCode } from '@/modules/Roleplay/Game/Utils/combatActions';
import { ATTACK_ACTION_COST_FLOOR } from '@/modules/Roleplay/Game/Constant/Combat/ATTACK_ACTION_COST_FLOOR';
import { AttackProfileOption } from '@/modules/Roleplay/Character/init';
import CombatEntitySelect from '@/modules/Roleplay/Game/Component/CombatEntitySelect.vue';
import { useLastTargetsStore } from '@/modules/Roleplay/Game/Store/lastTargets';
import { getGameApi } from '@/modules/Roleplay/Game/init';

const props = defineProps<{
  open: boolean;
  gameId: number;
  chatId: number | null;
  characters: GameCharacterMembership[];
  npcs: GameNpc[];
  rules: Rule[];
  mechanics: Mechanic[];
  activeSpeakerKey: string | null;
  actorKey?: CombatEntityKey | null;
  initiativeKeys?: string[];
  runtimeProjections?: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  /** Метки боя: показываем защищающемуся его помехи от этого атакующего. */
  battleMarks?: GamePhpBattleMark[];
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  'launch-attack': [attackAction: AttackAction];
  'overlay-changed': [];
  'process-aborted': [payload: { entityKey: CombatEntityKey; name: string }];
}>();

const overlays = ref<GameCombatOverlay[]>([]);
const processSessions = ref<Record<CombatEntityKey, ProcessSession>>({});
const committedSessions = ref<Record<CombatEntityKey, CommittedActionSession>>({});
const sourceRuleCode = ref<string | null>(null);
const processStepCode = ref<string | null>(null);
const slots = ref<AttackActionSlotDraft[]>([{ profile: null, targetKey: null }]);
const profileMenuSlot = ref<number | null>(null);
const busy = ref(false);
const error = ref<string | null>(null);
const loadPhase = ref<'loading' | 'error' | 'incomplete' | 'ready'>('loading');
const loadError = ref<string | null>(null);
let loadGeneration = 0;
let loadAbort: AbortController | null = null;
const selectedActionModifierCodes = ref<string[]>([]);
const pendingEffects = ref<Record<CombatEntityKey, PendingActionEffect[]>>({});
const attackFavorites = useAttackFavorites();
const lastTargets = useLastTargetsStore();

function rememberTarget(index: number, value: CombatEntityKey | string | null): void {
  const targetKey = value === null || value === '' ? null : (value as CombatEntityKey);
  const nextSlots = [...slots.value];
  const slot = nextSlots[index];
  if (!slot) return;
  nextSlots[index] = { ...slot, targetKey };
  slots.value = nextSlots;
  const key = actorKey.value;
  if (key) lastTargets.setTarget(props.gameId, key, targetKey);
}

const actorKey = computed<CombatEntityKey | null>(() => {
  if (props.actorKey) return props.actorKey;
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
    true,
    null,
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
const favoriteAttack = computed(() =>
  attackActionSourceService.favoriteAttack(
    actorOverview.value?.attacks ?? [],
    actorKey.value ? (attackFavorites.favoriteOf(actorKey.value) ?? null) : null,
    props.rules,
  ),
);
const activeProcess = computed(() =>
  actorKey.value && processSessions.value[actorKey.value] ? processSessions.value[actorKey.value] : null,
);
const activeCommitted = computed(() => (actorKey.value ? (committedSessions.value[actorKey.value] ?? null) : null));
const sources = computed(() => {
  const available = attackActionSourceService.list(props.rules, actorOverview.value, keywords.value);

  return processSessionService.launchSources(available, activeProcess.value, props.rules);
});
const selectedSource = computed<CombatActionOption | null>(
  () =>
    sources.value.find((source) => source.code === sourceRuleCode.value || source.ruleCode === sourceRuleCode.value) ??
    null,
);
const selectedSourceRule = computed(() => findRuleByRef(props.rules, selectedSource.value?.code) ?? null);
const launchEffectLines = computed(() => {
  const lines = actionEffectService.describeForLaunch(
    selectedSourceRule.value,
    actorVersion.value,
    slots.value[0]?.profile ?? null,
    props.rules,
    selectedActionModifierCodes.value,
  );
  const paired = attackActionSourceService.sameWeaponCheckModifiers(selectedSourceRule.value, slots.value.length);
  if (paired[0]) {
    lines.push(`${Math.abs(paired[0].delta)} помехи к текущим проверкам на попадание (множественная атака)`);
  }
  const pending = actorKey.value ? (pendingEffects.value[actorKey.value] ?? []) : [];
  lines.push(...actionEffectService.pendingLaunchLines(pending, props.rules));

  return lines;
});

function entityName(key: CombatEntityKey): string {
  const { kind, id } = combatCardModelService.parseCombatEntityKey(key);
  if (kind === 'npc') return props.npcs.find((npc) => npc.id === id)?.name ?? `НПС ${id}`;

  return props.characters.find((membership) => membership.characterId === id)?.characterName ?? `Персонаж ${id}`;
}

/** Действующие эффекты выбранных защищающихся: ожидания и метки против этого атакующего. */
const targetEffectLines = computed(() => {
  const actor = actorKey.value;
  if (!actor) return [];
  const keys = [
    ...new Set(slots.value.map((slot) => slot.targetKey).filter((key): key is CombatEntityKey => Boolean(key))),
  ];

  return keys
    .map((key) => {
      const pending = actionEffectService.pendingLaunchLines(pendingEffects.value[key] ?? [], props.rules);
      const marks = (props.battleMarks ?? [])
        .filter(
          (mark) =>
            `${mark.subject.type}:${mark.subject.id}` === key &&
            `${mark.scope.defense_against.type}:${mark.scope.defense_against.id}` === actor,
        )
        .map((mark) => combatCardModelService.battleMarkText(mark, entityName(actor)));

      return { key, name: entityName(key), lines: [...pending, ...marks] };
    })
    .filter((target) => target.lines.length > 0);
});
const serverActionModifiers = ref<GameActionModifier[]>([]);
const actionModifiersError = ref(false);
const actionModifiers = computed<GameActionModifier[]>(() => {
  const code = selectedSourceRule.value?.code;
  if (!code) return [];
  if (gamePhpMode.isEnabled()) {
    return serverActionModifiers.value.filter((modifier) => modifier.actionCode === code);
  }
  if (!actorVersion.value) return [];

  return actionModifierService.optionsOf(code, actorVersion.value.abilities, props.rules).map((option) => ({
    actionCode: code,
    actionName: selectedSourceRule.value?.name ?? code,
    code: option.rule.code,
    name: option.rule.name,
    summary: '',
  }));
});

async function loadActionModifiers(): Promise<void> {
  const key = actorKey.value;
  if (!gamePhpMode.isEnabled() || !key) {
    serverActionModifiers.value = [];
    actionModifiersError.value = false;

    return;
  }
  try {
    serverActionModifiers.value = await getGameApi().getActionModifiers(props.gameId, key);
    actionModifiersError.value = false;
  } catch {
    serverActionModifiers.value = [];
    actionModifiersError.value = true;
  }
}

watch(
  () => [props.gameId, actorKey.value, props.open] as const,
  ([, key, open]) => {
    if (open && key) void loadActionModifiers();
  },
  { immediate: true },
);
const processTargetMode = computed(() => {
  const session = activeProcess.value;
  if (!session) return null;
  const rule = findRuleByRef(props.rules, session.processRuleCode);

  return rule ? (asProcessAbilitySpec(rule)?.target_mode ?? 'any') : null;
});
const processLockedTarget = computed(() =>
  processTargetMode.value === 'single' || activeProcess.value?.closing
    ? (activeProcess.value?.lastStrikeTargetKey ?? null)
    : null,
);
const isWideAttack = computed(() => selectedSource.value?.attackMode === 'wide');
const isSequentialStrikes = computed(
  () => !isWideAttack.value && attackActionSourceService.isSequentialStrikes(selectedSourceRule.value),
);
const isSameWeaponStrikes = computed(
  () => !isWideAttack.value && attackActionSourceService.isSameWeaponStrikes(selectedSourceRule.value),
);
const sharesLaunchTarget = computed(() => isSequentialStrikes.value || isSameWeaponStrikes.value);
const canAddSameWeaponSlot = computed(() => {
  if (!isSameWeaponStrikes.value) return false;
  const max = attackActionSourceService.maxWeapons(selectedSourceRule.value, actorVersion.value, props.rules);
  if (slots.value.length >= max) return false;

  return attackActionSourceService.hasUnusedSameWeaponCopy(
    compatibleProfiles.value,
    slots.value.flatMap((slot) => (slot.profile ? [slot.profile] : [])),
    slots.value[0]?.profile?.itemRuleCode,
  );
});
const canRemoveSameWeaponSlot = computed(
  () =>
    isSameWeaponStrikes.value && slots.value.length > attackActionSourceService.minWeapons(selectedSourceRule.value),
);
const processSteps = computed(() => {
  const process = selectedSource.value?.process;
  if (!process) return [];
  const session =
    activeProcess.value && actionRefEquals(selectedSource.value, activeProcess.value.processRuleCode, props.rules)
      ? activeProcess.value
      : null;

  return processSessionService.visibleSteps(process, session);
});
const selectedProcessStep = computed(
  () => processSteps.value.find((step) => step.code === processStepCode.value) ?? null,
);
const activeProcessSession = computed(() =>
  activeProcess.value &&
  selectedSource.value &&
  actionRefEquals(selectedSource.value, activeProcess.value.processRuleCode, props.rules)
    ? activeProcess.value
    : null,
);
const selectedStepStrike = computed(() => {
  const process = selectedSource.value?.process;
  const step = selectedProcessStep.value;
  if (!process || !step) return null;

  return processSessionService.strikePreview(process, activeProcessSession.value, step.code);
});
const closingStrikePreview = computed(() => {
  if (!selectedSource.value || selectedSource.value.isProcess || !activeProcess.value?.closing) return null;

  return activeProcess.value.closing;
});
const selectedStepAdvantageLabel = computed(() => {
  const value = selectedStepStrike.value?.advantage ?? 0;
  if (value < 0) return `Помеха на попадание от действия: −${Math.abs(value)}`;
  if (value > 0) return `Преимущество на попадание от действия: +${value}`;

  return null;
});
const selectedStepBonusLabel = computed(() => {
  const value = selectedStepStrike.value?.extraSuccesses ?? 0;
  if (value <= 0) return null;
  const word = value === 1 ? 'успех' : value >= 2 && value <= 4 ? 'успеха' : 'успехов';

  return `К итогу попадания: +${value} ${word} того же размера, что бросок`;
});
const compatibleProfiles = computed(() =>
  attackActionSourceService.compatibleProfiles(
    selectedSourceRule.value,
    actorOverview.value?.attacks ?? [],
    props.rules,
    keywords.value,
  ),
);
const actorSnapshot = computed(() =>
  lastStrikeService.snapshotOf(actorKey.value ? (pendingEffects.value[actorKey.value] ?? []) : []),
);
const followUpTargetKeys = computed(() =>
  lastStrikeService.followUpTargetKeys(selectedSourceRule.value, actorSnapshot.value),
);
const followUpExclude = computed(() =>
  lastStrikeService.excludeForSelect(selectedSourceRule.value, actorSnapshot.value, actorKey.value, [
    ...props.characters.map((membership) => `character:${membership.characterId}`),
    ...props.npcs.map((npc) => `npc:${npc.id}`),
  ]),
);
const canContinue = computed(() => {
  if (!selectedSource.value || !actorKey.value) return false;
  if (actorActionPointLimit.value < 1) return false;

  return slots.value.every(
    (slot) =>
      Boolean(slot.profile && slot.targetKey) &&
      lastStrikeService.canFollowUp(selectedSourceRule.value, actorSnapshot.value, slot.targetKey),
  );
});
const sourceItems = computed(() =>
  sources.value.map((source) => {
    const allowed = lastStrikeService.followUpTargetKeys(findRuleByRef(props.rules, source.code), actorSnapshot.value);

    return { ...source, disabled: allowed !== null && allowed.length === 0 };
  }),
);
const targetOptions = computed(() => [
  ...props.characters
    .filter(
      (membership) =>
        membership.membershipStatus === 'active' && `character:${membership.characterId}` !== actorKey.value,
    )
    .map((membership) => ({
      value: `character:${membership.characterId}` as CombatEntityKey,
      title: membership.characterName,
    })),
  ...props.npcs
    .filter((npc) => npc.status === 'active' && `npc:${npc.id}` !== actorKey.value)
    .map((npc) => ({ value: `npc:${npc.id}` as CombatEntityKey, title: npc.name })),
]);
const actorActionPointLimit = computed(() => {
  const resource = actorOverview.value
    ? attackDamageService.actionPointsResource(actorOverview.value, props.rules)
    : null;

  return resource?.max.base ?? 0;
});
const baseCost = computed(() => {
  if (selectedSource.value?.isProcess) {
    const step =
      selectedProcessStep.value ??
      selectedSource.value.process?.steps.find((item) => item.code === processStepCode.value);

    return step ? processSessionService.stepCost(step, turnResourceCode(props.rules), actorActionPointLimit.value) : 0;
  }

  return selectedSource.value?.odCost ?? 0;
});
const finalCost = computed(() => {
  const profileType = slots.value[0]?.profile?.profileType ?? 'strike';
  const pending = actorKey.value ? (pendingEffects.value[actorKey.value] ?? []) : [];
  const resolution = actionEffectService.resolveForNextAction(pending, {
    isAttack: true,
    component: profileType,
    baseCost: baseCost.value,
  });

  const raw = baseCost.value + resolution.actionCostDelta;
  const cardFloor = asActionAbilitySpec(selectedSourceRule.value)?.min_total_action_cost ?? 0;
  const floor = Math.max(ATTACK_ACTION_COST_FLOOR, cardFloor);

  return Math.max(floor, raw);
});
const actionPoints = computed(() => {
  if (!actorOverview.value) return 0;
  const resource = attackDamageService.actionPointsResource(actorOverview.value, props.rules);

  return resource?.current.base ?? 0;
});
function sourceTitle(source: CombatActionOption): string {
  if (source.isProcess) return `${source.name} · процесс`;

  return `${source.name} · ${source.odCost} ОД`;
}

function profileLabel(profile: AttackOverview | null): string {
  return profile ? `${profile.itemName} · ${profile.profileTypeLabel}` : 'Выберите профиль оружия';
}

function profileKey(profile: AttackOverview): string {
  return `${profile.inventoryItemId ?? profile.itemRuleCode}:${profile.instanceIndex ?? 0}:${profile.profileType}:${profile.profileIndex ?? 'legacy'}`;
}

function attackPreview(profile: AttackOverview): AttackOverview {
  const version = actorVersion.value;
  const reachDelta = actionEffectService.currentAttackReach(
    selectedSourceRule.value,
    profile.profileType,
    1,
    movementContextService.resolveMovementStep(version ?? undefined, props.rules),
  );
  let next = profile;
  if (version) {
    const delta = actionEffectService.currentAttackActionCharacteristicModifierForActor(
      selectedSourceRule.value,
      profile.profileType,
      version,
      profile,
      props.rules,
    );
    if (delta) {
      next =
        characterOverviewService.attackAtDistance(
          version,
          props.rules,
          profile.itemRuleCode,
          profile.profileType,
          0,
          profile.profileIndex,
          delta,
          profile.instanceIndex,
          keywords.value,
        ) ?? profile;
    }
  }
  if (!reachDelta) return next;

  return { ...next, reach: next.reach + reachDelta, distanceLabel: String(next.reach + reachDelta) };
}

function selectProfile(slotIndex: number, profile: AttackOverview): void {
  if (isSequentialStrikes.value && attackActionSourceService.requiresDistinctWeapons(selectedSourceRule.value)) {
    const clash = slots.value.some(
      (slot, index) =>
        index !== slotIndex &&
        slot.profile &&
        attackActionSourceService.weaponKey(slot.profile) === attackActionSourceService.weaponKey(profile),
    );
    if (clash) return;
  }
  if (isSameWeaponStrikes.value) {
    const clash = slots.value.some(
      (slot, index) =>
        index !== slotIndex &&
        slot.profile &&
        attackActionSourceService.weaponKey(slot.profile) === attackActionSourceService.weaponKey(profile),
    );
    if (clash) return;
    if (slotIndex === 0 && slots.value[0]?.profile?.itemRuleCode !== profile.itemRuleCode) {
      refillSameWeaponSlots(profile, slots.value.length);
      if (actorKey.value) {
        attackFavorites.setFavorite(actorKey.value, {
          itemRuleCode: profile.itemRuleCode,
          profileType: profile.profileType,
          profileIndex: profile.profileIndex ?? 0,
        });
      }
      profileMenuSlot.value = null;

      return;
    }
  }
  const nextSlots = [...slots.value];
  if (isWideAttack.value) {
    slots.value = nextSlots.map((slot) => ({ ...slot, profile }));
  } else {
    nextSlots[slotIndex] = { ...nextSlots[slotIndex], profile };
    slots.value = nextSlots;
  }
  if (actorKey.value) {
    attackFavorites.setFavorite(actorKey.value, {
      itemRuleCode: profile.itemRuleCode,
      profileType: profile.profileType,
      profileIndex: profile.profileIndex ?? 0,
    });
  }
  profileMenuSlot.value = null;
}

function defaultSlotTarget(): CombatEntityKey | null {
  if (processLockedTarget.value) return processLockedTarget.value;
  const allowed = followUpTargetKeys.value;
  if (allowed !== null) return (allowed[0] as CombatEntityKey | undefined) ?? null;
  const last = activeProcess.value?.lastStrikeTargetKey;
  if (last && targetOptions.value.some((option) => option.value === last)) return last;
  const remembered = actorKey.value ? lastTargets.targetOf(props.gameId, actorKey.value) : null;
  if (remembered && targetOptions.value.some((option) => option.value === remembered)) return remembered;

  return targetOptions.value[0]?.value ?? null;
}

function slotRepeatHint(profile: AttackOverview | null): string | null {
  if (!profile || !activeProcess.value) return null;
  const modifiers = processSessionService.repeatWeaponModifiers(
    activeProcess.value,
    selectedSource.value?.process,
    attackActionSourceService.weaponKey(profile),
  );
  const delta = modifiers[0]?.delta ?? 0;
  if (!delta) return null;

  return `Помеха обстоятельств ${delta}: это оружие уже било в процессе ${-delta} раз`;
}

function defaultProfile(): AttackOverview | null {
  const favorite = favoriteAttack.value;
  if (isSameWeaponStrikes.value) {
    return attackActionSourceService.preferredSameWeaponLead(
      compatibleProfiles.value,
      attackActionSourceService.minWeapons(selectedSourceRule.value),
      attackActionSourceService.isProfileAvailable(favorite, compatibleProfiles.value) ? favorite : null,
    );
  }
  if (attackActionSourceService.isProfileAvailable(favorite, compatibleProfiles.value)) return favorite;

  return pushProfileService.preferredProfile(compatibleProfiles.value);
}

function slotProfiles(slotIndex: number): AttackOverview[] {
  if (isSameWeaponStrikes.value) {
    const used = slots.value.flatMap((slot, index) => (index === slotIndex || !slot.profile ? [] : [slot.profile]));
    if (slotIndex === 0) {
      return attackActionSourceService.profilesForOtherWeapons(
        compatibleProfiles.value,
        used,
        slots.value[0]?.profile ?? null,
      );
    }
    const itemRuleCode = slots.value[0]?.profile?.itemRuleCode;
    if (!itemRuleCode) return compatibleProfiles.value;

    return attackActionSourceService.profilesForSameWeapon(
      compatibleProfiles.value,
      used,
      slots.value[slotIndex]?.profile ?? null,
      itemRuleCode,
    );
  }
  if (!isSequentialStrikes.value || !attackActionSourceService.requiresDistinctWeapons(selectedSourceRule.value)) {
    return compatibleProfiles.value;
  }
  const used = slots.value.flatMap((slot, index) => (index === slotIndex || !slot.profile ? [] : [slot.profile]));

  return attackActionSourceService.profilesForOtherWeapons(
    compatibleProfiles.value,
    used,
    slots.value[slotIndex]?.profile ?? null,
  );
}

function resetSlots(profile: AttackOverview | null): void {
  const target = defaultSlotTarget();
  if (isWideAttack.value || (!isSequentialStrikes.value && !isSameWeaponStrikes.value)) {
    slots.value = [{ profile, targetKey: target }];

    return;
  }
  if (isSameWeaponStrikes.value) {
    refillSameWeaponSlots(profile, attackActionSourceService.minWeapons(selectedSourceRule.value));

    return;
  }
  const count = attackActionSourceService.strikeCount(selectedSourceRule.value);
  const used: AttackOverview[] = profile ? [profile] : [];
  slots.value = Array.from({ length: count }, (_, index) => {
    const next =
      index === 0 ? profile : attackActionSourceService.nextDistinctWeaponProfile(compatibleProfiles.value, used);
    if (index > 0 && next) used.push(next);

    return { profile: next, targetKey: target };
  });
}

function refillSameWeaponSlots(profile: AttackOverview | null, count: number): void {
  const target = defaultSlotTarget();
  if (!profile) {
    slots.value = Array.from({ length: count }, () => ({ profile: null, targetKey: target }));

    return;
  }
  const used: AttackOverview[] = [profile];
  slots.value = Array.from({ length: count }, (_, index) => {
    const next =
      index === 0
        ? profile
        : attackActionSourceService.nextSameWeaponProfile(compatibleProfiles.value, used, profile.itemRuleCode);
    if (index > 0 && next) used.push(next);

    return { profile: next, targetKey: target };
  });
}

function addSameWeaponSlot(): void {
  const lead = slots.value[0]?.profile;
  if (!lead || !isSameWeaponStrikes.value) return;
  const max = attackActionSourceService.maxWeapons(selectedSourceRule.value, actorVersion.value, props.rules);
  if (slots.value.length >= max) return;
  const next = attackActionSourceService.nextSameWeaponProfile(
    compatibleProfiles.value,
    slots.value.flatMap((slot) => (slot.profile ? [slot.profile] : [])),
    lead.itemRuleCode,
  );
  if (!next) return;
  slots.value = [...slots.value, { profile: next, targetKey: slots.value[0]?.targetKey ?? defaultSlotTarget() }];
}

function removeSameWeaponSlot(index: number): void {
  if (!isSameWeaponStrikes.value || index === 0) return;
  if (slots.value.length <= attackActionSourceService.minWeapons(selectedSourceRule.value)) return;
  slots.value = slots.value.filter((_, slotIndex) => slotIndex !== index);
}

function wideTargetExclude(index: number): string[] {
  if (!isWideAttack.value) return followUpExclude.value;
  const taken = slots.value.flatMap((slot, slotIndex) =>
    slotIndex !== index && slot.targetKey ? [slot.targetKey] : [],
  );

  return [...followUpExclude.value, ...taken];
}

function addTarget(): void {
  if (!isWideAttack.value || slots.value.length >= attackActionSourceService.maxTargets(selectedSourceRule.value))
    return;
  slots.value = [...slots.value, { profile: slots.value[0]?.profile ?? null, targetKey: null }];
}

function removeTarget(index: number): void {
  if (!isWideAttack.value || index === 0) return;
  slots.value = slots.value.filter((_, slotIndex) => slotIndex !== index);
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
  const api = getGameApi();
  const signal = controller.signal;
  try {
    const [nextOverlays, nextPending, nextProcesses, nextCommitted] = await Promise.all([
      api.getCombatOverlays(props.gameId, signal),
      api.getPendingActionEffects(props.gameId, signal),
      api.getProcessSessions(props.gameId, signal),
      api.getCommittedActionSessions(props.gameId, signal),
    ]);
    if (generation !== loadGeneration) return;
    const outcome = resolveLaunchLoad({
      overlays: { ok: true as const, value: nextOverlays },
      pending: { ok: true as const, value: nextPending },
      processes: { ok: true as const, value: nextProcesses },
      committed: { ok: true as const, value: nextCommitted },
    });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;

      return;
    }
    overlays.value = outcome.values.overlays;
    pendingEffects.value = outcome.values.pending;
    processSessions.value = outcome.values.processes;
    committedSessions.value = outcome.values.committed;
    sourceRuleCode.value = sources.value[0]?.code ?? null;
    resetSlots(null);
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

async function stopProcess(): Promise<void> {
  const key = actorKey.value;
  const session = activeProcess.value;
  if (!key || !session) return;
  const processRule = findRuleByRef(props.rules, session.processRuleCode);
  const processSpec = processRule ? asProcessAbilitySpec(processRule) : null;
  const interrupt = processSessionService.planNormalInterrupt(
    processSpec,
    session.currentStepCode,
    processRule ?? null,
  );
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
      const nextSessions = { ...processSessions.value };
      delete nextSessions[key];
      processSessions.value = nextSessions;
      sourceRuleCode.value = sources.value[0]?.code ?? null;
      emit('overlay-changed');
      emit('process-aborted', { entityKey: key, name: processRule?.name ?? 'Процесс' });

      return;
    }
    await getGameApi().setProcessSession(props.gameId, key, null);
    const completionEffects = interrupt.completionEffects;
    const currentEffects = pendingEffects.value[key] ?? [];
    const nextEffects = [...currentEffects, ...completionEffects];
    pendingEffects.value = { ...pendingEffects.value, [key]: nextEffects };
    await getGameApi().setCombatActionEffects(props.gameId, key, nextEffects);
    emit('overlay-changed');
    emit('process-aborted', { entityKey: key, name: processRule?.name ?? 'Процесс' });

    const nextSessions = { ...processSessions.value };
    delete nextSessions[key];
    processSessions.value = nextSessions;
    sourceRuleCode.value = sources.value[0]?.code ?? null;
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Не удалось прекратить процесс';
  } finally {
    busy.value = false;
  }
}

async function submit(): Promise<void> {
  const source = selectedSource.value;
  const initiator = actorKey.value;
  if (!source || !initiator) throw new Error('Выберите атакующего и атаку');
  if (actorActionPointLimit.value < 1) throw new Error('Лимит ОД 0 — персонаж не может действовать. Передайте ход');
  if (activeCommitted.value) throw new Error('Сначала закончи или сорви текущее действие');
  const selectedStepCode =
    selectedProcessStep.value?.code ??
    processStepCode.value ??
    source.process?.start_step_code ??
    source.process?.steps[0]?.code ??
    null;
  if (source.isProcess && (!selectedStepCode || !source.process)) throw new Error('Выберите шаг процесса');
  if (slots.value.some((slot) => !slot.profile || !slot.targetKey))
    throw new Error('Заполните профиль и цель каждого удара');
  const targetCountError = attackActionSourceService.validateTargetCount(
    selectedSourceRule.value,
    slots.value.flatMap((slot) => (slot.targetKey ? [slot.targetKey] : [])),
  );
  if (targetCountError) throw new Error(targetCountError);
  if (!isWideAttack.value && slots.value.some((slot) => slot.targetKey !== slots.value[0]?.targetKey)) {
    throw new Error('Удары этой атаки должны иметь одну общую цель');
  }
  if (isWideAttack.value && new Set(slots.value.map((slot) => slot.targetKey)).size !== slots.value.length) {
    throw new Error('Цели Широкого удара должны быть различными');
  }
  const attackStrikes: AttackActionStrike[] = slots.value.flatMap((slot) =>
    slot.profile && slot.targetKey ? [{ profile: slot.profile, targetKey: slot.targetKey }] : [],
  );
  if (attackStrikes.length !== slots.value.length) throw new Error('Не удалось собрать удары атаки');
  const distinctError = attackActionSourceService.validateDistinctWeapons(
    selectedSourceRule.value,
    attackStrikes.map((strike) => strike.profile),
  );
  if (distinctError) throw new Error(distinctError);
  const sameWeaponError = attackActionSourceService.validateSameWeapons(
    selectedSourceRule.value,
    attackStrikes.map((strike) => strike.profile),
  );
  if (sameWeaponError) throw new Error(sameWeaponError);
  if (lastStrikeService.requiresSingleStrike(selectedSourceRule.value) && attackStrikes.length !== 1) {
    throw new Error('Критический удар наносит один удар');
  }
  if (finalCost.value > actionPoints.value) throw new Error('Недостаточно ОД для атаки');
  if (
    attackStrikes.some(
      (strike) => !lastStrikeService.canFollowUp(selectedSourceRule.value, actorSnapshot.value, strike.targetKey),
    )
  ) {
    throw new Error(lastStrikeService.followUpBlockedMessage(selectedSourceRule.value));
  }
  const processSession =
    activeProcess.value ??
    (source.process ? processSessionService.start(props.gameId, initiator, source.code, source.process) : null);
  if (source.isProcess && !processSession) throw new Error('Не удалось создать сессию процесса');
  const processSource =
    source.isProcess && processSession && selectedStepCode
      ? { kind: 'process' as const, process: { session: processSession, stepCode: selectedStepCode } }
      : null;
  if (source.isProcess && !processSource) throw new Error('Не удалось определить шаг процесса');

  emit('launch-attack', {
    initiator,
    source: processSource ?? { kind: 'action', actionRuleCode: source.code },
    strikes: attackStrikes,
    mode: isWideAttack.value ? 'wide' : 'single',
    reactionMode: isSequentialStrikes.value ? 'sequential' : isSameWeaponStrikes.value ? 'paired' : 'simultaneous',
    totalOdCost: finalCost.value,
    ...(selectedActionModifierCodes.value.length
      ? { actionModifierCodes: [...selectedActionModifierCodes.value] }
      : {}),
  });
  emit('update:open', false);
}

async function submitSafe(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await submit();
  } catch (cause) {
    const message = cause instanceof Error ? cause.message : '';
    if (message === 'Game action points limit is zero') {
      error.value = 'Лимит ОД 0 — персонаж не может действовать. Передайте ход';
    } else if (message === 'Game action would leave no action points') {
      error.value = 'Это действие обнулит лимит ОД — персонаж не сможет выйти из состояния';
    } else {
      error.value = message || 'Не удалось подготовить атаку';
    }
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
watch(sources, (items) => {
  if (!sourceRuleCode.value && items[0]) sourceRuleCode.value = items[0].code;
});
watch(selectedSource, (source) => {
  processStepCode.value =
    processSteps.value[0]?.code ?? source?.process?.start_step_code ?? source?.process?.steps[0]?.code ?? null;
  selectedActionModifierCodes.value = [];
  resetSlots(defaultProfile());
});
watch(
  processSteps,
  (steps) => {
    if (!steps.some((step) => step.code === processStepCode.value)) {
      processStepCode.value = steps[0]?.code ?? null;
    }
  },
  { immediate: true },
);
watch(selectedProcessStep, () => {
  if (isSequentialStrikes.value || isSameWeaponStrikes.value) return;
  const profile = defaultProfile();

  slots.value = slots.value.map((slot, index) => ({ ...slot, profile: index === 0 ? profile : null }));
});
watch(
  processLockedTarget,
  (targetKey) => {
    if (!targetKey) return;
    slots.value = slots.value.map((slot) => ({ ...slot, targetKey }));
  },
  { immediate: true },
);
watch(
  () => slots.value[0]?.targetKey,
  (targetKey) => {
    if (!sharesLaunchTarget.value || targetKey == null) return;
    slots.value = slots.value.map((slot, index) => (index === 0 ? slot : { ...slot, targetKey }));
  },
);
watch(followUpTargetKeys, (allowed) => {
  if (allowed === null) return;
  const next = (allowed[0] as CombatEntityKey | undefined) ?? null;
  slots.value = slots.value.map((slot) => ({
    ...slot,
    targetKey: slot.targetKey && allowed.includes(slot.targetKey) ? slot.targetKey : next,
  }));
});
</script>

<template>
  <v-dialog :model-value="open" max-width="620" @update:model-value="emit('update:open', $event)">
    <v-card>
      <v-card-title>Атака</v-card-title>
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
          <v-alert v-if="activeCommitted" type="warning" variant="tonal" density="compact" class="mb-3">
            Сначала закончи или сорви незавершённое действие.
          </v-alert>
          <v-alert v-if="actorActionPointLimit < 1" type="warning" variant="tonal" density="compact" class="mb-3">
            Лимит ОД 0 — персонаж не может действовать. Передайте ход.
          </v-alert>
          <v-autocomplete
            v-model="sourceRuleCode"
            :items="sourceItems"
            :item-title="sourceTitle"
            item-value="code"
            label="Атака или процесс"
            :disabled="busy || !actorKey"
          >
            <template #item="{ props: itemProps, item }">
              <v-list-item v-bind="itemProps" :title="sourceTitle(item.raw)" :disabled="item.raw.disabled" />
            </template>
          </v-autocomplete>
          <div class="text-body-2 text-medium-emphasis mb-3">
            Итоговая стоимость атаки: <strong>{{ finalCost }} ОД</strong>
            <v-btn
              v-if="activeProcess"
              size="x-small"
              variant="text"
              color="warning"
              class="ml-1"
              :disabled="busy"
              @click="stopProcess"
            >
              Завершить процесс
            </v-btn>
          </div>

          <template v-if="selectedSource?.isProcess">
            <v-autocomplete
              v-model="processStepCode"
              :items="processSteps"
              item-title="name"
              item-value="code"
              label="Шаг процесса"
              :disabled="busy"
            >
              <template #item="{ props: itemProps, item }">
                <v-list-item
                  v-bind="itemProps"
                  class="process-step-option"
                  :title="`${item.raw.name} · ${processSessionService.stepCost(item.raw, turnResourceCode(props.rules), actorActionPointLimit)} ОД`"
                >
                  <template #subtitle>
                    <div class="process-step-option__desc">{{ item.raw.description }}</div>
                  </template>
                </v-list-item>
              </template>
            </v-autocomplete>
            <div v-if="selectedProcessStep" class="process-step-info">
              <div class="text-body-2 process-step-info__text">{{ selectedProcessStep.description }}</div>
              <div class="process-step-info__meta text-caption">
                <span>Стоимость шага: {{ baseCost }} ОД</span>
                <span v-if="selectedStepAdvantageLabel" class="text-error">{{ selectedStepAdvantageLabel }}</span>
                <span v-if="selectedStepBonusLabel">{{ selectedStepBonusLabel }}</span>
              </div>
            </div>
          </template>

          <div v-else-if="closingStrikePreview" class="process-step-info">
            <div class="text-body-2 process-step-info__text">
              Эта атака закроет процесс «{{ closingStrikePreview.cardCode }}», если цель та же.
            </div>
            <div class="process-step-info__meta text-caption">
              <span v-if="closingStrikePreview.strike.advantage !== 0" class="text-success">
                Преимущество на попадание: +{{ closingStrikePreview.strike.advantage }}
              </span>
              <span v-if="closingStrikePreview.strike.extraSuccesses > 0">
                К итогу попадания: +{{ closingStrikePreview.strike.extraSuccesses }} успехов того же размера, что бросок
              </span>
            </div>
          </div>

          <div v-for="(slot, index) in slots" :key="index" class="attack-slot mb-3">
            <div class="d-flex align-center ga-2 mb-1">
              <span class="text-subtitle-2">{{
                isWideAttack
                  ? `Цель ${index + 1}`
                  : isSameWeaponStrikes
                    ? `Экземпляр ${index + 1}`
                    : `Удар ${index + 1}`
              }}</span>
              <v-spacer />
              <v-btn
                v-if="(isWideAttack && index > 0) || (canRemoveSameWeaponSlot && index > 0)"
                icon="mdi-close"
                size="x-small"
                variant="text"
                :disabled="busy"
                :aria-label="isWideAttack ? 'Удалить цель' : 'Удалить экземпляр'"
                @click="isWideAttack ? removeTarget(index) : removeSameWeaponSlot(index)"
              />
            </div>
            <v-menu
              v-if="!isWideAttack || index === 0"
              :model-value="profileMenuSlot === index"
              :close-on-content-click="false"
              location="bottom"
              @update:model-value="(open) => (profileMenuSlot = open ? index : null)"
            >
              <template #activator="{ props: menuProps }">
                <v-sheet v-bind="menuProps" class="profile-choice rounded border pa-2 mb-2">
                  <div class="d-flex align-center justify-space-between ga-2">
                    <span class="text-body-2 font-weight-medium text-truncate">
                      <template v-if="slot.profile">
                        {{ slot.profile.itemName }} · {{ slot.profile.profileTypeLabel }} · Дистанция
                        {{ slot.profile.distanceLabel }}
                      </template>
                      <template v-else>{{ profileLabel(slot.profile) }}</template>
                    </span>
                    <v-icon size="18">mdi-chevron-down</v-icon>
                  </div>
                  <div v-if="slot.profile" class="text-caption text-medium-emphasis">
                    {{ attackPreview(slot.profile).accuracyLabel }} · {{ attackPreview(slot.profile).damageLabel }} ·
                    {{ attackPreview(slot.profile).penetrationLabel }}
                  </div>
                  <div v-if="slotRepeatHint(slot.profile)" class="text-caption text-warning">
                    {{ slotRepeatHint(slot.profile) }}
                  </div>
                </v-sheet>
              </template>
              <v-card min-width="420" max-width="560">
                <v-list density="compact">
                  <AttackProfileOption
                    v-for="profile in slotProfiles(index)"
                    :key="profileKey(profile)"
                    :attack="attackPreview(profile)"
                    :selected="slot.profile ? profileKey(slot.profile) === profileKey(profile) : false"
                    @select="selectProfile(index, profile)"
                  />
                  <v-list-item
                    v-if="slotProfiles(index).length === 0"
                    :title="
                      compatibleProfiles.length === 0
                        ? 'Подходящих профилей нет'
                        : isSameWeaponStrikes
                          ? 'Нужен ещё один экземпляр того же оружия'
                          : 'Нет другого оружия'
                    "
                  />
                </v-list>
              </v-card>
            </v-menu>
            <div v-else-if="slot.profile" class="text-body-2 text-medium-emphasis mb-2">
              Профиль: {{ slot.profile.itemName }} · {{ slot.profile.profileTypeLabel }}
            </div>
            <CombatEntitySelect
              v-if="!sharesLaunchTarget || index === 0"
              :model-value="slot.targetKey"
              label="Цель удара"
              :characters="characters"
              :npcs="npcs"
              :initiative-keys="initiativeKeys"
              :exclude="wideTargetExclude(index)"
              :disabled="
                busy || Boolean(processLockedTarget) || (followUpTargetKeys !== null && followUpTargetKeys.length <= 1)
              "
              @update:model-value="rememberTarget(index, $event)"
            />
            <div v-else class="text-caption text-medium-emphasis">Та же цель, что у первого удара</div>
          </div>
          <v-btn
            v-if="isWideAttack && slots.length < attackActionSourceService.maxTargets(selectedSourceRule)"
            variant="outlined"
            size="small"
            class="mb-2"
            :disabled="busy || !slots[0]?.profile"
            @click="addTarget"
          >
            + Цель
          </v-btn>
          <v-btn
            v-if="canAddSameWeaponSlot"
            variant="outlined"
            size="small"
            class="mb-2"
            :disabled="busy || !slots[0]?.profile"
            @click="addSameWeaponSlot"
          >
            + Экземпляр
          </v-btn>

          <ActionModifierList
            v-model="selectedActionModifierCodes"
            :options="actionModifiers"
            :disabled="busy"
            class="mt-2"
          />
          <v-alert v-if="actionModifiersError" type="warning" variant="tonal" density="compact" class="mt-2">
            Модификаторы действия недоступны — атака пройдёт без них.
          </v-alert>
          <div v-if="launchEffectLines.length" class="text-body-2 text-medium-emphasis mt-2">
            <div v-for="(line, index) in launchEffectLines" :key="index">
              {{ line }}
            </div>
          </div>
          <div v-if="targetEffectLines.length" class="text-body-2 text-medium-emphasis mt-2">
            <div class="text-caption font-weight-medium mb-1">Эффекты защищающегося</div>
            <div v-for="target in targetEffectLines" :key="target.key">
              <div class="text-caption">{{ target.name }}:</div>
              <div v-for="(line, index) in target.lines" :key="index">{{ line }}</div>
            </div>
          </div>
          <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-3">{{ error }}</v-alert>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="emit('update:open', false)">Отмена</v-btn>
        <v-btn color="primary" :loading="busy" :disabled="loadPhase !== 'ready' || !canContinue" @click="submitSafe">
          Продолжить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.profile-choice {
  cursor: pointer;
}
.attack-slot {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  padding: 8px;
}
.process-step-info {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  padding: 8px;
  margin-bottom: 12px;
}
.process-step-info__text,
.process-step-option__desc {
  white-space: pre-line;
  overflow-wrap: anywhere;
  word-break: break-word;
}
.process-step-info__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin-top: 4px;
}
/* Vuetify режет подзаголовок одной строкой (`-webkit-line-clamp: 1`). */
.process-step-option :deep(.v-list-item-subtitle) {
  display: block;
  -webkit-line-clamp: none;
  white-space: normal;
  overflow: visible;
  text-overflow: clip;
}
</style>
