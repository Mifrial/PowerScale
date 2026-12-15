<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import { useCombatChatThread } from '@/modules/Roleplay/Game/Composables/useCombatChatThread';
import { combatChatSendService } from '@/modules/Roleplay/Game/Service/Instance/combatChatSendService';

import { getGameApi } from '@/modules/Roleplay/Game/init';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import type { GamePhpRunActionResult } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionResult';
import { gamePhpCommandService } from '@/modules/Roleplay/Game/Service/Instance/gamePhpCommandService';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';
import { resolveLaunchLoad } from '@/modules/Roleplay/Game/Utils/launchLoadState';
import { phpStrikeWindowMode } from '@/modules/Roleplay/Game/Utils/phpStrikeWindow';
import {
  characterHandsService,
  characterOverviewService,
  movementContextService,
} from '@/modules/Roleplay/Character/init';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import { ROLL_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ATTACHMENT_TYPE';
import { ROLL_ADV_MAX } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ADV_MAX';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { GamePhpSpellCastPayload } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastPayload';
import type { SpellCastOfferContext } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastOfferContext';
import type { ApplyAttackDamageResult } from '@/modules/Roleplay/Game/Dto/ApplyAttackDamageResult';
import type { CheckOfferProposal } from '@/modules/Roleplay/Game/Dto/CheckOfferProposal';
import type { HitDefenseReaction } from '@/modules/Roleplay/Game/Enum/HitDefenseReaction';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GamePhpOpenStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrike';
import type { GamePhpStrikeConditions } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeConditions';
import type { GamePhpOpenWideStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenWideStrike';
import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { ProcessActionContext } from '@/modules/Roleplay/Game/Dto/ProcessActionContext';
import type { AttackAction } from '@/modules/Roleplay/Game/Dto/AttackAction';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { ChatSpeaker } from '@/modules/Messages/Chat/Dto/ChatSpeaker';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { CharacterOverview } from '@/modules/Roleplay/Character/Dto/Overview/CharacterOverview';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { ISpatialResolver } from '@/modules/Roleplay/Game/Interface/ISpatialResolver';
import type { SceneStrikeDistanceResolution } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution';
import { GAME_STRIKE_ERROR_MESSAGES } from '@/modules/Roleplay/Game/Constant/Strike/GAME_STRIKE_ERROR_MESSAGES';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { DistanceValue } from '@/modules/Roleplay/Rule/Dto/Item/DistanceValue';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { WeaponAmmunition } from '@/modules/Roleplay/Rule/Dto/Item/WeaponProfile';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import { checkResolutionService } from '@/modules/Roleplay/Rule/init';
import { WOUND_STATE_CODE } from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';
import { CHARACTERISTIC_BASE_RANGE } from '@/modules/Roleplay/Character/init';
import CombatEntitySelect from '@/modules/Roleplay/Game/Component/CombatEntitySelect.vue';
import ConcentrationTokenOption from '@/modules/Roleplay/Game/Component/ConcentrationTokenOption.vue';
import { CONCENTRATION_TOKEN_ASK_INJECT_KEY } from '@/modules/Roleplay/Game/Constant/CONCENTRATION_TOKEN_ASK_INJECT_KEY';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import { concentrationTokenService } from '@/modules/Roleplay/Game/Service/Instance/concentrationTokenService';

import { combatOverlayService } from '@/modules/Roleplay/Game/Service/Instance/combatOverlayService';

import type { CoverChoicePending } from '@/modules/Roleplay/Game/Dto/CoverChoicePending';
import type { CoveredHitRoll } from '@/modules/Roleplay/Game/Dto/CoveredHitRoll';
import type { HitCheckRoll } from '@/modules/Roleplay/Game/Dto/HitCheckRoll';
import type { HitRollInput } from '@/modules/Roleplay/Game/Dto/HitRollInput';
import type { InjuryRollInput } from '@/modules/Roleplay/Game/Dto/InjuryRollInput';
import { hitRollService } from '@/modules/Roleplay/Game/Service/Instance/hitRollService';
import { knowledgeDefenseService } from '@/modules/Roleplay/Game/Service/Instance/knowledgeDefenseService';
import { coveringService } from '@/modules/Roleplay/Game/Service/Instance/coveringService';
import { blockHitService } from '@/modules/Roleplay/Game/Service/Instance/blockHitService';
import { sequentialStrikeOfferService } from '@/modules/Roleplay/Game/Service/Instance/sequentialStrikeOfferService';
import { gameStrikeDefenseService } from '@/modules/Roleplay/Game/Service/Instance/gameStrikeDefenseService';
import { gameWideDefenseService } from '@/modules/Roleplay/Game/Service/Instance/gameWideDefenseService';

import { resolveHitProcedure } from '@/modules/Roleplay/Game/Utils/resolveStrikeProcedure';
import { wideStrikeRows } from '@/modules/Roleplay/Game/Utils/wideStrikeRows';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { damageTypeHooksService } from '@/modules/Roleplay/Game/Service/Instance/damageTypeHooksService';

import { DEFAULT_ATTACK_AP } from '@/modules/Roleplay/Game/Constant/Combat/DEFAULT_ATTACK_AP';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { dodgeSoakService } from '@/modules/Roleplay/Game/Service/Instance/dodgeSoakService';
import { woundInstanceService } from '@/modules/Roleplay/Game/Service/Instance/woundInstanceService';

import {
  buildAttackCalcPayload,
  formatAttackActionMessage,
  formatAttackResultMessage,
  formatSpellCastBeginMessage,
  formatSpellCastCheckMessage,
  formatSpellCastOutcomeMessage,
  formatSpellEffectMessage,
  formatStrikeNarrativeMessage,
  formatTouchConnectMessage,
} from '@/modules/Roleplay/Game/Utils/attackDamageMessage';
import {
  SIMPLE_MELEE_ATTACK_CODE,
  SIMPLE_RANGED_ATTACK_CODE,
  attackActionById,
  listAttackActions,
  reactionAction,
  defenseOdCost,
  turnAction,
  findRuleByRef,
} from '@/modules/Roleplay/Game/Utils/combatActions';
import { ATTACK_CALC_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Attack/ATTACK_CALC_ATTACHMENT_TYPE';
import { damageTypeSpecService } from '@/modules/Roleplay/Rule/init';
import { DAMAGE_TYPE_FORMS } from '@/modules/Roleplay/Rule/Constant/DAMAGE_TYPE_FORMS';
import { injuryCheckService } from '@/modules/Roleplay/Game/Service/Instance/injuryCheckService';
import { injuryPackageService } from '@/modules/Roleplay/Game/Service/Instance/injuryPackageService';
import { strikeUpgradeService } from '@/modules/Roleplay/Game/Service/Instance/strikeUpgradeService';
import HitStrikeUpgradeList from '@/modules/Roleplay/Game/Component/HitStrikeUpgradeList.vue';
import type { StrikeUpgradeOption } from '@/modules/Roleplay/Game/Dto/Strike/StrikeUpgradeOption';

import { exhaustionCheckService } from '@/modules/Roleplay/Game/Service/Instance/exhaustionCheckService';

import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/init';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import { lastStrikeService } from '@/modules/Roleplay/Game/Service/Instance/lastStrikeService';
import { defenseCounterService } from '@/modules/Roleplay/Game/Service/Instance/defenseCounterService';
import { durabilityShaveService } from '@/modules/Roleplay/Game/Service/Instance/durabilityShaveService';
import { actionModifierService } from '@/modules/Roleplay/Game/Service/Instance/actionModifierService';
import { aggregateSourceDeltasService } from '@/modules/Roleplay/Rule/init';
import { ADVANTAGE_SOURCE_ACTION, ADVANTAGE_SOURCE_MANUAL } from '@/modules/Roleplay/Rule/Constant/ADVANTAGE_SOURCE';
import { processSessionService } from '@/modules/Roleplay/Game/Service/Instance/processSessionService';
import { committedActionFlowService } from '@/modules/Roleplay/Game/Service/Instance/committedActionFlowService';
import { asProcessAbilitySpec } from '@/modules/Roleplay/Game/Utils/combatActions';
import { turnResourceCode } from '@/modules/Roleplay/Game/Utils/combatActions';
import { attackActionSourceService } from '@/modules/Roleplay/Game/Service/Instance/attackActionSourceService';
import { pushProfileService } from '@/modules/Roleplay/Game/Service/Instance/pushProfileService';
import { HANDS_ITEM_CODE } from '@/modules/Roleplay/Game/Constant/Combat/HANDS_ITEM_CODE';
import { pushResolutionService } from '@/modules/Roleplay/Game/Service/Instance/pushResolutionService';
import { unstableApplyService } from '@/modules/Roleplay/Game/Service/Instance/unstableApplyService';
import { spellCastExecutionService } from '@/modules/Roleplay/Game/Service/Instance/spellCastExecutionService';
import { spellCastOptionsService } from '@/modules/Roleplay/Game/Service/Instance/spellCastOptionsService';
import { spellDeviationService } from '@/modules/Roleplay/Game/Service/Instance/spellDeviationService';
import SpellArcaneBurstDialog from '@/modules/Roleplay/Game/Component/SpellArcaneBurstDialog.vue';
import { electrochargeService } from '@/modules/Roleplay/Game/Service/Instance/electrochargeService';
import { spellCastDifficultyService } from '@/modules/Roleplay/Game/Service/Instance/spellCastDifficultyService';
import { ARCANE_DAMAGE_TYPE_CODE } from '@/modules/Roleplay/Game/Constant/Spell/ARCANE_DAMAGE_TYPE_CODE';
import type { SpellBurstTarget } from '@/modules/Roleplay/Game/Dto/Spell/SpellBurstTarget';
import type { SpellDeviationOutcome } from '@/modules/Roleplay/Game/Dto/Spell/SpellDeviationOutcome';
import type { SpellCastExecutionResult } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastExecutionResult';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';

const props = defineProps<{
  open: boolean;
  gameId: number;
  chatId: number | null;
  characters: GameCharacterMembership[];
  strikeMemberships?: GameCharacterMembership[];
  npcs: GameNpc[];
  rules: Rule[];
  mechanics: Mechanic[];
  canEdit: boolean;
  canWriteStrike: boolean;
  hasReaction?: boolean;
  reactionActionLabel?: string;
  currentUserId: number | null;
  userNames: Record<number, string>;
  activeSpeakerKey: string | null;
  attackerKey: CombatEntityKey | null;
  attack: AttackOverview | null;
  resumeOffer: CheckOffer | null;
  processContext?: ProcessActionContext | null;
  attackAction?: AttackAction | null;
  resumePhpStrike?: boolean;
  openWideStrike?: GamePhpOpenWideStrike | null;
  /** Открытый серверный удар: источник данных шага защиты. */
  phpOpenStrike?: GamePhpOpenStrike | null;
  phpDefenderKey?: CombatEntityKey | null;
  phpSpellCast?: GamePhpSpellCastPayload | null;
  spatialResolver?: ISpatialResolver | null;
  initiativeKeys?: string[];
  runtimeProjections?: Record<CombatEntityKey, GameRuntimeEntityProjection>;
}>();

const hitCheckCode = computed(() => checkResolutionService.firstCheckCode(props.rules, 'hit_check'));

const accuracyTokenAvailable = computed(() => {
  const version = versionOf(resolvedAttackerKey.value);
  if (!version) return false;

  return props.rules.some((rule) => {
    const spec = rule.spec as Record<string, unknown> | undefined;
    const node = spec?.token_spend;
    if (!node || typeof node !== 'object' || Array.isArray(node)) return false;
    const row = node as Record<string, unknown>;
    const bonus = row.bonus as Record<string, unknown> | undefined;

    return (
      row.check === hitCheckCode.value &&
      bonus?.target === 'accuracy' &&
      version.abilities.some((ability) => ability.ruleCode === rule.code)
    );
  });
});

const emit = defineEmits<{
  'update:open': [value: boolean];
  settled: [];
  offered: [];
  'overlay-changed': [];
  'strike-refresh': [];
  'php-answer-strike': [];
  reaction: [];
}>();

/** Черновые условия одной цели широкого удара. */
interface WideTargetConditionsDraft {
  distanceIpari: number;
  cover: number;
  flank: boolean;
}

const combatThread = useCombatChatThread(() => props.gameId);
const sendChat = combatChatSendService.sendCombatChat(props.gameId);
const askTokenSpend = inject(CONCENTRATION_TOKEN_ASK_INJECT_KEY, undefined);
const { keywords, fetchTags } = useKeywords();
const overlays = ref<GameCombatOverlay[]>([]);
const pendingEffectsByEntity = ref<Record<CombatEntityKey, PendingActionEffect[]>>({});
const committedSessions = ref<Record<CombatEntityKey, CommittedActionSession>>({});
const loadPhase = ref<'loading' | 'error' | 'incomplete' | 'ready'>('loading');
const loadError = ref<string | null>(null);
let loadGeneration = 0;
let loadAbort: AbortController | null = null;
const offer = ref<CheckOffer | null>(null);
const opponentKey = ref<CombatEntityKey | null>(null);
const reaction = ref<HitDefenseReaction | null>(null);
const attackerAdv = ref(0);
const spendAttackerConcentration = ref(0);
const useAccuracyToken = ref(false);
const spendDefenderConcentration = ref(0);
const defenderAdv = ref(0);
const defenseEfficiency = ref<DimensionalNumberValue>({ base: 5, size: -1 });
const blockItemRuleCode = ref<string | null>(null);
const selectedActionRuleCode = ref<string | null>(null);
const distanceIpari = ref(1);
/** Ведущий снял «по сцене»: дистанцию текущего удара вводит сам. */
const distanceOverride = ref(false); /** То же для целей широкого удара: ручной ввод включается по цели. */
const wideDistanceOverride = ref<Record<string, boolean>>({});

/** Подписи кросс-корневого перехода в чипе дистанции. */
const SCENE_PORTAL_KIND_LABELS = {
  teleport: 'через телепорт',
  door: 'через дверь',
  gate: 'через ворота',
  stairs: 'через лестницу',
  other: 'через переход',
} as const;
const cover = ref(0);
const flank = ref(false);
const turn = ref(false);
const coveringBlockItemRuleCode = ref<string | null>(null);
const phpDeclared = ref(false);
const phpDeclaredStrike = ref<GamePhpOpenStrike | null>(null);
const phpPendingStrike = ref<GamePhpOpenStrike | null>(null);
const phpOverride = ref(false);
const phpDebt = ref(false);
const phpDebtRemaining = ref(0);
const phpDebtTotal = ref(0);
const phpWideTargets = ref<CombatEntityKey[]>([]);
const phpWideConditions = ref<Record<string, WideTargetConditionsDraft>>({});
const phpWideProjection = ref<GamePhpOpenWideStrike | null>(null);
const phpWideChoices = ref<
  {
    reaction: HitDefenseReaction;
    blockItemInventoryId?: number;
    blockItemProfileIndex?: number;
    turn?: boolean;
    spendConcentration?: number;
  }[]
>([]);
const coveringAdv = ref(0);
const agreedCoveringAdv = ref(0);
const coverChoicePending = ref<CoverChoicePending | null>(null);
const agreedInitiatorAdv = ref(0);
const agreedOpponentAdv = ref(0);
const agreedCover = ref(0);
const busy = ref(false);
const saturationOpen = ref(false);
const saturationSteps = ref(0);
const saturationRating = ref(0);
const saturationPower = ref<DimensionalNumberValue>({ base: 0, size: 0 });
const saturationSpec = ref<{ rating_per_step: number; power_per_step: number } | null>(null);
const saturationMaxSteps = computed(() => {
  const perStep = saturationSpec.value?.rating_per_step ?? 0;
  if (perStep <= 0) return 0;

  return Math.floor(saturationRating.value / perStep);
});
const saturationCurrentRating = computed(
  () => saturationRating.value - saturationSteps.value * (saturationSpec.value?.rating_per_step ?? 0),
);
const saturationCurrentPowerLabel = computed(() =>
  DimensionalNumber.from(saturationPower.value)
    .modify(saturationSteps.value * (saturationSpec.value?.power_per_step ?? 0), CHARACTERISTIC_BASE_RANGE)
    .toString(),
);
let saturationResolve: ((steps: number) => void) | null = null;

const error = ref<string | null>(null);
const burstOpen = ref(false);
const upgradesOpen = ref(false);
const appliedStrikeUpgradeCodes = ref<string[]>([]);
let burstWait: ((value: SpellBurstTarget[]) => void) | null = null;

const procedure = computed(() =>
  resolveHitProcedure(currentAttack.value?.profileType ?? 'strike', props.rules, props.mechanics),
);

const resolvedAttackerKey = computed(() => offer.value?.initiator ?? props.attackerKey);

const maneuverOffers = computed(() => {
  const version = versionOf(resolvedAttackerKey.value);
  if (!version) return [];
  const offers: Rule[] = [];
  for (const rule of props.rules) {
    if (rule.type !== 'ability' || !rule.spec || typeof rule.spec !== 'object') continue;
    if (!('maneuver' in rule.spec)) continue;
    if (!version.abilities.some((ability) => ability.ruleCode === rule.code && ability.level > 0)) continue;
    offers.push(rule);
  }

  return offers;
});

const maneuverAvailable = computed(
  () =>
    maneuverOffers.value.length > 0 &&
    resolvedAttackAction.value?.mode !== 'wide' &&
    (resolvedAttackAction.value?.strikes.length ?? 0) <= 1,
);

/** Короткая подпись эффекта манёвра для чипа улучшения: «2 помехи защите». */
function maneuverDefenseLabel(rule: Rule): string {
  const spec = rule.spec as unknown;
  if (!spec || typeof spec !== 'object' || Array.isArray(spec)) return rule.name;
  const maneuver = (spec as Record<string, unknown>).maneuver;
  if (!maneuver || typeof maneuver !== 'object' || Array.isArray(maneuver)) return rule.name;
  const outcome = (maneuver as Record<string, unknown>).outcome;
  if (!outcome || typeof outcome !== 'object' || Array.isArray(outcome)) return rule.name;
  const marks = (outcome as Record<string, unknown>).on_target_failed;
  if (!Array.isArray(marks)) return rule.name;
  const parts: string[] = [];
  for (const mark of marks) {
    if (!mark || typeof mark !== 'object' || Array.isArray(mark)) continue;
    const row = mark as Record<string, unknown>;
    if (row.kind !== 'advantage' || typeof row.value !== 'number' || row.value === 0) continue;
    const amount = Math.abs(row.value);
    parts.push(`${amount} ${row.value < 0 ? 'помехи' : 'преимущества'} защите`);
  }

  return parts.length > 0 ? parts.join(', ') : rule.name;
}

/** Обманный манёвр как улучшение в общем списке улучшений удара. */
const maneuverUpgradeOptions = computed<StrikeUpgradeOption[]>(() => {
  if (!maneuverAvailable.value) return [];

  return maneuverOffers.value.map((rule) => ({
    optionId: `maneuver:${rule.code}`,
    ruleCode: rule.code,
    name: 'Обманный манёвр',
    exclusiveGroup: 'maneuver',
    mode: { code: rule.code, label: maneuverDefenseLabel(rule), injury_check_advantage: 0 },
    description: 'Атака провалится; защищавшийся получит помехи на проверки защиты до конца вашего хода.',
  }));
});

const maneuverRuleCode = computed<string | null>(() => {
  const selected = appliedStrikeUpgradeCodes.value.find((code) => code.startsWith('maneuver:'));

  return selected ? selected.slice('maneuver:'.length) : null;
});

const entityOptions = computed(() => {
  const items: { value: CombatEntityKey; title: string }[] = [];
  for (const membership of props.characters) {
    if (membership.membershipStatus !== 'active') continue;
    items.push({ value: `character:${membership.characterId}`, title: membership.characterName });
  }
  for (const npc of props.npcs) {
    if (npc.status !== 'active') continue;
    items.push({ value: `npc:${npc.id}`, title: npc.name });
  }

  return items;
});

const opponentOptions = computed(() => entityOptions.value.filter((item) => item.value !== resolvedAttackerKey.value));

const resolvedDefenderKey = computed(() => props.phpDefenderKey ?? opponentKey.value);
const phpWideMode = computed(() => phpDeclared.value && phpWideProjection.value !== null);
const phpFallbackStrike = computed<GamePhpOpenStrike | null>(() => {
  const defender = resolvedDefenderKey.value;
  const attacker = resolvedAttackerKey.value;
  const attack = resolvedAttack.value;
  if (!defender || !attacker || !attack || attack.inventoryItemId == null) return null;
  const attackerPart = combatCardModelService.parseCombatEntityKey(attacker);
  const defenderPart = combatCardModelService.parseCombatEntityKey(defender);

  return {
    attackerKind: attackerPart.kind,
    attackerId: attackerPart.id,
    defenderKind: defenderPart.kind,
    defenderId: defenderPart.id,
    actionRuleCode: resolvedActionRuleCode.value ?? '',
    itemInventoryId: attack.inventoryItemId,
    itemRuleCode: attack.itemRuleCode,
    profileType: attack.profileType,
    profileIndex: attack.profileIndex ?? 0,
  };
});
const strikeMemberships = computed(() => props.strikeMemberships ?? props.characters);
const phpWideAnswerTargets = computed(() => {
  const wide = phpWideProjection.value;
  if (!wide) return [];

  return gameWideDefenseService
    .answerableTargets(wide, props.currentUserId, strikeMemberships.value, props.canWriteStrike, phpOverride.value)
    .filter((target) => !target.answered);
});
const phpWideAnswering = computed(() => phpWideAnswerTargets.value.length > 0);
/** Прикрывающие выбранной строки широкого удара. */
const phpWideCovererNames = computed(() => {
  const wide = phpWideProjection.value;
  const key = opponentKey.value;
  if (!wide || !key) return [];
  const target = wide.targets.find((item) => gameWideDefenseService.targetKey(item) === key);

  return (target?.coverers ?? []).map((coverer) => nameOf(gameWideDefenseService.targetKey(coverer.actor)));
});
const phpStrike = computed(() =>
  phpWideMode.value
    ? null
    : (phpDeclaredStrike.value ?? props.phpOpenStrike ?? gamePhpBattleContext.openStrike ?? phpFallbackStrike.value),
);
/**
 * Ключ серверного удара.
 *
 * Обновление того же удара (новая ссылка из `game.get`/`getBattleSheets`)
 * не должно перезапускать окно: сбрасываем шаг только на новом ударе.
 */
const phpStrikeWindowKey = computed(() => {
  const strike = props.phpOpenStrike;
  if (!strike) return null;
  if (strike.strikeId !== undefined && strike.strikeId > 0) return `strike:${strike.strikeId}`;

  return `${strike.attackerKind}:${strike.attackerId}:${strike.itemInventoryId}:${strike.profileIndex}`;
});
const phpCanResolve = computed(() => {
  const strike = phpStrike.value;
  if (!strike) return false;

  return gameStrikeDefenseService.canResolve(
    strike,
    props.currentUserId,
    strikeMemberships.value,
    props.canWriteStrike,
    phpOverride.value,
  );
});
const phpWaitingText = computed(() => {
  const wide = phpWideProjection.value;
  if (phpWideMode.value && wide) {
    const npcNames = Object.fromEntries(props.npcs.map((npc) => [npc.id, npc.name]));

    return gameWideDefenseService.waitingText(wide, strikeMemberships.value, props.userNames, npcNames);
  }
  const strike = phpStrike.value;
  if (!strike) return 'Ожидаем реакцию защитника';
  const npcNames = Object.fromEntries(props.npcs.map((npc) => [npc.id, npc.name]));

  return gameStrikeDefenseService.waitingText(strike, strikeMemberships.value, props.userNames, npcNames);
});
const isPhpDefenseStep = computed(
  () =>
    gamePhpMode.isEnabled() &&
    phpDeclared.value &&
    !phpDebt.value &&
    (phpWideMode.value ? phpWideAnswering.value : phpCanResolve.value),
);
/**
 * Название действия открытого удара. Код берём из самого удара, а не из
 * списка действий персонажа: защитник не обязан знать действия атакующего,
 * но название атаки видеть должен.
 */
const phpStrikeActionLabel = computed(() => {
  const code = props.phpOpenStrike?.actionRuleCode ?? gamePhpBattleContext.openStrike?.actionRuleCode;
  if (!code) return null;

  return props.rules.find((rule) => rule.code === code)?.name ?? code;
});
/**
 * Открытый удар, на который окно ещё не переключилось: другое окно занято
 * набором удара. Показываем баннер и ждём явного переключения.
 */
const phpPendingDefense = computed(() => {
  if (phpDeclared.value) return null;
  const strike = props.phpOpenStrike;
  if (!strike) return null;
  if (
    !gameStrikeDefenseService.canAnswerPending(
      strike,
      props.currentUserId,
      strikeMemberships.value,
      props.canWriteStrike,
    )
  ) {
    return null;
  }

  return strike;
});
const phpPendingDefenseIsOwner = computed(() => {
  const strike = phpPendingDefense.value;
  if (!strike) return false;

  return gameStrikeDefenseService.isDefenderOwner(strike, props.currentUserId, strikeMemberships.value);
});
const phpPendingDefenseText = computed(() => {
  const strike = phpPendingDefense.value;
  if (!strike) return '';
  if (phpPendingDefenseIsOwner.value) return 'Открыт удар по вашему персонажу — нужно выбрать реакцию защиты.';

  return 'Открыт удар по персонажу игрока — ждём реакцию защиты.';
});

function answerPhpPendingStrike(): void {
  emit('php-answer-strike');
}

function requestReaction(): void {
  emit('reaction');
}
const isPhpAwaiting = computed(
  () =>
    gamePhpMode.isEnabled() &&
    phpDeclared.value &&
    !phpDebt.value &&
    (phpWideMode.value ? !phpWideAnswering.value : !phpCanResolve.value),
);
const isCompose = computed(() => offer.value === null && !phpDeclared.value);
const resolvedAttackAction = computed(() => offer.value?.proposal.attackAction ?? props.attackAction ?? null);
const resolvedActionRuleCode = computed(() => {
  const source = resolvedAttackAction.value?.source;
  if (source?.kind === 'action') return source.actionRuleCode;
  if (source?.kind === 'process') return source.process.session.processRuleCode;

  return offer.value?.proposal.hit?.actionRuleCode ?? selectedActionRuleCode.value;
});
const targetProposals = computed(() => offer.value?.proposal.targetProposals ?? []);
const sequentialStrikeSlots = computed(() => sequentialStrikeOfferService.slotsFrom(offer.value?.proposal ?? {}));
const pendingSequentialSlot = computed(() =>
  sequentialStrikeOfferService.nextPending(sequentialStrikeSlots.value, opponentKey.value),
);
const sequentialStrikeCaption = computed(() => {
  const slots = sequentialStrikeSlots.value;
  if (!slots.length) return null;
  const slot = pendingSequentialSlot.value ?? slots[slots.length - 1];
  if (!slot) return null;

  return `Удар ${slot.strikeIndex + 1} из ${slots.length} · ${slot.hit.itemName}`;
});
const reservedDefenseOd = computed(() =>
  sequentialStrikeOfferService.committedReactionOd(sequentialStrikeSlots.value, props.rules),
);
const selectedTargetKeys = computed(() => {
  if (targetProposals.value.length) return targetProposals.value.map((target) => target.targetKey);

  return resolvedAttackAction.value?.strikes.map((strike) => strike.targetKey) ?? [];
});
const uniqueTargetKeys = computed(() => [...new Set(selectedTargetKeys.value)]);
const hasFixedTargets = computed(() => uniqueTargetKeys.value.length > 0);
const isGroupAttack = computed(() => uniqueTargetKeys.value.length > 1);
const targetNamesLabel = computed(() => uniqueTargetKeys.value.map((target) => nameOf(target)).join(', '));

const speakerEntity = computed<CombatEntityKey | null>(() => {
  const key = props.activeSpeakerKey;
  if (key === null || key === 'gm') return null;

  return key as CombatEntityKey;
});

function actingEntity(current: CheckOffer): CombatEntityKey | null {
  if (props.canEdit) {
    if (current.waitingOn === 'covering' && current.waitingOnCoverers?.length) return current.waitingOnCoverers[0];
    if (current.waitingOn === 'opponent' && current.waitingOnTargets?.length) return current.waitingOnTargets[0];

    return current.waitingOn === 'opponent' ? current.opponent : current.initiator;
  }
  if (speakerEntity.value) return speakerEntity.value;

  return null;
}

function actorRole(current: CheckOffer): 'initiator' | 'opponent' | 'covering' | null {
  const actor = actingEntity(current);
  if (actor === current.initiator) return 'initiator';
  if (current.waitingOn === 'covering' && actor !== null && current.waitingOnCoverers?.includes(actor))
    return 'covering';
  if (actor === current.opponent || (actor !== null && current.waitingOnTargets?.includes(actor))) return 'opponent';

  return null;
}

const myTurn = computed(() => {
  const current = offer.value;
  if (!current || current.status !== 'pending') return false;
  const actor = actorRole(current);

  return actor !== null && current.waitingOn === actor;
});

const isDefenderStep = computed(() => {
  if (isPhpDefenseStep.value) return true;

  return offer.value !== null && offer.value.waitingOn === 'opponent' && myTurn.value;
});
const isCoveringStep = computed(() => offer.value !== null && offer.value.waitingOn === 'covering' && myTurn.value);

const isWaiting = computed(() => offer.value !== null && offer.value.status === 'pending' && !myTurn.value);

function nameOf(key: CombatEntityKey | null): string {
  if (!key) return '';

  return combatCardModelService.combatEntityName(key, props.characters, props.npcs);
}

function targetKeyOf(current: CheckOffer): CombatEntityKey {
  const groupTarget = current.proposal.targetProposals?.find(
    (target) => target.targetKey === speakerEntity.value || target.targetKey === opponentKey.value,
  );

  return groupTarget?.targetKey ?? current.opponent;
}

function reactionLabel(target: NonNullable<CheckOffer['proposal']['targetProposals']>[number]): string {
  if (target.hit.reaction === 'dodge') return 'Уклон';
  if (target.hit.reaction === 'block') return 'Блок';

  return target.hit.reaction === 'ignore' ? 'Игнор' : 'Ожидает ответа';
}

function versionOf(key: CombatEntityKey | null): CharacterVersion | null {
  if (!key) return null;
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

function knowledgeDefenseModifiers(
  key: CombatEntityKey | null,
  actionRuleCode: string | null | undefined,
): AdvantageModifier[] {
  const modifier = knowledgeDefenseService.modifier(versionOf(key)?.abilities, actionRuleCode, props.rules);

  return modifier ? [modifier] : [];
}

const coveringCandidates = computed(() =>
  coveringService.eligibleKeys(
    entityOptions.value.map((item) => item.value),
    resolvedAttackerKey.value,
    [opponentKey.value, ...uniqueTargetKeys.value].filter((key): key is CombatEntityKey => Boolean(key)),
    (key) => versionOf(key)?.abilities,
    props.rules,
  ),
);

const acceptedCoverInvites = computed(() => coveringService.acceptedInvites(offer.value?.proposal.coverInvites));

const phpCovererNames = computed(
  () =>
    (props.phpOpenStrike ?? gamePhpBattleContext.openStrike ?? phpStrike.value)?.coverers?.map((coverer) =>
      nameOf(`${coverer.actor.type}:${coverer.actor.id}` as CombatEntityKey),
    ) ?? [],
);

const coveringBlockProfiles = computed(() => {
  const key = isCoveringStep.value && offer.value ? actingEntity(offer.value) : null;

  return key ? hitRollService.listBlockProfiles(versionOf(key), props.rules, {}, keywords.value) : [];
});

function injuryInputForTarget(input: InjuryRollInput, targetKey: CombatEntityKey): InjuryRollInput {
  return strikeUpgradeService.withInjuryAdvantages(
    input,
    versionOf(resolvedAttackerKey.value)?.abilities ?? [],
    versionOf(targetKey),
    appliedStrikeUpgradeCodes.value,
    props.rules,
  );
}

async function applyConcentrationSpend(key: CombatEntityKey | null, requested: unknown): Promise<number> {
  const amount = concentrationTokenService.parseSpendAmount(requested);
  if (amount < 1 || !key) return 0;
  const version = versionOf(key);
  const overlay = overlays.value.find((item) => item.entityKey === key) ?? null;
  const cap = concentrationTokenService.maxSpend(version, overlay, props.rules, hitCheckCode.value);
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

  return spent;
}

function overviewOf(key: CombatEntityKey | null): CharacterOverview | null {
  const version = versionOf(key);
  if (!version) return null;

  return characterOverviewService.build(version, props.rules, keywords.value);
}

async function persistChargeSpendFromOffer(casterKey: CombatEntityKey, ctx: SpellCastOfferContext): Promise<void> {
  if (!ctx.chargeSustainId) {
    return;
  }
  const spells = await getGameApi().getActiveSpells(props.gameId);
  const sustain = spells.find((spell) => spell.id === ctx.chargeSustainId);
  const spec = sustain ? electrochargeService.chargeSpec(sustain.spellCode, props.rules) : null;
  const states = versionOf(casterKey)?.states ?? [];
  if (!spec) {
    return;
  }
  const next = electrochargeService.spend(states, ctx.chargeSustainId, spec);
  const index = electrochargeService.boundIndex(states, spec.state_code, ctx.chargeSustainId);
  if (!next || index < 0) {
    return;
  }
  await getGameApi().replaceCombatState(props.gameId, casterKey, index, next);
  emit('overlay-changed');
}

function strikeProfileOf(
  current: { proposal: CheckOffer['proposal'] } | null | undefined,
  hit: NonNullable<CheckOfferProposal['hit']> | null | undefined,
  strikeIndex?: number,
): AttackOverview | null {
  const strikes = current?.proposal.attackAction?.strikes ?? resolvedAttackAction.value?.strikes ?? [];
  if (strikeIndex !== undefined) return strikes[strikeIndex]?.profile ?? null;
  if (!hit) return strikes[0]?.profile ?? props.attack;

  return (
    strikes.find(
      (strike) =>
        strike.profile.itemRuleCode === hit.itemRuleCode &&
        (hit.profileIndex === undefined || (strike.profile.profileIndex ?? 0) === hit.profileIndex),
    )?.profile ??
    strikes[0]?.profile ??
    props.attack
  );
}

function attackFromOffer(current: CheckOffer): AttackOverview | null {
  const pending = sequentialStrikeOfferService.nextPending(
    sequentialStrikeOfferService.slotsFrom(current.proposal),
    targetKeyOf(current),
  );
  const hit =
    pending?.hit ??
    current.proposal.targetProposals?.find((target) => target.targetKey === targetKeyOf(current))?.hit ??
    current.proposal.hit;
  if (!hit) return props.attack;
  const strikeProfile = strikeProfileOf(current, hit, pending?.strikeIndex);

  return {
    itemRuleCode: hit.itemRuleCode,
    itemName: hit.itemName,
    itemHref: '',
    profileType: hit.profileType,
    profileTypeLabel: hit.profileType,
    profileIndex: hit.profileIndex,
    distanceLabel: '',
    minDistance: props.attack?.minDistance ?? 0,
    reach: hit.reach ?? props.attack?.reach ?? 0,
    falloff: hit.falloff ?? props.attack?.falloff ?? { base: 5, size: 0 },
    accuracyLabel: '',
    accuracy: hit.accuracy,
    damageLabel: '',
    penetrationLabel: '',
    damageFormula: '',
    penetrationFormula: '',
    isResolved: true,
    damageTypeCode: hit.damageTypeCode ?? props.attack?.damageTypeCode ?? null,
    damage: hit.damage ?? props.attack?.damage ?? { base: 0, size: 0 },
    penetration: hit.penetration ?? props.attack?.penetration ?? { base: 0, size: 0 },
    dodgeBenefit: strikeProfile?.dodgeBenefit ?? props.attack?.dodgeBenefit,
    ammunition: strikeProfile?.ammunition ?? props.attack?.ammunition,
    inventoryItemId: strikeProfile?.inventoryItemId ?? props.attack?.inventoryItemId,
    instanceIndex: strikeProfile?.instanceIndex ?? props.attack?.instanceIndex,
  };
}

const currentAttack = computed(() =>
  offer.value ? attackFromOffer(offer.value) : (resolvedAttackAction.value?.strikes[0]?.profile ?? props.attack),
);

function ammunitionOf(attack: AttackOverview | null): WeaponAmmunition | null {
  if (attack?.ammunition) return attack.ammunition;
  if (!attack) return null;
  const spec = props.rules.find((rule) => rule.code === attack.itemRuleCode)?.spec as ItemSpec | undefined;
  const profiles = spec?.weapon?.weapon_profiles ?? spec?.shield?.weapon_profiles ?? [];

  return profiles[attack.profileIndex ?? 0]?.ammunition ?? null;
}

const ammunitionInventoryId = ref<number | null>(null);
const ammunitionCandidates = computed(() => {
  const attack = currentAttack.value;
  const ammunition = ammunitionOf(attack);
  if (!attack || attack.profileType !== 'shoot' || ammunition?.mode !== 'item') return [];
  const version = versionOf(resolvedAttackerKey.value);
  if (!version) return [];
  const ids = ammunition.keyword_codes
    .map((code) => keywords.value.find((keyword) => keyword.code === code)?.id)
    .filter((id): id is number => id !== undefined);

  return version.inventory
    .filter((item) => {
      if (!item.equipped || item.ruleCode === null || item.quantity < 1) return false;
      const rule = props.rules.find((entry) => entry.code === item.ruleCode);
      const itemKeywordIds = rule?.keywordIds ?? [];

      return ids.every((id) => itemKeywordIds.includes(id));
    })
    .map((item) => ({
      ...item,
      title: props.rules.find((rule) => rule.code === item.ruleCode)?.name ?? item.ruleCode ?? 'Патрон',
    }));
});

watch(
  ammunitionCandidates,
  (items) => {
    if (!items.some((item) => item.id === ammunitionInventoryId.value)) {
      ammunitionInventoryId.value = items[0]?.id ?? null;
    }
  },
  { immediate: true },
);

function assertAmmunitionSelected(): void {
  const attack = resolvedAttack.value;
  const ammunition = ammunitionOf(attack);
  if (attack?.profileType !== 'shoot' || ammunition?.mode !== 'item' || ammunitionInventoryId.value !== null) return;

  throw new Error(
    ammunitionCandidates.value.length === 0
      ? 'Экипируйте подходящий боеприпас: стрелу, болт или пулю'
      : 'Выберите боеприпас',
  );
}

const phpProfileType = computed(
  () =>
    phpWideProjection.value?.profileType ??
    phpDeclaredStrike.value?.profileType ??
    gamePhpBattleContext.openStrike?.profileType ??
    null,
);
const resolvedProfileType = computed(() => currentAttack.value?.profileType ?? phpProfileType.value);
const isRanged = computed(() => resolvedProfileType.value === 'throw' || resolvedProfileType.value === 'shoot');

function exactDistance(value: DimensionalNumberValue | null | undefined): number | null {
  return value === null || value === undefined ? null : value.base * 2 ** value.size;
}

function defaultDistanceIpari(): number {
  const exact = exactDistance(props.attack?.distanceMinValue);
  if (exact !== null && exact > 0) return exact;
  // Удар по умолчанию бьёт с нулевой дистанции; полшага доступны только
  // через карточку действия вроде «Выпада».
  if (!isRanged.value) return 0;

  return Math.max(0.5, props.attack?.minDistance ?? 1);
}

function exactDistanceOfValue(value: DistanceValue | null | undefined): number | null {
  const formula = value?.value;
  if (!formula) return null;
  if (formula.type === 'literal') return exactDistance(formula.value);
  if (formula.type === 'fixed') return formula.value;
  if (formula.type === 'dimensional') return exactDistance({ base: formula.base, size: formula.size });

  return null;
}

function applyPhpConditions(conditions: GamePhpStrikeConditions | null | undefined): void {
  if (!conditions) return;
  const distance = exactDistanceOfValue(conditions.distance);
  if (distance !== null) distanceIpari.value = distance;
  const coverExact = exactDistance(conditions.cover);
  if (coverExact !== null) cover.value = Math.max(0, coverExact);
  if (typeof conditions.flank === 'boolean') flank.value = conditions.flank;
  if (typeof conditions.turn === 'boolean') turn.value = conditions.turn;
}

/** Дистанция по сцене для пары атакующий/цель; null — нет резолвера или сцены. */
function sceneStrikeDistance(target: CombatEntityKey | null): SceneStrikeDistanceResolution | null {
  const initiator = resolvedAttackerKey.value;
  if (initiator === null || target === null) return null;

  return props.spatialResolver?.resolveStrikeDistance?.(initiator, target) ?? null;
}

/** Метрика текущей цели: сцена ведёт дистанцию, пока ведущий не снял чип. */
const sceneDistance = computed(() => sceneStrikeDistance(opponentKey.value));

/** Подпись чипа: ручной ввод, прямой отрезок или переход между корнями. */
const sceneDistanceChipLabel = computed<string>(() => {
  if (distanceOverride.value) return 'вручную';
  const distance = sceneDistance.value?.distance;
  if (distance === null || distance === undefined) return 'по сцене';
  const source =
    distance.path === 'portal' && distance.portalKind !== null
      ? SCENE_PORTAL_KIND_LABELS[distance.portalKind]
      : 'по сцене';

  return distance.units === 0 ? `${source} · вплотную` : source;
});

/** То же для цели широкого удара. */
function wideDistanceChipLabel(key: CombatEntityKey): string {
  if (wideDistanceOverride.value[key] === true) return 'вручную';
  const distance = wideSceneDistances.value[key]?.distance;
  if (distance === null || distance === undefined) return 'по сцене';
  const source =
    distance.path === 'portal' && distance.portalKind !== null
      ? SCENE_PORTAL_KIND_LABELS[distance.portalKind]
      : 'по сцене';

  return distance.units === 0 ? `${source} · вплотную` : source;
}

/** Причина, по которой дистанцию со сцены взять нельзя. */
const sceneDistanceMessage = computed<string | null>(() => {
  const reason = sceneDistance.value?.reason;
  if (reason === null || reason === undefined) return null;

  return GAME_STRIKE_ERROR_MESSAGES[reason];
});

/** Поле дистанции ведёт сцена: метрика есть или причина отказа. */
const sceneDistanceLocked = computed(() => isCompose.value && sceneDistance.value !== null && !distanceOverride.value);

/** Сцена отказала в дистанции, а ведущий не включил ручной ввод. */
function isSceneDistanceRefused(resolution: SceneStrikeDistanceResolution | null, overridden: boolean): boolean {
  return resolution !== null && resolution.distance === null && resolution.reason !== null && !overridden;
}

const sceneDistanceRefused = computed(
  () => isCompose.value && !isGroupAttack.value && isSceneDistanceRefused(sceneDistance.value, distanceOverride.value),
);

/** Ведущий снял «по сцене» для текущего удара. */
function enableDistanceOverride(): void {
  distanceOverride.value = true;
}

/** Ведущий снял «по сцене» для одной цели широкого удара. */
function enableWideDistanceOverride(key: CombatEntityKey): void {
  wideDistanceOverride.value = { ...wideDistanceOverride.value, [key]: true };
}

// Сцена — источник дистанции, пока не включён ручной ввод ведущего.
watch(
  () => (sceneDistanceLocked.value ? sceneDistance.value : null),
  (resolution) => {
    if (resolution?.distance === null || resolution?.distance === undefined) return;
    const exact = exactDistance(resolution.distance.ipari);
    if (exact === null || distanceIpari.value === exact) return;
    distanceIpari.value = exact;
  },
  { immediate: true },
);

/** Дистанция по сцене для каждой цели широкого удара. */
const wideSceneDistances = computed<Record<string, SceneStrikeDistanceResolution | null>>(() => {
  const result: Record<string, SceneStrikeDistanceResolution | null> = {};
  if (!isCompose.value || !isGroupAttack.value) return result;
  for (const key of phpWideTargets.value) {
    result[key] = sceneStrikeDistance(key);
  }

  return result;
});

function wideSceneDistanceMessage(key: CombatEntityKey): string | null {
  const reason = wideSceneDistances.value[key]?.reason;

  return reason === null || reason === undefined ? null : GAME_STRIKE_ERROR_MESSAGES[reason];
}

function isWideDistanceLocked(key: CombatEntityKey): boolean {
  return isCompose.value && wideSceneDistances.value[key] != null && wideDistanceOverride.value[key] !== true;
}

function isWideSceneDistanceRefused(key: CombatEntityKey): boolean {
  return isSceneDistanceRefused(wideSceneDistances.value[key] ?? null, wideDistanceOverride.value[key] === true);
}

/** Причины отказа по целям широкого удара для подписи под полями. */
const wideSceneMessages = computed(() =>
  uniqueTargetKeys.value
    .map((key) => ({ key, message: wideSceneDistanceMessage(key) }))
    .filter((item) => item.message !== null),
);

// Широкая атака: сцена выставляет дистанцию каждой цели, пока цель не переопределена.
watch(
  wideSceneDistances,
  (distances) => {
    for (const key of phpWideTargets.value) {
      const resolution = distances[key];
      if (resolution?.distance === null || resolution?.distance === undefined) continue;
      const exact = exactDistance(resolution.distance.ipari);
      if (exact === null || wideConditionsDraft(key).distanceIpari === exact) continue;
      const dimensional = DimensionalNumber.fromDecimal(exact)?.value ?? null;
      if (dimensional !== null) setWideDistance(key, dimensional);
    }
  },
  { immediate: true },
);

const distanceDimensional = computed<DimensionalNumberValue | null>({
  get: () => DimensionalNumber.fromDecimal(distanceIpari.value)?.value ?? null,
  set: (value) => {
    const numeric = exactDistance(value);
    if (numeric !== null) distanceIpari.value = numeric;
  },
});

const distanceRepresentable = computed(() => distanceDimensional.value !== null);

const coverDimensional = computed<DimensionalNumberValue | null>({
  get: () => DimensionalNumber.fromDecimal(Math.max(0, cover.value))?.value ?? { base: 0, size: 0 },
  set: (value) => {
    const numeric = exactDistance(value);
    cover.value = numeric === null ? 0 : Math.max(0, numeric);
  },
});

const distanceProposal = computed<DistanceValue | null>(() => {
  const value = distanceDimensional.value;

  return value === null ? null : { type: 'ipari', value: { type: 'literal', value } };
});

function phpConditions(): Record<string, unknown> {
  const distance = distanceProposal.value ?? {
    type: 'ipari',
    value: { type: 'fixed', value: 0 },
  };
  const coverValue = coverDimensional.value ?? { base: 0, size: 0 };

  return {
    distance,
    cover: { base: coverValue.base, size: coverValue.size },
    flank: flank.value,
    turn: false,
  };
}

function defaultWideConditions(): WideTargetConditionsDraft {
  return { distanceIpari: defaultDistanceIpari(), cover: 0, flank: false };
}

function wideConditionsDraft(key: CombatEntityKey): WideTargetConditionsDraft {
  return phpWideConditions.value[key] ?? defaultWideConditions();
}

function syncWideConditions(keys: CombatEntityKey[]): void {
  const next: Record<string, WideTargetConditionsDraft> = {};
  for (const key of keys) {
    next[key] = phpWideConditions.value[key] ?? defaultWideConditions();
  }
  phpWideConditions.value = next;
}

function wideDistanceDimensional(key: CombatEntityKey): DimensionalNumberValue | null {
  return DimensionalNumber.fromDecimal(wideConditionsDraft(key).distanceIpari)?.value ?? null;
}

function setWideDistance(key: CombatEntityKey, value: DimensionalNumberValue | null): void {
  const numeric = exactDistance(value);
  if (numeric === null) return;
  phpWideConditions.value = {
    ...phpWideConditions.value,
    [key]: { ...wideConditionsDraft(key), distanceIpari: numeric },
  };
}

function setWideFlank(key: CombatEntityKey, value: boolean): void {
  phpWideConditions.value = {
    ...phpWideConditions.value,
    [key]: { ...wideConditionsDraft(key), flank: value },
  };
}

function wideConditionsPayload(key: CombatEntityKey): Record<string, unknown> {
  const draft = wideConditionsDraft(key);
  const distance = DimensionalNumber.fromDecimal(draft.distanceIpari)?.value ?? { base: 0, size: 0 };
  const cover = DimensionalNumber.fromDecimal(Math.max(0, draft.cover))?.value ?? { base: 0, size: 0 };

  return {
    distance: { type: 'ipari', value: { type: 'literal', value: distance } },
    cover,
    flank: draft.flank,
    turn: false,
  };
}

const canEditCover = computed(() => isCompose.value || myTurn.value);

const resolvedAttack = computed(() => {
  const attack = currentAttack.value;
  if (!attack) return attack;
  const version = versionOf(resolvedAttackerKey.value);
  if (!version) return attack;

  return (
    characterOverviewService.attackAtDistance(
      version,
      props.rules,
      attack.itemRuleCode,
      attack.profileType,
      distanceIpari.value,
      attack.profileIndex,
      currentActionCharacteristicModifier.value,
      attack.instanceIndex,
      keywords.value,
    ) ?? attack
  );
});

const attackOptions = computed(() =>
  listAttackActions(
    props.rules,
    overviewOf(resolvedAttackerKey.value),
    currentAttack.value?.profileType ?? 'strike',
    keywords.value,
  ),
);

const fixedActionRuleCode = computed(() =>
  resolvedAttackAction.value?.source.kind === 'action' ? resolvedAttackAction.value.source.actionRuleCode : null,
);
const selectedAction = computed(
  () =>
    attackActionById(props.rules, resolvedActionRuleCode.value ?? fixedActionRuleCode.value, keywords.value) ??
    attackOptions.value[0] ??
    null,
);
const currentActionCharacteristicModifier = computed(() => {
  const actionRule = selectedAction.value ? findRuleByRef(props.rules, selectedAction.value.code) : null;
  const attack = currentAttack.value;

  return actionEffectService.currentAttackActionCharacteristicModifierForActor(
    actionRule,
    attack?.profileType ?? 'strike',
    versionOf(resolvedAttackerKey.value),
    attack ?? null,
    props.rules,
  );
});
function advantageSummary(label: string, entries: AdvantageModifier[]): string {
  const aggregated = aggregateSourceDeltasService.aggregateSourceDeltas(entries);
  const total = aggregateSourceDeltasService.netSourceDelta(aggregated);
  const totalLabel = total === 0 ? 'нет' : `${Math.abs(total)} ${total > 0 ? 'преимуществ' : 'помех'}`;
  const sources = aggregated.map(
    (entry) =>
      `${entry.source_label ?? entry.source_code ?? 'без источника'} ${entry.delta > 0 ? '+' : ''}${entry.delta}`,
  );

  return `${label}: ${totalLabel}${sources.length ? ` · ${sources.join(', ')}` : ''}`;
}

function actionCheckModifiers(
  actionRule: Rule | null | undefined,
  actor: ReturnType<typeof versionOf>,
  weaponCount: number,
) {
  return actionEffectService.currentActionCheckModifiersForActor(
    actionRule,
    actor,
    props.rules,
    hitCheckCode.value,
    attackActionSourceService.sameWeaponCheckModifiers(actionRule ?? null, weaponCount),
  );
}

const attackOccupyHands = computed(() => {
  const actor = versionOf(resolvedAttackerKey.value);
  const attack = currentAttack.value;
  if (!actor || !attack) return 0;

  return characterHandsService.occupyHandsForAttack(
    actor.inventory,
    attack.itemRuleCode,
    attack.profileType,
    attack.profileIndex ?? 0,
    props.rules,
  );
});

const passiveCheckModifiers = computed(() =>
  actionEffectService.passiveCheckModifiersForActor(
    versionOf(resolvedAttackerKey.value),
    props.rules,
    hitCheckCode.value,
    { occupyHands: attackOccupyHands.value },
  ),
);

const attackerHitAdvantageSummary = computed(() => {
  const entries = [
    ...stateRuntimeEffectsService.checkAdvantageModifiers(versionOf(resolvedAttackerKey.value), props.rules, {
      kind: 'hit',
    }),
    ...actionEffectService.checkAdvantageModifiers(attackerPendingEffects.value, hitCheckCode.value),
    ...actionCheckModifiers(
      selectedAction.value ? findRuleByRef(props.rules, selectedAction.value.code) : null,
      versionOf(resolvedAttackerKey.value),
      resolvedAttackAction.value?.strikes.length ?? 1,
    ),
    ...passiveCheckModifiers.value,
    ...processStrikeModifiers.value,
    ...processWeaponModifiers.value,
    ...defensePrepModifiers(opponentKey.value, reaction.value),
    { source_code: ADVANTAGE_SOURCE_MANUAL, source_label: 'Игрок', delta: attackerAdv.value },
  ];

  return advantageSummary('Попадание атакующего', entries);
});
const defenderHitAdvantageEntries = computed<AdvantageModifier[]>(() => {
  if (!opponentKey.value) return [];

  return [
    ...stateRuntimeEffectsService.checkAdvantageModifiers(versionOf(opponentKey.value), props.rules, { kind: 'hit' }),
    ...actionEffectService.checkAdvantageModifiers(
      pendingEffectsByEntity.value[opponentKey.value] ?? [],
      hitCheckCode.value,
      'defender',
    ),
    { source_code: ADVANTAGE_SOURCE_MANUAL, source_label: 'Игрок', delta: defenderAdv.value },
  ];
});
const defenderHitAdvantageSummary = computed(() => {
  if (!opponentKey.value) return '';

  return advantageSummary('Защита цели', defenderHitAdvantageEntries.value);
});
const defenderHitAdvantageIsNonZero = computed(
  () => aggregateSourceDeltasService.netSourceDelta(defenderHitAdvantageEntries.value) !== 0,
);
const attackActionCost = computed(
  () =>
    resolvedAttackAction.value?.totalOdCost ??
    processStepCost.value ??
    resolvedSelectedAction.value?.odCost ??
    DEFAULT_ATTACK_AP,
);
const isPreparationAction = computed(() => selectedAction.value?.isAttack === false);
const effectiveProcessContext = computed(
  () =>
    props.processContext ??
    (resolvedAttackAction.value?.source.kind === 'process' ? resolvedAttackAction.value.source.process : null) ??
    null,
);
const processSpec = computed(() => {
  const rule = effectiveProcessContext.value
    ? findRuleByRef(props.rules, effectiveProcessContext.value?.session.processRuleCode)
    : undefined;

  return rule ? asProcessAbilitySpec(rule) : null;
});
const processStep = computed(() =>
  effectiveProcessContext.value && processSpec.value
    ? (processSpec.value.steps.find((step) => step.code === effectiveProcessContext.value?.stepCode) ?? null)
    : null,
);
const actorActionPointLimit = computed(() => {
  const key =
    props.activeSpeakerKey && props.activeSpeakerKey !== 'gm' ? (props.activeSpeakerKey as CombatEntityKey) : null;
  const overview = overviewOf(key);
  const resource = overview ? attackDamageService.actionPointsResource(overview, props.rules) : null;

  return resource?.max.base ?? 0;
});
const processStepCost = computed(() =>
  processStep.value
    ? processSessionService.stepCost(processStep.value, turnResourceCode(props.rules), actorActionPointLimit.value)
    : null,
);
const processStrikeModifiers = computed<AdvantageModifier[]>(() => {
  const context = effectiveProcessContext.value;
  if (!context || !processSpec.value) return [];
  const strikePackage = processSessionService.strikePreview(processSpec.value, context.session, context.stepCode);
  if (strikePackage.advantage === 0) return [];

  return [{ source_code: ADVANTAGE_SOURCE_ACTION, source_label: 'Действие', delta: strikePackage.advantage }];
});
const processStrikeBonus = computed(() => {
  const context = effectiveProcessContext.value;
  if (!context || !processSpec.value) return 0;

  return processSessionService.strikePreview(processSpec.value, context.session, context.stepCode).extraSuccesses;
});
const processWeaponModifiers = computed(() => {
  const profile = resolvedAttackAction.value?.strikes[0]?.profile ?? currentAttack.value;
  if (!profile || !processSpec.value) return [];

  return processSessionService.repeatWeaponModifiers(
    effectiveProcessContext.value?.session,
    processSpec.value,
    attackActionSourceService.weaponKey(profile),
  );
});

const attackerPendingEffects = computed(
  () => (resolvedAttackerKey.value ? pendingEffectsByEntity.value[resolvedAttackerKey.value] : undefined) ?? [],
);

function defensePrepModifiers(targetKey: string | null, usedReaction: string | null): AdvantageModifier[] {
  const modifier = defenseCounterService.hitModifier(attackerPendingEffects.value, targetKey, usedReaction);

  return modifier ? [modifier] : [];
}

const resolvedSelectedAction = computed(() => {
  const action = selectedAction.value;
  if (!action) return null;
  const resolution = actionEffectService.resolveForNextAction(attackerPendingEffects.value, {
    isAttack: selectedAction.value?.isAttack ?? true,
    component: currentAttack.value?.profileType ?? 'strike',
    baseCost: processStepCost.value ?? action.odCost,
  });

  return { ...action, odCost: (processStepCost.value ?? action.odCost) + resolution.actionCostDelta };
});

/** Бонус карточки действия к максимальной дистанции удара («Выпад»). */
const attackReachBonus = computed(() => {
  const actionRule = selectedAction.value ? findRuleByRef(props.rules, selectedAction.value.code) : null;
  const attack = currentAttack.value;

  return actionEffectService.currentAttackReach(
    actionRule,
    attack?.profileType ?? 'strike',
    1,
    movementContextService.resolveMovementStep(versionOf(resolvedAttackerKey.value) ?? undefined, props.rules),
  );
});

/** Нижняя граница дистанции оружия в ипари. */
const minAttackDistance = computed(
  () => exactDistance(props.attack?.distanceMinValue) ?? props.attack?.minDistance ?? 0,
);

/** Верхняя граница дистанции: профиль плюс бонус действия; null — без ограничения. */
const maxAttackDistance = computed<number | null>(() => {
  const attack = currentAttack.value ?? props.attack;
  if (!attack) return null;
  if (props.attack?.distanceMaxValue === null) return null;
  const exactMax = exactDistance(props.attack?.reachValue) ?? exactDistance(props.attack?.distanceMaxValue);
  const base = exactMax ?? attack.reach;

  return isRanged.value ? base : base + attackReachBonus.value;
});

/** Понятная причина, почему выбранная дистанция не подходит. */
const distanceRangeMessage = computed<string | null>(() => {
  if (isPreparationAction.value || !distanceRepresentable.value) return null;
  const min = minAttackDistance.value;
  const max = maxAttackDistance.value;
  const value = distanceIpari.value;
  const epsilon = 1e-9;
  if (value + epsilon < min) return `Дистанция меньше минимума оружия (${min} ипари)`;
  if (max !== null && value - epsilon > max) {
    return isRanged.value
      ? `Дистанция больше дальности оружия (${max} ипари)`
      : `Дистанция больше досягаемости (${max} ипари): добавьте «Выпад» или уменьшите дистанцию`;
  }

  return null;
});

function assertWideConditions(keys: CombatEntityKey[]): void {
  const max = maxAttackDistance.value;
  const min = minAttackDistance.value;
  for (const key of keys) {
    const draft = wideConditionsDraft(key);
    if (DimensionalNumber.fromDecimal(draft.distanceIpari) === null) {
      throw new Error('Дистанция должна быть представима размерным числом');
    }
    if (isWideSceneDistanceRefused(key)) {
      throw new Error(wideSceneDistanceMessage(key) ?? 'Дистанция по сцене недоступна');
    }
    if (draft.distanceIpari + 1e-9 < min) {
      throw new Error(`Дистанция до «${nameOf(key)}» меньше минимума оружия (${min} ипари)`);
    }
    if (max !== null && draft.distanceIpari - 1e-9 > max) {
      throw new Error(`Дистанция до «${nameOf(key)}» больше досягаемости (${max} ипари)`);
    }
  }
}

function remainingAp(key: CombatEntityKey | null): number {
  const version = versionOf(key);
  if (!version) return 0;

  return combatCardModelService.combatActionPoints(version, props.rules)?.current ?? 0;
}

const attackerAp = computed(() => remainingAp(resolvedAttackerKey.value));
const defenderAp = computed(() => remainingAp(opponentKey.value));

const attackSelectItems = computed(() =>
  attackOptions.value.map((option) => ({
    ...option,
    title: `${option.name} · ${
      option.ruleCode === resolvedSelectedAction.value?.ruleCode ? resolvedSelectedAction.value.odCost : option.odCost
    } ОД`,
    props: {
      disabled:
        (option.ruleCode === resolvedSelectedAction.value?.ruleCode
          ? resolvedSelectedAction.value.odCost
          : option.odCost) > attackerAp.value ||
        !lastStrikeService.canFollowUp(
          findRuleByRef(props.rules, option.code),
          lastStrikeService.snapshotOf(attackerPendingEffects.value),
          opponentKey.value,
        ),
    },
  })),
);

const advantageDirty = computed(() => {
  if (!offer.value) return false;
  if (isCoveringStep.value) return coveringAdv.value !== agreedCoveringAdv.value;
  if (attackerAdv.value !== agreedInitiatorAdv.value || defenderAdv.value !== agreedOpponentAdv.value) return true;
  if (isRanged.value && cover.value !== agreedCover.value) return true;

  return false;
});

const dodgeAction = computed(() => reactionAction(props.rules, 'dodge'));
const blockAction = computed(() => reactionAction(props.rules, 'block'));
const turnAbility = computed(() => turnAction(props.rules));
const reactionCostLimit = computed(
  () =>
    resolvedAttackAction.value?.totalOdCost ??
    processStepCost.value ??
    resolvedSelectedAction.value?.odCost ??
    DEFAULT_ATTACK_AP,
);
const availableDefenseAp = computed(() => Math.max(0, defenderAp.value - reservedDefenseOd.value));
const availableDefenseOd = computed(() => Math.min(availableDefenseAp.value, reactionCostLimit.value));
const turnOdCost = computed(() => turnAbility.value?.odCost ?? 0);

const dodgeAffordable = computed(() => (dodgeAction.value?.odCost ?? 1) <= availableDefenseOd.value);
const blockAffordable = computed(() => (blockAction.value?.odCost ?? 2) <= availableDefenseOd.value);
// Поворот — сопутствующее движение к уже выбранной реакции: он не входит
// в предел стоимости реакции, но требует своих ОД и не дороже реакции.
const turnAffordable = computed(() => {
  if (!flank.value || turnOdCost.value <= 0) return false;
  if (reaction.value === null || reaction.value === 'ignore') return false;
  const reactionOd = defenseOdCost(reaction.value, false, props.rules);

  return turnOdCost.value <= reactionOd && reactionOd + turnOdCost.value <= availableDefenseAp.value;
});
watch(turnAffordable, (affordable) => {
  if (!affordable) turn.value = false;
});
const defenderCommitted = computed(() => {
  const key = opponentKey.value;

  return key ? (committedSessions.value[key] ?? null) : null;
});
const defenderReactionAbortsCommitted = computed(
  () => Boolean(defenderCommitted.value) && reaction.value !== null && reaction.value !== 'ignore',
);

async function abortCommittedOnDefense(
  entityKey: CombatEntityKey,
  nextReaction: HitDefenseReaction | null,
): Promise<void> {
  if (!nextReaction || nextReaction === 'ignore') return;
  // На PHP долг ОД живёт на сервере и реакцией не срывается.
  if (gamePhpMode.isEnabled()) return;
  const session = committedSessions.value[entityKey];
  if (!session) return;
  await committedActionFlowService.abort(
    props.gameId,
    session,
    props.rules,
    props.chatId,
    speakerFor(entityKey),
    sendChat,
  );
  const nextSessions = { ...committedSessions.value };
  delete nextSessions[entityKey];
  committedSessions.value = nextSessions;
  emit('overlay-changed');
}

watch(attackOptions, (options) => {
  const locked = fixedActionRuleCode.value;
  if (locked) {
    selectedActionRuleCode.value = locked;

    return;
  }
  if (
    selectedActionRuleCode.value &&
    options.some((item) => item.code === selectedActionRuleCode.value || item.ruleCode === selectedActionRuleCode.value)
  )
    return;
  const preferredCode =
    currentAttack.value?.profileType === 'strike' ? SIMPLE_MELEE_ATTACK_CODE : SIMPLE_RANGED_ATTACK_CODE;
  selectedActionRuleCode.value = options.find((item) => item.code === preferredCode)?.code ?? options[0]?.code ?? null;
});

// Цели группового удара приходят из внешнего выбора: держим для каждой
// свою дистанцию и фланг, не смешивая условия.
watch(
  () => [uniqueTargetKeys.value, isCompose.value, isGroupAttack.value] as const,
  () => {
    if (!isCompose.value || !isGroupAttack.value) return;
    syncWideConditions(uniqueTargetKeys.value);
  },
  { immediate: true },
);

const pushBlockProfiles = computed(() => {
  const code = fixedActionRuleCode.value ?? selectedAction.value?.code ?? selectedActionRuleCode.value ?? null;

  return code ? pushProfileService.blockProfiles(findRuleByRef(props.rules, code)) : 'any';
});

const blockProfiles = computed(() =>
  hitRollService.listBlockProfiles(
    versionOf(opponentKey.value),
    props.rules,
    { shieldsOnly: isRanged.value, blockProfiles: pushBlockProfiles.value },
    keywords.value,
  ),
);

const canBlock = computed(() => blockProfiles.value.length > 0);

function speakerFor(key: CombatEntityKey | null): ChatSpeaker {
  if (!key) return { kind: 'gm' };
  if (key.startsWith('npc:')) {
    const id = Number(key.slice(4));
    const npc = props.npcs.find((item) => item.id === id);

    return { kind: 'npc', npcId: id, npcName: npc?.name ?? 'НПС' };
  }
  const id = Number(key.slice(10));
  const membership = props.characters.find((item) => item.characterId === id);

  return { kind: 'character', characterId: id, characterName: membership?.characterName ?? 'Персонаж' };
}

function applyReactionDefaults(next: HitDefenseReaction | null): void {
  if (next === 'dodge') {
    defenseEfficiency.value = { ...hitRollService.dodgeEfficiency(props.rules) };
    blockItemRuleCode.value = null;
  }
  if (next === 'block') {
    const first =
      pushBlockProfiles.value === 'hands_or_shield'
        ? (blockProfiles.value.find((item) => item.itemRuleCode === HANDS_ITEM_CODE) ?? blockProfiles.value[0] ?? null)
        : (blockProfiles.value[0] ?? null);
    blockItemRuleCode.value = first?.itemRuleCode ?? null;
    defenseEfficiency.value = first ? { ...first.efficiency } : { ...procedure.value.minBlockEfficiency };
  }
}

watch(reaction, (next, prev) => {
  if (next === prev || !isDefenderStep.value) return;
  applyReactionDefaults(next);
});

watch(blockItemRuleCode, (id) => {
  if (!isDefenderStep.value || reaction.value !== 'block' || !id) return;
  const profile = blockProfiles.value.find((item) => item.itemRuleCode === id);
  if (profile) defenseEfficiency.value = { ...profile.efficiency };
});

function isAbortError(cause: unknown): boolean {
  return cause instanceof Error && cause.name === 'AbortError';
}

/** Технический ответ сервера переводим в понятную игроку причину. */
function strikeErrorMessage(message: string): string {
  for (const [reason, text] of Object.entries(GAME_STRIKE_ERROR_MESSAGES)) {
    if (message.includes(reason)) return text;
  }

  return message;
}

async function hydrate(): Promise<void> {
  loadAbort?.abort();
  const controller = new AbortController();
  loadAbort = controller;
  const generation = ++loadGeneration;
  loadPhase.value = 'loading';
  loadError.value = null;
  error.value = null;
  appliedStrikeUpgradeCodes.value = props.resumeOffer?.proposal.appliedStrikeUpgradeCodes ?? [];
  const api = getGameApi();
  const signal = controller.signal;
  try {
    const [nextOverlays, nextPendingEffects, nextCommitted] = await Promise.all([
      api.getCombatOverlays(props.gameId, signal),
      api.getPendingActionEffects(props.gameId, signal),
      api.getCommittedActionSessions(props.gameId, signal),
    ]);
    if (generation !== loadGeneration) return;
    const outcome = resolveLaunchLoad({
      overlays: { ok: true as const, value: nextOverlays },
      pending: { ok: true as const, value: nextPendingEffects },
      committed: { ok: true as const, value: nextCommitted },
    });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;

      return;
    }
    overlays.value = outcome.values.overlays;
    pendingEffectsByEntity.value = outcome.values.pending;
    committedSessions.value = outcome.values.committed;
    if (keywords.value.length === 0) {
      await fetchTags();
      if (generation !== loadGeneration) return;
    }
    if (props.resumeOffer) {
      offer.value = props.resumeOffer;
      opponentKey.value =
        props.resumeOffer.proposal.targetProposals?.find(
          (target) => target.targetKey === speakerEntity.value && target.hit.reaction === null,
        )?.targetKey ??
        props.resumeOffer.proposal.targetProposals?.find((target) => target.hit.reaction === null)?.targetKey ??
        props.resumeOffer.opponent;
      const pending = sequentialStrikeOfferService.nextPending(
        sequentialStrikeOfferService.slotsFrom(props.resumeOffer.proposal),
        opponentKey.value,
      );
      const hit = pending?.hit ?? props.resumeOffer.proposal.hit;
      reaction.value = hit?.reaction ?? null;
      attackerAdv.value = props.resumeOffer.proposal.initiatorAdv;
      defenderAdv.value = props.resumeOffer.proposal.opponentAdv;
      spendAttackerConcentration.value = concentrationTokenService.parseSpendAmount(
        props.resumeOffer.proposal.initiatorSpendConcentration,
      );
      spendDefenderConcentration.value = concentrationTokenService.parseSpendAmount(
        props.resumeOffer.proposal.opponentSpendConcentration,
      );
      agreedInitiatorAdv.value = props.resumeOffer.proposal.initiatorAdv;
      agreedOpponentAdv.value = props.resumeOffer.proposal.opponentAdv;
      agreedCover.value = Math.max(0, hit?.cover ?? 0);
      blockItemRuleCode.value = hit?.blockItemRuleCode ?? null;
      selectedActionRuleCode.value = hit?.actionRuleCode ?? fixedActionRuleCode.value ?? selectedActionRuleCode.value;
      distanceIpari.value = hit?.distanceIpari ?? defaultDistanceIpari();
      cover.value = Math.max(0, hit?.cover ?? 0);
      flank.value = hit?.flank ?? false;
      turn.value = hit?.turn ?? false;
      coveringBlockItemRuleCode.value = coveringBlockProfiles.value[0]?.itemRuleCode ?? null;
      const coverer = actingEntity(props.resumeOffer);
      const invite = props.resumeOffer.proposal.coverInvites?.find((item) => item.coveringKey === coverer);
      coveringAdv.value = invite?.coveringAdv ?? 0;
      agreedCoveringAdv.value = invite?.coveringAdv ?? 0;
      if (hit?.defenseEfficiency) {
        defenseEfficiency.value = { ...hit.defenseEfficiency };
      } else {
        applyReactionDefaults(reaction.value);
      }
    } else {
      offer.value = null;
      opponentKey.value =
        props.phpDefenderKey ??
        resolvedAttackAction.value?.strikes[0]?.targetKey ??
        opponentOptions.value[0]?.value ??
        null;
      reaction.value = null;
      attackerAdv.value = 0;
      spendAttackerConcentration.value = 0;
      spendDefenderConcentration.value = 0;
      defenderAdv.value = 0;
      agreedInitiatorAdv.value = 0;
      agreedOpponentAdv.value = 0;
      agreedCover.value = 0;
      blockItemRuleCode.value = null;
      distanceIpari.value = defaultDistanceIpari();
      cover.value = 0;
      flank.value = false;
      turn.value = false;
      coveringAdv.value = 0;
      agreedCoveringAdv.value = 0;
      defenseEfficiency.value = { ...hitRollService.dodgeEfficiency(props.rules) };
      if (fixedActionRuleCode.value) selectedActionRuleCode.value = fixedActionRuleCode.value;
      const phpActionRuleCode = props.phpOpenStrike?.actionRuleCode ?? gamePhpBattleContext.openStrike?.actionRuleCode;
      if (props.resumePhpStrike && phpActionRuleCode) {
        selectedActionRuleCode.value = phpActionRuleCode;
      }
    }
    // Условия серверного удара главнее локальных значений из старой оферты:
    // защитник должен видеть дистанцию и укрытие, которые заполнил атакующий.
    if (props.resumePhpStrike) applyPhpConditions(phpStrike.value?.conditions);
    if (props.resumePhpStrike && (props.openWideStrike ?? gamePhpBattleContext.openWideStrike)) {
      phpWideProjection.value = props.openWideStrike ?? gamePhpBattleContext.openWideStrike;
      syncPhpWideTargets();
    } else {
      phpWideProjection.value = null;
    }
    const requiredKey =
      props.resumePhpStrike && phpDeclared.value ? resolvedDefenderKey.value : resolvedAttackerKey.value;
    loadPhase.value = !requiredKey || !versionOf(requiredKey) ? 'incomplete' : 'ready';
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
  () => [props.open, props.resumePhpStrike, phpStrikeWindowKey.value] as const,
  async ([open, resumePhpStrike]) => {
    const mode = phpStrikeWindowMode(open, resumePhpStrike === true);
    if (mode === 'close') {
      // Закрытие окна: полный сброс шага.
      distanceOverride.value = false;
      wideDistanceOverride.value = {};
      phpDeclared.value = false;
      phpDeclaredStrike.value = null;
      phpPendingStrike.value = null;
      phpOverride.value = false;
      phpDebt.value = false;
      phpDebtRemaining.value = 0;
      phpDebtTotal.value = 0;
      phpWideProjection.value = null;
      phpWideTargets.value = [];
      phpWideConditions.value = {};
      phpWideChoices.value = [];

      return;
    }
    if (mode === 'server') {
      // Окно перевели на серверный удар: локальное объявление сбрасываем.
      distanceOverride.value = false;
      wideDistanceOverride.value = {};
      phpDeclared.value = true;
      phpDeclaredStrike.value = null;
      phpPendingStrike.value = null;
      phpOverride.value = false;
      phpDebt.value = false;
      phpDebtRemaining.value = 0;
      phpDebtTotal.value = 0;
    }
    // Новое окно: сценическая метрика снова главная, ручной ввод сброшен.
    distanceOverride.value = false;
    wideDistanceOverride.value = {};
    phpWideProjection.value = props.openWideStrike ?? gamePhpBattleContext.openWideStrike;
    phpWideTargets.value = [];
    phpWideChoices.value = [];
    await hydrate();
  },
);

// Смена цели — новый удар: ручной ввод дистанции не переносим.
watch(opponentKey, () => {
  distanceOverride.value = false;
});

watch(phpWideTargets, () => {
  wideDistanceOverride.value = {};
});

watch(
  () => props.openWideStrike,
  (wide) => {
    if (!phpDeclared.value || !wide) return;
    phpWideProjection.value = wide;
    syncPhpWideTargets();
  },
);

watch(
  () => phpStrike.value,
  (next, prev) => {
    if (!next || !prev) return;
    if (
      next.attackerKind !== prev.attackerKind ||
      next.attackerId !== prev.attackerId ||
      next.itemInventoryId !== prev.itemInventoryId
    ) {
      phpOverride.value = false;
    }
  },
);

// Опубликовали новую ревизию, пока окно открыто: подтягиваем базу уклонения,
// иначе превью считает штраф от старой эффективности до перезагрузки.
watch(
  () => props.rules,
  () => {
    if (!props.open || !props.resumePhpStrike || reaction.value !== 'dodge') return;
    defenseEfficiency.value = { ...hitRollService.dodgeEfficiency(props.rules) };
  },
);

// Серверный удар мог смениться, пока окно защиты уже открыто: условия
// приходят в новом openStrike, а hydrate при keep не пересобирает окно.
watch(
  () => props.phpOpenStrike,
  (strike) => {
    if (!props.resumePhpStrike || !strike) return;
    applyPhpConditions(strike.conditions);
  },
);

watch(
  () => props.phpOpenStrike?.conditions,
  (conditions) => {
    if (!props.resumePhpStrike || !conditions) return;
    applyPhpConditions(conditions);
  },
  { deep: true },
);

// В широком ударе у каждой цели свои условия: при переходе к следующей
// защите показываем её дистанцию и фланг.
watch(opponentKey, (key) => {
  if (!phpWideMode.value || !key) return;
  applyPhpConditions(wideTargetConditionsOf(key));
});

function close(): void {
  emit('update:open', false);
}

function hitProposal(attack: AttackOverview, nextReaction: HitDefenseReaction | null): CheckOfferProposal['hit'] {
  const preview = resolvedAttack.value ?? attack;

  return {
    itemRuleCode: preview.itemRuleCode,
    itemName: preview.itemName,
    profileType: preview.profileType,
    profileIndex: preview.profileIndex,
    accuracy: preview.accuracy,
    reaction: nextReaction,
    defenseEfficiency: nextReaction === 'ignore' || nextReaction === null ? null : defenseEfficiency.value,
    blockItemRuleCode: nextReaction === 'block' ? blockItemRuleCode.value : null,
    damageTypeCode: preview.damageTypeCode,
    damage: preview.damage,
    penetration: preview.penetration,
    actionRuleCode:
      effectiveProcessContext.value?.session.processRuleCode ??
      resolvedSelectedAction.value?.ruleCode ??
      (resolvedAttackAction.value?.source.kind === 'action' ? resolvedAttackAction.value.source.actionRuleCode : null),
    actionName: effectiveProcessContext.value
      ? `${findRuleByRef(props.rules, effectiveProcessContext.value?.session.processRuleCode)?.name ?? 'Процесс'} · ${processStep.value?.name ?? ''}`
      : resolvedSelectedAction.value?.name,
    actionOd: processStepCost.value ?? resolvedSelectedAction.value?.odCost,
    distanceIpari: distanceIpari.value,
    distance: distanceProposal.value,
    cover: isRanged.value ? Math.max(0, cover.value) : undefined,
    reach: preview.reach,
    falloff: preview.falloff,
    flank: flank.value,
    turn: nextReaction === 'ignore' || nextReaction === null ? false : turn.value && flank.value,
  };
}

async function sendOffer(): Promise<CheckOffer> {
  const attack = resolvedAttack.value;
  const initiator = resolvedAttackerKey.value;
  if (!attack || !initiator || !opponentKey.value) throw new Error('Выберите цель');
  if (committedSessions.value[initiator]) throw new Error('Сначала закончи или сорви текущее действие');
  if (!selectedAction.value) throw new Error('Выберите действие атаки');
  if (resolvedAttackAction.value?.mode === 'wide' && props.spatialResolver?.validateAttackTargets) {
    const validation = props.spatialResolver.validateAttackTargets(
      initiator,
      resolvedAttackAction.value.strikes.map((strike) => strike.targetKey),
    );
    if (!validation.valid) throw new Error(validation.message ?? 'Цели Широкого удара недоступны');
  }
  if (!distanceRepresentable.value) throw new Error('Дистанция должна быть представима размерным числом');
  if (isRanged.value && !(distanceIpari.value > 0)) throw new Error('Укажите дистанцию в ипари');
  if (sceneDistanceRefused.value) throw new Error(sceneDistanceMessage.value ?? 'Дистанция по сцене недоступна');
  if (isGroupAttack.value && uniqueTargetKeys.value.some((key) => isWideSceneDistanceRefused(key))) {
    const key = uniqueTargetKeys.value.find((item) => isWideSceneDistanceRefused(item));
    throw new Error((key ? wideSceneDistanceMessage(key) : null) ?? 'Дистанция по сцене недоступна');
  }
  if (!isGroupAttack.value && distanceRangeMessage.value) throw new Error(distanceRangeMessage.value);
  const attackerApCost = resolvedSelectedAction.value?.odCost || DEFAULT_ATTACK_AP;
  if (attackerApCost > remainingAp(initiator)) throw new Error('Недостаточно ОД для атаки');
  if (
    !lastStrikeService.canFollowUp(
      findRuleByRef(props.rules, selectedAction.value.code),
      lastStrikeService.snapshotOf(attackerPendingEffects.value),
      opponentKey.value,
    )
  ) {
    throw new Error(lastStrikeService.followUpBlockedMessage(findRuleByRef(props.rules, selectedAction.value.code)));
  }
  offer.value = await getGameApi().createCheckOffer(props.gameId, {
    checkCode: hitCheckCode.value,
    initiator,
    opponent: opponentKey.value,
    proposal: {
      initiatorCharacteristic: null,
      opponentCharacteristic: null,
      initiatorAdv: attackerAdv.value,
      opponentAdv: 0,
      initiatorSpendConcentration: spendAttackerConcentration.value,
      appliedStrikeUpgradeCodes: appliedStrikeUpgradeCodes.value,
      attackAction: resolvedAttackAction.value,
      coverInvites: coveringCandidates.value.map((coveringKey) => ({ coveringKey, decision: 'pending' as const })),
      hit: hitProposal(attack, null),
    },
  });
  opponentKey.value = offer.value.waitingOnTargets?.[0] ?? offer.value.opponent;
  reaction.value = null;
  agreedInitiatorAdv.value = offer.value.proposal.initiatorAdv;
  agreedOpponentAdv.value = offer.value.proposal.opponentAdv;
  agreedCover.value = Math.max(0, offer.value.proposal.hit?.cover ?? 0);
  coveringAdv.value = 0;
  agreedCoveringAdv.value = 0;

  return offer.value;
}

async function performPreparation(): Promise<void> {
  const initiator = resolvedAttackerKey.value;
  const action = selectedAction.value;
  if (!initiator || !action || action.isAttack) throw new Error('Выберите подготовительное действие');

  const pendingResolution = actionEffectService.resolveForNextAction(attackerPendingEffects.value, {
    isAttack: false,
    component: 'strike',
    baseCost: action.odCost,
  });
  const spent = await spendAp(initiator, action.odCost);
  if (spent < action.odCost) throw new Error('Недостаточно ОД для действия');

  const nextEffects = [
    ...actionEffectService.consumeResource(
      pendingResolution.remainingEffects,
      turnResourceCode(props.rules),
      action.odCost,
    ),
    ...actionEffectService.effectsAfterAction(findRuleByRef(props.rules, action.code)),
  ];
  pendingEffectsByEntity.value = { ...pendingEffectsByEntity.value, [initiator]: nextEffects };
  await getGameApi().setCombatActionEffects(props.gameId, initiator, nextEffects);
  emit('overlay-changed');
  if (props.chatId !== null) {
    await sendChat(
      `${formatAttackActionMessage({
        attackerKey: initiator,
        attackerName: nameOf(initiator),
        action,
        attackerAp: spent,
        rules: props.rules,
      })}${actionEffectService.effectsChatSuffix(
        findRuleByRef(props.rules, action.code),
        versionOf(initiator),
        null,
        props.rules,
      )}`,
      [],
      props.chatId,
      speakerFor(initiator),
    );
  }
}

function defenderProposal(): CheckOfferProposal {
  const current = offer.value;
  const attack = resolvedAttack.value;
  if (!current || !attack) throw new Error('Нет оферты');
  if (!reaction.value) throw new Error('Выберите игнор, уклон или блок');
  if (reaction.value === 'block' && !blockItemRuleCode.value) throw new Error('Выберите профиль блока');
  const turned = Boolean(flank.value && turn.value && reaction.value !== 'ignore');
  const reactionCost = defenseOdCost(reaction.value, turned, props.rules);
  const targetKey = targetKeyOf(current);
  if (reactionCost > remainingAp(targetKey) - reservedDefenseOd.value) throw new Error('Недостаточно ОД для реакции');
  if (reactionCost > reactionCostLimit.value) throw new Error('Реакция не может стоить дороже атаки');

  return {
    ...current.proposal,
    initiatorAdv: attackerAdv.value,
    opponentAdv: defenderAdv.value,
    initiatorSpendConcentration: current.proposal.initiatorSpendConcentration,
    opponentSpendConcentration: spendDefenderConcentration.value,
    hit: hitProposal(attack, reaction.value),
  };
}

function coveringInviteProposal(decision: 'cover' | 'decline' | 'pending'): CheckOfferProposal {
  const current = offer.value;
  const actor = current ? actingEntity(current) : null;
  if (!current || !actor) throw new Error('Нет оферты');
  const invites = current.proposal.coverInvites ?? [];
  const efficiency =
    coveringBlockProfiles.value.find((profile) => profile.itemRuleCode === coveringBlockItemRuleCode.value)
      ?.efficiency ??
    coveringBlockProfiles.value[0]?.efficiency ??
    null;
  if (decision === 'cover') {
    if (!coveringBlockItemRuleCode.value) throw new Error('Выберите профиль блока');
    if (coveringService.cost(props.rules) > remainingAp(actor)) throw new Error('Недостаточно ОД для Прикрытия');
  }

  return {
    ...current.proposal,
    coverInvites: invites.map((invite) =>
      invite.coveringKey === actor
        ? {
            coveringKey: actor,
            decision,
            coveringAdv: coveringAdv.value,
            reaction: decision === 'cover' ? ('block' as const) : invite.reaction,
            defenseEfficiency: decision === 'cover' ? efficiency : invite.defenseEfficiency,
            blockItemRuleCode: decision === 'cover' ? coveringBlockItemRuleCode.value : invite.blockItemRuleCode,
          }
        : invite,
    ),
  };
}

async function acceptCoverInvite(decision: 'cover' | 'decline'): Promise<void> {
  const current = offer.value;
  const actor = current ? actingEntity(current) : null;
  if (!current || !actor) throw new Error('Нет оферты');
  offer.value = await getGameApi().acceptCheckOffer(current.id, actor, coveringInviteProposal(decision));
  const nextCoverer = offer.value.waitingOnCoverers?.[0];
  const invite = offer.value.proposal.coverInvites?.find((item) => item.coveringKey === nextCoverer);
  coveringAdv.value = invite?.coveringAdv ?? coveringAdv.value;
  agreedCoveringAdv.value = invite?.coveringAdv ?? coveringAdv.value;
  coveringBlockItemRuleCode.value = coveringBlockProfiles.value[0]?.itemRuleCode ?? coveringBlockItemRuleCode.value;
}

async function submitCoverDecline(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await acceptCoverInvite('decline');
    emit('settled');
    if (offer.value?.waitingOn === 'covering' || offer.value?.waitingOn === 'opponent') return;
    close();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось ответить на прикрытие';
  } finally {
    busy.value = false;
  }
}

async function revise(): Promise<void> {
  const current = offer.value;
  const actor = current ? actingEntity(current) : null;
  if (!current || !actor) throw new Error('Нет оферты');
  if (isCoveringStep.value) {
    offer.value = await getGameApi().reviseCheckOffer(current.id, actor, coveringInviteProposal('pending'));
    agreedCoveringAdv.value = coveringAdv.value;

    return;
  }
  const proposal = defenderProposal();
  await abortCommittedOnDefense(targetKeyOf(current), proposal.hit?.reaction ?? null);
  offer.value = await getGameApi().reviseCheckOffer(current.id, actor, proposal);
}

async function acceptWideAttack(
  accepted: CheckOffer,
  attack: AttackOverview,
  actionRule: Rule | undefined,
): Promise<void> {
  const shouldManageThread = props.chatId !== null;
  if (shouldManageThread) combatThread.beginAttack();
  try {
    const targetProposals = accepted.proposal.targetProposals ?? [];
    if (targetProposals.some((target) => target.hit.reaction === null)) {
      throw new Error('Не все цели выбрали реакцию защиты');
    }
    if (targetProposals.some((target) => target.hit.profileType !== 'strike')) {
      throw new Error('Широкий удар доступен только для ближнего боя');
    }
    const attackStrikes = accepted.proposal.attackAction?.strikes ?? [];
    const pendingResolution = actionEffectService.resolveForNextAction(attackerPendingEffects.value, {
      isAttack: true,
      component: 'strike',
      baseCost: resolvedSelectedAction.value?.odCost ?? DEFAULT_ATTACK_AP,
      targetKeys: targetProposals.map((target) => target.targetKey),
    });
    const attackerSpent = await applyConcentrationSpend(
      accepted.initiator,
      accepted.proposal.initiatorSpendConcentration,
    );
    const defenderSpent = new Map<CombatEntityKey, number>();
    for (const target of targetProposals) {
      const spent =
        target.hit.reaction === 'ignore'
          ? 0
          : await applyConcentrationSpend(target.targetKey, target.spendConcentration ?? 0);
      defenderSpent.set(target.targetKey, spent);
    }
    const inputs = targetProposals.map((target, index) => {
      const profile = attackStrikes.find((strike) => strike.targetKey === target.targetKey)?.profile ?? attack;
      const defender = overviewOf(target.targetKey);
      const tokenSpent = defenderSpent.get(target.targetKey) ?? 0;

      return {
        attackerLabel: nameOf(accepted.initiator),
        defenderLabel: nameOf(target.targetKey),
        attackerKey: accepted.initiator,
        defenderKey: target.targetKey,
        attackerOverview: overviewOf(accepted.initiator),
        defenderOverview: defender,
        reaction: target.hit.reaction as HitDefenseReaction,
        defenseEfficiency: target.hit.defenseEfficiency,
        attackerAdv: accepted.proposal.initiatorAdv,
        attackerAdvantageModifiers: actionEffectService
          .checkAdvantageModifiers(attackerPendingEffects.value, hitCheckCode.value)
          .concat(
            stateRuntimeEffectsService.checkAdvantageModifiers(versionOf(accepted.initiator), props.rules, {
              kind: 'hit',
            }),
          )
          .concat(actionCheckModifiers(actionRule, versionOf(accepted.initiator), attackStrikes.length))
          .concat(processStrikeModifiers.value)
          .concat(
            processSessionService.repeatWeaponModifiers(
              effectiveProcessContext.value?.session,
              processSpec.value,
              attackActionSourceService.weaponKey(profile),
            ),
          )
          .concat(attackerSpent > 0 ? [concentrationTokenService.tokenAdvantage(attackerSpent)] : [])
          .concat(attackActionSourceService.extraTargetHitModifiers(targetProposals.length, actionRule)),
        defenderAdv: accepted.proposal.opponentAdv,
        defenderAdvantageModifiers: actionEffectService
          .checkAdvantageModifiers(pendingEffectsByEntity.value[target.targetKey] ?? [], hitCheckCode.value, 'defender')
          .concat(tokenSpent > 0 ? [concentrationTokenService.tokenAdvantage(tokenSpent)] : [])
          .concat(
            stateRuntimeEffectsService.checkAdvantageModifiers(versionOf(target.targetKey), props.rules, {
              kind: 'hit',
            }),
          )
          .concat(knowledgeDefenseModifiers(target.targetKey, target.hit.actionRuleCode)),
        accuracyDelta: actionEffectService.currentAttackAccuracy(actionRule, profile.profileType),
        scoreAdjust: actionEffectService.mergeScoreAdjust(
          actionEffectService.currentRollScoreAdjust(actionRule, profile.profileType, index + 1),
          actionEffectService.pendingHitScoreAdjust(pendingResolution.hitScoreAdjusts, target.targetKey),
        ),
        faceRemap: actionEffectService.currentRollFaceRemap(actionRule, profile.profileType, index + 1),
        flank: target.hit.flank,
        turn: target.hit.turn,
        attack: {
          itemName: profile.itemName,
          profileType: profile.profileType,
          accuracy: profile.accuracy,
          reach:
            profile.reach +
            actionEffectService.currentAttackReach(
              actionRule,
              profile.profileType,
              index + 1,
              movementContextService.resolveMovementStep(versionOf(accepted.initiator) ?? undefined, props.rules),
            ),
          falloff: profile.falloff,
        },
      };
    });
    const rolled = hitRollService.rollMeleeWideHit(inputs, Math.random, props.rules, props.mechanics);
    const successful = rolled.targetResults.every((target) => (target.attacker.check?.rating ?? 0) > 0);
    const processContext = effectiveProcessContext.value;
    const nextProcessSession = (() => {
      const resolved =
        processContext && processSpec.value && processContext.session
          ? processSessionService.resolveStep(
              processContext.session,
              processSpec.value,
              processContext.stepCode,
              successful,
            )
          : null;
      if (!resolved || !successful) return resolved;

      return processSessionService.recordStrikeUses(
        resolved,
        processSpec.value,
        attackStrikes.map((strike) => attackActionSourceService.weaponKey(strike.profile)),
        targetProposals[0]?.targetKey ?? accepted.opponent,
      );
    })();
    if (processContext) await getGameApi().setProcessSession(props.gameId, accepted.initiator, nextProcessSession);

    const deferredConsequences: {
      accepted: CheckOffer;
      attack: AttackOverview;
      result: ReturnType<typeof attackDamageService.applyAttackDamage>;
    }[] = [];
    const strikeHits: { targetKey: string; attackSr: number; reaction?: string; damaged?: boolean }[] = [];
    for (const [index, target] of targetProposals.entries()) {
      const profile = attackStrikes.find((strike) => strike.targetKey === target.targetKey)?.profile ?? attack;
      const targetOverview = overviewOf(target.targetKey);
      const targetAccepted: CheckOffer = {
        ...accepted,
        opponent: target.targetKey,
        proposal: { ...accepted.proposal, hit: target.hit },
      };
      const targetResult = await applyClickAttack(
        targetAccepted,
        target.hit,
        rolled.targetResults[index]?.attacker.check?.rating ?? 0,
        profile,
        {
          attacker: rolled.targetResults[index]?.attacker ?? rolled.attacker,
          defender: rolled.targetResults[index]?.defender ?? null,
        },
        {
          spendResources: index === 0,
          announce: index === 0,
          manageThread: false,
          deferConsequences: true,
          hitNumber: index + 1,
        },
      );
      strikeHits.push({
        targetKey: target.targetKey,
        attackSr:
          rolled.targetResults[index]?.attacker.check?.passed && targetResult.remainingSr > 0
            ? targetResult.remainingSr
            : 0,
        reaction: target.hit.reaction ?? 'ignore',
        damaged: targetResult.raw > 0,
      });
      if (props.chatId !== null && index > 0) {
        await sendChat(
          '',
          [
            {
              type: ROLL_ATTACHMENT_TYPE,
              payload: rolled.attacker,
            },
            ...(rolled.targetResults[index]?.defender
              ? [
                  {
                    type: ROLL_ATTACHMENT_TYPE,
                    payload: rolled.targetResults[index].defender,
                  },
                ]
              : []),
          ],
          props.chatId,
          speakerFor(accepted.initiator),
        );
        await sendChat(
          formatAttackResultMessage({
            attackerKey: accepted.initiator,
            attackerName: nameOf(accepted.initiator),
            defenderKey: target.targetKey,
            defenderName: nameOf(target.targetKey),
            remainingSr: targetResult.remainingSr,
            exhaustion: targetResult.exhaustion,
            wound: (targetResult.wound ?? 0) + (targetResult.cuttingWound ?? 0),
          }),
          [
            {
              type: ATTACK_CALC_ATTACHMENT_TYPE,
              payload: buildAttackCalcPayload({
                weaponDamage: profile.damage,
                damageTypeCode: profile.damageTypeCode,
                rules: props.rules,
                sr: Math.max(0, rolled.targetResults[index]?.attacker.check?.rating ?? 0),
                endurance: targetOverview
                  ? attackDamageService.enduranceValueOf(targetOverview, props.rules)
                  : { base: 1, size: 0 },
                result: targetResult,
                defenseIgnored: false,
              }),
            },
          ],
          props.chatId,
          speakerFor(accepted.initiator),
        );
      }
      deferredConsequences.push({ accepted: targetAccepted, attack: profile, result: targetResult });
    }
    for (const consequence of deferredConsequences) {
      await applyAttackConsequences(consequence.accepted, consequence.attack, consequence.result);
    }

    const skipParentPending = await applyActionModifiers(accepted.initiator, actionRule, attack);
    const actionCost =
      resolvedAttackAction.value?.totalOdCost ?? resolvedSelectedAction.value?.odCost ?? DEFAULT_ATTACK_AP;
    const processRule = processContext ? findRuleByRef(props.rules, processContext.session.processRuleCode) : null;
    const nextEffects = lastStrikeService.replaceOnPending(
      [
        ...actionEffectService.consumeResource(
          pendingResolution.remainingEffects,
          turnResourceCode(props.rules),
          actionCost,
        ),
        ...(skipParentPending
          ? []
          : actionEffectService.effectsAfterAction(actionRule, { targetKey: strikeHits[0]?.targetKey })),
        ...(nextProcessSession ? [] : actionEffectService.effectsAfterProcess(processRule)),
      ],
      { kind: lastStrikeService.kindOf(actionRule), hits: strikeHits },
      actionRule?.code ?? '',
    );
    pendingEffectsByEntity.value = { ...pendingEffectsByEntity.value, [accepted.initiator]: nextEffects };
    await getGameApi().setCombatActionEffects(props.gameId, accepted.initiator, nextEffects);
    emit('overlay-changed');
  } finally {
    if (shouldManageThread) combatThread.endAttack();
  }
}

async function acceptAndRoll(): Promise<void> {
  if (gamePhpMode.isEnabled()) {
    await submitPhpStrike();

    return;
  }
  const current = offer.value;
  const attack = resolvedAttack.value;
  const actor = current ? actingEntity(current) : null;
  if (!current || !attack || !actor) throw new Error('Нет оферты');
  if (current.waitingOn === 'initiator' && current.proposal.hit?.reaction === null) {
    offer.value = await getGameApi().acceptCheckOffer(current.id, actor, {
      ...current.proposal,
      initiatorAdv: attackerAdv.value,
      opponentAdv: defenderAdv.value,
    });
    const nextCoverer = offer.value.waitingOnCoverers?.[0];
    const invite = offer.value.proposal.coverInvites?.find((item) => item.coveringKey === nextCoverer);
    coveringAdv.value = invite?.coveringAdv ?? 0;
    agreedCoveringAdv.value = invite?.coveringAdv ?? 0;

    return;
  }
  const proposal = defenderProposal();
  await abortCommittedOnDefense(targetKeyOf(current), proposal.hit?.reaction ?? null);
  let accepted = await getGameApi().acceptCheckOffer(current.id, actor, proposal);
  if (accepted.status === 'pending') {
    offer.value = accepted;
    opponentKey.value = accepted.waitingOnTargets?.[0] ?? accepted.opponent;
    reaction.value = null;
    spendDefenderConcentration.value = 0;
    applyReactionDefaults(null);

    return;
  }
  if (accepted.proposal.targetProposals?.length) {
    await acceptWideAttack(accepted, attack, findRuleByRef(props.rules, resolvedActionRuleCode.value));
    offer.value = accepted;

    return;
  }
  const strikeSlots = sequentialStrikeOfferService.slotsFrom(accepted.proposal);
  const hit = strikeSlots[0]?.hit ?? accepted.proposal.hit;
  if (!hit?.reaction) throw new Error('Защитник ещё не выбрал реакцию');
  if (strikeSlots.some((slot) => slot.hit.reaction === null)) throw new Error('Защитник ещё не выбрал реакцию');
  const actionRuleCode = resolvedActionRuleCode.value ?? hit.actionRuleCode;
  const actionRule = findRuleByRef(props.rules, actionRuleCode);
  const attackerVersion = versionOf(accepted.initiator);
  const actionCharacteristicModifier = actionEffectService.currentAttackActionCharacteristicModifierForActor(
    actionRule,
    hit.profileType,
    attackerVersion,
    attack,
    props.rules,
  );
  const effectiveAttack = attackerVersion
    ? (characterOverviewService.attackAtDistance(
        attackerVersion,
        props.rules,
        attack.itemRuleCode,
        attack.profileType,
        hit.distanceIpari ?? 0,
        attack.profileIndex,
        actionCharacteristicModifier,
        attack.instanceIndex,
        keywords.value,
      ) ?? attack)
    : attack;
  const rawAction = attackActionById(props.rules, actionRuleCode, keywords.value);
  const pendingResolution = actionEffectService.resolveForNextAction(attackerPendingEffects.value, {
    isAttack: true,
    component: hit.profileType,
    baseCost: rawAction?.odCost ?? hit.actionOd ?? DEFAULT_ATTACK_AP,
    targetKeys: [accepted.opponent],
  });
  const attackerSpent = await applyConcentrationSpend(
    accepted.initiator,
    accepted.proposal.initiatorSpendConcentration,
  );
  const defenderSpent =
    hit.reaction === 'ignore'
      ? 0
      : await applyConcentrationSpend(accepted.opponent, accepted.proposal.opponentSpendConcentration);
  const attackStrikes = accepted.proposal.attackAction?.strikes ?? [];
  const commonHitInput: Omit<HitRollInput, 'attack'> = {
    attackerLabel: nameOf(accepted.initiator),
    defenderLabel: nameOf(accepted.opponent),
    attackerKey: accepted.initiator,
    defenderKey: accepted.opponent,
    attackerOverview: overviewOf(accepted.initiator),
    defenderOverview: overviewOf(accepted.opponent),
    reaction: hit.reaction ?? 'ignore',
    defenseEfficiency: hit.defenseEfficiency,
    attackerAdv: accepted.proposal.initiatorAdv,
    attackerAdvantageModifiers: actionEffectService
      .checkAdvantageModifiers(attackerPendingEffects.value, hitCheckCode.value)
      .concat(
        stateRuntimeEffectsService.checkAdvantageModifiers(versionOf(accepted.initiator), props.rules, {
          kind: 'hit',
        }),
      )
      .concat(actionCheckModifiers(actionRule, versionOf(accepted.initiator), attackStrikes.length))
      .concat(processStrikeModifiers.value)
      .concat(attackerSpent > 0 ? [concentrationTokenService.tokenAdvantage(attackerSpent)] : [])
      .concat(defensePrepModifiers(accepted.opponent, hit.reaction)),
    defenderAdv: accepted.proposal.opponentAdv,
    defenderAdvantageModifiers: actionEffectService
      .checkAdvantageModifiers(pendingEffectsByEntity.value[accepted.opponent] ?? [], hitCheckCode.value, 'defender')
      .concat(defenderSpent > 0 ? [concentrationTokenService.tokenAdvantage(defenderSpent)] : [])
      .concat(
        stateRuntimeEffectsService.checkAdvantageModifiers(versionOf(accepted.opponent), props.rules, { kind: 'hit' }),
      )
      .concat(knowledgeDefenseModifiers(accepted.opponent, hit.actionRuleCode)),
    accuracyDelta:
      actionEffectService.currentAttackAccuracy(actionRule, hit.profileType) + pendingResolution.accuracyDelta,
    scoreAdjust: actionEffectService.mergeScoreAdjust(
      actionEffectService.currentRollScoreAdjust(actionRule, hit.profileType),
      actionEffectService.pendingHitScoreAdjust(pendingResolution.hitScoreAdjusts, accepted.opponent),
    ),
    faceRemap: actionEffectService.currentRollFaceRemap(actionRule, hit.profileType),
    distanceIpari: hit.distanceIpari,
    cover: hit.cover,
    flank: hit.flank,
    turn: hit.turn,
  };
  const needsHitRoll = !pushProfileService.isPushAction(actionRule) || hit.reaction === 'dodge';
  const rollInputs = (attackStrikes.length > 0 ? attackStrikes : [{ profile: attack }]).map((strike, index) => {
    const slotHit = strikeSlots[index]?.hit;

    return {
      ...commonHitInput,
      reaction: slotHit?.reaction ?? hit.reaction ?? 'ignore',
      defenseEfficiency: slotHit?.defenseEfficiency ?? hit.defenseEfficiency,
      attackerAdvantageModifiers: (commonHitInput.attackerAdvantageModifiers ?? []).concat(
        processSessionService.repeatWeaponModifiers(
          effectiveProcessContext.value?.session,
          processSpec.value,
          attackActionSourceService.weaponKey(strike.profile),
        ),
      ),
      accuracyDelta:
        actionEffectService.currentAttackAccuracy(actionRule, strike.profile.profileType) +
        (index === 0 ? pendingResolution.accuracyDelta : 0),
      attack: {
        itemName: strike.profile.itemName,
        profileType: strike.profile.profileType,
        accuracy: strike.profile.accuracy,
        reach:
          strike.profile.reach +
          actionEffectService.currentAttackReach(
            actionRule,
            strike.profile.profileType,
            1,
            movementContextService.resolveMovementStep(attackerVersion ?? undefined, props.rules),
          ),
        falloff: strike.profile.falloff,
      },
    };
  });
  const sequential = accepted.proposal.attackAction?.reactionMode === 'sequential';
  const paired = accepted.proposal.attackAction?.reactionMode === 'paired';
  let rolledHits = needsHitRoll
    ? sequential
      ? hitRollService.rollSequentialHits(rollInputs, Math.random, props.rules, props.mechanics)
      : paired
        ? hitRollService.rollPairedHits(rollInputs, Math.random, props.rules, props.mechanics)
        : hitRollService.rollSimultaneousHits(rollInputs, Math.random, props.rules, props.mechanics)
    : { attackers: [], defender: null };
  const acceptedCovers = coveringService.acceptedInvites(accepted.proposal.coverInvites);
  let coverDamageKey: CombatEntityKey | undefined;
  let coveredRoll: CoveredHitRoll | undefined;
  if (acceptedCovers.length && needsHitRoll && rollInputs[0]) {
    const coveredPrimary: HitRollInput = {
      ...rollInputs[0],
      reaction: rollInputs[0].reaction ?? hit.reaction ?? 'ignore',
    };
    const coveringInputs: HitRollInput[] = acceptedCovers.map((invite) => ({
      ...commonHitInput,
      ...rollInputs[0],
      defenderKey: invite.coveringKey,
      defenderLabel: nameOf(invite.coveringKey),
      defenderOverview: overviewOf(invite.coveringKey),
      reaction: invite.reaction ?? 'block',
      defenseEfficiency: invite.defenseEfficiency ?? commonHitInput.defenseEfficiency,
      defenderAdv: invite.coveringAdv ?? 0,
      defenderAdvantageModifiers: knowledgeDefenseModifiers(invite.coveringKey, hit.actionRuleCode).concat(
        coveringService.getDefenseAdvantageModifiers(props.rules),
      ),
    }));
    const covered = hitRollService.rollCoveredHit(
      coveredPrimary,
      coveringInputs,
      Math.random,
      props.rules,
      props.mechanics,
    );
    const results = covered.coveringDefenders.map((entry) => ({
      key: entry.key,
      passed: Boolean(entry.result?.check?.passed),
      rating: entry.result?.check?.rating ?? 0,
    }));
    const actual = coveringService.actualTarget({
      results,
      primaryKey: accepted.opponent,
      attackerChoice: null,
    });
    if (!actual) {
      coverChoicePending.value = {
        accepted,
        attack,
        covered,
        choiceKeys: coveringService.failChoiceKeys(
          accepted.opponent,
          acceptedCovers.map((invite) => invite.coveringKey),
        ),
      };
      offer.value = accepted;

      return;
    }
    const bound = hitRollService.bindCoveredHit(covered, actual, accepted.opponent, props.rules);
    coveredRoll = covered;
    rolledHits = {
      attackers: [bound.attacker, ...rolledHits.attackers.slice(1)],
      defender: bound.defender,
      defenders: [bound.defender, ...(rolledHits.defenders ?? []).slice(1)],
    };
    coverDamageKey = actual;
  }
  const rolled = rolledHits.attackers[0]
    ? {
        attacker: rolledHits.attackers[0],
        defender: rolledHits.defenders?.[0] ?? rolledHits.defender,
      }
    : null;
  const nextProcessSession = (() => {
    const resolved =
      effectiveProcessContext.value && processSpec.value && effectiveProcessContext.value.session
        ? processSessionService.resolveStep(
            effectiveProcessContext.value.session,
            processSpec.value,
            effectiveProcessContext.value.stepCode,
            rolledHits.attackers.every((attacker) => (attacker.check?.rating ?? 0) > 0),
          )
        : null;
    if (!resolved) return resolved;
    const used = attackStrikes.flatMap((strike, index) =>
      (rolledHits.attackers[index]?.check?.rating ?? 0) > 0
        ? [attackActionSourceService.weaponKey(strike.profile)]
        : [],
    );

    return processSessionService.recordStrikeUses(
      resolved,
      processSpec.value,
      used,
      attackStrikes[0]?.targetKey ?? accepted.opponent,
    );
  })();
  if (effectiveProcessContext.value && needsHitRoll) {
    await getGameApi().setProcessSession(props.gameId, accepted.initiator, nextProcessSession);
  }
  const processRule = effectiveProcessContext.value
    ? findRuleByRef(props.rules, effectiveProcessContext.value?.session.processRuleCode)
    : null;
  const processCompletionEffects = nextProcessSession ? [] : actionEffectService.effectsAfterProcess(processRule);
  const spellPaid = Boolean(accepted.proposal.spellCast);
  const spellThread = spellPaid && props.chatId !== null;
  let skipParentPending = false;
  let modifiersApplied = false;
  const strikeHits: { targetKey: string; attackSr: number; reaction?: string; damaged?: boolean }[] = [];
  let spellPendingEffects: PendingActionEffect[] | null = null;
  const applyModifiers = async () => {
    if (modifiersApplied) return;
    modifiersApplied = true;
    skipParentPending = await applyActionModifiers(accepted.initiator, actionRule, effectiveAttack);
  };
  try {
    if (pushProfileService.isPushAction(actionRule)) {
      await resolvePushAccepted(accepted, hit, effectiveAttack, rolled);
      await applyModifiers();
    } else {
      if (!rolled) throw new Error('Нет броска попадания');
      if (spellThread) {
        combatThread.beginAttack();
        const ctx = accepted.proposal.spellCast;
        if (ctx) {
          await sendChat(
            formatSpellCastBeginMessage({
              casterKey: accepted.initiator,
              casterName: nameOf(accepted.initiator),
              spellRuleCode: ctx.spellCode,
              spellName: findRuleByRef(props.rules, ctx.spellCode)?.name ?? ctx.spellCode,
              spellOd: ctx.spellOd,
              touchActionCode: ctx.touchActionCode,
              touchActionName: ctx.touchActionName,
              touchOd: ctx.touchOd,
              spentOd: ctx.spentAp,
              appliedUpgradeCodes: ctx.appliedUpgradeCodes ?? [],
              rules: props.rules,
            }),
            [],
            props.chatId,
            speakerFor(accepted.initiator),
          );
        }
      }
      const weaponResult = await applyClickAttack(
        accepted,
        hit,
        rolled.attacker.check?.rating ?? 0,
        effectiveAttack,
        rolled,
        {
          spendAttackerAp: !spellPaid,
          skipDamageApply:
            spellCastExecutionService.spellTouchOf(hit.actionRuleCode ?? null, props.rules)?.weapon_damage === false,
          skipActionMessage: spellPaid,
          contactOnly: spellPaid,
          deferConsequences: spellPaid,
          manageThread: !spellPaid,
          beforeEndThread: applyModifiers,
          damageTargetKey: coverDamageKey,
          coveredRoll,
        },
      );
      strikeHits.push({
        targetKey: coverDamageKey ?? accepted.opponent,
        attackSr: rolled.attacker.check?.passed && weaponResult.remainingSr > 0 ? weaponResult.remainingSr : 0,
        reaction: hit.reaction ?? 'ignore',
        damaged: weaponResult.raw > 0,
      });
      for (const [index, strike] of attackStrikes.entries()) {
        if (index === 0) continue;
        const extraResult = await applyClickAttack(
          accepted,
          strikeSlots[index]?.hit ?? {
            ...hit,
            itemRuleCode: strike.profile.itemRuleCode,
            itemName: strike.profile.itemName,
            profileType: strike.profile.profileType,
            accuracy: strike.profile.accuracy,
            damage: strike.profile.damage,
            damageTypeCode: strike.profile.damageTypeCode,
            reach: strike.profile.reach,
            falloff: strike.profile.falloff,
          },
          rolledHits.attackers[index].check?.rating ?? 0,
          strike.profile,
          {
            attacker: rolledHits.attackers[index],
            defender: rolledHits.defenders?.[index] ?? null,
          },
          {
            spendResources: false,
            spendAttackerAp: false,
            spendDefenderAp: sequential,
            announce: sequential || paired,
            hitNumber: index + 1,
          },
        );
        strikeHits.push({
          targetKey: strike.targetKey,
          attackSr:
            rolledHits.attackers[index]?.check?.passed && extraResult.remainingSr > 0 ? extraResult.remainingSr : 0,
          reaction: strikeSlots[index]?.hit.reaction ?? hit.reaction ?? 'ignore',
          damaged: extraResult.raw > 0,
        });
      }
      const touchAttacker =
        rolledHits.attackers.find((item) => item.check?.passed) ?? rolledHits.attackers[0] ?? rolled.attacker;
      spellPendingEffects = await finishSpellAfterHit(
        accepted,
        { attacker: touchAttacker, defender: rolled.defender },
        {
          weaponResult:
            spellCastExecutionService.spellTouchOf(hit.actionRuleCode ?? null, props.rules)?.weapon_damage === false
              ? null
              : weaponResult,
          weaponAttack: effectiveAttack,
        },
      );
    }
  } finally {
    if (spellThread) {
      await applyModifiers();
      combatThread.endAttack();
    }
  }
  if (!modifiersApplied) await applyModifiers();
  const finalAttackCost =
    resolvedAttackAction.value?.totalOdCost ??
    (rawAction?.odCost ?? hit.actionOd ?? DEFAULT_ATTACK_AP) + pendingResolution.actionCostDelta;
  const nextEffects = lastStrikeService.replaceOnPending(
    [
      ...(spellPaid
        ? (spellPendingEffects ?? pendingResolution.remainingEffects)
        : actionEffectService.consumeResource(
            pendingResolution.remainingEffects,
            turnResourceCode(props.rules),
            finalAttackCost,
          )),
      ...(skipParentPending
        ? []
        : actionEffectService.effectsAfterAction(actionRule, { targetKey: accepted.opponent })),
      ...processCompletionEffects,
    ],
    { kind: lastStrikeService.kindOf(actionRule), hits: strikeHits },
    actionRule?.code ?? '',
  );
  pendingEffectsByEntity.value = { ...pendingEffectsByEntity.value, [accepted.initiator]: nextEffects };
  await getGameApi().setCombatActionEffects(props.gameId, accepted.initiator, nextEffects);
  emit('overlay-changed');
  offer.value = accepted;
}

async function finishCoverChoice(choiceKey: CombatEntityKey): Promise<void> {
  const pending = coverChoicePending.value;
  if (!pending) return;
  const results = pending.covered.coveringDefenders.map((entry) => ({
    key: entry.key,
    passed: Boolean(entry.result?.check?.passed),
    rating: entry.result?.check?.rating ?? 0,
  }));
  const actual = coveringService.actualTarget({
    results,
    primaryKey: pending.accepted.opponent,
    attackerChoice: choiceKey,
  });
  if (!actual) return;
  const bound = hitRollService.bindCoveredHit(pending.covered, actual, pending.accepted.opponent, props.rules);
  const hit = pending.accepted.proposal.hit;
  if (!hit?.reaction) return;
  coverChoicePending.value = null;
  await applyClickAttack(pending.accepted, hit, bound.attacker.check?.rating ?? 0, pending.attack, bound, {
    damageTargetKey: actual,
    coveredRoll: pending.covered,
  });
  offer.value = pending.accepted;
}

async function spendAp(key: CombatEntityKey, cost: number): Promise<number> {
  if (cost <= 0) return 0;
  const overview = overviewOf(key);
  if (!overview) return 0;
  const resource = attackDamageService.actionPointsResource(overview, props.rules);
  if (!resource) return 0;
  const spent = Math.min(cost, Math.max(0, resource.current.base));
  const next = attackDamageService.spendActionPoints(resource.current, spent);
  await getGameApi().setCombatResource(props.gameId, key, resource.ruleCode, next);
  await getGameApi().setCurrentSpeed(props.gameId, key, {
    horizontal: { stepsPerActionPoint: 0, direction: null },
    vertical: { stepsPerActionPoint: 0, direction: null },
  });

  return spent;
}

function waitBurstTargets(): Promise<SpellBurstTarget[]> {
  burstOpen.value = true;

  return new Promise((resolve) => {
    burstWait = resolve;
  });
}

function resolveBurst(targets: SpellBurstTarget[]): void {
  burstOpen.value = false;
  burstWait?.(targets);
  burstWait = null;
}

async function persistCoreDeviation(
  casterKey: CombatEntityKey,
  sourceKeyValue: string,
  strength: number,
): Promise<void> {
  const states = versionOf(casterKey)?.states ?? [];
  const next = spellDeviationService.grant(states, sourceKeyValue, strength, props.rules);
  if (!next) {
    return;
  }
  const index = spellDeviationService.boundIndex(states, sourceKeyValue, props.rules);
  if (index >= 0) {
    await getGameApi().replaceCombatState(props.gameId, casterKey, index, next);
  } else {
    await getGameApi().addCombatState(props.gameId, casterKey, next);
  }
  emit('overlay-changed');
}

async function persistBurstDamage(key: CombatEntityKey, result: ApplyAttackDamageResult): Promise<void> {
  await writeAccumulatedDamage(key, result.remainingHpDamage);
  const exhaustionCode = attackDamageService.exhaustionRule(props.rules)?.code;
  if (exhaustionCode) await applyCombatState(key, exhaustionCode, result.exhaustion);
  await writeHookStates(key, result.stateWrites);
  emit('overlay-changed');
}

async function announceArcaneBurst(
  key: CombatEntityKey,
  result: ApplyAttackDamageResult,
  weapon: DimensionalNumberValue,
  speaker: ChatSpeaker,
): Promise<void> {
  const rule = findRuleByRef(props.rules, ARCANE_DAMAGE_TYPE_CODE);
  const defenderOverview = overviewOf(key);
  if (props.chatId !== null) {
    await sendChat(
      formatSpellEffectMessage({
        spellRuleCode: ARCANE_DAMAGE_TYPE_CODE,
        spellName: rule?.name ?? ARCANE_DAMAGE_TYPE_CODE,
        defenderKey: key,
        defenderName: nameOf(key),
        exhaustion: result.exhaustion,
        wound: (result.wound ?? 0) + (result.cuttingWound ?? 0),
        raw: result.raw,
        rules: props.rules,
      }),
      [
        {
          type: ATTACK_CALC_ATTACHMENT_TYPE,
          payload: buildAttackCalcPayload({
            weaponDamage: weapon,
            damageTypeCode: ARCANE_DAMAGE_TYPE_CODE,
            rules: props.rules,
            sr: 1,
            endurance: defenderOverview
              ? attackDamageService.enduranceValueOf(defenderOverview, props.rules)
              : { base: 1, size: 0 },
            result,
            defenseIgnored: true,
            heading: rule?.name ?? 'Излучение',
          }),
        },
      ],
      props.chatId,
      speaker,
    );
  }
  if (result.exhaustion > 0) {
    const afterHit = versionOf(key);
    if (afterHit) {
      const exhaustion = await exhaustionCheckService.applyExhaustionCheck({
        version: afterHit,
        overlay: overlays.value.find((item) => item.entityKey === key) ?? null,
        rules: props.rules,
        mechanics: props.mechanics,
        gameId: props.gameId,
        targetKey: key,
        targetName: nameOf(key),
        chatId: props.chatId,
        speaker: speakerFor(key),
        change: 'increase',
        sendMessage: (content, attachments, chatId, nextSpeaker) => sendChat(content, attachments, chatId, nextSpeaker),
        askTokenSpend,
      });
      if (exhaustion.overlay) {
        overlays.value = combatOverlayService.replaceCombatOverlay(overlays.value, exhaustion.overlay);
        emit('overlay-changed');
      }
    }
  }
  const planned = injuryPackageService.planFromLayers(
    [
      {
        hpDamage: result.hpDamage,
        remainingSr: result.appliedSr,
        damageTypeCode: ARCANE_DAMAGE_TYPE_CODE,
        cuttingWound: result.cuttingWound,
        woundFromHit: result.wound,
      },
    ],
    defenderOverview ? attackDamageService.enduranceOf(defenderOverview, props.rules) : 1,
    injuryCheckService.overlayStateTotal(
      versionOf(key),
      props.rules,
      attackDamageService.exhaustionRule(props.rules)?.code ?? '',
    ),
    key,
  );
  const injuryPreview = injuryPackageService.describePlan(planned, props.rules);
  if (injuryPreview && props.chatId !== null) {
    await sendChat(injuryPreview, [], props.chatId, speaker);
  }
  for (const input of planned) {
    const applied = await injuryCheckService.applyInjuryCheck({
      input: injuryInputForTarget(input, key),
      rules: props.rules,
      mechanics: props.mechanics,
      gameId: props.gameId,
      targetKey: key,
      targetName: nameOf(key),
      chatId: props.chatId,
      speaker: speakerFor(key),
      skipIfNoRoll: true,
      targetVersion: versionOf(key) ?? undefined,
      sendMessage: (content, attachments, chatId, nextSpeaker) => sendChat(content, attachments, chatId, nextSpeaker),
    });
    if (applied.overlay) emit('overlay-changed');
  }
}

async function applyArcaneBurstFromHit(
  ctx: SpellCastOfferContext,
  target: SpellBurstTarget,
  deviation: SpellDeviationOutcome,
  speaker: ChatSpeaker,
): Promise<void> {
  const version = versionOf(target.key);
  const grant = version
    ? spellCastOptionsService.targetResistanceFromOverview(overviewOf(target.key), ARCANE_DAMAGE_TYPE_CODE)
    : 0;
  const amount = spellDeviationService.explosionAmount(ctx.usedPower, target.distanceIpari, deviation.dieDigit, grant);
  const weapon = spellDeviationService.explosionWeaponDamage(amount);
  const applied = spellCastExecutionService.applySpellDamage(
    weapon,
    1,
    ARCANE_DAMAGE_TYPE_CODE,
    overviewOf(target.key),
    props.rules,
    props.mechanics,
  );
  await persistBurstDamage(target.key, applied);
  await announceArcaneBurst(target.key, applied, weapon, speaker);
}

async function runSpellDeviationFromHit(
  accepted: CheckOffer,
  ctx: SpellCastOfferContext,
  outcome: SpellCastExecutionResult,
  speaker: ChatSpeaker,
): Promise<void> {
  if (!spellDeviationService.isFailedCastCheck(outcome.cast)) {
    return;
  }
  const deviation = spellDeviationService.roll(Math.random, accepted.initiator);
  if (props.chatId !== null) {
    await sendChat('', [{ type: ROLL_ATTACHMENT_TYPE, payload: deviation.roll }], props.chatId, speaker);
    await sendChat(spellDeviationService.formatOutcomeMessage(deviation), [], props.chatId, speaker);
  }
  if (deviation.hasEffect) {
    await persistCoreDeviation(accepted.initiator, ctx.sourceKey ?? '', deviation.strength);
  }
  if (!deviation.isDoubles) {
    return;
  }
  if (props.chatId !== null) {
    const burstText = spellDeviationService.formatBurstBeginMessage(deviation);
    if (burstText) {
      await sendChat(burstText, [], props.chatId, speaker);
    }
  }
  const targets = await waitBurstTargets();
  for (const target of targets) {
    await applyArcaneBurstFromHit(ctx, target, deviation, speaker);
  }
}

function askSaturationSteps(
  rating: number,
  power: DimensionalNumberValue,
  spec: { rating_per_step: number; power_per_step: number },
): Promise<number> {
  saturationRating.value = rating;
  saturationPower.value = power;
  saturationSpec.value = spec;
  saturationSteps.value = 0;
  saturationOpen.value = true;

  return new Promise((resolve) => {
    saturationResolve = resolve;
  });
}

function confirmSaturationSteps(): void {
  const steps = Math.min(saturationMaxSteps.value, Math.max(0, Math.trunc(saturationSteps.value)));
  saturationOpen.value = false;
  saturationResolve?.(steps);
  saturationResolve = null;
}

function onSaturationStepsChange(value: number | null): void {
  saturationSteps.value = value ?? 0;
}

async function finishSpellAfterHit(
  accepted: CheckOffer,
  rolled: HitCheckRoll,
  touchWeapon: {
    weaponResult: ReturnType<typeof attackDamageService.applyAttackDamage> | null;
    weaponAttack: AttackOverview;
  },
): Promise<PendingActionEffect[]> {
  const ctx = accepted.proposal.spellCast;
  const casterOverview = overviewOf(accepted.initiator);
  if (!ctx || !casterOverview) {
    return [];
  }
  const passed = Boolean(rolled.attacker?.check?.passed);
  const rolledSr = rolled.attacker?.check?.rating ?? 0;
  const touchBonus = spellCastExecutionService.spellTouchOf(ctx.touchActionCode, props.rules)?.attack_sr_bonus ?? 0;
  let attackSr = rolledSr;
  if (passed && rolledSr >= 1) {
    attackSr = rolledSr + touchBonus;
  } else if (passed && rolledSr === 0) {
    attackSr = 1;
  }
  const milk = !passed;
  const pendingEffects = (await getGameApi().getPendingActionEffects(props.gameId))[accepted.initiator] ?? [];
  const pendingResolution = actionEffectService.resolveForSpellCast(pendingEffects, ctx.spentAp);
  const pendingSignature = actionEffectService.spellCastPendingSignature(pendingEffects, ctx.spentAp);
  if (pendingSignature !== (ctx.pendingSignature ?? null)) {
    throw new Error('Предложение сотворения устарело: изменился pending-бонус');
  }
  if (pendingResolution.difficultyDelta !== (ctx.trainingDifficultyDelta ?? 0)) {
    throw new Error('Предложение сотворения устарело: изменился бонус тренировки');
  }
  const executionInput = {
    spellCode: ctx.spellCode,
    casterKey: accepted.initiator,
    casterOverview,
    casterAbilities: versionOf(accepted.initiator)?.abilities ?? [],
    currentActionPoints: { base: 0, size: 0 },
    resolve: {
      spellCode: ctx.spellCode,
      usedPower: ctx.usedPower,
      availableControl: ctx.availableControl,
      parameterValues: ctx.parameterValues,
      hasTarget: ctx.hasSpellTarget,
      targetResistanceAmount: ctx.targetResistanceAmount,
      trainingDifficultyDelta: ctx.trainingDifficultyDelta,
      noControl: ctx.noControl === true,
    },
    checkCode: ctx.checkCode,
    castCheckCode: ctx.castCheckCode,
    characteristicValue: ctx.characteristicValue,
    characteristicName: ctx.characteristicName,
    parameterPower: ctx.parameterPower,
    keywords: keywords.value,
    rules: props.rules,
    mechanics: props.mechanics,
    rng: Math.random,
    touchActionCode: ctx.touchActionCode,
    touchProfile: resolvedAttack.value,
    touchTargetKey: accepted.opponent,
    touchTargetOverview: overviewOf(accepted.opponent),
    effectTargetOverview: overviewOf(accepted.opponent),
    distanceIpari: accepted.proposal.hit?.distanceIpari ?? 0,
    sourceKey: ctx.sourceKey ?? '',
    pathCode: ctx.pathCode ?? null,
    appliedUpgradeCodes: ctx.appliedUpgradeCodes ?? [],
  };
  if (!spellCastExecutionService.isSpellAvailableForUse(executionInput)) {
    throw new Error('Заклинание недоступно: путь не открыт или не хватает характеристик');
  }
  const casterPoints = overviewOf(accepted.initiator);
  const casterResource = casterPoints ? attackDamageService.actionPointsResource(casterPoints, props.rules) : null;
  if (!casterResource || casterResource.current.base < ctx.spentAp) {
    throw new Error('Недостаточно ОД для завершения сотворения');
  }
  const spent = await spendAp(accepted.initiator, ctx.spentAp);
  if (spent !== ctx.spentAp) {
    throw new Error('Недостаточно ОД для завершения сотворения');
  }
  const preparedCast = spellCastExecutionService.rollCast(executionInput);
  const saturation = spellCastExecutionService.saturationOf(executionInput);
  const saturationStepsChosen =
    saturation && spellCastExecutionService.needsSaturationChoice(executionInput, preparedCast)
      ? await askSaturationSteps(preparedCast.roll?.check?.rating ?? 0, executionInput.parameterPower, saturation)
      : 0;
  const outcome = spellCastExecutionService.completeAfterHit(
    { ...executionInput, saturationSteps: saturationStepsChosen },
    { milk, attackSr: passed ? attackSr : 0 },
    preparedCast,
  );
  if (!outcome.started) {
    throw new Error('Нельзя потратить больше РУ, чем дала проверка');
  }
  await persistChargeSpendFromOffer(accepted.initiator, ctx);
  const nextPending = [...pendingResolution.remainingEffects, ...(outcome.pendingEffectsAfterCast ?? [])];
  const spellRule = findRuleByRef(props.rules, ctx.spellCode);
  const spellSpec = spellCastDifficultyService.asSpellAbilitySpec(spellRule);
  const damageTypeCode = spellSpec?.spell.damage?.damage_type_code ?? null;
  const speaker = speakerFor(accepted.initiator);
  const castFailed = Boolean(outcome.autoFail || (outcome.cast?.needsCheck && !outcome.cast.roll?.check?.passed));
  if (props.chatId !== null) {
    if (outcome.cast?.needsCheck) {
      await sendChat(
        formatSpellCastCheckMessage({
          casterKey: accepted.initiator,
          casterName: nameOf(accepted.initiator),
          characteristicName: ctx.characteristicName,
        }),
        [],
        props.chatId,
        speaker,
      );
    }
    if (outcome.cast?.roll) {
      await sendChat('', [{ type: ROLL_ATTACHMENT_TYPE, payload: outcome.cast.roll }], props.chatId, speaker);
    }
    if (saturationStepsChosen > 0) {
      await sendChat(
        `Энергонасыщение: потрачено ${saturationStepsChosen * (saturation?.rating_per_step ?? 0)} РУ, Мощь заклинания увеличена на ${saturationStepsChosen * (saturation?.power_per_step ?? 0)}.`,
        [],
        props.chatId,
        speaker,
      );
    }
    const outcomeText = formatSpellCastOutcomeMessage({
      milk,
      castFailed,
      casterKey: accepted.initiator,
      casterName: nameOf(accepted.initiator),
      spellRuleCode: ctx.spellCode,
      spellName: spellRule?.name ?? ctx.spellCode,
      spentOd: ctx.spentAp,
      rules: props.rules,
    });
    await sendChat(outcomeText, [], props.chatId, speaker);
  }
  await runSpellDeviationFromHit(accepted, ctx, outcome, speaker);
  const weaponLayer = passed && touchWeapon.weaponResult ? touchWeapon.weaponResult : null;
  if (milk || castFailed) {
    if (weaponLayer) {
      await applyAttackConsequences(accepted, touchWeapon.weaponAttack, weaponLayer);
    }

    return pendingResolution.remainingEffects;
  }
  const defenderOverview = overviewOf(accepted.opponent);
  if (props.chatId !== null && weaponLayer) {
    await sendChat(
      formatAttackResultMessage({
        attackerKey: accepted.initiator,
        attackerName: nameOf(accepted.initiator),
        defenderKey: accepted.opponent,
        defenderName: nameOf(accepted.opponent),
        remainingSr: weaponLayer.remainingSr,
        exhaustion: weaponLayer.exhaustion,
        wound: (weaponLayer.wound ?? 0) + (weaponLayer.cuttingWound ?? 0),
      }),
      [
        {
          type: ATTACK_CALC_ATTACHMENT_TYPE,
          payload: buildAttackCalcPayload({
            weaponDamage: touchWeapon.weaponAttack.damage,
            damageTypeCode: touchWeapon.weaponAttack.damageTypeCode,
            rules: props.rules,
            sr: Math.max(0, rolled.attacker?.check?.rating ?? 0),
            endurance: defenderOverview
              ? attackDamageService.enduranceValueOf(defenderOverview, props.rules)
              : { base: 1, size: 0 },
            result: weaponLayer,
            defenseIgnored: false,
          }),
        },
      ],
      props.chatId,
      speaker,
    );
  }
  if (props.chatId !== null && outcome.spellApply) {
    await sendChat(
      formatSpellEffectMessage({
        spellRuleCode: ctx.spellCode,
        spellName: spellRule?.name ?? ctx.spellCode,
        defenderKey: accepted.opponent,
        defenderName: nameOf(accepted.opponent),
        exhaustion: outcome.spellApply.exhaustion,
        wound: (outcome.spellApply.wound ?? 0) + (outcome.spellApply.cuttingWound ?? 0),
        raw: outcome.spellApply.raw,
        rules: props.rules,
      }),
      [
        {
          type: ATTACK_CALC_ATTACHMENT_TYPE,
          payload: buildAttackCalcPayload({
            weaponDamage: outcome.spellDamage ?? { base: outcome.spellApply.raw, size: 0 },
            damageTypeCode,
            rules: props.rules,
            sr: outcome.spellSr ?? 0,
            endurance: defenderOverview
              ? attackDamageService.enduranceValueOf(defenderOverview, props.rules)
              : { base: 1, size: 0 },
            result: outcome.spellApply,
            defenseIgnored: false,
            heading: spellRule?.name ?? 'Заклинание',
          }),
        },
      ],
      props.chatId,
      speaker,
    );
  }
  const results = [weaponLayer, outcome.spellApply].filter(
    (item): item is NonNullable<typeof outcome.spellApply> => item != null,
  );
  if (results.length === 0) {
    return nextPending;
  }
  await writeAccumulatedDamage(
    accepted.opponent,
    results.reduce((sum, item) => sum + item.remainingHpDamage, 0),
  );
  for (const result of results) {
    const exhaustionCode = attackDamageService.exhaustionRule(props.rules)?.code;
    if (exhaustionCode) await applyCombatState(accepted.opponent, exhaustionCode, result.exhaustion);
    await writeHookStates(accepted.opponent, result.stateWrites);
  }
  emit('overlay-changed');
  const totalExhaustion = results.reduce((sum, item) => sum + item.exhaustion, 0);
  if (totalExhaustion > 0) {
    const afterHit = versionOf(accepted.opponent);
    if (afterHit) {
      const exhaustion = await exhaustionCheckService.applyExhaustionCheck({
        version: afterHit,
        overlay: overlays.value.find((item) => item.entityKey === accepted.opponent) ?? null,
        rules: props.rules,
        mechanics: props.mechanics,
        gameId: props.gameId,
        targetKey: accepted.opponent,
        targetName: nameOf(accepted.opponent),
        chatId: props.chatId,
        speaker: speakerFor(accepted.opponent),
        change: 'increase',
        sendMessage: (content, attachments, chatId, speaker) => sendChat(content, attachments, chatId, speaker),
        askTokenSpend,
      });
      if (exhaustion.overlay) {
        overlays.value = combatOverlayService.replaceCombatOverlay(overlays.value, exhaustion.overlay);
        emit('overlay-changed');
      }
    }
  }
  const layers = [
    weaponLayer
      ? {
          hpDamage: weaponLayer.hpDamage,
          remainingSr: weaponLayer.appliedSr,
          damageTypeCode: touchWeapon.weaponAttack.damageTypeCode,
          cuttingWound: weaponLayer.cuttingWound,
          woundFromHit: weaponLayer.wound,
        }
      : null,
    outcome.spellApply
      ? {
          hpDamage: outcome.spellApply.hpDamage,
          remainingSr: outcome.spellApply.appliedSr,
          damageTypeCode,
          cuttingWound: outcome.spellApply.cuttingWound,
          woundFromHit: outcome.spellApply.wound,
        }
      : null,
  ].filter((layer) => layer != null);
  const defenderVersion = versionOf(accepted.opponent);
  const planned = injuryPackageService.planFromLayers(
    layers,
    defenderOverview ? attackDamageService.enduranceOf(defenderOverview, props.rules) : 1,
    injuryCheckService.overlayStateTotal(
      defenderVersion,
      props.rules,
      attackDamageService.exhaustionRule(props.rules)?.code ?? '',
    ),
    accepted.opponent,
  );
  const injuryPreview = injuryPackageService.describePlan(planned, props.rules);
  if (injuryPreview && props.chatId !== null) {
    await sendChat(injuryPreview, [], props.chatId, speaker);
  }
  for (const input of planned) {
    const applied = await injuryCheckService.applyInjuryCheck({
      input: injuryInputForTarget(input, accepted.opponent),
      rules: props.rules,
      mechanics: props.mechanics,
      gameId: props.gameId,
      targetKey: accepted.opponent,
      targetName: nameOf(accepted.opponent),
      chatId: props.chatId,
      speaker: speakerFor(accepted.opponent),
      skipIfNoRoll: true,
      targetVersion: versionOf(accepted.opponent) ?? undefined,
      sendMessage: (content, attachments, chatId, speaker) => sendChat(content, attachments, chatId, speaker),
    });
    if (applied.overlay) emit('overlay-changed');
  }

  return nextPending;
}

async function applyActionModifiers(
  initiator: CombatEntityKey,
  actionRule: Rule | null | undefined,
  attack: AttackOverview | null,
): Promise<boolean> {
  const version = versionOf(initiator);
  const selected = resolvedAttackAction.value?.actionModifierCodes ?? [];
  if (!version || !attack || selected.length === 0) return false;
  const result = await actionModifierService.apply({
    gameId: props.gameId,
    actorKey: initiator,
    version,
    rules: props.rules,
    mechanics: props.mechanics,
    actionRule,
    attack: {
      itemRuleCode: attack.itemRuleCode,
      profileType: attack.profileType,
      damageTypeCode: attack.damageTypeCode,
    },
    selectedChildCodes: selected,
    actorName: nameOf(initiator),
    chatId: props.chatId,
    speaker: speakerFor(initiator),
    sendMessage: (content, attachments, chatId, speaker) => sendChat(content, attachments, chatId, speaker),
  });

  return result.skipPending;
}

async function writeHookStates(key: CombatEntityKey, writes: ApplyAttackDamageResult['stateWrites']): Promise<void> {
  const totals = new Map<string, number>();
  for (const write of writes) {
    totals.set(write.stateCode, (totals.get(write.stateCode) ?? 0) + write.amount);
  }
  for (const [code, amount] of totals) {
    await applyCombatState(key, code, amount);
  }
}

async function applyCombatState(key: CombatEntityKey, code: string, amount: number): Promise<void> {
  if (amount <= 0) return;
  const rule = props.rules.find((item) => item.code === code && item.type === 'state');
  if (!rule) return;
  const independent = (rule.spec as StateSpec | undefined)?.aggregation === 'independent';
  const states = versionOf(key)?.states ?? [];
  const index = states.findIndex((state) => state.stateRuleCode === rule.code);
  const addedWound = code === WOUND_STATE_CODE ? woundInstanceService.addWound(amount) : null;
  if (code === WOUND_STATE_CODE && !addedWound) return;
  if (addedWound) {
    await getGameApi().addCombatState(props.gameId, key, addedWound);
  } else if (!independent && index >= 0) {
    await getGameApi().setCombatStateValue(props.gameId, key, index, (states[index]?.value ?? 0) + amount);
  } else {
    await getGameApi().addCombatState(props.gameId, key, {
      stateRuleCode: rule.code,
      value: amount,
    } as CharacterStateValue);
  }
}

async function writeAccumulatedDamage(key: CombatEntityKey, amount: number): Promise<void> {
  const rule = attackDamageService.accumulatedDamageRule(props.rules);
  if (!rule) return;
  const version = versionOf(key);
  if (!version) return;
  const index = version.states.findIndex((state) => state.stateRuleCode === rule.code);
  if (amount <= 0) {
    if (index >= 0) {
      await getGameApi().removeCombatState(props.gameId, key, index);
    }

    return;
  }

  const state: CharacterStateValue = { stateRuleCode: rule.code, dimensionalValue: { base: amount, size: 0 } };
  if (index >= 0) {
    await getGameApi().replaceCombatState(props.gameId, key, index, state);
  } else {
    await getGameApi().addCombatState(props.gameId, key, state);
  }
}

async function applyAttackConsequences(
  accepted: CheckOffer,
  attack: AttackOverview,
  result: ReturnType<typeof attackDamageService.applyAttackDamage>,
  targetKey: CombatEntityKey = accepted.opponent,
): Promise<void> {
  await writeAccumulatedDamage(targetKey, result.remainingHpDamage);
  const exhaustionCode = attackDamageService.exhaustionRule(props.rules)?.code;
  if (exhaustionCode) await applyCombatState(targetKey, exhaustionCode, result.exhaustion);
  await writeHookStates(targetKey, result.stateWrites);
  emit('overlay-changed');

  if (result.exhaustion > 0) {
    const afterHit = versionOf(targetKey);
    if (afterHit) {
      const exhaustion = await exhaustionCheckService.applyExhaustionCheck({
        version: afterHit,
        overlay: overlays.value.find((item) => item.entityKey === targetKey) ?? null,
        rules: props.rules,
        mechanics: props.mechanics,
        gameId: props.gameId,
        targetKey,
        targetName: nameOf(targetKey),
        chatId: props.chatId,
        speaker: speakerFor(targetKey),
        change: 'increase',
        sendMessage: (content, attachments, chatId, speaker) => sendChat(content, attachments, chatId, speaker),
        askTokenSpend,
      });
      if (exhaustion.overlay) {
        overlays.value = combatOverlayService.replaceCombatOverlay(overlays.value, exhaustion.overlay);
        emit('overlay-changed');
      }
    }
  }

  if (
    !injuryCheckService.shouldLaunchInjuryFromAttack({
      hpDamage: result.hpDamage,
      cuttingWound: result.cuttingWound,
      woundFromHit: result.wound,
    })
  ) {
    return;
  }

  const defenderVersion = versionOf(targetKey);
  const defenderOverview = overviewOf(targetKey);
  const applied = await injuryCheckService.applyInjuryCheck({
    input: injuryInputForTarget(
      injuryCheckService.injuryInputFromAttack({
        hpDamage: result.hpDamage,
        cuttingWound: result.cuttingWound,
        woundFromHit: result.wound,
        overlayExhaustion: injuryCheckService.overlayStateTotal(
          defenderVersion,
          props.rules,
          attackDamageService.exhaustionRule(props.rules)?.code ?? '',
        ),
        endurance: defenderOverview ? attackDamageService.enduranceOf(defenderOverview, props.rules) : 1,
        remainingSr: result.remainingSr,
        damageTypeCode: attack.damageTypeCode,
        actorKey: targetKey,
      }),
      targetKey,
    ),
    rules: props.rules,
    mechanics: props.mechanics,
    gameId: props.gameId,
    targetKey,
    targetName: nameOf(targetKey),
    chatId: props.chatId,
    speaker: speakerFor(targetKey),
    skipIfNoRoll: true,
    targetVersion: defenderVersion ?? undefined,
    sendMessage: (content, attachments, chatId, speaker) => sendChat(content, attachments, chatId, speaker),
  });
  if (applied.overlay) emit('overlay-changed');
}

async function resolvePushAccepted(
  accepted: CheckOffer,
  hit: NonNullable<CheckOfferProposal['hit']>,
  attack: AttackOverview,
  meleeRolled: HitCheckRoll | null,
): Promise<void> {
  const outcome = pushResolutionService.prepare({
    hit,
    attack,
    meleeRolled,
    attackerKey: accepted.initiator,
    defenderKey: accepted.opponent,
    attackerOverview: overviewOf(accepted.initiator),
    defenderOverview: overviewOf(accepted.opponent),
    attackerVersion: versionOf(accepted.initiator),
    defenderVersion: versionOf(accepted.opponent),
    rng: Math.random,
    rules: props.rules,
    mechanics: props.mechanics,
  });
  if (outcome.kind === 'dodge_miss') {
    await applyClickAttack(accepted, hit, 0, attack, outcome.rolled, { skipDamageApply: true });

    return;
  }
  if (outcome.meleeRolls && props.chatId !== null) {
    await sendChat(
      '',
      outcome.meleeRolls.map((payload) => ({ type: ROLL_ATTACHMENT_TYPE, payload })),
      props.chatId,
      speakerFor(accepted.initiator),
    );
  }
  const defenderVersion = versionOf(accepted.opponent);
  await applyClickAttack(accepted, hit, outcome.applySr, outcome.attack, outcome.rolled, {
    skipDamageApply: outcome.skipDamageApply,
    knockbackIpari: outcome.knockbackIpari,
    unstableAmount: outcome.unstableAmount,
    unstableSkippedBecauseLying: outcome.unstableSkippedBecauseLying,
    afterAnnounce: async () => {
      if (!outcome.unstableAmount || !defenderVersion) return;
      const overlay = await unstableApplyService.apply({
        gameId: props.gameId,
        targetKey: accepted.opponent,
        version: defenderVersion,
        rules: props.rules,
        mechanics: props.mechanics,
        amount: outcome.unstableAmount,
        targetName: nameOf(accepted.opponent),
        chatId: props.chatId,
        speaker: speakerFor(accepted.opponent),
        sendMessage: (content, attachments, chatId, speaker) => sendChat(content, attachments, chatId, speaker),
      });
      if (overlay) emit('overlay-changed');
    },
  });
}

async function applyClickAttack(
  accepted: CheckOffer,
  hit: NonNullable<CheckOfferProposal['hit']>,
  sr: number,
  attack: AttackOverview,
  rolled: HitCheckRoll,
  options: {
    spendResources?: boolean;
    spendAttackerAp?: boolean;
    spendDefenderAp?: boolean;
    skipDamageApply?: boolean;
    skipActionMessage?: boolean;
    contactOnly?: boolean;
    announce?: boolean;
    manageThread?: boolean;
    deferConsequences?: boolean;
    knockbackIpari?: DimensionalNumberValue | null;
    unstableAmount?: number | null;
    unstableSkippedBecauseLying?: boolean;
    afterAnnounce?: () => Promise<void>;
    beforeEndThread?: () => Promise<void>;
    hitNumber?: number;
    damageTargetKey?: CombatEntityKey;
    coveredRoll?: CoveredHitRoll;
  } = {},
): Promise<ReturnType<typeof attackDamageService.applyAttackDamage>> {
  const actionRule = findRuleByRef(props.rules, hit.actionRuleCode);
  const attackerVersion = versionOf(accepted.initiator);
  const defenderKey = options.damageTargetKey ?? accepted.opponent;
  const resolvedAttack = attackerVersion
    ? (characterOverviewService.attackAtDistance(
        attackerVersion,
        props.rules,
        attack.itemRuleCode,
        attack.profileType,
        hit.distanceIpari ?? 0,
        attack.profileIndex,
        actionEffectService.currentAttackActionCharacteristicModifierForActor(
          actionRule,
          hit.profileType,
          attackerVersion,
          attack,
          props.rules,
          1,
          sr,
        ),
        attack.instanceIndex,
        keywords.value,
      ) ?? attack)
    : attack;
  const hooks = damageTypeHooksService.resolveDamageTypeHooks(
    resolvedAttack.damageTypeCode,
    props.rules,
    props.mechanics,
  );
  const defenderOverview = overviewOf(defenderKey);
  const acceptedCovers = coveringService.acceptedInvites(accepted.proposal.coverInvites);
  const coveringInvite = acceptedCovers.find((invite) => invite.coveringKey === defenderKey);
  const resolvedReaction: HitDefenseReaction =
    coveringInvite?.reaction ??
    (options.damageTargetKey && options.damageTargetKey !== accepted.opponent ? 'block' : (hit.reaction ?? 'ignore'));
  const blockItemRuleCode = coveringInvite?.blockItemRuleCode ?? hit.blockItemRuleCode ?? null;
  const blockProfile =
    hitRollService
      .listBlockProfiles(versionOf(defenderKey), props.rules, {}, keywords.value)
      .find((profile) => profile.itemRuleCode === blockItemRuleCode) ??
    hitRollService.listBlockProfiles(versionOf(defenderKey), props.rules, {}, keywords.value)[0] ??
    null;
  const rolledSr = options.skipDamageApply ? 0 : sr;
  const blockSucceeded = !options.skipDamageApply && resolvedReaction === 'block' && rolledSr <= 0;
  const typeRule = resolvedAttack.damageTypeCode
    ? props.rules.find((rule) => rule.code === resolvedAttack.damageTypeCode && rule.type === 'damage_type')
    : undefined;
  const defenseIgnored = damageTypeSpecService.asDamageTypeSpec(typeRule)?.defense_ignored === true;
  const maxSuccessRating = damageTypeSpecService.asDamageTypeSpec(typeRule)?.max_success_rating ?? null;
  const hitNumber = options.hitNumber ?? 1;
  const weaponSr = lastStrikeService.boostedSr(
    options.skipDamageApply ? 0 : blockHitService.attackSr(resolvedReaction, rolledSr),
    lastStrikeService.previousSr(lastStrikeService.snapshotOf(attackerPendingEffects.value), defenderKey),
    actionRule,
  );
  const soakPending = actionEffectService.resolveForNextAction(attackerPendingEffects.value, {
    isAttack: true,
    component: hit.profileType,
    baseCost: resolvedSelectedAction.value?.odCost ?? hit.actionOd ?? DEFAULT_ATTACK_AP,
    hitNumber,
  });
  const soakCuts = actionEffectService.currentDodgeSoakCuts(actionRule, hit.profileType, hitNumber);
  const shaveSpec = actionEffectService.currentDurabilityShave(
    actionRule,
    hit.profileType,
    hitNumber,
    resolvedAttack.damageTypeCode,
  );
  const itemRule = findRuleByRef(props.rules, hit.itemRuleCode);
  const durabilityShave = shaveSpec.enabled
    ? durabilityShaveService.shave(
        durabilityShaveService.oneCount(rolled.attacker.adjustedRolls),
        shaveSpec.shortExtraOnFirstOne && durabilityShaveService.isShortWeapon(itemRule, keywords.value),
        Boolean(rolled.attacker.check?.passed) && weaponSr > 0,
      )
    : 0;
  const dodgeSoak = dodgeSoakService.amount({
    reaction: resolvedReaction,
    defenderOverview,
    rules: props.rules,
    sr: weaponSr,
    dodgeBenefit: resolvedAttack.dodgeBenefit,
    itemRuleCode: resolvedAttack.itemRuleCode,
    profileIndex: resolvedAttack.profileIndex,
    cuts: {
      sizeDelta: soakCuts.sizeDelta,
      ignoreAtSr: soakCuts.ignoreAtSr,
      subtract: soakPending.dodgeSoakFromReaction
        ? dodgeSoakService.reactionToNumber(overviewOf(accepted.initiator), props.rules)
        : 0,
    },
  });
  const result = attackDamageService.applyAttackDamage({
    weaponDamage: resolvedAttack.damage,
    sr: weaponSr,
    damageTypeCode: resolvedAttack.damageTypeCode,
    penetration: resolvedAttack.penetration,
    defense: blockSucceeded
      ? blockHitService.withBlockLayers(defenderOverview?.defense ?? null, blockProfile)
      : (defenderOverview?.defense ?? null),
    endurance: defenderOverview
      ? attackDamageService.enduranceValueOf(defenderOverview, props.rules)
      : { base: 1, size: 0 },
    accumulatedDamage: attackDamageService.accumulatedDamageOf(versionOf(defenderKey)?.states ?? [], props.rules),
    hooks,
    defenseIgnored,
    maxSuccessRating,
    dodgeSoak,
    durabilityShave,
  });
  const action = resolvedSelectedAction.value ??
    attackActionById(props.rules, hit.actionRuleCode, keywords.value) ?? {
      ruleCode: hit.actionRuleCode ?? '',
      code: '',
      name: hit.actionName ?? 'Простая атака',
      odCost: hit.actionOd ?? DEFAULT_ATTACK_AP,
    };
  const processRule = hit.actionRuleCode ? findRuleByRef(props.rules, hit.actionRuleCode) : null;
  const processSpec = processRule ? asProcessAbilitySpec(processRule) : null;
  const processStepName =
    processStep.value?.name ??
    (processSpec
      ? processSpec.steps.find((step) => step.code === (processSpec.start_step_code ?? processSpec.steps[0]?.code))
          ?.name
      : null);
  const actionForProcess =
    effectiveProcessContext.value || processSpec
      ? {
          ...action,
          ruleCode: processRule?.code ?? action.ruleCode,
          code: processRule?.code ?? action.code,
          name: `${processRule?.name ?? 'Процесс'} · ${processStepName ?? ''}`,
        }
      : action;
  const attackerAp = resolvedAttackAction.value?.totalOdCost ?? (actionForProcess.odCost || DEFAULT_ATTACK_AP);
  const defenderAp = defenseOdCost(hit.reaction, Boolean(hit.turn && hit.flank), props.rules);
  const shouldSpendAttacker = options.spendAttackerAp ?? options.spendResources ?? true;
  const shouldSpendDefender = options.spendDefenderAp ?? options.spendResources ?? true;
  const shouldAnnounce = options.announce !== false;
  const spentAttack = shouldSpendAttacker
    ? await spendAp(accepted.initiator, attackerAp)
    : accepted.proposal.spellCast
      ? (hit.actionOd ?? 0)
      : 0;
  await abortCommittedOnDefense(accepted.opponent, hit.reaction ?? null);
  const spentDefense = shouldSpendDefender ? await spendAp(accepted.opponent, defenderAp) : 0;
  if (shouldSpendDefender) {
    for (const invite of coveringService.acceptedInvites(accepted.proposal.coverInvites)) {
      await spendAp(invite.coveringKey, coveringService.cost(props.rules));
    }
  }
  const speaker = speakerFor(accepted.initiator);
  if (props.chatId !== null && shouldAnnounce && options.manageThread !== false) combatThread.beginAttack();
  try {
    if (props.chatId !== null && shouldAnnounce) {
      if (!options.skipActionMessage) {
        await sendChat(
          `${formatAttackActionMessage({
            attackerKey: accepted.initiator,
            attackerName: nameOf(accepted.initiator),
            action: actionForProcess,
            attackerAp: spentAttack,
            rules: props.rules,
          })}${actionEffectService.effectsChatSuffix(
            actionRule,
            attackerVersion,
            resolvedAttack,
            props.rules,
            resolvedAttackAction.value?.actionModifierCodes ?? [],
          )}`,
          [],
          props.chatId,
          speaker,
        );
      }
      await sendChat(
        formatStrikeNarrativeMessage({
          attackerKey: accepted.initiator,
          attackerName: nameOf(accepted.initiator),
          defenderKey: accepted.opponent,
          defenderName: nameOf(accepted.opponent),
          weaponRuleCode: hit.itemRuleCode,
          weaponName: hit.itemName,
          damageTypeCode: resolvedAttack.damageTypeCode,
          profileType: hit.profileType,
          flank: Boolean(hit.flank),
          turn: Boolean(hit.turn && hit.flank && hit.reaction !== 'ignore'),
          reaction: hit.reaction ?? 'ignore',
          reactionAction: reactionAction(props.rules, hit.reaction),
          reactionAp: spentDefense,
          coverers: acceptedCovers.map((invite) => ({
            coveringKey: invite.coveringKey,
            coveringName: nameOf(invite.coveringKey),
            blockItemRuleCode: invite.blockItemRuleCode ?? null,
            coveringAp: coveringService.cost(props.rules),
          })),
          rules: props.rules,
        }),
        [],
        props.chatId,
        speaker,
      );
      const covered = options.coveredRoll;
      const payloads = covered
        ? [covered.attacker, covered.primaryDefender, ...covered.coveringDefenders.map((entry) => entry.result)].filter(
            (payload): payload is NonNullable<typeof payload> => payload !== null,
          )
        : rolled.defender
          ? [rolled.attacker, rolled.defender]
          : [rolled.attacker];
      await sendChat(
        '',
        payloads.map((payload) => ({ type: ROLL_ATTACHMENT_TYPE, payload })),
        props.chatId,
        speaker,
      );
      if (options.skipDamageApply || options.contactOnly) {
        await sendChat(
          formatTouchConnectMessage({
            attackerKey: accepted.initiator,
            attackerName: nameOf(accepted.initiator),
            defenderKey,
            defenderName: nameOf(defenderKey),
            passed: Boolean(rolled.attacker.check?.passed) || blockSucceeded,
          }),
          [],
          props.chatId,
          speaker,
        );
      } else {
        await sendChat(
          formatAttackResultMessage({
            attackerKey: accepted.initiator,
            attackerName: nameOf(accepted.initiator),
            defenderKey,
            defenderName: nameOf(defenderKey),
            remainingSr: result.remainingSr,
            exhaustion: result.exhaustion,
            wound: (result.wound ?? 0) + (result.cuttingWound ?? 0),
            knockbackIpari: options.knockbackIpari,
            unstableAmount: options.unstableAmount,
            unstableSkippedBecauseLying: options.unstableSkippedBecauseLying,
          }),
          [
            {
              type: ATTACK_CALC_ATTACHMENT_TYPE,
              payload: buildAttackCalcPayload({
                weaponDamage: resolvedAttack.damage,
                damageTypeCode: resolvedAttack.damageTypeCode,
                rules: props.rules,
                sr: weaponSr,
                endurance: defenderOverview
                  ? attackDamageService.enduranceValueOf(defenderOverview, props.rules)
                  : { base: 1, size: 0 },
                result,
                defenseIgnored,
              }),
            },
          ],
          props.chatId,
          speaker,
        );
      }
    }

    if (options.afterAnnounce) await options.afterAnnounce();
    if (!options.deferConsequences && !options.skipDamageApply) {
      await applyAttackConsequences(accepted, attack, result, defenderKey);
    }
    if (shouldAnnounce && options.manageThread !== false && options.beforeEndThread) {
      await options.beforeEndThread();
    }
  } finally {
    if (props.chatId !== null && shouldAnnounce && options.manageThread !== false) combatThread.endAttack();
  }

  return result;
}

function phpTargetKeys(): CombatEntityKey[] {
  if (selectedTargetKeys.value.length) return gamePhpCommandService.uniqueTargetKeys(selectedTargetKeys.value);

  return opponentKey.value ? [opponentKey.value] : [];
}

function phpWeaponFields() {
  const attack = resolvedAttack.value ?? props.attack;
  const attacker = props.attackerKey;
  if (!attack || !attacker) throw new Error('Нет атаки');
  if (attack.inventoryItemId == null) throw new Error('Нет экземпляра оружия');
  assertAmmunitionSelected();

  const actionRuleCode = resolvedActionRuleCode.value ?? selectedActionRuleCode.value ?? '';

  return {
    attacker: gamePhpCommandService.participantOf(attacker),
    actionRuleCode,
    itemInventoryId: attack.inventoryItemId,
    itemRuleCode: attack.itemRuleCode,
    profileType: attack.profileType,
    profileIndex: attack.profileIndex ?? 0,
    instanceIndex: attack.instanceIndex ?? 0,
    ...(attack.profileType === 'shoot' && ammunitionInventoryId.value !== null
      ? { ammunitionInventoryId: ammunitionInventoryId.value }
      : {}),
  };
}

function phpBattleEnvelope() {
  const battleId = gamePhpBattleContext.battleId;
  if (battleId === null) throw new Error('Бой ещё не известен');

  return {
    gameId: props.gameId,
    battleId,
    idempotencyKey: createRandomId(),
    expectedVersion: gamePhpBattleContext.battleVersion,
  };
}

async function phpStrikeAttack() {
  const defender = opponentKey.value;
  if (!defender) throw new Error('Нет атаки');
  assertAmmunitionSelected();
  const action = resolvedAttackAction.value;
  const attacker = props.attackerKey;
  if (action && action.strikes.length > 1 && attacker) {
    return {
      ...phpBattleEnvelope(),
      attack: {
        attacker: gamePhpCommandService.participantOf(attacker),
        actionRuleCode: resolvedActionRuleCode.value ?? selectedActionRuleCode.value ?? '',
        chosenAmounts: {},
        strikes: action.strikes.map((strike) => ({
          itemInventoryId: strike.profile.inventoryItemId ?? 0,
          itemRuleCode: strike.profile.itemRuleCode,
          profileType: strike.profile.profileType,
          profileIndex: strike.profile.profileIndex ?? 0,
          instanceIndex: strike.profile.instanceIndex ?? 0,
          ...(resolvedAttackAction.value?.actionModifierCodes?.length
            ? { modifiers: [...resolvedAttackAction.value.actionModifierCodes] }
            : {}),
          ...(ammunitionInventoryId.value !== null ? { ammunitionInventoryId: ammunitionInventoryId.value } : {}),
          conditions: phpConditions(),
          ...(distanceOverride.value ? { distanceOverride: true } : {}),
          target: gamePhpCommandService.participantOf(strike.targetKey),
        })),
      },
    };
  }

  return {
    ...phpBattleEnvelope(),
    attack: {
      ...phpWeaponFields(),
      defender: gamePhpCommandService.participantOf(defender),
      conditions: phpConditions(),
      ...(distanceOverride.value ? { distanceOverride: true } : {}),
      chosenAmounts: {},
      ...(resolvedAttackAction.value?.actionModifierCodes?.length
        ? { modifiers: [...resolvedAttackAction.value.actionModifierCodes] }
        : {}),
      ...(effectiveProcessContext.value
        ? {
            processRuleCode: effectiveProcessContext.value.session.processRuleCode,
            processStepCode: effectiveProcessContext.value.stepCode,
          }
        : {}),
    },
  };
}

async function phpDefense() {
  const defender = opponentKey.value;
  if (!defender || !reaction.value) throw new Error('Выберите реакцию');
  const block =
    reaction.value === 'block'
      ? blockProfiles.value.find((item) => item.itemRuleCode === blockItemRuleCode.value)
      : null;
  if (reaction.value === 'block' && !block) throw new Error('Выберите профиль блока');

  return {
    ...phpBattleEnvelope(),
    expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[defender] ?? 1,
    defense: {
      reaction: reaction.value,
      turn: Boolean(flank.value && turn.value && reaction.value !== 'ignore'),
      ...(block ? { blockItemInventoryId: block.inventoryItemId, blockItemProfileIndex: block.profileIndex } : {}),
      ...(reaction.value !== 'ignore' && spendDefenderConcentration.value > 0
        ? { spendConcentration: spendDefenderConcentration.value }
        : {}),
    },
  };
}

async function phpWideStrikeAttack() {
  const targets = phpTargetKeys();
  if (targets.length < 2) throw new Error('Для широкого удара нужны хотя бы две цели');
  assertWideConditions(targets);
  phpWideTargets.value = targets;
  syncWideConditions(targets);

  return {
    ...phpBattleEnvelope(),
    attack: {
      ...phpWeaponFields(),
      targets: targets.map((key) => ({
        ...gamePhpCommandService.participantOf(key),
        conditions: wideConditionsPayload(key),
        ...(wideDistanceOverride.value[key] === true ? { distanceOverride: true } : {}),
      })),
      ...(resolvedAttackAction.value?.actionModifierCodes?.length
        ? { modifiers: [...resolvedAttackAction.value.actionModifierCodes] }
        : {}),
    },
  };
}

function phpBlockFor(key: CombatEntityKey) {
  const profiles = hitRollService.listBlockProfiles(
    versionOf(key),
    props.rules,
    { shieldsOnly: isRanged.value },
    keywords.value,
  );
  const block = profiles.find((item) => item.itemRuleCode === blockItemRuleCode.value) ?? profiles[0];
  if (!block) throw new Error('Выберите профиль блока');

  return { blockItemInventoryId: block.inventoryItemId, blockItemProfileIndex: block.profileIndex };
}

function wideTargetConditionsOf(key: CombatEntityKey): GamePhpStrikeConditions | null {
  const wide = phpWideProjection.value;
  if (!wide) return null;
  const target = wide.targets.find((item) => gameWideDefenseService.targetKey(item) === key);

  return target?.conditions ?? null;
}

function syncPhpWideTargets(): void {
  const wide = phpWideProjection.value;
  if (!wide) {
    phpWideTargets.value = [];
    phpWideChoices.value = [];

    return;
  }
  const keys = phpWideAnswerTargets.value.map((target) => gameWideDefenseService.targetKey(target));
  const changed =
    keys.length !== phpWideTargets.value.length || keys.some((key, index) => key !== phpWideTargets.value[index]);
  phpWideTargets.value = keys;
  if (changed) phpWideChoices.value = [];
  if (!opponentKey.value || !keys.includes(opponentKey.value)) {
    const first = keys[0];
    opponentKey.value = first ?? null;
    reaction.value = null;
    blockItemRuleCode.value = null;
    turn.value = false;
    spendDefenderConcentration.value = 0;
  }
  if (opponentKey.value) applyPhpConditions(wideTargetConditionsOf(opponentKey.value));
}

function takeOverPhpDefense(): void {
  phpOverride.value = true;
  if (phpWideMode.value) syncPhpWideTargets();
}

async function phpWideDefense() {
  const wide = phpWideProjection.value;
  if (!wide) throw new Error('Широкий удар уже закрыт');
  const keys = phpWideTargets.value;
  if (keys.length === 0) throw new Error('Нет цели для ответа');
  if (phpWideChoices.value.length !== keys.length) throw new Error('Не все цели выбрали реакцию');
  const targets = new Map(wide.targets.map((target) => [gameWideDefenseService.targetKey(target), target]));

  return {
    ...phpBattleEnvelope(),
    defense: {
      defenses: keys.map((key, index) => {
        const choice = phpWideChoices.value[index];
        const target = targets.get(key);
        if (!choice || !target) throw new Error('Не все цели выбрали реакцию');
        if (target.type !== 'character' && target.type !== 'npc') throw new Error('Неизвестная цель широкого удара');
        const targetType: GamePhpParticipant['type'] = target.type === 'npc' ? 'npc' : 'character';

        return {
          target: { type: targetType, id: target.id },
          reaction: choice.reaction,
          ...(choice.turn === true ? { turn: true } : {}),
          ...(choice.reaction !== 'ignore' && (choice.spendConcentration ?? 0) > 0
            ? { spendConcentration: choice.spendConcentration }
            : {}),
          expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[key] ?? 1,
          ...(choice.reaction === 'block'
            ? {
                blockItemInventoryId: choice.blockItemInventoryId,
                blockItemProfileIndex: choice.blockItemProfileIndex,
              }
            : {}),
        };
      }),
    },
  };
}

function rememberPhpWideChoice(): boolean {
  const keys = phpWideTargets.value;
  const current = opponentKey.value;
  const index = current ? keys.indexOf(current) : -1;
  const chosen = reaction.value;
  if (!current || index < 0 || !chosen) throw new Error('Выберите реакцию');
  const next = [...phpWideChoices.value];
  next[index] = {
    reaction: chosen,
    ...(chosen !== 'ignore' && turn.value && flank.value ? { turn: true } : {}),
    ...(chosen === 'block' ? phpBlockFor(current) : {}),
    ...(chosen !== 'ignore' && spendDefenderConcentration.value > 0
      ? { spendConcentration: spendDefenderConcentration.value }
      : {}),
  };
  phpWideChoices.value = next;
  spendDefenderConcentration.value = 0;
  const following = keys[index + 1];
  if (!following) return true;
  opponentKey.value = following;
  reaction.value = null;
  blockItemRuleCode.value = null;
  turn.value = false;

  return false;
}

function phpStrikeFromAttack(attack: {
  attacker: GamePhpParticipant;
  defender: GamePhpParticipant;
  actionRuleCode: string;
  itemInventoryId: number;
  itemRuleCode: string;
  profileType: string;
  profileIndex: number;
  conditions?: Record<string, unknown>;
}): GamePhpOpenStrike {
  return {
    attackerKind: attack.attacker.type,
    attackerId: attack.attacker.id,
    defenderKind: attack.defender.type,
    defenderId: attack.defender.id,
    actionRuleCode: attack.actionRuleCode,
    itemInventoryId: attack.itemInventoryId,
    itemRuleCode: attack.itemRuleCode,
    profileType: attack.profileType,
    profileIndex: attack.profileIndex,
    ...(attack.conditions ? { conditions: attack.conditions as GamePhpStrikeConditions } : {}),
  };
}

type PhpSingleAttack = {
  attacker: GamePhpParticipant;
  defender: GamePhpParticipant;
  actionRuleCode: string;
  itemInventoryId: number;
  itemRuleCode: string;
  profileType: string;
  profileIndex: number;
  instanceIndex?: number;
  ammunitionInventoryId?: number;
  conditions?: Record<string, unknown>;
  distanceOverride?: boolean;
  chosenAmounts?: Record<string, unknown>;
  modifiers?: string[];
};

type PhpMultiAttack = {
  attacker: GamePhpParticipant;
  actionRuleCode: string;
  chosenAmounts?: Record<string, unknown>;
  strikes: {
    itemInventoryId: number;
    itemRuleCode: string;
    profileType: string;
    profileIndex: number;
    instanceIndex?: number;
    ammunitionInventoryId?: number;
    conditions?: Record<string, unknown>;
    distanceOverride?: boolean;
    target: GamePhpParticipant;
  }[];
};

function phpStrikeRow(row: {
  itemInventoryId: number;
  itemRuleCode: string;
  profileType: string;
  profileIndex: number;
  instanceIndex?: number;
  ammunitionInventoryId?: number;
  conditions?: Record<string, unknown>;
  distanceOverride?: boolean;
  modifiers?: string[];
  target: GamePhpParticipant;
}) {
  return {
    itemInventoryId: row.itemInventoryId,
    itemRuleCode: row.itemRuleCode,
    profileType: row.profileType,
    profileIndex: row.profileIndex,
    instanceIndex: row.instanceIndex ?? 0,
    ...(row.ammunitionInventoryId !== undefined ? { ammunitionInventoryId: row.ammunitionInventoryId } : {}),
    ...(row.conditions !== undefined ? { conditions: row.conditions } : {}),
    ...(row.distanceOverride === true ? { distanceOverride: true } : {}),
    ...(row.modifiers?.length ? { modifiers: [...row.modifiers] } : {}),
    target: row.target,
  };
}

function phpSingleStrikeEnvelope(attack: {
  attacker: GamePhpParticipant;
  defender: GamePhpParticipant;
  actionRuleCode: string;
  itemInventoryId: number;
  itemRuleCode: string;
  profileType: string;
  profileIndex: number;
  instanceIndex?: number;
  ammunitionInventoryId?: number;
  conditions?: Record<string, unknown>;
  distanceOverride?: boolean;
  chosenAmounts?: Record<string, unknown>;
  modifiers?: string[];
  processRuleCode?: string;
  processStepCode?: string;
  tokenSpend?: number;
  tokenMode?: 'advantage' | 'accuracy';
  maneuverRuleCode?: string;
  spellCast?: GamePhpSpellCastPayload | null;
}) {
  return {
    phase: 'declare' as const,
    kind: 'strike' as const,
    code: attack.actionRuleCode,
    actor: attack.attacker,
    context: {
      strikes: [phpStrikeRow({ ...attack, target: attack.defender })],
      chosenAmounts: attack.chosenAmounts ?? {},
      ...(attack.spellCast ? { spellCast: attack.spellCast } : {}),
      ...(attack.tokenSpend && attack.tokenSpend > 0
        ? { tokenSpend: { amount: attack.tokenSpend, mode: attack.tokenMode ?? 'advantage' } }
        : {}),
      ...(attack.maneuverRuleCode ? { maneuverRuleCode: attack.maneuverRuleCode } : {}),
      ...(attack.processRuleCode
        ? { processRuleCode: attack.processRuleCode, processStepCode: attack.processStepCode }
        : {}),
    },
  };
}

function phpMultiStrikeEnvelope(attack: {
  attacker: GamePhpParticipant;
  actionRuleCode: string;
  chosenAmounts?: Record<string, unknown>;
  strikes: {
    itemInventoryId: number;
    itemRuleCode: string;
    profileType: string;
    profileIndex: number;
    instanceIndex?: number;
    ammunitionInventoryId?: number;
    modifiers?: string[];
    conditions?: Record<string, unknown>;
    target: GamePhpParticipant;
  }[];
}) {
  return {
    phase: 'declare' as const,
    kind: 'strike' as const,
    code: attack.actionRuleCode,
    actor: attack.attacker,
    context: {
      strikes: attack.strikes.map(phpStrikeRow),
      chosenAmounts: attack.chosenAmounts ?? {},
    },
  };
}

function phpWideStrikeEnvelope(attack: {
  attacker: GamePhpParticipant;
  targets: (GamePhpParticipant & { conditions?: Record<string, unknown>; distanceOverride?: boolean })[];
  actionRuleCode: string;
  itemInventoryId: number;
  itemRuleCode: string;
  profileType: string;
  profileIndex: number;
  instanceIndex?: number;
  ammunitionInventoryId?: number;
  modifiers?: string[];
}) {
  return {
    phase: 'declare' as const,
    kind: 'strike' as const,
    code: attack.actionRuleCode,
    actor: attack.attacker,
    context: {
      strikes: wideStrikeRows(attack.targets, {
        itemInventoryId: attack.itemInventoryId,
        itemRuleCode: attack.itemRuleCode,
        profileType: attack.profileType,
        profileIndex: attack.profileIndex,
        instanceIndex: attack.instanceIndex,
        ammunitionInventoryId: attack.ammunitionInventoryId,
        modifiers: attack.modifiers,
      }),
    },
  };
}

function phpOpenStrikeFromMulti(attack: PhpMultiAttack, index: number): GamePhpOpenStrike | null {
  const strike = attack.strikes[index];
  if (!strike) return null;

  return {
    attackerKind: attack.attacker.type,
    attackerId: attack.attacker.id,
    defenderKind: strike.target.type,
    defenderId: strike.target.id,
    actionRuleCode: attack.actionRuleCode,
    itemInventoryId: strike.itemInventoryId,
    itemRuleCode: strike.itemRuleCode,
    profileType: strike.profileType,
    profileIndex: strike.profileIndex,
    ...(strike.conditions ? { conditions: strike.conditions as GamePhpStrikeConditions } : {}),
  };
}

function applyPhpWideResponse(result: GamePhpRunActionResult): void {
  const current = gamePhpBattleContext.openWideStrike;
  if (result.closed === true) {
    gamePhpBattleContext.rememberOpenWideStrike(null);

    return;
  }
  if (!current || !result.strikes) return;
  const reactions = new Map(
    result.strikes.map((row) => [gameWideDefenseService.targetKey(row.target), row.reaction] as const),
  );
  gamePhpBattleContext.rememberOpenWideStrike({
    ...current,
    targets: current.targets.map((target) => {
      const reaction = reactions.get(gameWideDefenseService.targetKey(target));
      if (reaction === null || reaction === undefined) return { ...target, answered: false };

      return { ...target, answered: true, reaction };
    }),
  });
}

/** Запоминает долг удара и его остаток из ответа объявления. */
function rememberPhpDebt(declared: GamePhpRunActionResult): void {
  phpDebt.value = declared.debt === true;
  phpDebtRemaining.value = phpDebt.value && typeof declared.remaining === 'number' ? declared.remaining : 0;
  phpDebtTotal.value = phpDebt.value && typeof declared.total === 'number' ? declared.total : 0;
}

async function submitPhpStrike(): Promise<boolean> {
  const wideAttack = gamePhpCommandService.isWideStrike(resolvedAttackAction.value?.mode, phpTargetKeys());
  if (!phpDeclared.value) {
    if (!wideAttack) {
      const attackBody = await phpStrikeAttack();
      const multi = 'strikes' in attackBody.attack ? attackBody.attack : null;
      const declared = await getGameApi().runAction({
        gameId: attackBody.gameId,
        battleId: attackBody.battleId,
        idempotencyKey: attackBody.idempotencyKey,
        expectedVersion: attackBody.expectedVersion,
        action: multi
          ? phpMultiStrikeEnvelope(multi as PhpMultiAttack)
          : phpSingleStrikeEnvelope({
              ...(attackBody.attack as PhpSingleAttack),
              tokenSpend: spendAttackerConcentration.value,
              tokenMode: useAccuracyToken.value ? 'accuracy' : 'advantage',
              maneuverRuleCode: maneuverAvailable.value ? (maneuverRuleCode.value ?? undefined) : undefined,
              spellCast: props.phpSpellCast,
            }),
      });
      phpDeclared.value = true;
      phpDeclaredStrike.value = multi
        ? phpOpenStrikeFromMulti(multi as PhpMultiAttack, 0)
        : phpStrikeFromAttack(attackBody.attack as PhpSingleAttack);
      phpPendingStrike.value = phpDeclaredStrike.value;
      phpOverride.value = false;
      rememberPhpDebt(declared);
      phpWideChoices.value = [];
      if (declared.debt !== true) gamePhpBattleContext.rememberOpenStrike(phpDeclaredStrike.value);

      return false;
    }
    const wideBody = await phpWideStrikeAttack();
    const declared = await getGameApi().runAction({
      gameId: wideBody.gameId,
      battleId: wideBody.battleId,
      idempotencyKey: wideBody.idempotencyKey,
      expectedVersion: wideBody.expectedVersion,
      action: phpWideStrikeEnvelope(wideBody.attack),
    });
    phpDeclared.value = true;
    phpDeclaredStrike.value = null;
    phpPendingStrike.value = null;
    phpOverride.value = false;
    rememberPhpDebt(declared);
    gamePhpBattleContext.rememberOpenWideStrike(
      declared.debt === true || declared.strikeId === undefined
        ? null
        : {
            id: declared.strikeId,
            attacker: wideBody.attack.attacker,
            actionRuleCode: wideBody.attack.actionRuleCode,
            itemInventoryId: wideBody.attack.itemInventoryId,
            itemRuleCode: wideBody.attack.itemRuleCode,
            profileType: wideBody.attack.profileType,
            profileIndex: wideBody.attack.profileIndex,
            targets: wideBody.attack.targets.map((target) => ({ ...target, answered: false })),
          },
    );
    phpWideProjection.value = gamePhpBattleContext.openWideStrike;
    syncPhpWideTargets();

    return false;
  }
  if (phpWideMode.value) {
    if (!rememberPhpWideChoice()) return false;
    const wideDefense = await phpWideDefense();
    const result = await getGameApi().runAction({
      gameId: wideDefense.gameId,
      battleId: wideDefense.battleId,
      idempotencyKey: wideDefense.idempotencyKey,
      expectedVersion: wideDefense.expectedVersion,
      action: { phase: 'respond', kind: 'strike', context: wideDefense.defense },
    });
    applyPhpWideResponse(result);
    phpWideProjection.value = gamePhpBattleContext.openWideStrike;
    phpWideChoices.value = [];
    syncPhpWideTargets();
    const stillPending = phpWideProjection.value?.targets.some((target) => !target.answered) ?? false;
    if (result.closed === true || !stillPending) {
      phpDeclared.value = false;
      phpWideProjection.value = null;
      phpWideTargets.value = [];
      phpWideChoices.value = [];

      return true;
    }

    return false;
  }
  const defense = await phpDefense();
  const result = await getGameApi().runAction({
    gameId: defense.gameId,
    battleId: defense.battleId,
    idempotencyKey: defense.idempotencyKey,
    expectedVersion: defense.expectedVersion,
    action: {
      phase: 'respond',
      kind: 'strike',
      context: {
        defenses: [{ ...defense.defense, expectedSheetVersion: defense.expectedSheetVersion }],
      },
    },
  });
  if (result.closed !== true) {
    const maneuverPending = (result.awaiting ?? []).some((entry) => entry.kind === 'maneuver_reveal');
    if ((result.awaiting?.length ?? 0) > 0 && phpDeclaredStrike.value) {
      const pending: GamePhpOpenStrike = {
        ...phpDeclaredStrike.value,
        awaiting: result.awaiting,
        ...(result.maneuver ? { maneuver: result.maneuver } : {}),
      };
      phpDeclaredStrike.value = pending;
      phpPendingStrike.value = pending;
      gamePhpBattleContext.rememberOpenStrike(pending);
      emit('strike-refresh');
      if (maneuverPending) {
        // Шаг защиты записан, решение идёт в отдельном окне манёвра.
        reaction.value = null;
        blockItemRuleCode.value = null;

        return true;
      }
    }
    const next = result.strikes?.find((row) => row.reaction === null);
    if (next) {
      const pending: GamePhpOpenStrike = {
        attackerKind: phpDeclaredStrike.value?.attackerKind ?? props.attackerKey?.split(':')[0] ?? 'character',
        attackerId: Number(props.attackerKey?.split(':')[1] ?? 0),
        defenderKind: next.target.type,
        defenderId: next.target.id,
        actionRuleCode: resolvedActionRuleCode.value ?? selectedActionRuleCode.value ?? '',
        itemInventoryId: next.itemInventoryId,
        itemRuleCode: next.itemRuleCode,
        profileType: next.profileType,
        profileIndex: next.profileIndex,
        ...(next.conditions ? { conditions: next.conditions } : {}),
      };
      phpDeclaredStrike.value = pending;
      phpPendingStrike.value = pending;
      gamePhpBattleContext.rememberOpenStrike(pending);
    }
    reaction.value = null;
    blockItemRuleCode.value = null;

    return false;
  }

  gamePhpBattleContext.rememberOpenStrike(null);
  phpDeclared.value = false;
  phpDeclaredStrike.value = null;
  phpPendingStrike.value = null;
  phpOverride.value = false;
  phpWideProjection.value = null;
  phpWideTargets.value = [];
  phpWideChoices.value = [];
  emit('strike-refresh');

  return true;
}

async function continuePhpDebt(): Promise<void> {
  const attacker = props.attackerKey;
  if (!attacker) return;
  busy.value = true;
  error.value = null;
  try {
    const result = await gamePhpCommandService.continueOrAbort(getGameApi(), props.gameId, attacker, false);
    if (result.opened === true) {
      phpDebt.value = false;
      phpDebtRemaining.value = 0;
      phpDebtTotal.value = 0;
      phpDeclared.value = true;
      phpDeclaredStrike.value = phpPendingStrike.value;
      phpOverride.value = false;
      emit('strike-refresh');

      return;
    }
    if (result.refused) {
      error.value = result.refused;

      return;
    }
    phpDebt.value = true;
    if (typeof result.remaining === 'number') phpDebtRemaining.value = result.remaining;
    if (phpDebtRemaining.value <= 0) {
      phpDebt.value = false;
      close();

      return;
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось продолжить';
  } finally {
    busy.value = false;
  }
}

async function abortPhpDebt(): Promise<void> {
  const attacker = props.attackerKey;
  if (!attacker) return;
  busy.value = true;
  error.value = null;
  try {
    await gamePhpCommandService.continueOrAbort(getGameApi(), props.gameId, attacker, true);
    phpDebt.value = false;
    phpDeclared.value = false;
    phpDeclaredStrike.value = null;
    phpPendingStrike.value = null;
    phpOverride.value = false;
    phpWideTargets.value = [];
    phpWideChoices.value = [];
    close();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось отменить долг';
  } finally {
    busy.value = false;
  }
}

async function submit(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    if (gamePhpMode.isEnabled()) {
      const closed = await submitPhpStrike();
      emit('settled');
      if (closed) close();

      return;
    }
    if (!offer.value) {
      if (isPreparationAction.value) {
        await performPreparation();
        emit('settled');
        close();

        return;
      }
      const submittedOffer = await sendOffer();
      emit('offered');
      emit('settled');
      if (submittedOffer.waitingOn === 'covering' || submittedOffer.waitingOn === 'opponent') {
        coveringBlockItemRuleCode.value = coveringBlockProfiles.value[0]?.itemRuleCode ?? null;

        return;
      }
      close();

      return;
    }
    if (myTurn.value) {
      if (isCoveringStep.value) {
        if (advantageDirty.value) {
          await revise();
          emit('settled');

          return;
        }
        await acceptCoverInvite('cover');
        emit('settled');
        coveringBlockItemRuleCode.value = coveringBlockProfiles.value[0]?.itemRuleCode ?? null;
        if (offer.value?.waitingOn === 'covering' || offer.value?.waitingOn === 'opponent') return;
        close();

        return;
      }
      if (advantageDirty.value) {
        await revise();
        emit('settled');
        if (offer.value?.waitingOn === 'covering' || offer.value?.waitingOn === 'opponent') return;
        close();

        return;
      }
      await acceptAndRoll();
      emit('settled');
      if (offer.value?.status === 'pending' || coverChoicePending.value) return;
      close();
    }
  } catch (e) {
    error.value = e instanceof Error ? strikeErrorMessage(e.message) : 'Не удалось запустить попадание';
    if (gamePhpMode.isEnabled()) emit('strike-refresh');
  } finally {
    busy.value = false;
  }
}

async function submitRevise(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await revise();
    emit('settled');
    close();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Не удалось вернуть оферту';
  } finally {
    busy.value = false;
  }
}

const primaryLabel = computed(() => {
  if (isPhpAwaiting.value) return 'Ожидаем защиту';
  if (isPhpDefenseStep.value) return 'Принять и бросить';
  if (!offer.value) return 'На одобрение';
  if (myTurn.value && advantageDirty.value) return 'На одобрение';
  if (myTurn.value && offer.value.waitingOn === 'covering') return 'Прикрыть';
  if (myTurn.value && offer.value.waitingOn === 'initiator' && offer.value.proposal.hit?.reaction === null) {
    return 'Принять';
  }
  if (myTurn.value && offer.value.waitingOn === 'opponent') return 'Принять и бросить';
  if (myTurn.value) return 'Принять и бросить';

  if (offer.value.waitingOn === 'covering') return 'Ждём прикрывающих';

  return offer.value.waitingOn === 'opponent' ? 'Ждём защитника' : 'Ждём атакующего';
});

const hitDialogTitle = computed(() => {
  if (resolvedProfileType.value === 'throw') return 'Бросок';
  if (resolvedProfileType.value === 'shoot') return 'Выстрел';

  return 'Удар';
});

const damageTypeLabel = computed(() => {
  const code = resolvedAttack.value?.damageTypeCode;
  if (!code) return '';

  return DAMAGE_TYPE_FORMS[code]?.genitive ?? findRuleByRef(props.rules, code)?.name ?? code;
});

const strikeUpgradePreviewTargets = computed(() => {
  const keys = uniqueTargetKeys.value.length ? uniqueTargetKeys.value : opponentKey.value ? [opponentKey.value] : [];

  return keys.map((key) => versionOf(key));
});

const strikeUpgradeOptions = computed(() => [
  ...strikeUpgradeService.listApplicableUnion(
    versionOf(resolvedAttackerKey.value)?.abilities ?? [],
    strikeUpgradePreviewTargets.value,
    props.rules,
  ),
  ...maneuverUpgradeOptions.value,
]);

watch(strikeUpgradeOptions, (options) => {
  appliedStrikeUpgradeCodes.value = strikeUpgradeService.pruneSelected(options, appliedStrikeUpgradeCodes.value);
});

const followUpExclude = computed(() =>
  lastStrikeService.excludeForSelect(
    findRuleByRef(props.rules, resolvedSelectedAction.value?.code ?? selectedAction.value?.code ?? null),
    lastStrikeService.snapshotOf(attackerPendingEffects.value),
    resolvedAttackerKey.value,
    [
      ...props.characters.map((membership) => `character:${membership.characterId}`),
      ...props.npcs.map((npc) => `npc:${npc.id}`),
    ],
  ),
);

const canSubmit = computed(() => {
  if (isCompose.value) {
    if (isPreparationAction.value) {
      return resolvedSelectedAction.value !== null && resolvedSelectedAction.value.odCost <= attackerAp.value;
    }
    if (!distanceRepresentable.value) return false;
    if (isRanged.value && !(distanceIpari.value > 0)) return false;
    if (sceneDistanceRefused.value) return false;
    if (isGroupAttack.value && uniqueTargetKeys.value.some((key) => isWideSceneDistanceRefused(key))) return false;
    if (!isGroupAttack.value && distanceRangeMessage.value !== null) return false;

    return (
      opponentKey.value !== null &&
      resolvedSelectedAction.value !== null &&
      // Касание с заклинанием объявляется и при нехватке ОД: сервер спишет
      // доступное и откроет долг, игрок доплатит в свой ход.
      (Boolean(props.phpSpellCast) || resolvedSelectedAction.value.odCost <= attackerAp.value) &&
      lastStrikeService.canFollowUp(
        findRuleByRef(props.rules, resolvedSelectedAction.value.code),
        lastStrikeService.snapshotOf(attackerPendingEffects.value),
        opponentKey.value,
      )
    );
  }
  if (isPhpDefenseStep.value) {
    if (reaction.value === null) return false;
    if (reaction.value === 'block' && !canBlock.value) return false;
    if (reaction.value === 'dodge' && !dodgeAffordable.value) return false;
    if (reaction.value === 'block' && !blockAffordable.value) return false;

    return true;
  }
  if (!myTurn.value) return false;
  if (isDefenderStep.value) {
    if (reaction.value === null) return false;
    if (reaction.value === 'block' && !canBlock.value) return false;
    if (reaction.value === 'dodge' && !dodgeAffordable.value) return false;
    if (reaction.value === 'block' && !blockAffordable.value) return false;

    return true;
  }
  if (isCoveringStep.value) {
    if (advantageDirty.value) return true;
    const actor = offer.value ? actingEntity(offer.value) : null;
    if (!actor || coveringService.cost(props.rules) > remainingAp(actor)) return false;
    if (!coveringBlockItemRuleCode.value) return false;

    return coveringBlockProfiles.value.length > 0;
  }

  return true;
});
</script>

<template>
  <v-dialog
    :model-value="open"
    max-width="480"
    max-height="90vh"
    scrollable
    persistent
    @update:model-value="emit('update:open', $event)"
  >
    <v-card class="hit-dialog">
      <v-card-title class="text-subtitle-1 py-2 px-4 d-flex align-center ga-2">
        <span class="flex-grow-1 text-truncate">
          {{ hitDialogTitle
          }}<template v-if="resolvedAttackAction && resolvedAttackAction.strikes.length > 1">
            оружием «{{ resolvedAttackAction.strikes.map((strike) => strike.profile.itemName).join('» и «') }}»
          </template>
          <template v-else-if="resolvedAttack"> оружием «{{ resolvedAttack.itemName }}»</template>
        </span>
        <v-btn
          v-if="isCompose && !isPreparationAction && strikeUpgradeOptions.length"
          variant="tonal"
          size="small"
          type="button"
          class="flex-shrink-0"
          @click="upgradesOpen = true"
        >
          Улучшения<template v-if="appliedStrikeUpgradeCodes.length">
            ({{ appliedStrikeUpgradeCodes.length }})</template
          >
        </v-btn>
      </v-card-title>
      <v-dialog v-model="upgradesOpen" max-width="560">
        <v-card>
          <v-card-title class="text-body-1">Улучшения удара</v-card-title>
          <v-card-text>
            <HitStrikeUpgradeList v-model="appliedStrikeUpgradeCodes" :options="strikeUpgradeOptions" />
          </v-card-text>
          <v-card-actions>
            <v-spacer />
            <v-btn color="primary" variant="text" @click="upgradesOpen = false">Готово</v-btn>
          </v-card-actions>
        </v-card>
      </v-dialog>
      <v-card-text class="hit-dialog-body px-4 py-2">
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
          <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
          <v-alert v-if="phpDebt" type="info" variant="tonal" density="compact" class="mb-2" data-test="php-debt">
            <div v-if="phpDebtTotal > 0">
              {{ phpSpellCast ? 'Касание объявлено' : 'Удар объявлен' }} в долг ОД: оплачено
              {{ phpDebtTotal - phpDebtRemaining }} из {{ phpDebtTotal }}, осталось {{ phpDebtRemaining }}.
            </div>
            <div v-else>{{ phpSpellCast ? 'Касание объявлено' : 'Удар объявлен' }} в долг ОД.</div>
            <div class="text-caption mt-1">
              Идёт ожидание оплаты: доплатите в свой ход, и эффект разрешится после полной оплаты.
            </div>
          </v-alert>
          <v-alert
            v-if="phpPendingDefense"
            type="warning"
            variant="tonal"
            density="compact"
            class="mb-2"
            data-test="php-pending-defense"
          >
            <div>{{ phpPendingDefenseText }}</div>
            <div class="d-flex flex-wrap align-center ga-2 mt-1">
              <v-btn variant="text" size="small" :disabled="busy" @click="answerPhpPendingStrike">
                {{ phpPendingDefenseIsOwner ? 'Ответить на удар' : 'Показать удар' }}
              </v-btn>
              <v-btn v-if="hasReaction" variant="tonal" size="small" :disabled="busy" @click="requestReaction">
                {{ reactionActionLabel ?? 'Реакции' }}
              </v-btn>
            </div>
          </v-alert>
          <v-select
            v-if="isCompose && !attackAction"
            v-model="selectedActionRuleCode"
            :items="attackSelectItems"
            item-title="title"
            item-value="code"
            density="compact"
            variant="outlined"
            hide-details
            label="Действие атаки"
          />
          <div v-else class="text-body-2">
            <template v-if="resolvedAttackAction?.source.kind === 'process'">
              {{ processStep?.name ?? 'Шаг процесса' }} · {{ resolvedAttackAction.strikes.length }}
              {{
                resolvedAttackAction.reactionMode === 'sequential'
                  ? 'последовательных'
                  : resolvedAttackAction.reactionMode === 'paired'
                    ? 'сдвоенных'
                    : 'одновременных'
              }}
              ударов
            </template>
            <template v-else-if="isGroupAttack">
              {{ selectedAction?.name ?? 'Групповая атака' }} · {{ uniqueTargetKeys.length }} цели
            </template>
            <template v-else>
              {{ phpStrikeActionLabel ?? selectedAction?.name ?? 'Действие атаки' }}
              <template v-if="(resolvedAttackAction?.strikes.length ?? 0) > 1">
                ·
                {{ resolvedAttackAction?.strikes.map((strike) => strike.profile.itemName).join(' и ') }}
              </template>
            </template>
          </div>
          <v-alert v-if="isPhpAwaiting" type="info" variant="tonal" density="compact" class="mt-2 mb-1">
            <div>{{ phpWaitingText }}</div>
            <div class="d-flex flex-wrap align-center ga-2 mt-1">
              <v-btn v-if="canWriteStrike" variant="text" size="small" :disabled="busy" @click="takeOverPhpDefense">
                Взять на себя
              </v-btn>
              <v-btn v-if="hasReaction" variant="tonal" size="small" :disabled="busy" @click="requestReaction">
                {{ reactionActionLabel ?? 'Реакции' }}
              </v-btn>
            </div>
          </v-alert>
          <v-alert v-if="isDefenderStep" type="info" variant="tonal" density="compact" class="mt-2 mb-1">
            Вы отвечаете за защиту цели: <strong>{{ nameOf(opponentKey) }}</strong>
            <div v-if="phpWideCovererNames.length" class="text-caption mt-1">
              Прикрывают: {{ phpWideCovererNames.join(', ') }}.
            </div>
          </v-alert>
          <v-alert v-else-if="offer && isWaiting" type="info" variant="tonal" density="compact" class="mt-2 mb-1">
            Ожидаем одобрения:
            {{
              offer.waitingOnTargets?.length
                ? offer.waitingOnTargets.map((target) => nameOf(target)).join(', ')
                : nameOf(offer.waitingOn === 'opponent' ? offer.opponent : offer.initiator)
            }}
          </v-alert>
          <div v-if="resolvedAttack && !isPreparationAction" class="text-caption text-medium-emphasis mt-1">
            Точность: {{ new DimensionalNumber(resolvedAttack.accuracy).toString() }} · Урон:
            {{ new DimensionalNumber(resolvedAttack.damage).toString() }}
            {{ damageTypeLabel }} · Пробитие: {{ new DimensionalNumber(resolvedAttack.penetration).toString() }} ·
            {{ attackActionCost }} ОД
          </div>
          <div v-if="!isPreparationAction" class="text-caption text-medium-emphasis mt-1">
            {{ attackerHitAdvantageSummary }}
          </div>
          <div v-if="processStrikeBonus > 0" class="text-caption text-success mt-1">
            Доп. успехи процесса: +{{ processStrikeBonus }} (того же размера, что бросок, после правила 6 и 1)
          </div>
          <div v-if="!isPreparationAction && defenderHitAdvantageIsNonZero" class="text-caption text-medium-emphasis">
            {{ defenderHitAdvantageSummary }}
          </div>
          <div class="d-flex align-center ga-2 flex-wrap">
            <DimensionalNumberInput
              v-if="!isPreparationAction && (!isGroupAttack || !isCompose)"
              v-model="distanceDimensional"
              label="Дистанция"
              :min="0"
              class="flex-grow-1"
              :disabled="!isCompose || sceneDistanceLocked"
            />
            <v-chip
              v-if="sceneDistance"
              size="small"
              variant="tonal"
              :color="distanceOverride ? 'info' : 'success'"
              :closable="!distanceOverride && props.canWriteStrike"
              @click:close="enableDistanceOverride"
            >
              {{ sceneDistanceChipLabel }}
            </v-chip>
            <DimensionalNumberInput
              v-if="isRanged && !isPreparationAction"
              v-model="coverDimensional"
              label="Укрытие"
              :min="0"
              class="flex-grow-1"
              :disabled="!canEditCover"
            />
            <div
              v-if="resolvedProfileType === 'shoot' && ammunitionCandidates.length === 0"
              class="text-caption text-error flex-grow-1"
            >
              Нет экипированного боеприпаса
            </div>
            <v-select
              v-if="resolvedProfileType === 'shoot' && ammunitionCandidates.length"
              v-model="ammunitionInventoryId"
              :items="ammunitionCandidates"
              item-title="title"
              item-value="id"
              label="Патрон"
              density="compact"
              hide-details
              min-width="150px"
              class="flex-grow-1"
              :disabled="!isCompose"
            />
            <v-checkbox
              v-if="!isPreparationAction && (!isGroupAttack || !isCompose)"
              v-model="flank"
              label="Фланг"
              density="compact"
              hide-details
              class="hit-check flex-grow-0"
              :disabled="!isCompose"
            />
          </div>
          <div
            v-if="!isPreparationAction && !isGroupAttack && sceneDistanceMessage && !distanceOverride"
            class="text-caption text-error"
          >
            {{ sceneDistanceMessage }}
          </div>
          <div v-if="!isPreparationAction && !isGroupAttack && distanceRangeMessage" class="text-caption text-error">
            {{ distanceRangeMessage }}
          </div>
          <div
            v-else-if="!isPreparationAction && !isGroupAttack && !isRanged"
            class="text-caption text-medium-emphasis"
          >
            Досягаемость: {{ minAttackDistance }}–{{ maxAttackDistance ?? '∞' }} ипари<template
              v-if="attackReachBonus > 0"
            >
              · действие +{{ attackReachBonus }}</template
            >
          </div>
          <div v-if="isGroupAttack && isCompose && !isPreparationAction" class="mt-2">
            <div class="text-caption text-medium-emphasis">Условия по целям</div>
            <div v-for="key in uniqueTargetKeys" :key="key" class="d-flex align-center ga-2 flex-wrap mt-1">
              <span class="text-body-2 flex-grow-1">{{ nameOf(key) }}</span>
              <DimensionalNumberInput
                :model-value="wideDistanceDimensional(key)"
                label="Дистанция"
                :min="0"
                class="flex-grow-1"
                :disabled="isWideDistanceLocked(key)"
                @update:model-value="setWideDistance(key, $event)"
              />
              <v-chip
                v-if="wideSceneDistances[key]"
                size="small"
                variant="tonal"
                :color="wideDistanceOverride[key] ? 'info' : 'success'"
                :closable="!wideDistanceOverride[key] && props.canWriteStrike"
                @click:close="enableWideDistanceOverride(key)"
              >
                {{ wideDistanceChipLabel(key) }}
              </v-chip>
              <v-checkbox
                :model-value="wideConditionsDraft(key).flank"
                label="Фланг"
                density="compact"
                hide-details
                class="hit-check flex-grow-0"
                @update:model-value="setWideFlank(key, $event === true)"
              />
            </div>
            <div v-for="item in wideSceneMessages" :key="`reason-${item.key}`" class="text-caption text-error mt-1">
              {{ nameOf(item.key) }}: {{ item.message }}
            </div>
          </div>
          <div v-if="hasFixedTargets" class="text-body-2">Цели: {{ targetNamesLabel }}</div>
          <div v-if="isGroupAttack" class="text-caption text-medium-emphasis">
            <div v-for="target in targetProposals" :key="target.targetKey">
              {{ nameOf(target.targetKey) }}: {{ reactionLabel(target) }}
            </div>
          </div>
          <CombatEntitySelect
            v-else-if="!isPreparationAction && !hasFixedTargets"
            v-model="opponentKey"
            label="Цель"
            :characters="characters"
            :npcs="npcs"
            :initiative-keys="initiativeKeys"
            :exclude="followUpExclude"
            :disabled="!isCompose"
          />
          <ClampedNumberField
            v-if="isCompose && !isPreparationAction"
            v-model="attackerAdv"
            label="Преим. атака"
            :min="-ROLL_ADV_MAX"
            :max="ROLL_ADV_MAX"
            density="compact"
            hide-details
          />
          <ConcentrationTokenOption
            v-if="isCompose && !isPreparationAction"
            v-model="spendAttackerConcentration"
            :version="versionOf(resolvedAttackerKey)"
            :overlay="overlays.find((item) => item.entityKey === resolvedAttackerKey) ?? null"
            :rules="rules"
            :check-code="hitCheckCode"
          />
          <v-checkbox
            v-if="isCompose && !isPreparationAction && accuracyTokenAvailable && spendAttackerConcentration > 0"
            v-model="useAccuracyToken"
            label="Точность (Расчётливая атака)"
            density="compact"
            hide-details
          />
          <div v-if="offer && myTurn && !isCoveringStep" class="d-flex ga-2">
            <ClampedNumberField
              v-model="attackerAdv"
              label="Преим. атака"
              :min="-ROLL_ADV_MAX"
              :max="ROLL_ADV_MAX"
              density="compact"
              hide-details
            />
            <ClampedNumberField
              v-model="defenderAdv"
              label="Преим. защита"
              :min="-ROLL_ADV_MAX"
              :max="ROLL_ADV_MAX"
              density="compact"
              hide-details
            />
          </div>
          <template v-if="isCoveringStep">
            <div class="text-body-2">
              Прикрыть {{ nameOf(opponentKey) }} от атаки? Это реакция за 2 ОД, без уклонения.
            </div>
            <div class="text-caption text-medium-emphasis">
              Преимущества атакующего: {{ attackerAdv }}. Помехи прикрывающего задайте ниже и при необходимости верните
              на одобрение.
            </div>
            <ClampedNumberField
              v-model="coveringAdv"
              label="Преим. блока"
              :min="-ROLL_ADV_MAX"
              :max="ROLL_ADV_MAX"
              density="compact"
              hide-details
            />
            <v-select
              v-model="coveringBlockItemRuleCode"
              :items="coveringBlockProfiles"
              item-title="itemName"
              item-value="itemRuleCode"
              density="compact"
              variant="outlined"
              hide-details
              label="Блок прикрывающего"
            />
          </template>
          <template v-if="isDefenderStep">
            <ConcentrationTokenOption
              v-model="spendDefenderConcentration"
              :version="versionOf(opponentKey)"
              :overlay="overlays.find((item) => item.entityKey === opponentKey) ?? null"
              :rules="rules"
              :check-code="hitCheckCode"
            />
            <div v-if="acceptedCoverInvites.length" class="text-body-2">
              Вас попытается прикрыть
              {{ acceptedCoverInvites.map((invite) => nameOf(invite.coveringKey)).join(', ') }}
            </div>
            <div v-if="phpCovererNames.length" class="text-body-2">
              Вас прикрывают: {{ phpCovererNames.join(', ') }}. Если их защита преуспеет, удар примут они.
            </div>
            <div class="text-caption text-medium-emphasis">Реакция защиты</div>
            <div v-if="sequentialStrikeCaption" class="text-body-2 mb-1">{{ sequentialStrikeCaption }}</div>
            <p v-if="defenderReactionAbortsCommitted" class="text-warning text-body-2 mb-2">
              Уклон или блок сорвут незавершённое действие, потраченные ОД не вернутся.
            </p>
            <v-btn-toggle
              v-model="reaction"
              density="compact"
              color="primary"
              variant="outlined"
              divided
              class="hit-reaction-toggle"
            >
              <v-btn value="ignore" size="small">Игнор</v-btn>
              <v-btn value="dodge" size="small" :disabled="!dodgeAffordable">
                Уклон · {{ dodgeAction?.odCost ?? 1 }} ОД
              </v-btn>
              <v-btn value="block" size="small" :disabled="!canBlock || !blockAffordable">
                Блок · {{ blockAction?.odCost ?? 2 }} ОД
              </v-btn>
            </v-btn-toggle>
            <v-checkbox
              v-if="flank && reaction !== 'ignore'"
              v-model="turn"
              :label="`Поворот · ${turnAbility.odCost} ОД — снять фланг`"
              density="compact"
              hide-details
              class="hit-check"
              :disabled="!turnAffordable"
            />
            <v-select
              v-if="reaction === 'block'"
              v-model="blockItemRuleCode"
              :items="blockProfiles"
              item-title="itemName"
              item-value="itemRuleCode"
              density="compact"
              variant="outlined"
              hide-details
              label="Профиль блока"
            />
            <DimensionalNumberInput
              v-if="reaction === 'dodge' || reaction === 'block'"
              v-model="defenseEfficiency"
              label="Эффективность защиты"
              :min="CHARACTERISTIC_BASE_RANGE.min"
              :max="CHARACTERISTIC_BASE_RANGE.max"
            />
          </template>
          <v-alert v-if="isWaiting" type="info" variant="tonal" density="compact" class="mb-0">
            Ждём
            {{
              offer?.waitingOn === 'covering'
                ? 'прикрывающих'
                : offer?.waitingOn === 'opponent'
                  ? 'защитника'
                  : 'атакующего'
            }}.
          </v-alert>
          <v-alert v-if="coverChoicePending" type="info" variant="tonal" density="compact" class="mb-0">
            Все прикрытия провалены. Выберите фактическую цель.
          </v-alert>
        </template>
      </v-card-text>
      <v-card-actions class="py-2 px-4 hit-dialog-actions">
        <v-btn v-if="hasReaction" variant="tonal" size="small" :disabled="busy" @click="requestReaction">
          {{ reactionActionLabel ?? 'Реакции' }}
        </v-btn>
        <v-spacer />
        <v-btn variant="text" size="small" :disabled="busy" @click="close">Закрыть</v-btn>
        <template v-if="phpDebt">
          <v-btn variant="text" size="small" :disabled="busy" @click="abortPhpDebt">Отменить долг ОД</v-btn>
          <v-btn color="primary" size="small" :loading="busy" :disabled="attackerAp <= 0" @click="continuePhpDebt">
            Продолжить
          </v-btn>
        </template>
        <v-btn
          v-if="offer && myTurn"
          variant="text"
          size="small"
          :disabled="busy || loadPhase !== 'ready'"
          @click="submitRevise"
          >Вернуть</v-btn
        >
        <v-btn
          v-if="isCoveringStep"
          variant="text"
          size="small"
          :disabled="busy || loadPhase !== 'ready'"
          @click="submitCoverDecline"
        >
          Не прикрывать
        </v-btn>
        <template v-if="coverChoicePending">
          <v-btn
            v-for="choiceKey in coverChoicePending.choiceKeys"
            :key="choiceKey"
            color="primary"
            size="small"
            variant="tonal"
            :loading="busy"
            :disabled="loadPhase !== 'ready'"
            @click="finishCoverChoice(choiceKey)"
          >
            {{ nameOf(choiceKey) }}
          </v-btn>
        </template>
        <v-btn
          v-else-if="!isPhpAwaiting && !phpDebt"
          color="primary"
          size="small"
          :loading="busy"
          :disabled="loadPhase !== 'ready' || !canSubmit"
          @click="submit"
        >
          {{ primaryLabel }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <v-dialog :model-value="saturationOpen" persistent max-width="420">
    <v-card>
      <v-card-title>Динамическое энергонасыщение</v-card-title>
      <v-card-text>
        <div class="text-body-2 mb-2">
          Сейчас: {{ saturationCurrentRating }} РУ, Мощь {{ saturationCurrentPowerLabel }}.
        </div>
        <div class="text-body-2 mb-3">
          Каждый шаг стоит {{ saturationSpec?.rating_per_step ?? 0 }} РУ и увеличивает Мощь заклинания на
          {{ saturationSpec?.power_per_step ?? 0 }}.
        </div>
        <ClampedNumberField
          :model-value="saturationSteps"
          :min="0"
          :max="saturationMaxSteps"
          label="Шаги энергонасыщения"
          density="compact"
          hide-details
          @update:model-value="onSaturationStepsChange"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn color="primary" @click="confirmSaturationSteps">Применить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <SpellArcaneBurstDialog
    :open="burstOpen"
    :characters="characters"
    :npcs="npcs"
    :initiative-keys="initiativeKeys"
    :caster-key="resolvedAttackerKey"
    :caster-name="nameOf(resolvedAttackerKey)"
    @update:open="burstOpen = $event"
    @confirm="resolveBurst"
  />
</template>

<style scoped>
.hit-dialog {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
}
.hit-dialog-body {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-height: 0;
  flex: 1 1 auto;
  overflow-y: auto !important;
}
.hit-dialog-body > * {
  flex: 0 0 auto !important;
}
.hit-dialog-actions {
  flex-wrap: wrap;
  row-gap: 4px;
}
.hit-dialog :deep(.v-card-title),
.hit-dialog :deep(.v-card-actions) {
  flex-shrink: 0;
}
.hit-check {
  margin: 0;
  flex: 0 0 auto;
}
.hit-check :deep(.v-selection-control) {
  min-height: 32px;
}
.hit-reaction-toggle {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.hit-reaction-toggle :deep(.v-btn) {
  border-inline-width: 1px !important;
  border-radius: 4px !important;
  height: 32px !important;
}
</style>
