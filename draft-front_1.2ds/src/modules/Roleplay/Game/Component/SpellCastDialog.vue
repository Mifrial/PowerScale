<script setup lang="ts">
import { computed, inject, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { CharacteristicNumber } from '@/modules/Roleplay/Rule/Value/CharacteristicNumber';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { DistanceValue } from '@/modules/Roleplay/Rule/Dto/Item/DistanceValue';
import type { ChatSpeaker } from '@/modules/Messages/Chat/Dto/ChatSpeaker';
import { ROLL_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Roll/ROLL_ATTACHMENT_TYPE';
import { ATTACK_CALC_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Attack/ATTACK_CALC_ATTACHMENT_TYPE';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import CombatEntitySelect from '@/modules/Roleplay/Game/Component/CombatEntitySelect.vue';
import ConcentrationTokenOption from '@/modules/Roleplay/Game/Component/ConcentrationTokenOption.vue';
import { CONCENTRATION_TOKEN_ASK_INJECT_KEY } from '@/modules/Roleplay/Game/Constant/CONCENTRATION_TOKEN_ASK_INJECT_KEY';
import { combatChatSendService } from '@/modules/Roleplay/Game/Service/Instance/combatChatSendService';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';
import type { GamePhpSpellCastRequest } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastRequest';
import type { GamePhpSpellCastResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastResult';
import { gameSceneEffectBus } from '@/modules/Roleplay/Game/Service/Instance/gameSceneEffectBus';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import type { GamePhpSpellDeviation } from '@/modules/Roleplay/Game/Dto/GamePhpSpellDeviation';
import type { GamePhpSpellCastPayload } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastPayload';
import type { AttackAction } from '@/modules/Roleplay/Game/Dto/AttackAction';
import { resolveLaunchLoad } from '@/modules/Roleplay/Game/Utils/launchLoadState';
import { checkResolutionService, spellDamageService } from '@/modules/Roleplay/Rule/init';
import { spellCastDifficultyService } from '@/modules/Roleplay/Game/Service/Instance/spellCastDifficultyService';
import { spellCastOptionsService } from '@/modules/Roleplay/Game/Service/Instance/spellCastOptionsService';
import { spellTargetAvailabilityService } from '@/modules/Roleplay/Game/Service/Instance/spellTargetAvailabilityService';
import type { SpellTargetKind } from '@/modules/Roleplay/Game/Service/SpellTargetAvailabilityService';
import { spellCastService } from '@/modules/Roleplay/Game/Service/Instance/spellCastService';
import { spellCastExecutionService } from '@/modules/Roleplay/Game/Service/Instance/spellCastExecutionService';
import { attackDamageService } from '@/modules/Roleplay/Game/Service/Instance/attackDamageService';
import { woundInstanceService } from '@/modules/Roleplay/Game/Service/Instance/woundInstanceService';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';
import { combatOverlayService } from '@/modules/Roleplay/Game/Service/Instance/combatOverlayService';
import { concentrationTokenService } from '@/modules/Roleplay/Game/Service/Instance/concentrationTokenService';
import { exhaustionCheckService } from '@/modules/Roleplay/Game/Service/Instance/exhaustionCheckService';
import { injuryCheckService } from '@/modules/Roleplay/Game/Service/Instance/injuryCheckService';
import { injuryPackageService } from '@/modules/Roleplay/Game/Service/Instance/injuryPackageService';
import {
  AttackProfileOption,
  CHARACTERISTIC_BASE_RANGE,
  characterOverviewService,
  characterHandsService,
  keywordExperienceService,
  useAttackFavorites,
} from '@/modules/Roleplay/Character/init';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { ISpatialResolver } from '@/modules/Roleplay/Game/Interface/ISpatialResolver';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';
import { gameSceneSpellAim } from '@/modules/Roleplay/Game/Service/Instance/gameSceneSpellAim';
import { GAME_SPELL_ERROR_MESSAGES } from '@/modules/Roleplay/Game/Constant/Spell/GAME_SPELL_ERROR_MESSAGES';
import { INNATE_HAND_ITEM_CODE } from '@/modules/Roleplay/Character/Constant/Inventory/INNATE_HAND_ITEM_CODE';
import {
  actionOdCost,
  defaultTouchAction,
  findRuleByRef,
  isPushAction,
  listAttackActions,
  turnResourceCode,
} from '@/modules/Roleplay/Game/Utils/combatActions';
import { useCombatChatThread } from '@/modules/Roleplay/Game/Composables/useCombatChatThread';
import { useLastTargetsStore } from '@/modules/Roleplay/Game/Store/lastTargets';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';
import { combatEntitySelectService } from '@/modules/Roleplay/Game/Service/Instance/combatEntitySelectService';
import { useKeywords } from '@/modules/Roleplay/Keyword/init';
import SpellCastSpellRequirementMarks from '@/modules/Roleplay/Game/Component/SpellCastSpellRequirementMarks.vue';
import SpellCastUpgradeList from '@/modules/Roleplay/Game/Component/SpellCastUpgradeList.vue';
import SpellSaturationPanel from '@/modules/Roleplay/Game/Component/SpellSaturationPanel.vue';
import SpellChainHopDialog from '@/modules/Roleplay/Game/Component/SpellChainHopDialog.vue';
import SpellArcaneBurstDialog from '@/modules/Roleplay/Game/Component/SpellArcaneBurstDialog.vue';
import SpellBurstTargetPicker from '@/modules/Roleplay/Game/Component/SpellBurstTargetPicker.vue';
import { spellCastUpgradeService } from '@/modules/Roleplay/Game/Service/Instance/spellCastUpgradeService';
import {
  spellCastInstrumentService,
  type SpellCastInstrumentOption,
} from '@/modules/Roleplay/Game/Service/SpellCastInstrumentService';
import { spellDeviationService } from '@/modules/Roleplay/Game/Service/Instance/spellDeviationService';
import { toBurstTargetRequest } from '@/modules/Roleplay/Game/Utils/spellBurstTargets';
import { electrochargeService } from '@/modules/Roleplay/Game/Service/Instance/electrochargeService';
import { activeSpellService } from '@/modules/Roleplay/Game/Service/Instance/activeSpellService';
import type { ActiveSpell } from '@/modules/Roleplay/Game/Dto/Spell/ActiveSpell';
import type { GamePhpSpellChain } from '@/modules/Roleplay/Game/Dto/GamePhpSpellChain';
import {
  buildAttackCalcPayload,
  formatSpellCastBeginMessage,
  formatSpellCastCheckMessage,
  formatSpellCastOutcomeMessage,
  formatSpellEffectMessage,
  formatSustainBeginMessage,
} from '@/modules/Roleplay/Game/Utils/attackDamageMessage';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { ApplyAttackDamageResult } from '@/modules/Roleplay/Game/Dto/ApplyAttackDamageResult';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { SpellCastLaunchContext } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastLaunchContext';
import type { SpellCastExecutionInput } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastExecutionInput';
import type { SpellCastExecutionResult } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastExecutionResult';
import type { SpellCastRollOutcome } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastRollOutcome';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { SpellBurstTarget } from '@/modules/Roleplay/Game/Dto/Spell/SpellBurstTarget';
import type { SpellDeviationOutcome } from '@/modules/Roleplay/Game/Dto/Spell/SpellDeviationOutcome';
import { ARCANE_DAMAGE_TYPE_CODE } from '@/modules/Roleplay/Game/Constant/Spell/ARCANE_DAMAGE_TYPE_CODE';
import { WOUND_STATE_CODE } from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';

const props = defineProps<{
  open: boolean;
  casterKey?: CombatEntityKey | null;
  activeSpeakerKey: string | null;
  gameId: number;
  chatId: number | null;
  characters: GameCharacterMembership[];
  npcs: GameNpc[];
  rules: Rule[];
  mechanics: Mechanic[];
  canEdit: boolean;
  currentUserId: number | null;
  launchContext?: SpellCastLaunchContext | null;
  /** Тип цели из меню фигуры: окно оставляет только подходящие заклинания. */
  targetKind?: SpellTargetKind | null;
  initiativeKeys?: string[];
  runtimeProjections?: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  ensureRuntimeProjection?: (entityKey: CombatEntityKey) => Promise<void>;
  /** Дистанция и площадь по загруженной сцене. */
  spatialResolver?: ISpatialResolver | null;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  'overlay-changed': [];
  /** Каст завершён; заказ эффекта сцены — чтобы сыграть его после обновления данных. */
  settled: [effects?: GameSceneEffectRequest | null];
  'touch-cast': [payload: { attack: AttackAction; spellCast: GamePhpSpellCastPayload }];
}>();

const sendChat = combatChatSendService.sendCombatChat(props.gameId);
const askTokenSpend = inject(CONCENTRATION_TOKEN_ASK_INJECT_KEY, undefined);
const combatThread = useCombatChatThread(() => props.gameId);
const overlays = ref<GameCombatOverlay[]>([]);
const committedSessions = ref<Record<CombatEntityKey, CommittedActionSession>>({});
const loadPhase = ref<'loading' | 'error' | 'incomplete' | 'ready'>('loading');
const loadError = ref<string | null>(null);
let loadGeneration = 0;
let loadAbort: AbortController | null = null;
const spendConcentration = ref(0);
const spellCode = ref('');
/** Фильтр списка по цели клика: null — показываем все заклинания. */
const spellTargetFilter = ref<SpellTargetKind | null>(null);
const sourceKey = ref('');
const pathCode = ref('');
const appliedUpgradeCodes = ref<string[]>([]);
const selectedInstrumentId = ref<number | null>(null);
const appliedUpgradeValues = ref<Record<string, number>>({});
const appliedUpgradeSources = ref<Record<string, string>>({});
const activeSpells = ref<ActiveSpell[]>([]);
const hopOpen = ref(false);
const hopLastKey = ref<CombatEntityKey | null>(null);
const hopChain = ref<GamePhpSpellChain | null>(null);
let hopWait: ((value: { key: CombatEntityKey; distance: DimensionalNumberValue } | null) => void) | null = null;
const burstOpen = ref(false);
let burstWait: ((value: SpellBurstTarget[]) => void) | null = null;
const usedPower = ref<DimensionalNumberValue | null>(null);
const targetKey = ref<CombatEntityKey | null>(null);
/** Заявленное расстояние до цели при дальнем касте: размерное число, как у удара. */
const castDistance = ref<DimensionalNumberValue | null>({ base: 1, size: 0 });
const parameterPower = ref<DimensionalNumberValue>({ base: 3, size: 0 });
const busy = ref(false);
const error = ref<string | null>(null);
/** Подтверждение сотворения в долг ОД. */
const debtConfirmOpen = ref(false);
const debtAccepted = ref(false);
const debtNeedNow = computed(() => Math.max(0, actionPointCost.value - casterAp.value.base));
const lastSkip = ref(false);
const lastMilk = ref(false);
const lastAutoFail = ref(false);
const saturationSteps = ref(0);
const phpPendingCast = ref<{
  castId: string;
  cast: GamePhpSpellCastResult['cast'];
  saturation: NonNullable<GamePhpSpellCastResult['saturation']> | null;
  deviation: GamePhpSpellDeviation | null;
} | null>(null);
/** Цели взрыва: кастер и отмеченные в диалоге. */
const phpBurstTargets = ref<SpellBurstTarget[]>([]);
const phpSaturationSteps = ref(0);
const phpSaturationSourceName = computed(() => {
  const code = phpPendingCast.value?.saturation?.sourceCode;
  if (!code) return 'Магическое отклонение';

  return findRuleByRef(props.rules, code)?.name ?? code;
});
const pendingSaturation = ref<{
  input: SpellCastExecutionInput;
  cast: SpellCastRollOutcome;
  remainingEffects: PendingActionEffect[];
  effectKey: CombatEntityKey | null;
} | null>(null);
const saturationSpec = computed(() =>
  pendingSaturation.value ? spellCastExecutionService.saturationOf(pendingSaturation.value.input) : null,
);
const saturationMaxSteps = computed(() => {
  const perStep = saturationSpec.value?.rating_per_step ?? 0;
  if (perStep <= 0) return 0;

  return Math.floor((pendingSaturation.value?.cast.roll?.check?.rating ?? 0) / perStep);
});
const saturationRating = computed(() => {
  const perStep = saturationSpec.value?.rating_per_step ?? 0;

  return (pendingSaturation.value?.cast.roll?.check?.rating ?? 0) - saturationSteps.value * perStep;
});
const saturationPowerLabel = computed(() =>
  pendingSaturation.value
    ? DimensionalNumber.from(pendingSaturation.value.input.parameterPower)
        .modify(saturationSteps.value * (saturationSpec.value?.power_per_step ?? 0), CHARACTERISTIC_BASE_RANGE)
        .toString()
    : '—',
);

const showCastOptions = ref(false);
const touchActionCode = ref('');
const touchTargetKey = ref<CombatEntityKey | '' | null>(null);
const touchProfileItem = ref('');
const touchProfileMenu = ref(false);
const attackFavorites = useAttackFavorites();
const lastTargets = useLastTargetsStore();
const { keywords, fetchTags } = useKeywords();

const resolvedCasterKey = computed<CombatEntityKey | null>(() => {
  if (props.casterKey) {
    return props.casterKey;
  }
  const key = props.activeSpeakerKey;

  return key && key !== 'gm' ? (key as CombatEntityKey) : null;
});

/** Кастер и последняя поражённая цель не предлагаются: бить в неё подряд нельзя. */
const excludedHopKeys = computed<string[]>(() => {
  const keys: string[] = [];
  if (resolvedCasterKey.value) keys.push(resolvedCasterKey.value);
  if (hopLastKey.value) keys.push(hopLastKey.value);

  return keys;
});

function runtimeProjectionOf(key: CombatEntityKey): GameRuntimeEntityProjection | null {
  return props.runtimeProjections?.[key] ?? null;
}

function requestRuntimeProjection(key: CombatEntityKey | '' | null): void {
  if (key) void props.ensureRuntimeProjection?.(key);
}

async function ensureSelectedRuntimeProjections(): Promise<void> {
  if (targetKey.value) await props.ensureRuntimeProjection?.(targetKey.value);
  if (touchTargetKey.value) await props.ensureRuntimeProjection?.(touchTargetKey.value);
}

watch(targetKey, requestRuntimeProjection);
watch(touchTargetKey, requestRuntimeProjection);

const casterModel = computed(() => {
  if (!resolvedCasterKey.value) {
    return null;
  }

  return combatCardModelService.combatCardModel(
    resolvedCasterKey.value,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlays.value.find((item) => item.entityKey === resolvedCasterKey.value) ?? null,
    runtimeProjectionOf(resolvedCasterKey.value),
  );
});

const casterVersion = computed(() => casterModel.value?.effectiveVersion ?? null);

/** Радиус взрыва из ответа проверки. */
const phpBurstRadius = computed(() => phpPendingCast.value?.deviation?.burst?.radius ?? 0);

const chargeSustain = computed(() => {
  const context = props.launchContext;
  if (context?.kind !== 'charge_spend') {
    return null;
  }

  return activeSpells.value.find((spell) => spell.id === context.sustainId) ?? null;
});

const chargeSpendCost = computed(() => {
  if (!chargeSustain.value) {
    return undefined;
  }
  const spec = electrochargeService.chargeSpec(chargeSustain.value.spellCode, props.rules);

  return spec?.spend.action_points;
});

const overview = computed(() => {
  const version = casterVersion.value;
  if (!version) {
    return null;
  }

  return characterOverviewService.build(version, props.rules, keywords.value);
});

function defaultTouchActionCode(): string {
  return defaultTouchAction(props.rules, overview.value)?.code ?? '';
}

touchActionCode.value = defaultTouchActionCode();

/** Изученные заклинания листа. */
const ownedSpells = computed(() => spellCastOptionsService.listOwnedSpells(overview.value, props.rules));
/** Записи выбранного источника или носителя. */
const recordedSpells = computed(() =>
  spellCastOptionsService.listRecordedSpells(casterVersion.value, props.rules, sourceKey.value),
);
const recordedByCode = computed(() => new Map(recordedSpells.value.map((spell) => [spell.ruleCode, spell])));
const ownedSpellCodes = computed(() => new Set(ownedSpells.value.map((spell) => spell.ruleCode)));

const allSpells = computed(() => {
  // Список не сужается при смене пути: запись в предмете не должна прятать
  // изученные заклинания — иначе выбранное «Магическое укрепление» оставляет
  // в списке только записи и вернуться к остальным можно лишь переоткрытием.
  const list = [
    ...ownedSpells.value,
    ...recordedSpells.value.filter((spell) => !ownedSpellCodes.value.has(spell.ruleCode)),
  ];
  const sustain = chargeSustain.value;
  const spec = sustain ? electrochargeService.chargeSpec(sustain.spellCode, props.rules) : null;
  if (!sustain || !spec) {
    return list;
  }

  return electrochargeService.filterCastOptions(
    list,
    props.rules,
    keywords.value,
    electrochargeService.turnApMax(overview.value, props.rules),
    spec,
  );
});
/**
 * Заклинания под цель клика.
 *
 * Фильтр нужен только для удобства: крестик рядом с полем снимает его и
 * возвращает полный список. Без фильтра видны все заклинания листа.
 */
const spells = computed(() => {
  const filter = spellTargetFilter.value;
  if (filter === null) return allSpells.value;

  return allSpells.value.filter(
    (spell) =>
      spellTargetAvailabilityService.targetKindOf(props.rules.find((rule) => rule.code === spell.ruleCode)) === filter,
  );
});
/** Подпись активного фильтра: объясняет, почему список короче. */
const spellTargetFilterLabel = computed(() => {
  if (spellTargetFilter.value === 'self') return 'На себя';
  if (spellTargetFilter.value === 'entity') return 'По цели';

  return '';
});

function clearSpellTargetFilter(): void {
  spellTargetFilter.value = null;
}
const sources = computed(() => spellCastOptionsService.listSources(casterVersion.value, props.rules, keywords.value));
const paths = computed(() => spellCastOptionsService.listPaths(casterVersion.value, props.rules));
const selectedPath = computed(() => paths.value.find((path) => path.pathCode === pathCode.value) ?? null);
/** Путь, который кастует записи предметов: «Простейшее волшебство». */
const recordedPathCode = computed(() => paths.value.find((path) => path.recordedCasting)?.pathCode ?? null);

function recordCarrierName(key: string): string | null {
  const [kind, raw = ''] = key.split(':', 2);
  if (kind !== 'inventory' || Number(raw) <= 0) return null;
  const item = (casterVersion.value?.inventory ?? []).find((row) => row.id === Number(raw));
  if (!item?.ruleCode) return null;

  return props.rules.find((rule) => rule.code === item.ruleCode)?.name ?? item.ruleCode;
}
const spellItems = computed(() =>
  spells.value.map((spell) => {
    const currentOverview = overview.value;
    const recorded = recordedByCode.value.get(spell.ruleCode);
    const owned = ownedSpellCodes.value.has(spell.ruleCode);
    // Изученное заклинание под путём записей кастуется только из записи носителя.
    // Запись без изучения всегда идёт из носителя и сама переключает путь.
    const recordSourceKey = owned
      ? selectedPath.value?.recordedCasting
        ? recorded?.recordSourceKey
        : undefined
      : spell.recordSourceKey;
    const availableOnCurrentPath =
      currentOverview !== null &&
      !recordSourceKey &&
      !selectedPath.value?.recordedCasting &&
      spellCastExecutionService.isSpellAvailableForUse({
        spellCode: spell.ruleCode,
        pathCode: pathCode.value || null,
        casterOverview: currentOverview,
        casterAbilities: casterVersion.value?.abilities ?? [],
        rules: props.rules,
      });

    return {
      ...spell,
      recordSourceKey,
      name: recordSourceKey ? `${spell.name} · ${recordCarrierName(recordSourceKey) ?? 'запись'}` : spell.name,
      powerLabel: spellCastDifficultyService.formatSpellRequirement(spell.requiredPower),
      controlLabel: spellCastDifficultyService.formatSpellRequirement(spell.requiredControl),
      disabled: !currentOverview || (!recordSourceKey && !availableOnCurrentPath && !spell.recordSourceKey),
    };
  }),
);
const sourceItems = computed(() =>
  sources.value.map((source) => ({
    value: source.key,
    title: source.name,
    disabled:
      resolvedCasterKey.value != null &&
      activeSpellService.isSourceOccupied(activeSpells.value, resolvedCasterKey.value, source.key),
  })),
);
const pathItems = computed(() => paths.value.map((path) => ({ value: path.pathCode, title: path.name })));
const selectedSpell = computed(() => props.rules.find((rule) => rule.code === spellCode.value));
const selectedSpellOption = computed(
  () => spellItems.value.find((spell) => spell.ruleCode === spellCode.value) ?? null,
);
/** Предмет-носитель выбранной записи; null — обычное изученное заклинание. */
const selectedRecordSourceKey = computed(() => selectedSpellOption.value?.recordSourceKey ?? null);
const spellSpec = computed(() => spellCastDifficultyService.asSpellAbilitySpec(selectedSpell.value));
/** Каст создаст активное волшебство: длительность поддерживаемая. */
const castCreatesActiveSpell = computed(() => spellSpec.value?.spell?.duration?.type === 'sustained');
/** Предел активных волшебств выбранного пути уже исчерпан. */
const activeLimitReached = computed(() => {
  const limit = selectedPath.value?.activeSpellLimit ?? null;
  if (limit === null || !resolvedCasterKey.value) return false;

  return activeSpellService.isCasterLimitReached(activeSpells.value, resolvedCasterKey.value, limit);
});
const activeLimitMessage = computed(
  () =>
    `Путь «${selectedPath.value?.name ?? pathCode.value}» держит не больше ${selectedPath.value?.activeSpellLimit ?? 0} активных волшебств`,
);
const spellAvailable = computed(() => {
  if (!overview.value || !spellCode.value) return false;
  if (selectedPath.value?.recordedCasting) return Boolean(selectedRecordSourceKey.value);

  return spellCastExecutionService.isSpellAvailableForUse({
    spellCode: spellCode.value,
    pathCode: pathCode.value || null,
    casterOverview: overview.value,
    casterAbilities: casterVersion.value?.abilities ?? [],
    rules: props.rules,
  });
});
/** Почему кнопка «Сотворить» недоступна: без выбранного заклинания это не про характеристику. */
const spellUnavailableReason = computed(() => {
  if (!spellCode.value) return 'Нет доступных заклинаний: проверьте путь волшебства и записи источника';
  if (spellAvailable.value) return null;
  if (selectedPath.value?.recordedCasting) {
    return 'Заклинание не записано в носителе: выберите запись источника';
  }

  return 'Заклинание недоступно: путь не открыт или не хватает характеристик';
});
const requiredHands = computed(() => characterHandsService.getRequiredHands(spellSpec.value?.action_components));
const freeHands = computed(() =>
  characterHandsService.getRemainingHands(casterVersion.value?.inventory ?? [], props.rules),
);
const handsAvailable = computed(() => freeHands.value >= requiredHands.value);
const needsTouchAttack = computed(() => spellSpec.value?.hit_resolution?.type === 'attack' && !rangeSelected.value);
const spellTargeting = computed(() => {
  const targeting = spellSpec.value?.spell.targeting;
  if (targeting) {
    return targeting;
  }

  return spellSpec.value?.hit_resolution?.type === 'auto' ? 'entity' : 'none';
});
const needsSpellTarget = computed(() => spellTargeting.value === 'entity' || rangeSelected.value);
const isAreaSpell = computed(() => spellTargeting.value === 'area');
const targetsSelf = computed(() => spellTargeting.value === 'self');
/** Цель выбрана в автокомплите; «Без цели» оставляет поле пустым. */
const hasTarget = computed(() => targetKey.value !== null);
const areaTargetKeys = ref<CombatEntityKey[]>([]);
const touchActions = computed(() =>
  listAttackActions(props.rules, overview.value, 'strike', keywords.value)
    .filter((action) => !isPushAction(findRuleByRef(props.rules, action.code)))
    .map((action) => ({
      value: action.code,
      title: `${action.name} (${action.odCost} ОД)`,
    })),
);
const strikeProfiles = computed(() =>
  (overview.value?.attacks ?? []).filter((attack) => attack.profileType === 'strike'),
);
const strikeProfileItems = computed(() =>
  strikeProfiles.value.map((attack, index) => ({
    value: `${attack.itemRuleCode}:${attack.profileIndex ?? 0}:${index}`,
    title: `${attack.itemName} · ${attack.accuracyLabel}`,
    attack,
  })),
);
const selectedTouchProfile = computed(() => {
  const index = strikeProfileItems.value.findIndex((item) => item.value === touchProfileItem.value);

  return index >= 0 ? strikeProfileItems.value[index].attack : (strikeProfiles.value[0] ?? null);
});
const selectedTouchProfileLabel = computed(() =>
  selectedTouchProfile.value
    ? `${selectedTouchProfile.value.itemName} · ${selectedTouchProfile.value.profileTypeLabel} · Дистанция ${selectedTouchProfile.value.distanceLabel}`
    : 'Выберите оружие касания',
);
const hasFreeHandProfile = computed(() =>
  strikeProfiles.value.some((profile) => profile.itemRuleCode === INNATE_HAND_ITEM_CODE),
);

/** Профиль касания: последний использованный, иначе первый доступный. */
function defaultTouchProfileValue(): string {
  const caster = resolvedCasterKey.value;
  const favorite = caster ? attackFavorites.favoriteOf(caster) : null;
  const matched = favorite
    ? strikeProfileItems.value.find(
        (item) =>
          item.attack.itemRuleCode === favorite.itemRuleCode &&
          (item.attack.profileIndex ?? 0) === favorite.profileIndex,
      )
    : undefined;

  return matched?.value ?? strikeProfileItems.value[0]?.value ?? '';
}

function rememberTouchProfile(attack: AttackOverview): void {
  const caster = resolvedCasterKey.value;
  if (!caster) return;
  attackFavorites.setFavorite(caster, {
    itemRuleCode: attack.itemRuleCode,
    profileType: attack.profileType,
    profileIndex: attack.profileIndex ?? 0,
  });
}

function selectTouchProfile(attack: AttackOverview): void {
  const item = strikeProfileItems.value.find((entry) => entry.attack === attack);
  if (item) touchProfileItem.value = item.value;
  rememberTouchProfile(attack);
  touchProfileMenu.value = false;
}

const targetOptionKeys = computed(() => {
  const exclude = resolvedCasterKey.value ? [resolvedCasterKey.value] : [];

  return combatEntitySelectService
    .items({
      characters: props.characters,
      npcs: props.npcs,
      initiativeKeys: props.initiativeKeys ?? [],
      exclude,
      participantsOnly: true,
    })
    .map((item) => item.value)
    .filter(
      (value): value is CombatEntityKey =>
        typeof value === 'string' && (value.startsWith('npc:') || value.startsWith('character:')),
    );
});

/** Плоский список целей площади: без разделителей и без кастера. */
const spellTargetOptions = computed(() => {
  const exclude = resolvedCasterKey.value ? [resolvedCasterKey.value] : [];

  return combatEntitySelectService
    .items({
      characters: props.characters,
      npcs: props.npcs,
      initiativeKeys: props.initiativeKeys ?? [],
      exclude,
      participantsOnly: true,
    })
    .filter(
      (item): item is { title: string; value: CombatEntityKey } =>
        typeof item.value === 'string' && (item.value.startsWith('npc:') || item.value.startsWith('character:')),
    );
});

function rememberedTarget(): CombatEntityKey | null {
  const caster = resolvedCasterKey.value;
  if (!caster) return null;
  const target = lastTargets.targetOf(props.gameId, caster);

  return target && targetOptionKeys.value.includes(target) ? target : null;
}

function rememberTarget(value: CombatEntityKey | string | null): void {
  const caster = resolvedCasterKey.value;
  if (!caster) return;
  const target = value === null || value === '' ? null : (value as CombatEntityKey);
  lastTargets.setTarget(props.gameId, caster, target);
}

function onSpellTargetChange(value: CombatEntityKey | string | null): void {
  targetKey.value = value === null || value === '' ? null : (value as CombatEntityKey);
  rememberTarget(value);
}

function onTouchTargetChange(value: CombatEntityKey | string | null): void {
  touchTargetKey.value = value === null || value === '' ? '' : (value as CombatEntityKey);
  rememberTarget(value);
}
const pendingSpellEffects = ref<PendingActionEffect[]>([]);
const actionPointCost = computed(() =>
  spellCastExecutionService.actionPointCost({
    spellCode: spellCode.value,
    casterOverview: overview.value ?? undefined,
    touchActionCode: needsTouchAttack.value ? touchActionCode.value : null,
    rules: props.rules,
    casterAbilities: casterVersion.value?.abilities ?? [],
    pathCode: pathCode.value || null,
    appliedUpgradeCodes: appliedUpgradeCodes.value,
    instrumentActionPoints: instrumentActionPoints.value,
    chargeSpendCost: chargeSpendCost.value,
  }),
);
/** Улучшения, записанные в носителе под выбранное заклинание (путь записей). */
const recordedUpgradeCodes = computed<string[]>(() => {
  if (selectedPath.value?.recordedCasting !== true) return [];
  const key = selectedRecordSourceKey.value;
  if (!key) return [];
  const [kind, raw = ''] = key.split(':', 2);
  if (kind !== 'inventory' || Number(raw) <= 0) return [];
  const row = (casterVersion.value?.inventory ?? []).find((item) => item.id === Number(raw));
  const entries = row?.payload?.recorded_spells;
  if (!Array.isArray(entries)) return [];
  const entry = entries.find(
    (item) => item && typeof item === 'object' && (item as { ruleCode?: string }).ruleCode === spellCode.value,
  );
  const upgrades = entry && typeof entry === 'object' ? (entry as { upgrades?: unknown }).upgrades : null;

  return Array.isArray(upgrades) ? upgrades.filter((code): code is string => typeof code === 'string') : [];
});
const upgradeOptions = computed(() => {
  if (selectedPath.value?.recordedCasting === true) {
    return gamePhpMode.isEnabled()
      ? spellCastUpgradeService.listRuntimeRecorded(
          recordedUpgradeCodes.value,
          spellCode.value,
          props.rules,
          keywords.value,
        )
      : spellCastUpgradeService.listRecorded(recordedUpgradeCodes.value, spellCode.value, props.rules, keywords.value);
  }

  return gamePhpMode.isEnabled()
    ? spellCastUpgradeService.listRuntimeApplicable(
        casterVersion.value?.abilities ?? [],
        pathCode.value || null,
        spellCode.value,
        props.rules,
        keywords.value,
      )
    : spellCastUpgradeService.listApplicable(
        casterVersion.value?.abilities ?? [],
        pathCode.value || null,
        spellCode.value,
        props.rules,
        keywords.value,
      );
});
const selectedUpgradeOptions = computed(() =>
  spellCastUpgradeService.selectedOf(upgradeOptions.value, appliedUpgradeCodes.value),
);
function hasUpgradeEffect(option: { upgrade: { effects: { type: string }[] } }, type: string): boolean {
  return option.upgrade.effects.some((effect) => effect.type === type);
}

const instrumentOptions = computed<SpellCastInstrumentOption[]>(() =>
  spellCastInstrumentService.list(casterVersion.value, props.rules, keywords.value),
);
const selectedInstrument = computed(() =>
  spellCastInstrumentService.selected(instrumentOptions.value, selectedInstrumentId.value),
);
const instrumentAdvantageModifiers = computed(() =>
  spellCastInstrumentService.advantageModifiers(selectedInstrument.value),
);
const instrumentActionPoints = computed(() => spellCastInstrumentService.actionPointDelta(selectedInstrument.value));
const instrumentPenetration = computed(() =>
  spellCastInstrumentService.resistancePenetration(selectedInstrument.value),
);
const instrumentItems = computed(() => [
  { title: 'Без инструмента', value: null },
  ...instrumentOptions.value.map((option) => ({
    title: `${option.name} — ${spellCastInstrumentService.label(option)}`,
    value: option.inventoryId,
  })),
]);
const rangeSelected = computed(() => spellCastUpgradeService.hasRange(selectedUpgradeOptions.value));
/** Дистанция до цели по сцене: null — сцена дистанцией не владеет. */
const sceneSpellDistance = computed(() => {
  const caster = resolvedCasterKey.value;
  const target = targetKey.value;
  if (!caster || !target) return null;

  return props.spatialResolver?.resolveSpellDistance?.(caster, target) ?? null;
});
const sceneSpellDistanceValue = computed(() => sceneSpellDistance.value?.distance?.ipari ?? null);
const sceneSpellDistanceMessage = computed(() => {
  const reason = sceneSpellDistance.value?.reason;

  return reason ? GAME_SPELL_ERROR_MESSAGES[reason] : null;
});
const sceneSpellDistanceLocked = computed(() => sceneSpellDistance.value !== null);
/** Текущий бой идёт в проверяемой сцене: ручные дистанции скрыты. */
const spellSceneActive = computed(() => props.spatialResolver?.isSpellSceneActive?.() ?? false);
const effectiveCastDistance = computed(() => sceneSpellDistanceValue.value ?? castDistance.value);
const sceneUnits = new SceneUnits();
const sceneSpellDistanceLabel = computed(() =>
  sceneSpellDistanceValue.value ? sceneUnits.formatDecimal(sceneSpellDistanceValue.value) : '',
);
const spellDamageSpec = computed(() => spellSpec.value?.spell.damage ?? null);
const spellHasFalloff = computed(() => Boolean(spellDamageSpec.value?.falloff));
const falloffRuleLabel = computed(() => {
  const falloff = spellDamageSpec.value?.falloff;
  if (!falloff) return '';

  const min = DimensionalNumber.from(falloff.min).toString();

  return `Снижение: −${falloff.size_per_extra_ipari} размер за каждый ипари сверх ${falloff.free_ipari}; минимум ${min}.`;
});
const spellExperience = computed(() => {
  const damage = spellDamageSpec.value;
  if (!damage) return 0;

  return keywordExperienceService.experienceOf(
    damage.experience_keyword_code,
    casterVersion.value?.abilities ?? [],
    props.rules,
    keywords.value,
    (ability, _rule, priced) => keywordExperienceService.zoneLadderCost(ability, priced),
  );
});
/** Предпросмотр урона с falloff до отправки каста. */
const damagePreview = computed(() => {
  const damage = spellDamageSpec.value;
  const power = usedPower.value;
  if (!damage || !power) return null;

  const modify = spellDamageService.modifyForExperience(damage, spellExperience.value);
  const amount = spellDamageService.amountFromPower(power, modify);
  const falloff = damage.falloff;
  if (!falloff) {
    return { base: amount, result: amount, distance: null as DimensionalNumberValue | null };
  }

  const distance = effectiveCastDistance.value;
  const result = distance ? spellDamageService.applyFalloff(amount, distance, falloff) : amount;

  return { base: amount, result, distance };
});
const damagePreviewDistance = computed(() =>
  damagePreview.value?.distance ? sceneUnits.formatDecimal(damagePreview.value.distance) : '',
);
const damagePreviewLabel = computed(() => {
  const previewDamage = damagePreview.value;
  const falloff = spellDamageSpec.value?.falloff;
  if (!previewDamage || !falloff) return '';
  if (previewDamage.result === null) {
    return `Урон не будет нанесён: дистанция ${damagePreviewDistance.value} ипари, минимум ${DimensionalNumber.from(falloff.min).toString()}.`;
  }
  const reduced = DimensionalNumber.from(previewDamage.result).toString();
  const base = DimensionalNumber.from(previewDamage.base).toString();
  const same = DimensionalNumber.from(previewDamage.result).compare(DimensionalNumber.from(previewDamage.base)) === 0;

  return same
    ? `Урон: ${reduced} (дистанция ${damagePreviewDistance.value} ипари, без снижения).`
    : `Урон: ${reduced} (без falloff ${base}, дистанция ${damagePreviewDistance.value} ипари).`;
});
const requiredPowerDelta = computed(() =>
  spellCastUpgradeService.requiredPowerDelta(selectedUpgradeOptions.value, appliedUpgradeValues.value),
);
const requiredControlDelta = computed(() => spellCastUpgradeService.requiredControlDelta(selectedUpgradeOptions.value));
/** Максимальная дальность выбранного улучшения; null — дальности нет. */
const rangeLimit = computed(() =>
  spellCastUpgradeService.rangeLimit(selectedUpgradeOptions.value, appliedUpgradeValues.value),
);
/** Точное расстояние до цели: база × 2^размер без округления. */
function exactDistance(value: DimensionalNumberValue | null | undefined): number | null {
  return value === null || value === undefined ? null : value.base * 2 ** value.size;
}
const castDistanceExact = computed(() => exactDistance(effectiveCastDistance.value) ?? 0);
const rangeOutOfLimit = computed(() => rangeLimit.value !== null && castDistanceExact.value > rangeLimit.value);
/** Заявка несёт размерную дистанцию: `{ type: 'ipari', value: { base, size } }`. */
const distanceProposal = computed<DistanceValue | null>(() =>
  effectiveCastDistance.value === null
    ? null
    : { type: 'ipari', value: { type: 'literal', value: effectiveCastDistance.value } },
);
const resistancePenetration = computed(
  () =>
    spellCastUpgradeService.resistancePenetration(selectedUpgradeOptions.value, appliedUpgradeValues.value) +
    instrumentPenetration.value,
);
const casterAp = computed(() => {
  if (!overview.value) {
    return { base: 0, size: 0 };
  }

  return attackDamageService.actionPointsResource(overview.value, props.rules)?.current ?? { base: 0, size: 0 };
});
/** Источник-хранилище выбранного источника: у него есть мана и цена каста. */
const selectedStorage = computed(() => spellCastOptionsService.storageOf(casterVersion.value, sourceKey.value));
const turnApMax = computed(() => electrochargeService.turnApMax(overview.value, props.rules));
/** Строки маны для заёма: кожа, кристалл и другие накопители. */
const borrowSources = computed(() => {
  const rows = casterVersion.value?.items ?? [];

  return rows
    .filter((row) => row.mana > 0)
    .map((row) => {
      const name = props.rules.find((rule) => rule.code === row.ruleCode)?.name ?? row.ruleCode;

      return {
        key: `inventory:${row.inventoryId}`,
        label: `${name} · ${row.mana}/${row.manaMax}`,
        mana: row.mana,
      };
    });
});
/** Ходы каста: заём стоит мощь × x × ходы. */
const borrowTurns = computed(() =>
  actionPointCost.value > 0 && turnApMax.value > 0 ? Math.ceil(actionPointCost.value / turnApMax.value) : 0,
);
const borrowPowerUnits = computed(() => (usedPower.value ? DimensionalNumber.from(usedPower.value).toNumber() : 0));
/** Максимум шагов заёма с выбранного источника. */
const borrowMaxValues = computed<Record<string, number>>(() => {
  const max: Record<string, number> = {};
  const costPerStep = borrowPowerUnits.value * borrowTurns.value;
  for (const option of upgradeOptions.value) {
    if (!hasUpgradeEffect(option, 'resource_spend')) continue;
    const key = appliedUpgradeSources.value[option.ruleCode] ?? borrowSources.value[0]?.key ?? '';
    const source = borrowSources.value.find((row) => row.key === key);
    max[option.ruleCode] = source && costPerStep > 0 ? Math.floor(source.mana / costPerStep) : 0;
  }

  return max;
});
const borrowPowerDelta = computed(() =>
  spellCastUpgradeService.usedPowerDelta(selectedUpgradeOptions.value, appliedUpgradeValues.value),
);
const availableControlDelta = computed(() =>
  spellCastUpgradeService.availableControlDelta(selectedUpgradeOptions.value, appliedUpgradeValues.value),
);
const borrowManaCost = computed(() =>
  selectedUpgradeOptions.value.reduce(
    (sum, option) =>
      hasUpgradeEffect(option, 'resource_spend')
        ? sum +
          spellCastUpgradeService.borrowCost(
            usedPower.value,
            Math.max(0, Math.floor(appliedUpgradeValues.value[option.ruleCode] ?? 1)),
            actionPointCost.value,
            turnApMax.value,
          )
        : sum,
    0,
  ),
);
/** Что даст улучшение и сколько маны спишет: подсказка под строкой выбора. */
const upgradeHints = computed<Record<string, string>>(() => {
  const hints: Record<string, string> = {};
  for (const option of upgradeOptions.value) {
    const steps = Math.max(0, Math.floor(appliedUpgradeValues.value[option.ruleCode] ?? 1));
    const effect = spellCastUpgradeService.effectLabel(option, steps);
    let hint = effect;
    if (hasUpgradeEffect(option, 'resource_spend')) {
      const sourceKey = appliedUpgradeSources.value[option.ruleCode] ?? borrowSources.value[0]?.key ?? '';
      const source = borrowSources.value.find((row) => row.key === sourceKey);
      const cost = spellCastUpgradeService.borrowCost(usedPower.value, steps, actionPointCost.value, turnApMax.value);
      const price =
        steps === 0
          ? 'Шагов нет.'
          : cost > 0
            ? `Цена: ${cost / steps} маны за шаг, всего ${cost}${
                source ? ` из ${source.mana}, останется ${Math.max(0, source.mana - cost)}` : ''
              }.`
            : 'Цена недоступна: нужны ОД и лимит хода.';
      hint = [effect, price].filter(Boolean).join('. ');
    }
    if (hint) hints[option.ruleCode] = hint;
  }

  return hints;
});
/**
 * Цена каста в мане: мощь × ceil(Создание в ОД / лимит ОД хода).
 * Каст через электрозаряд ману не тратит: сила уже оплачена поддержанием Генератора.
 */
const manaCost = computed(() =>
  selectedStorage.value && !chargeSustain.value
    ? spellCastOptionsService.manaCostOf(usedPower.value, actionPointCost.value, turnApMax.value)
    : 0,
);
const manaShortage = computed(
  () => !chargeSustain.value && selectedStorage.value !== null && manaCost.value > selectedStorage.value.mana,
);
const powerIsParameter = computed(() =>
  Boolean(spellSpec.value && 'type' in spellSpec.value.spell.power && spellSpec.value.spell.power.type === 'parameter'),
);

const entityItems = computed(() => {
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

const availableControl = computed(() => {
  // Путь без Контроля сравнивает требуемый контроль сам с собой: ни дефицита, ни преимущества.
  if (selectedPath.value?.noControl) {
    const required = spellSpec.value?.spell.control;

    return required ? spellCastDifficultyService.resolveSpellValue(required, parameterValues.value) : null;
  }

  return spellCastOptionsService.defaultControl(overview.value, selectedPath.value?.controlCharacteristicCode ?? null);
});
const casterMaxPower = computed(() =>
  spellCastOptionsService.sourceCapOf(
    casterVersion.value,
    overview.value,
    props.rules,
    keywords.value,
    sourceKey.value,
    selectedPath.value?.powerCharacteristicCode ?? null,
  ),
);
const powerStatName = computed(() => {
  const code = selectedPath.value?.powerCharacteristicCode;
  if (!code) return 'Мощь';

  return (
    overview.value?.characteristics.find((entry) => entry.ruleCode === code)?.name ??
    props.rules.find((rule) => rule.code === code && rule.type === 'characteristic')?.name ??
    'Мощь'
  );
});
const controlStatName = computed(() => {
  const code = selectedPath.value?.controlCharacteristicCode;
  if (!code) return 'Контроль';

  return overview.value?.characteristics.find((entry) => entry.ruleCode === code)?.name ?? 'Контроль';
});
const effectiveUsedPower = computed(() =>
  usedPower.value ? CharacteristicNumber.from(usedPower.value).modifyWith(borrowPowerDelta.value).value : null,
);
const effectiveAvailableControl = computed(() =>
  availableControl.value
    ? CharacteristicNumber.from(availableControl.value).modifyWith(availableControlDelta.value).value
    : null,
);
const usedPowerLabel = computed(() => {
  if (!usedPower.value) return '—';

  const base = DimensionalNumber.from(usedPower.value).toString();
  if (!borrowPowerDelta.value || !effectiveUsedPower.value) return base;

  return `${base} → ${DimensionalNumber.from(effectiveUsedPower.value).toString()}`;
});
const fixedSpellPower = computed(() => {
  if (!spellSpec.value || powerIsParameter.value) {
    return null;
  }

  return spellCastDifficultyService.resolveSpellValue(spellSpec.value.spell.power, {});
});
const fixedSpellPowerLabel = computed(() =>
  fixedSpellPower.value ? DimensionalNumber.from(fixedSpellPower.value).toString() : '—',
);

const parameterValues = computed((): Record<string, DimensionalNumberValue> => {
  if (!powerIsParameter.value || !spellSpec.value || !('type' in spellSpec.value.spell.power)) {
    return {};
  }

  return { [spellSpec.value.spell.power.parameter_code]: parameterPower.value };
});

/** Размер конуса в ипари из `area.size`; null — источник не поддержан. */
const areaSizeIpari = computed<DimensionalNumberValue | null>(() => {
  const spell = spellSpec.value;
  const area = spell?.spell.area;
  if (!spell || !area) return null;

  if (area.size.from === 'power') {
    return spellCastDifficultyService.resolveSpellValue(spell.spell.power, parameterValues.value);
  }
  if (area.size.from === 'control') {
    return spellCastDifficultyService.resolveSpellValue(spell.spell.control, parameterValues.value);
  }
  if (area.size.from === 'parameter' && area.size.parameter_code) {
    return parameterValues.value[area.size.parameter_code] ?? null;
  }

  return null;
});

/** Подпись размера конуса. */
const areaSizeLabel = computed(() =>
  areaSizeIpari.value ? DimensionalNumber.from(areaSizeIpari.value).toString() : '',
);

/** Снятые ведущим цели конуса: при пересчёте набора они не возвращаются. */
const areaRemovedKeys = ref<CombatEntityKey[]>([]);
/** Последнее выбранное направление конуса: сохраняется при возврате к настройкам. */
const aimedDirection = ref<number | null>(null);
/** Прицеливание конуса сейчас ведётся для этого кастера. */
const areaAiming = computed(
  () =>
    gameSceneSpellAim.state.active &&
    resolvedCasterKey.value !== null &&
    gameSceneSpellAim.state.casterKey === resolvedCasterKey.value,
);
/** Предпросмотр конуса по сцене: null — сцена площадью не владеет. */
const sceneAreaPreview = computed<SceneSpellAreaPreview | null>(() => {
  if (!isAreaSpell.value || !areaSizeIpari.value) return null;
  if (areaAiming.value) return gameSceneSpellAim.state.preview;
  const caster = resolvedCasterKey.value;
  if (!caster) return null;

  return props.spatialResolver?.resolveSpellAreaPreview?.(caster, areaSizeIpari.value, aimedDirection.value) ?? null;
});

watch(
  () => gameSceneSpellAim.state.preview?.direction,
  (direction) => {
    if (areaAiming.value && direction !== undefined) aimedDirection.value = direction;
  },
);
const sceneAreaMessage = computed(() => {
  const reason = sceneAreaPreview.value?.reason;

  return reason ? GAME_SPELL_ERROR_MESSAGES[reason] : null;
});
const sceneAreaLocked = computed(() => sceneAreaPreview.value !== null);
const sceneAreaKeys = computed<CombatEntityKey[] | null>(() => {
  const area = sceneAreaPreview.value;
  if (area === null) return null;
  if (area.reason !== null) return [];

  const visible = new Set(targetOptionKeys.value);

  return area.keys.filter((key) => visible.has(key));
});
const canAimCone = computed(
  () =>
    sceneAreaLocked.value &&
    sceneAreaPreview.value?.reason === null &&
    (sceneAreaPreview.value?.points.length ?? 0) >= 3 &&
    Boolean(props.spatialResolver?.resolveSpellAreaPreview),
);
/** Направление конуса зафиксировано одиночным кликом на карте. */
const coneAimLocked = computed(() => gameSceneSpellAim.state.locked);

watch(
  sceneAreaKeys,
  (keys) => {
    if (keys === null) {
      areaRemovedKeys.value = [];

      return;
    }
    areaTargetKeys.value = keys.filter((key) => !areaRemovedKeys.value.includes(key));
  },
  { immediate: true },
);

watch(spellCode, () => {
  areaRemovedKeys.value = [];
});

watch(resolvedCasterKey, () => {
  aimedDirection.value = null;
});

/** Ведущий снимает цель конуса; игрок набор не меняет. */
function removeAreaTarget(key: CombatEntityKey): void {
  if (!props.canEdit) return;
  if (!areaRemovedKeys.value.includes(key)) {
    areaRemovedKeys.value = [...areaRemovedKeys.value, key];
  }
  areaTargetKeys.value = areaTargetKeys.value.filter((item) => item !== key);
}

/** Включает наведение конуса на карте; диалог сворачивается в компактную панель. */
function startConeAim(): void {
  const caster = resolvedCasterKey.value;
  const size = areaSizeIpari.value;
  const resolver = props.spatialResolver;
  const resolvePreview = resolver?.resolveSpellAreaPreview;
  const preview = sceneAreaPreview.value;
  if (!caster || !size || !resolver || !resolvePreview || !preview || preview.reason !== null) return;
  if (preview.points.length < 3) return;
  error.value = null;
  gameSceneSpellAim.open(caster, preview, (direction) => resolvePreview(caster, size, direction));
}

/** Возвращает обычный диалог из режима наведения. */
function stopConeAim(): void {
  gameSceneSpellAim.close();
}

watch(
  () => gameSceneSpellAim.state.castToken,
  async () => {
    if (!areaAiming.value) return;
    await nextTick();
    if (!areaAiming.value) return;
    await runCast();
  },
);

/** Подпись цели конуса. */
function areaTitle(key: CombatEntityKey): string {
  return spellTargetOptions.value.find((item) => item.value === key)?.title ?? key;
}

/** Дистанция цели взрыва от кастера по сцене. */
function burstDistanceOf(key: CombatEntityKey): { distance: number | null; reason: string | null } | null {
  const caster = resolvedCasterKey.value;
  if (!caster) return null;
  const resolution = props.spatialResolver?.resolveSpellDistance?.(caster, key) ?? null;
  if (resolution === null) return null;

  return {
    distance: resolution.distance ? Math.round(DimensionalNumber.from(resolution.distance.ipari).toNumber()) : null,
    reason: resolution.reason ? GAME_SPELL_ERROR_MESSAGES[resolution.reason] : null,
  };
}

/** Дистанция прыжка цепи от прошлой цели по сцене. */
function chainDistanceOf(
  from: CombatEntityKey,
  to: CombatEntityKey,
): { distance: DimensionalNumberValue | null; reason: string | null } | null {
  const resolution = props.spatialResolver?.resolveSpellDistance?.(from, to) ?? null;
  if (resolution === null) return null;

  return {
    distance: resolution.distance?.ipari ?? null,
    reason: resolution.reason ? GAME_SPELL_ERROR_MESSAGES[resolution.reason] : null,
  };
}

const powerParameter = computed(() => {
  if (!powerIsParameter.value || !spellSpec.value || !('type' in spellSpec.value.spell.power)) {
    return null;
  }

  const code = spellSpec.value.spell.power.parameter_code;

  return spellSpec.value.parameters?.find((parameter) => parameter.code === code) ?? null;
});

function dimensionalLimit(value: DimensionalNumberValue | number | null | undefined): DimensionalNumberValue | null {
  if (value === null || value === undefined) return null;

  return typeof value === 'number' ? { base: value, size: 0 } : value;
}

const powerParameterLimits = computed(() => ({
  min: dimensionalLimit(powerParameter.value?.min),
  max: dimensionalLimit(powerParameter.value?.max),
}));

function setParameterPower(value: DimensionalNumberValue | null): void {
  parameterPower.value = spellCastDifficultyService.clampToRange(
    value ?? { base: 3, size: 0 },
    powerParameterLimits.value.min,
    powerParameterLimits.value.max,
  );
}

watch(spellCode, () => setParameterPower(parameterPower.value));

const castParameters = computed((): Record<string, DimensionalNumberValue> => {
  const values: Record<string, DimensionalNumberValue> = { ...parameterValues.value };
  const spell = spellSpec.value?.spell;
  for (const value of [spell?.power, spell?.control]) {
    if (value && !('base' in value) && !(value.parameter_code in values)) {
      values[value.parameter_code] = parameterPower.value;
    }
  }

  return values;
});

const magicResistanceTarget = computed(() => {
  if (spellSpec.value?.spell.resisted_by_magic !== true) {
    return null;
  }

  const key = hasTarget.value ? targetKey.value : needsTouchAttack.value ? touchTargetKey.value : null;
  if (!key || key === resolvedCasterKey.value) {
    return null;
  }

  return overviewOf(key);
});

const targetResistance = computed(() =>
  magicResistanceTarget.value
    ? spellCastOptionsService.targetSpellResistanceFromOverview(magicResistanceTarget.value, props.rules)
    : 0,
);

const preview = computed(() => {
  if (!spellCode.value || !usedPower.value || !availableControl.value) {
    return null;
  }

  return spellCastDifficultyService.computeForSpell(
    {
      spellCode: spellCode.value,
      usedPower: usedPower.value,
      availableControl: availableControl.value,
      parameterValues: parameterValues.value,
      hasTarget: hasTarget.value,
      targetResistanceAmount: targetResistance.value,
      requiredPowerDelta: requiredPowerDelta.value,
      requiredControlDelta: requiredControlDelta.value,
      usedPowerDelta: borrowPowerDelta.value,
      availableControlDelta: availableControlDelta.value,
      resistancePenetration: resistancePenetration.value,
      trainingDifficultyDelta: actionEffectService.resolveForSpellCast(pendingSpellEffects.value, actionPointCost.value)
        .difficultyDelta,
    },
    props.rules,
  );
});

const controlLabel = computed(() => {
  if (selectedPath.value?.noControl || !availableControl.value) return '—';

  const base = DimensionalNumber.from(availableControl.value).toString();
  if (!availableControlDelta.value || !effectiveAvailableControl.value) return base;

  return `${base} → ${DimensionalNumber.from(effectiveAvailableControl.value).toString()}`;
});

const checkCharacteristicCode = computed(() =>
  spellCastService.characteristicCodeForCheck(selectedPath.value?.checkCode ?? null, props.rules),
);

const checkCharacteristic = computed(() => {
  const code = checkCharacteristicCode.value;
  if (!code || !overview.value) {
    return null;
  }

  return overview.value.characteristics.find((entry) => entry.ruleCode === code) ?? null;
});

const selectedSpellItem = computed(() => spellItems.value.find((spell) => spell.ruleCode === spellCode.value) ?? null);

const castCheckLine = computed(() => {
  if (selectedPath.value?.noControl) {
    if (!usedPower.value || !spellSpec.value) return '—';
    const outcome = spellCastDifficultyService.controllessOutcome({
      requiredPower: spellCastDifficultyService.resolveSpellValue(spellSpec.value.spell.power, parameterValues.value),
      usedPower: usedPower.value,
      resistanceModify: targetResistance.value,
      resistancePenetration: resistancePenetration.value,
      requiredPowerDelta: requiredPowerDelta.value,
      usedPowerDelta: borrowPowerDelta.value,
      trainingDifficultyDelta: actionEffectService.resolveForSpellCast(pendingSpellEffects.value, actionPointCost.value)
        .difficultyDelta,
    });

    return spellCastDifficultyService.formatControllessLine(outcome);
  }
  if (!preview.value) {
    return '—';
  }

  return spellCastDifficultyService.formatCastCheckLine(
    preview.value.needsCheck,
    preview.value.difficulty,
    checkCharacteristic.value?.name ?? null,
    checkCharacteristic.value?.value ?? null,
  );
});

async function loadCastContext(open: boolean): Promise<void> {
  if (!open) {
    loadAbort?.abort();

    return;
  }
  loadAbort?.abort();
  const controller = new AbortController();
  loadAbort = controller;
  const generation = ++loadGeneration;
  loadPhase.value = 'loading';
  loadError.value = null;
  error.value = null;
  debtConfirmOpen.value = false;
  debtAccepted.value = false;
  lastSkip.value = false;
  lastMilk.value = false;
  lastAutoFail.value = false;
  showCastOptions.value = false;
  // Цель клика задаёт стартовый фильтр; крестик рядом с полем его снимает.
  spellTargetFilter.value = props.targetKind ?? null;
  const keywordTask = keywords.value.length === 0 ? fetchTags().catch(() => undefined) : Promise.resolve();
  const signal = controller.signal;
  try {
    const [nextOverlays, nextCommitted, nextSpells, pendingEffectsByCaster] = await Promise.all([
      getGameApi().getCombatOverlays(props.gameId, signal),
      getGameApi().getCommittedActionSessions(props.gameId, signal),
      getGameApi().getActiveSpells(props.gameId, signal),
      getGameApi().getPendingActionEffects(props.gameId, signal),
    ]);
    await keywordTask;
    if (generation !== loadGeneration) return;
    const outcome = resolveLaunchLoad({
      overlays: { ok: true as const, value: nextOverlays },
      committed: { ok: true as const, value: nextCommitted },
      spells: { ok: true as const, value: nextSpells },
      pending: { ok: true as const, value: pendingEffectsByCaster },
    });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;

      return;
    }
    overlays.value = outcome.values.overlays;
    committedSessions.value = outcome.values.committed;
    activeSpells.value = outcome.values.spells;
    pendingSpellEffects.value = resolvedCasterKey.value ? (outcome.values.pending[resolvedCasterKey.value] ?? []) : [];
    if (!resolvedCasterKey.value || !casterVersion.value) {
      loadPhase.value = 'incomplete';

      return;
    }
  } catch (cause) {
    if (generation !== loadGeneration || (cause instanceof Error && cause.name === 'AbortError')) return;
    const outcome = resolveLaunchLoad({ overlays: { ok: false as const, cause } });
    if (outcome.status === 'error') {
      loadPhase.value = 'error';
      loadError.value = outcome.message;
    }

    return;
  }
  if (generation !== loadGeneration) return;
  appliedUpgradeCodes.value = [];
  appliedUpgradeValues.value = {};
  selectedInstrumentId.value = resolvedCasterKey.value
    ? spellCastInstrumentService.defaultId(resolvedCasterKey.value, instrumentOptions.value)
    : null;
  await nextTick();
  if (generation !== loadGeneration) return;
  const sustain = chargeSustain.value;
  if (sustain) {
    sourceKey.value = sustain.sourceKey;
    pathCode.value = sustain.pathCode ?? '';
  } else {
    sourceKey.value = sources.value[0]?.key ?? '';
    pathCode.value = paths.value[0]?.pathCode ?? '';
  }
  usedPower.value = spellCastOptionsService.sourceCapOf(
    casterVersion.value,
    overview.value,
    props.rules,
    keywords.value,
    sourceKey.value,
    paths.value.find((path) => path.pathCode === pathCode.value)?.powerCharacteristicCode ?? null,
  );
  if (
    sustain &&
    usedPower.value &&
    DimensionalNumber.from(usedPower.value).compare(DimensionalNumber.from(sustain.sustainPower)) > 0
  ) {
    usedPower.value = { ...sustain.sustainPower };
  }
  setParameterPower(usedPower.value);
  spellCode.value = spells.value[0]?.ruleCode ?? '';
  touchActionCode.value = defaultTouchActionCode();
  const remembered = rememberedTarget();
  targetKey.value = remembered;
  touchTargetKey.value = remembered;
  touchProfileItem.value = defaultTouchProfileValue();
  loadPhase.value = 'ready';
}

watch(
  () => props.open,
  (open) => {
    aimedDirection.value = null;
    if (!open) {
      if (gameSceneSpellAim.state.active) gameSceneSpellAim.close();
    }
    void loadCastContext(open);
  },
);

watch(
  () => props.targetKind,
  (kind) => {
    if (props.open) spellTargetFilter.value = kind ?? null;
  },
);

watch(spells, (list) => {
  if (!list.some((spell) => spell.ruleCode === spellCode.value)) {
    spellCode.value = list[0]?.ruleCode ?? '';
  }
});

watch(spellCode, () => {
  if (selectedRecordSourceKey.value && recordedPathCode.value) {
    if (recordedPathCode.value !== pathCode.value) {
      pathCode.value = recordedPathCode.value;
    }
  } else {
    const preferred = spellCastOptionsService.defaultPathForSpell(
      spellCode.value,
      paths.value,
      casterVersion.value?.abilities ?? [],
    );
    if (preferred && preferred !== pathCode.value) {
      pathCode.value = preferred;
    }
  }
  if (!needsSpellTarget.value) {
    targetKey.value = null;
  } else if (!targetKey.value) {
    targetKey.value = rememberedTarget();
  }
  areaTargetKeys.value = areaTargetKeys.value.filter((key) => targetOptionKeys.value.includes(key));
  aimedDirection.value = null;
  if (!isAreaSpell.value) {
    areaTargetKeys.value = [];
    if (areaAiming.value) gameSceneSpellAim.close();
  }
});

watch(instrumentOptions, (options) => {
  const casterKey = resolvedCasterKey.value;
  if (!casterKey) {
    selectedInstrumentId.value = null;

    return;
  }
  if (
    selectedInstrumentId.value !== null &&
    options.some((option) => option.inventoryId === selectedInstrumentId.value)
  ) {
    return;
  }
  selectedInstrumentId.value = spellCastInstrumentService.defaultId(casterKey, options);
});

watch(resolvedCasterKey, () => {
  const casterKey = resolvedCasterKey.value;
  selectedInstrumentId.value = casterKey
    ? spellCastInstrumentService.defaultId(casterKey, instrumentOptions.value)
    : null;
});

watch(sourceKey, () => {
  if (usedPower.value && casterMaxPower.value) {
    usedPower.value = spellCastDifficultyService.clampToAtMost(usedPower.value, casterMaxPower.value);
  }
});

watch(upgradeOptions, (options) => {
  appliedUpgradeCodes.value = spellCastUpgradeService.pruneSelected(options, appliedUpgradeCodes.value);
  const nextSources: Record<string, string> = {};
  const fallback = borrowSources.value[0]?.key ?? '';
  for (const option of options) {
    if (!hasUpgradeEffect(option, 'resource_spend')) continue;
    if (!appliedUpgradeCodes.value.includes(option.ruleCode)) continue;
    nextSources[option.ruleCode] = appliedUpgradeSources.value[option.ruleCode] || fallback;
  }
  appliedUpgradeSources.value = nextSources;
});

watch([borrowMaxValues, appliedUpgradeCodes], () => {
  const next = { ...appliedUpgradeValues.value };
  for (const code of appliedUpgradeCodes.value) {
    const max = borrowMaxValues.value[code];
    if (max !== undefined) {
      next[code] = Math.min(Math.max(0, Math.floor(next[code] ?? 1)), max);
    }
  }
  appliedUpgradeValues.value = next;
});

watch(rangeSelected, (range) => {
  if (range) {
    castDistance.value = { base: 1, size: 0 };
    if (!targetKey.value) {
      targetKey.value = rememberedTarget();
    }
  }
});

watch(rangeLimit, (limit) => {
  if (limit === null) return;
  if (castDistanceExact.value > limit) {
    castDistance.value = { base: limit, size: 0 };
  }
});

function close(): void {
  onDialogOpen(false);
}

function onDialogOpen(value: boolean): void {
  if (!value && phpPendingCast.value) {
    void resolvePhpCast(0);

    return;
  }
  if (!value && pendingSaturation.value) {
    saturationSteps.value = 0;
    void confirmSaturation();

    return;
  }
  emit('update:open', value);
}

function onBurstOpen(value: boolean): void {
  burstOpen.value = value;
  if (!value && burstWait) {
    const casterKey = resolvedCasterKey.value;
    resolveBurst(casterKey ? [{ key: casterKey, distanceIpari: 0 }] : []);
  }
}

function onSaturationStepsChange(value: number | null): void {
  saturationSteps.value = value ?? 0;
}

function setUsedPower(value: DimensionalNumberValue | null): void {
  if (!value) {
    usedPower.value = null;

    return;
  }
  usedPower.value = casterMaxPower.value
    ? spellCastDifficultyService.clampToAtMost(value, casterMaxPower.value)
    : value;
}

function toggleCastOptions(): void {
  showCastOptions.value = !showCastOptions.value;
}

function speaker(): ChatSpeaker {
  const model = casterModel.value;
  if (!model) {
    return { kind: 'gm' };
  }

  return model.kind === 'character'
    ? { kind: 'character', characterId: model.entityId, characterName: model.name }
    : { kind: 'npc', npcId: model.entityId, npcName: model.name };
}

function nameOf(key: CombatEntityKey): string {
  return entityItems.value.find((item) => item.value === key)?.title ?? key;
}

function versionOf(key: CombatEntityKey) {
  return combatCardModelService.combatCardModel(
    key,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlays.value.find((item) => item.entityKey === key) ?? null,
    runtimeProjectionOf(key),
  ).effectiveVersion;
}

function assertHandsAvailable(): boolean {
  if (handsAvailable.value) return true;

  error.value = `Нужно свободных рук: ${requiredHands.value}, свободно: ${freeHands.value}`;

  return false;
}

/** Подтверждает сотворение в долг ОД и повторяет отправку. */
function confirmDebtCast(): void {
  debtAccepted.value = true;
  debtConfirmOpen.value = false;
  void runCast();
}

async function runCast(): Promise<void> {
  if (!props.canEdit || !spellCode.value || !resolvedCasterKey.value) {
    return;
  }
  if (busy.value) return;
  busy.value = true;
  error.value = null;
  lastSkip.value = false;
  lastMilk.value = false;
  lastAutoFail.value = false;
  try {
    await props.ensureRuntimeProjection?.(resolvedCasterKey.value);
    await ensureSelectedRuntimeProjections();
    if (!preview.value || !overview.value) return;
    if (turnApMax.value < 1) {
      error.value = 'Лимит ОД 0 — персонаж не может действовать. Передайте ход';

      return;
    }
    const power = usedPower.value;
    if (!power) {
      error.value = 'У источника нет доступной мощи';

      return;
    }
    if (gamePhpMode.isEnabled()) {
      await runPhpCast();

      return;
    }
    const control = availableControl.value;
    if (!control) {
      error.value = 'У персонажа нет Контроля магии';

      return;
    }
    if (!spellAvailable.value) {
      error.value = 'Заклинание недоступно: путь не открыт или не хватает характеристик';

      return;
    }
    if (!assertHandsAvailable()) return;
    if (rangeOutOfLimit.value) {
      error.value = `Цель дальше предела улучшения: максимум ${rangeLimit.value} ипари`;

      return;
    }
    if (resolvedCasterKey.value && committedSessions.value[resolvedCasterKey.value]) {
      error.value = 'Сначала закончи или сорви текущее действие';

      return;
    }
    const characteristic = checkCharacteristic.value;
    if (!selectedPath.value?.noControl && !characteristic) {
      error.value = 'Проверка сотворения не нашла характеристику пути';

      return;
    }
    const touchKey = touchTargetKey.value === '' ? null : touchTargetKey.value;
    if (needsTouchAttack.value && touchKey) {
      const profile = selectedTouchProfile.value;
      if (!profile) {
        error.value = 'Выберите оружие касания';

        return;
      }
      const cost = actionPointCost.value;
      if (cost > casterAp.value.base) {
        error.value = 'Недостаточно ОД для сотворения';

        return;
      }
      if (
        !chargeSustain.value &&
        resolvedCasterKey.value &&
        sourceKey.value &&
        activeSpellService.isSourceOccupied(activeSpells.value, resolvedCasterKey.value, sourceKey.value)
      ) {
        error.value = 'Источник занят поддержанием';

        return;
      }
      if (castCreatesActiveSpell.value && activeLimitReached.value) {
        error.value = activeLimitMessage.value;

        return;
      }
      const pendingEffects = (await getGameApi().getPendingActionEffects(props.gameId))[resolvedCasterKey.value] ?? [];
      const pendingResolution = actionEffectService.resolveForSpellCast(pendingEffects, cost);
      if (!spellAvailable.value) {
        error.value = 'Заклинание недоступно: путь не открыт или не хватает характеристик';

        return;
      }
      await offerTouchHit(
        resolvedCasterKey.value,
        touchKey,
        profile,
        cost,
        characteristic ?? undefined,
        pendingResolution.difficultyDelta,
        actionEffectService.spellCastPendingSignature(pendingEffects, cost),
      );
      emit('settled');
      close();

      return;
    }
    const effectKey = needsTouchAttack.value ? touchKey : hasTarget.value ? targetKey.value : null;
    if (actionPointCost.value > casterAp.value.base) {
      error.value = 'Недостаточно ОД для сотворения';

      return;
    }
    if (
      !chargeSustain.value &&
      sourceKey.value &&
      activeSpellService.isSourceOccupied(activeSpells.value, resolvedCasterKey.value, sourceKey.value)
    ) {
      error.value = 'Источник занят поддержанием';

      return;
    }
    if (castCreatesActiveSpell.value && activeLimitReached.value) {
      error.value = activeLimitMessage.value;

      return;
    }
    const pendingEffects = (await getGameApi().getPendingActionEffects(props.gameId))[resolvedCasterKey.value] ?? [];
    const pendingResolution = actionEffectService.resolveForSpellCast(pendingEffects, actionPointCost.value);
    const extraCheckAdvantages: AdvantageModifier[] = [];
    if (spendConcentration.value > 0 && resolvedCasterKey.value && casterVersion.value) {
      const overlay = overlays.value.find((item) => item.entityKey === resolvedCasterKey.value) ?? null;
      const cap = concentrationTokenService.maxSpend(
        casterVersion.value,
        overlay,
        props.rules,
        selectedPath.value?.checkCode ?? '',
        checkCharacteristicCode.value,
      );
      const spent = Math.min(spendConcentration.value, cap);
      if (spent > 0) {
        const next = await concentrationTokenService.spendToken(
          getGameApi(),
          props.gameId,
          resolvedCasterKey.value,
          casterVersion.value,
          overlay,
          props.rules,
          spent,
        );
        overlays.value = combatOverlayService.replaceCombatOverlay(overlays.value, next);
        extraCheckAdvantages.push(concentrationTokenService.tokenAdvantage(spent));
        spendConcentration.value = 0;
      }
    }
    const executionInput: SpellCastExecutionInput = {
      spellCode: spellCode.value,
      casterKey: resolvedCasterKey.value,
      casterOverview: overview.value,
      casterAbilities: casterVersion.value?.abilities ?? [],
      currentActionPoints: casterAp.value,
      resolve: {
        spellCode: spellCode.value,
        usedPower: power,
        availableControl: control,
        parameterValues: parameterValues.value,
        hasTarget: hasTarget.value,
        targetResistanceAmount: targetResistance.value,
        requiredPowerDelta: requiredPowerDelta.value,
        resistancePenetration: resistancePenetration.value,
        trainingDifficultyDelta: pendingResolution.difficultyDelta,
        noControl: selectedPath.value?.noControl === true,
      },
      checkCode: selectedPath.value?.checkCode ?? null,
      castCheckCode: selectedPath.value?.castCheckCode ?? null,
      characteristicValue: characteristic?.value ?? power,
      characteristicName: characteristic?.name ?? selectedPath.value?.name ?? 'Сотворение',
      parameterPower: parameterPower.value,
      keywords: keywords.value,
      rules: props.rules,
      mechanics: props.mechanics,
      rng: Math.random,
      touchActionCode: needsTouchAttack.value ? touchActionCode.value : null,
      touchProfile: selectedTouchProfile.value,
      touchTargetKey: touchKey,
      touchTargetOverview: touchKey ? overviewOf(touchKey) : null,
      effectTargetOverview: effectKey ? overviewOf(effectKey) : null,
      distanceIpari: rangeSelected.value || spellHasFalloff.value ? castDistanceExact.value : 0,
      sourceKey: sourceKey.value,
      pathCode: pathCode.value || null,
      appliedUpgradeCodes: appliedUpgradeCodes.value,
      appliedUpgradeValues: appliedUpgradeValues.value,
      extraCheckAdvantages: [...extraCheckAdvantages, ...instrumentAdvantageModifiers.value],
      instrumentActionPoints: instrumentActionPoints.value,
      chargeSpendCost: chargeSpendCost.value,
    };
    const executionCost = spellCastExecutionService.actionPointCost(executionInput);
    if (executionCost > executionInput.currentActionPoints.base) {
      error.value = 'Недостаточно ОД для сотворения';

      return;
    }
    if (!spellCastExecutionService.isSpellAvailableForUse(executionInput)) {
      error.value = 'Заклинание недоступно: путь не открыт или не хватает характеристик';

      return;
    }
    await persistSpentAp(resolvedCasterKey.value, executionCost, pendingResolution.remainingEffects);
    const preparedCast = spellCastExecutionService.rollCast(executionInput);
    if (spellCastExecutionService.needsSaturationChoice(executionInput, preparedCast)) {
      saturationSteps.value = 0;
      pendingSaturation.value = {
        input: executionInput,
        cast: preparedCast,
        remainingEffects: pendingResolution.remainingEffects,
        effectKey,
      };

      return;
    }
    await settleCast(executionInput, preparedCast, 0, pendingResolution.remainingEffects, effectKey);
  } catch (caught) {
    error.value = castErrorMessage(caught);
  } finally {
    busy.value = false;
  }
}

/** Понятный текст отказа каста вместо доменного сообщения. */
function castErrorMessage(cause: unknown): string {
  const message = cause instanceof Error ? cause.message : '';
  if (message === 'Game action debt is open') return 'Сначала закончи или сорви текущее сотворение';
  if (message === 'Game action points limit is zero') {
    return 'Лимит ОД 0 — персонаж не может действовать. Передайте ход';
  }
  if (message === 'Game action would leave no action points') {
    return 'Это действие обнулит лимит ОД — персонаж не сможет выйти из состояния';
  }
  if (message === 'Game spell target is out of range') return 'Цель дальше предела улучшения';
  if (message === 'Game spell area targets do not match the scene') {
    return 'Набор целей в конусе изменился — обновите сцену';
  }
  if (message === 'Game spell area targets are outside the cone') return 'Цель вне конуса заклинания';
  if (message === 'Game spell area targets are required') return 'В конусе нет целей';
  if (message === 'Game spell area direction is invalid') return 'Направление конуса задано неверно';
  if (message === 'Game spell area direction is outside the front arc') {
    return 'Конус вышел за фронтальную арку — наведите его заново';
  }
  if (message.startsWith('Game spell distance is unavailable: ')) {
    return spellSceneReason(message.slice('Game spell distance is unavailable: '.length));
  }
  if (message.startsWith('Game spell area is unavailable: ')) {
    return spellSceneReason(message.slice('Game spell area is unavailable: '.length));
  }

  return message || 'Не удалось сотворить заклинание';
}

/** Русская причина отказа сцены по коду. */
function spellSceneReason(reason: string): string {
  return GAME_SPELL_ERROR_MESSAGES[reason as keyof typeof GAME_SPELL_ERROR_MESSAGES] ?? 'Сцена не дала метрику';
}

async function runPhpCast(): Promise<void> {
  const caster = resolvedCasterKey.value;
  const battleId = gamePhpBattleContext.battleId;
  phpPendingCast.value = null;
  phpSaturationSteps.value = 0;
  if (!caster || !spellCode.value || !pathCode.value) {
    error.value = 'Выберите заклинание и путь';

    return;
  }
  if (!usedPower.value) {
    error.value = 'У источника нет доступной мощи';

    return;
  }
  if (battleId === null) {
    error.value = 'Бой ещё не известен';

    return;
  }
  if (needsSpellTarget.value && !targetKey.value) {
    error.value = 'Выберите цель';

    return;
  }
  if (sceneSpellDistanceMessage.value) {
    error.value = sceneSpellDistanceMessage.value;

    return;
  }
  if (sceneAreaMessage.value) {
    error.value = sceneAreaMessage.value;

    return;
  }
  if (isAreaSpell.value && spellSceneActive.value && !areaSizeIpari.value) {
    error.value = 'Сцена не умеет считать размер этой площади';

    return;
  }
  if (isAreaSpell.value && sceneAreaLocked.value && areaTargetKeys.value.length === 0) {
    error.value = 'В конусе нет целей';

    return;
  }
  if (isAreaSpell.value && areaTargetKeys.value.length === 0) {
    error.value = 'Выберите хотя бы одну цель в конусе';

    return;
  }
  if (isAreaSpell.value && rangeSelected.value) {
    error.value = 'Площадь не сочетается с улучшением дальности';

    return;
  }
  if (rangeOutOfLimit.value) {
    error.value = `Цель дальше предела улучшения: максимум ${rangeLimit.value} ипари`;

    return;
  }
  if (!assertHandsAvailable()) return;
  if (actionPointCost.value > casterAp.value.base) {
    if (!debtAccepted.value) {
      debtConfirmOpen.value = true;

      return;
    }
    debtAccepted.value = false;
    debtConfirmOpen.value = false;
  }
  if (needsTouchAttack.value) {
    await runPhpTouchCast(caster);

    return;
  }

  const actor = participantOf(caster);
  const target = needsSpellTarget.value && targetKey.value ? participantOf(targetKey.value) : undefined;
  const targets = isAreaSpell.value
    ? areaTargetKeys.value.map((key) => ({
        ...participantOf(key),
        expectedVersion: gamePhpBattleContext.sheetVersionByKey[key] ?? 1,
      }))
    : undefined;
  const areaDirection = isAreaSpell.value && sceneAreaLocked.value ? sceneAreaPreview.value?.direction : undefined;
  const request: GamePhpSpellCastRequest = {
    gameId: props.gameId,
    battleId,
    idempotencyKey: createRandomId(),
    expectedVersion: gamePhpBattleContext.battleVersion,
    expectedSheetVersion: gamePhpBattleContext.sheetVersionByKey[caster] ?? 1,
    actor,
    spellCode: spellCode.value,
    pathCode: pathCode.value,
    parameters: castParameters.value,
    usedPower: {
      source: powerSource(sourceKey.value),
      value: usedPower.value,
    },
    ...(targets
      ? { targets, ...(areaDirection === undefined ? {} : { areaDirection }) }
      : target && targetKey.value
        ? { target, expectedTargetVersion: gamePhpBattleContext.sheetVersionByKey[targetKey.value] ?? 1 }
        : {}),
    ...(distanceProposal.value && (rangeSelected.value || spellHasFalloff.value)
      ? { distance: distanceProposal.value }
      : {}),
    upgrades: spellCastUpgradeService.requestOf(
      selectedUpgradeOptions.value,
      appliedUpgradeValues.value,
      appliedUpgradeSources.value,
    ),
    ...(chargeSustain.value ? { chargeSpellId: chargeSustain.value.id } : {}),
    ...(selectedRecordSourceKey.value ? { recordSourceKey: selectedRecordSourceKey.value } : {}),
    ...(selectedInstrumentId.value !== null ? { instrumentInventoryId: selectedInstrumentId.value } : {}),
  };
  const result = await getGameApi().castSpell(request);
  if (areaAiming.value) gameSceneSpellAim.close();
  rememberSheet(result.caster);
  if (result.target) rememberSheet(result.target);
  for (const targetRow of result.targets ?? []) rememberSheet(targetRow);
  if (result.debt === true) {
    // Успешный каст: settled сам обновляет карточку и листы.
    emit('settled');
    emit('update:open', false);

    return;
  }
  if (resolvedCasterKey.value && result.phase !== 'abort') {
    spellCastInstrumentService.remember(resolvedCasterKey.value, selectedInstrumentId.value);
  }
  if (result.phase === 'check' && result.castId && (result.saturation || result.deviation?.burst)) {
    phpSaturationSteps.value = 0;
    phpBurstTargets.value = [];
    phpPendingCast.value = {
      castId: result.castId,
      cast: result.cast,
      saturation: result.saturation ?? null,
      deviation: result.deviation ?? null,
    };
    emit('overlay-changed');

    return;
  }
  lastSkip.value = !result.cast.needsCheck;
  lastMilk.value = false;
  lastAutoFail.value = result.autoFail;
  // Эффект отдаём вместе с «каст завершён»: панель сначала обновит карточку и
  // листы, а сцена сыграет уже на свободном потоке, не замирая на середине.
  const effects = result.sceneEffect ?? null;
  gameSceneEffectBus.markOwned(effects?.castKey ?? request.idempotencyKey);
  emit('settled', effects);
  emit('update:open', false);
  await runPhpChain(result.chain, result.castId ?? request.idempotencyKey, result.version ?? 0);
}

function participantOf(key: CombatEntityKey): { type: 'character' | 'npc'; id: number } {
  const [type, raw] = key.split(':');

  return { type: type === 'npc' ? 'npc' : 'character', id: Number(raw) };
}

/**
 * Открывает окно удара касания: объявление и защита идут через game.runAction.
 */
async function runPhpTouchCast(caster: CombatEntityKey): Promise<void> {
  const power = usedPower.value;
  if (!power) {
    error.value = 'У источника нет доступной мощи';

    return;
  }
  const touchKey = touchTargetKey.value === '' ? null : touchTargetKey.value;
  if (!touchKey) {
    error.value = 'Выберите цель касания';

    return;
  }
  if (!touchActionCode.value) {
    error.value = 'Выберите атаку касания';

    return;
  }
  const profile = selectedTouchProfile.value;
  if (!profile) {
    error.value = 'Выберите оружие касания';

    return;
  }

  const target = needsSpellTarget.value && targetKey.value ? participantOf(targetKey.value) : undefined;
  const attack: AttackAction = {
    initiator: caster,
    source: { kind: 'action', actionRuleCode: touchActionCode.value },
    strikes: [{ targetKey: touchKey, profile }],
    reactionMode: 'simultaneous',
    totalOdCost: actionPointCost.value,
  };
  const spellCast: GamePhpSpellCastPayload = {
    spellCode: spellCode.value,
    pathCode: pathCode.value,
    parameters: castParameters.value,
    usedPower: {
      source: powerSource(sourceKey.value),
      value: power,
    },
    ...(target ? { spellTarget: target } : {}),
    upgrades: spellCastUpgradeService.requestOf(
      selectedUpgradeOptions.value,
      appliedUpgradeValues.value,
      appliedUpgradeSources.value,
    ),
    ...(chargeSustain.value ? { chargeSpellId: chargeSustain.value.id } : {}),
    ...(selectedRecordSourceKey.value ? { recordSourceKey: selectedRecordSourceKey.value } : {}),
    ...(selectedInstrumentId.value !== null ? { instrumentInventoryId: selectedInstrumentId.value } : {}),
  };

  if (resolvedCasterKey.value) {
    spellCastInstrumentService.remember(resolvedCasterKey.value, selectedInstrumentId.value);
  }
  emit('touch-cast', { attack, spellCast });
  emit('update:open', false);
}

function powerSource(key: string): GamePhpSpellCastRequest['usedPower']['source'] {
  const [kind, raw = ''] = key.split(':', 2);
  if (kind === 'inventory' && Number(raw) > 0) {
    return { kind: 'item', inventoryId: Number(raw) };
  }
  if (kind === 'grant' && raw !== '') {
    return { kind: 'grant', abilityCode: raw };
  }

  return { kind: 'characteristic', code: selectedPath.value?.powerCharacteristicCode ?? 'magic-power' };
}

function rememberSheet(side: { type: 'character' | 'npc'; id: number; sheetVersion: number }): void {
  gamePhpBattleContext.rememberSheet(`${side.type}:${side.id}`, side.sheetVersion);
}

async function settleCast(
  input: SpellCastExecutionInput,
  preparedCast: SpellCastRollOutcome,
  steps: number,
  remainingEffects: PendingActionEffect[],
  effectKey: CombatEntityKey | null,
): Promise<void> {
  const outcome = spellCastExecutionService.execute({ ...input, saturationSteps: steps }, preparedCast);
  if (!outcome.started || !resolvedCasterKey.value) {
    error.value =
      outcome.refuseReason === 'invalid_saturation'
        ? 'Нельзя потратить больше РУ, чем дала проверка'
        : outcome.refuseReason === 'unavailable_spell'
          ? 'Способность недоступна: путь или характеристика не позволяют применить её'
          : 'Недостаточно ОД для сотворения';

    return;
  }
  await persistPendingEffects(resolvedCasterKey.value, [
    ...remainingEffects,
    ...(outcome.pendingEffectsAfterCast ?? []),
  ]);
  await persistChargeSpendIfNeeded();
  lastSkip.value = Boolean(outcome.cast && !outcome.cast.needsCheck);
  lastMilk.value = outcome.milk;
  lastAutoFail.value = outcome.autoFail;
  await resolveTargetedCast(outcome, effectKey, steps);
  await persistGeneratorIfNeeded(outcome);
  if (areaAiming.value) gameSceneSpellAim.close();
  emit('settled');
  emit('update:open', false);
}

async function confirmSaturation(): Promise<void> {
  const pending = pendingSaturation.value;
  if (!pending || busy.value) return;
  const steps = Math.min(saturationMaxSteps.value, Math.max(0, Math.trunc(saturationSteps.value)));
  pendingSaturation.value = null;
  busy.value = true;
  error.value = null;
  try {
    await settleCast(pending.input, pending.cast, steps, pending.remainingEffects, pending.effectKey);
  } catch (caught) {
    error.value = castErrorMessage(caught);
  } finally {
    busy.value = false;
  }
}

async function confirmPhpSaturation(): Promise<void> {
  const pending = phpPendingCast.value;
  if (!pending || busy.value) return;
  const max = pending.saturation?.maxSteps ?? 0;
  const steps = Math.min(max, Math.max(0, Math.trunc(phpSaturationSteps.value)));
  await resolvePhpCast(steps);
}

async function resolvePhpCast(steps: number): Promise<void> {
  const pending = phpPendingCast.value;
  const battleId = gamePhpBattleContext.battleId;
  if (!pending || busy.value || battleId === null) return;
  const burstProblem = spellSceneActive.value
    ? phpBurstTargets.value.find((target) => burstDistanceOf(target.key)?.reason)
    : undefined;
  if (burstProblem) {
    error.value = burstDistanceOf(burstProblem.key)?.reason ?? 'Дистанция цели взрыва недоступна';

    return;
  }
  busy.value = true;
  error.value = null;
  try {
    const burstTargets = toBurstTargetRequest(phpBurstTargets.value);
    const result = await getGameApi().resolveSpellCast({
      gameId: props.gameId,
      battleId,
      idempotencyKey: `${pending.castId}:resolve`,
      expectedVersion: gamePhpBattleContext.battleVersion,
      castId: pending.castId,
      saturationSteps: steps,
      ...(pending.deviation?.burst && burstTargets.length ? { burstTargets } : {}),
    });
    rememberSheet(result.caster);
    if (result.target) rememberSheet(result.target);
    for (const row of result.burst ?? []) {
      rememberSheet({ type: row.target.type, id: row.target.id, sheetVersion: row.sheetVersion });
    }
    lastSkip.value = !result.cast.needsCheck;
    lastMilk.value = false;
    lastAutoFail.value = result.autoFail;
    phpPendingCast.value = null;
    phpBurstTargets.value = [];
    // Насыщение — второй шаг того же каста: эффект играет по итогу, а не по
    // объявлению, иначе болт бьёт раньше, чем решён исход.
    const effects = result.sceneEffect ?? null;
    gameSceneEffectBus.markOwned(effects?.castKey ?? pending.castId);
    emit('settled', effects);
    emit('update:open', false);
    await runPhpChain(result.chain, pending.castId, result.version ?? gamePhpBattleContext.battleVersion);
  } catch (caught) {
    error.value = castErrorMessage(caught);
  } finally {
    busy.value = false;
  }
}

async function offerTouchHit(
  casterKey: CombatEntityKey,
  opponent: CombatEntityKey,
  profile: NonNullable<typeof selectedTouchProfile.value>,
  cost: number,
  characteristic: { name: string; value: DimensionalNumberValue } | undefined,
  trainingDifficultyDelta: number,
  pendingSignature: string | null,
): Promise<CheckOffer> {
  const power = usedPower.value;
  const control = availableControl.value;
  if (!power || !control) {
    throw new Error('У источника нет доступной мощи или Контроля');
  }
  const action = listAttackActions(props.rules, overview.value, 'strike', keywords.value).find(
    (item) => item.code === touchActionCode.value,
  );

  return getGameApi().createCheckOffer(props.gameId, {
    checkCode: checkResolutionService.firstCheckCode(props.rules, 'hit_check'),
    initiator: casterKey,
    opponent,
    proposal: {
      initiatorCharacteristic: null,
      opponentCharacteristic: null,
      initiatorAdv: 0,
      opponentAdv: 0,
      attackAction: {
        initiator: casterKey,
        source: { kind: 'action', actionRuleCode: touchActionCode.value },
        strikes: [{ targetKey: opponent, profile }],
        reactionMode: 'simultaneous',
        totalOdCost: cost,
      },
      hit: {
        itemRuleCode: profile.itemRuleCode,
        itemName: profile.itemName,
        profileType: profile.profileType,
        profileIndex: profile.profileIndex,
        accuracy: profile.accuracy,
        reaction: null,
        damageTypeCode: profile.damageTypeCode,
        damage: profile.damage,
        penetration: profile.penetration,
        actionRuleCode: touchActionCode.value,
        actionName: action?.name ?? 'Касание',
        actionOd: cost,
        distanceIpari: null,
        reach: profile.reach,
        falloff: profile.falloff,
        flank: false,
        turn: false,
      },
      spellCast: {
        spellCode: spellCode.value,
        usedPower: power,
        availableControl: control,
        parameterValues: parameterValues.value,
        hasSpellTarget: hasTarget.value,
        spellTargetKey: hasTarget.value ? targetKey.value : null,
        targetResistanceAmount: targetResistance.value,
        parameterPower: parameterPower.value,
        checkCode: selectedPath.value?.checkCode ?? null,
        castCheckCode: selectedPath.value?.castCheckCode ?? null,
        characteristicValue: characteristic?.value ?? power,
        characteristicName: characteristic?.name ?? selectedPath.value?.name ?? 'Сотворение',
        touchActionCode: touchActionCode.value,
        touchActionName: action?.name ?? 'Касание',
        spellOd: actionOdCost(spellSpec.value?.action_components, 0, turnResourceCode(props.rules), turnApMax.value),
        touchOd: action?.odCost ?? 0,
        spentAp: cost,
        trainingDifficultyDelta,
        pendingSignature,
        sourceKey: sourceKey.value,
        pathCode: pathCode.value || null,
        noControl: selectedPath.value?.noControl === true,
        appliedUpgradeCodes: appliedUpgradeCodes.value,
        chargeSustainId: chargeSustain.value?.id,
      },
    },
  });
}

function overviewOf(key: CombatEntityKey) {
  const overlay = overlays.value.find((item) => item.entityKey === key) ?? null;
  const version = combatCardModelService.combatCardModel(
    key,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlay,
    runtimeProjectionOf(key),
  ).effectiveVersion;
  if (!version) {
    return null;
  }

  return characterOverviewService.build(version, props.rules, keywords.value);
}

async function persistSpentAp(
  key: CombatEntityKey,
  cost: number,
  pendingEffects?: PendingActionEffect[],
): Promise<void> {
  if (cost <= 0 || !overview.value) {
    return;
  }
  const resource = attackDamageService.actionPointsResource(overview.value, props.rules);
  if (!resource) {
    return;
  }
  const next = attackDamageService.spendActionPoints(resource.current, cost);
  await getGameApi().setCombatResource(props.gameId, key, resource.ruleCode, next);
  const nextEffects =
    pendingEffects ??
    actionEffectService.afterDeclaredAction(
      (await getGameApi().getPendingActionEffects(props.gameId))[key] ?? [],
      cost,
      {
        isAttack: false,
        component: 'strike',
        baseCost: cost,
      },
      resource.ruleCode,
    );
  await persistPendingEffects(key, nextEffects);
  emit('overlay-changed');
}

async function persistPendingEffects(key: CombatEntityKey, effects: PendingActionEffect[]): Promise<void> {
  await getGameApi().setCombatActionEffects(props.gameId, key, effects);
}

async function persistChargeSpendIfNeeded(): Promise<void> {
  const sustain = chargeSustain.value;
  const casterKey = resolvedCasterKey.value;
  if (!sustain || !casterKey) {
    return;
  }
  const spec = electrochargeService.chargeSpec(sustain.spellCode, props.rules);
  const states = casterVersion.value?.states ?? [];
  if (!spec) {
    return;
  }
  const next = electrochargeService.spend(states, sustain.id, spec);
  const index = electrochargeService.boundIndex(states, spec.state_code, sustain.id);
  if (!next || index < 0) {
    return;
  }
  await getGameApi().replaceCombatState(props.gameId, casterKey, index, next);
  emit('overlay-changed');
}

async function persistChargeGrant(casterKey: CombatEntityKey, sustain: ActiveSpell): Promise<void> {
  const spec = electrochargeService.chargeSpec(sustain.spellCode, props.rules);
  if (!spec) {
    return;
  }
  const states = versionOf(casterKey)?.states ?? [];
  const cap = electrochargeService.cap(
    sustain.spellCode,
    versionOf(casterKey)?.abilities ?? [],
    props.rules,
    keywords.value,
  );
  const next = electrochargeService.grant(states, sustain.id, spec, cap);
  const index = electrochargeService.boundIndex(states, spec.state_code, sustain.id);
  if (index >= 0) {
    await getGameApi().replaceCombatState(props.gameId, casterKey, index, next);
  } else {
    await getGameApi().addCombatState(props.gameId, casterKey, next);
  }
  emit('overlay-changed');
}

async function persistCoreDeviation(
  casterKey: CombatEntityKey | null,
  sourceKeyValue: string,
  strength: number,
): Promise<void> {
  if (!casterKey) {
    return;
  }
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

async function persistDamage(key: CombatEntityKey, result: ApplyAttackDamageResult): Promise<void> {
  await writeAccumulatedDamage(key, result.remainingHpDamage);
  const exhaustionCode = attackDamageService.exhaustionRule(props.rules)?.code;
  if (exhaustionCode) await applyCombatState(key, exhaustionCode, result.exhaustion);
  await writeHookStates(key, result.stateWrites);
  emit('overlay-changed');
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
  if (amount <= 0) {
    return;
  }
  const rule = props.rules.find((item) => item.code === code && item.type === 'state');
  if (!rule) {
    return;
  }
  const independent = (rule.spec as StateSpec | undefined)?.aggregation === 'independent';
  const version = combatCardModelService.combatCardModel(
    key,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlays.value.find((item) => item.entityKey === key) ?? null,
    runtimeProjectionOf(key),
  ).effectiveVersion;
  const states = version?.states ?? [];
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
  if (!rule) {
    return;
  }
  const version = combatCardModelService.combatCardModel(
    key,
    props.characters,
    props.npcs,
    props.canEdit,
    props.currentUserId,
    overlays.value.find((item) => item.entityKey === key) ?? null,
    runtimeProjectionOf(key),
  ).effectiveVersion;
  if (!version) {
    return;
  }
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

async function resolveTargetedCast(
  outcome: SpellCastExecutionResult,
  effectKey: CombatEntityKey | null,
  saturationSteps = 0,
): Promise<void> {
  const chatId = props.chatId;
  if (chatId !== null) {
    combatThread.beginAttack();
  }
  try {
    if (chatId !== null) {
      await announceTargetedCast(outcome, effectKey, chatId, saturationSteps);
    }
    await runDeviationAftermath(outcome, chatId);
    if (effectKey && outcome.spellApply) {
      await persistDamage(effectKey, outcome.spellApply);
      if (chatId !== null) {
        await announceSpellApply(outcome, effectKey, chatId);
      }
    }
  } finally {
    if (chatId !== null) {
      combatThread.endAttack();
    }
  }
}

async function announceTargetedCast(
  outcome: SpellCastExecutionResult,
  effectKey: CombatEntityKey | null,
  chatId: number,
  saturationSteps: number,
): Promise<void> {
  const casterKey = resolvedCasterKey.value;
  const casterName = casterModel.value?.name ?? '';
  if (!casterKey) {
    return;
  }
  const spellRule = findRuleByRef(props.rules, spellCode.value);
  const speakerRef = speaker();
  await sendChat(
    formatSpellCastBeginMessage({
      casterKey,
      casterName,
      spellRuleCode: spellCode.value,
      spellName: spellRule?.name ?? spellCode.value,
      spellOd: actionOdCost(spellSpec.value?.action_components, 0, turnResourceCode(props.rules), turnApMax.value),
      touchActionCode: null,
      touchActionName: '',
      touchOd: 0,
      spentOd: outcome.spentAp,
      targetKey: effectKey,
      targetName: effectKey ? nameOf(effectKey) : null,
      appliedUpgradeCodes: appliedUpgradeCodes.value,
      rules: props.rules,
    }),
    [],
    chatId,
    speakerRef,
  );
  const castFailed = outcome.autoFail || Boolean(outcome.cast?.needsCheck && !outcome.cast.roll?.check?.passed);
  if (outcome.cast?.needsCheck) {
    await sendChat(
      formatSpellCastCheckMessage({
        casterKey,
        casterName,
        characteristicName: checkCharacteristic.value?.name ?? selectedPath.value?.name ?? 'Сотворение',
      }),
      [],
      chatId,
      speakerRef,
    );
  }
  if (outcome.cast?.roll) {
    await sendChat('', [{ type: ROLL_ATTACHMENT_TYPE, payload: outcome.cast.roll }], chatId, speakerRef);
  }
  if (saturationSteps > 0) {
    await sendChat(
      `Энергонасыщение: потрачено ${saturationSteps * (saturationSpec.value?.rating_per_step ?? 0)} РУ, Мощь заклинания увеличена на ${saturationSteps * (saturationSpec.value?.power_per_step ?? 0)}.`,
      [],
      chatId,
      speakerRef,
    );
  }
  const outcomeText = formatSpellCastOutcomeMessage({
    milk: outcome.milk,
    castFailed,
    casterKey,
    casterName,
    spellRuleCode: spellCode.value,
    spellName: spellRule?.name ?? spellCode.value,
    spentOd: outcome.spentAp,
    rules: props.rules,
  });
  await sendChat(outcomeText, [], chatId, speakerRef);
}

async function announceSpellApply(
  outcome: SpellCastExecutionResult,
  effectKey: CombatEntityKey,
  chatId: number,
  effectRuleCode?: string,
): Promise<void> {
  if (!outcome.spellApply) {
    return;
  }
  const ruleCode = effectRuleCode ?? spellCode.value;
  const spellRule = findRuleByRef(props.rules, ruleCode);
  const typeCode =
    effectRuleCode === ARCANE_DAMAGE_TYPE_CODE
      ? ARCANE_DAMAGE_TYPE_CODE
      : (spellSpec.value?.spell.damage?.damage_type_code ?? null);
  const defenderOverview = overviewOf(effectKey);
  const speakerRef = speaker();
  await sendChat(
    formatSpellEffectMessage({
      spellRuleCode: ruleCode,
      spellName: spellRule?.name ?? ruleCode,
      defenderKey: effectKey,
      defenderName: nameOf(effectKey),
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
          damageTypeCode: typeCode,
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
    chatId,
    speakerRef,
  );
  const totalExhaustion = outcome.spellApply.exhaustion;
  if (totalExhaustion > 0) {
    const afterHit = versionOf(effectKey);
    if (afterHit) {
      const exhaustion = await exhaustionCheckService.applyExhaustionCheck({
        version: afterHit,
        overlay: overlays.value.find((item) => item.entityKey === effectKey) ?? null,
        rules: props.rules,
        mechanics: props.mechanics,
        gameId: props.gameId,
        targetKey: effectKey,
        targetName: nameOf(effectKey),
        chatId,
        speaker: speaker(),
        change: 'increase',
        sendMessage: (content, attachments, nextChatId, nextSpeaker) =>
          sendChat(content, attachments, nextChatId, nextSpeaker),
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
        hpDamage: outcome.spellApply.hpDamage,
        remainingSr: outcome.spellApply.appliedSr,
        damageTypeCode: typeCode,
        cuttingWound: outcome.spellApply.cuttingWound,
        woundFromHit: outcome.spellApply.wound,
      },
    ],
    defenderOverview ? attackDamageService.enduranceOf(defenderOverview, props.rules) : 1,
    injuryCheckService.overlayStateTotal(
      versionOf(effectKey),
      props.rules,
      attackDamageService.exhaustionRule(props.rules)?.code ?? '',
    ),
    effectKey,
  );
  const injuryPreview = injuryPackageService.describePlan(planned, props.rules);
  if (injuryPreview) {
    await sendChat(injuryPreview, [], chatId, speakerRef);
  }
  for (const input of planned) {
    const applied = await injuryCheckService.applyInjuryCheck({
      input,
      rules: props.rules,
      mechanics: props.mechanics,
      gameId: props.gameId,
      targetKey: effectKey,
      targetName: nameOf(effectKey),
      chatId,
      speaker: speaker(),
      skipIfNoRoll: true,
      targetVersion: versionOf(effectKey) ?? undefined,
      sendMessage: (content, attachments, nextChatId, nextSpeaker) =>
        sendChat(content, attachments, nextChatId, nextSpeaker),
    });
    if (applied.overlay) emit('overlay-changed');
  }
}

async function persistGeneratorIfNeeded(outcome: SpellCastExecutionResult): Promise<void> {
  const spec = spellSpec.value?.spell;
  const casterKey = resolvedCasterKey.value;
  const castOk =
    !outcome.autoFail &&
    outcome.cast?.powerOk !== false &&
    (!outcome.cast?.needsCheck || Boolean(outcome.cast.roll?.check?.passed));
  if (!spec || spec.duration.type !== 'sustained' || !castOk || !casterKey || !sourceKey.value) {
    return;
  }
  const power = usedPower.value;
  if (!power) return;
  const initiative = await getGameApi().getInitiative(props.gameId);
  const created = activeSpellService.createSustained({
    gameId: props.gameId,
    casterKey,
    spellCode: spellCode.value,
    sourceKey: sourceKey.value,
    pathCode: pathCode.value || null,
    usedPower: power,
    requiredPower: spellCastDifficultyService.resolveSpellValue(spec.power, parameterValues.value),
    parameterValues: parameterValues.value,
    appliedUpgradeCodes: appliedUpgradeCodes.value,
    startedRound: initiative.round,
    startedParticipantId: casterKey,
  });
  await getGameApi().upsertActiveSpell(props.gameId, created);
  activeSpells.value = await getGameApi().getActiveSpells(props.gameId);
  await persistChargeGrant(casterKey, created);
  if (props.chatId === null) {
    return;
  }
  const spellRule = findRuleByRef(props.rules, spellCode.value);
  await sendChat(
    formatSustainBeginMessage({
      casterKey,
      casterName: casterModel.value?.name ?? '',
      spellRuleCode: spellCode.value,
      spellName: spellRule?.name ?? spellCode.value,
      rules: props.rules,
    }),
    [],
    props.chatId,
    speaker(),
  );
}

function waitBurstTargets(): Promise<SpellBurstTarget[]> {
  burstOpen.value = true;

  return new Promise((resolve) => {
    burstWait = resolve;
  });
}

function resolveBurst(targets: SpellBurstTarget[]): void {
  burstOpen.value = false;
  if (!burstWait) {
    return;
  }
  burstWait(targets);
  burstWait = null;
}

async function runDeviationAftermath(outcome: SpellCastExecutionResult, chatId: number | null): Promise<void> {
  if (!spellDeviationService.isFailedCastCheck(outcome.cast)) {
    return;
  }
  const deviation = spellDeviationService.roll(Math.random, resolvedCasterKey.value ?? undefined);
  if (chatId !== null) {
    await sendChat('', [{ type: ROLL_ATTACHMENT_TYPE, payload: deviation.roll }], chatId, speaker());
    await sendChat(spellDeviationService.formatOutcomeMessage(deviation), [], chatId, speaker());
  }
  if (deviation.hasEffect) {
    await persistCoreDeviation(resolvedCasterKey.value, sourceKey.value, deviation.strength);
  }
  if (!deviation.isDoubles) {
    return;
  }
  if (chatId !== null) {
    const burstText = spellDeviationService.formatBurstBeginMessage(deviation);
    if (burstText) {
      await sendChat(burstText, [], chatId, speaker());
    }
  }
  const targets = await waitBurstTargets();
  for (const target of targets) {
    await applyArcaneBurst(outcome, target, deviation, chatId);
  }
}

async function applyArcaneBurst(
  outcome: SpellCastExecutionResult,
  target: SpellBurstTarget,
  deviation: SpellDeviationOutcome,
  chatId: number | null,
): Promise<void> {
  const power = usedPower.value;
  if (!power) return;
  const targetOverview = overviewOf(target.key);
  const grant = spellCastOptionsService.targetResistanceFromOverview(targetOverview, ARCANE_DAMAGE_TYPE_CODE);
  const amount = spellDeviationService.explosionAmount(power, target.distanceIpari, deviation.dieDigit, grant);
  const weapon = spellDeviationService.explosionWeaponDamage(amount);
  const applied = spellCastExecutionService.applySpellDamage(
    weapon,
    1,
    ARCANE_DAMAGE_TYPE_CODE,
    targetOverview,
    props.rules,
    props.mechanics,
  );
  await persistDamage(target.key, applied);
  if (chatId === null) {
    return;
  }
  await announceSpellApply(
    { ...outcome, spellApply: applied, spellDamage: weapon },
    target.key,
    chatId,
    ARCANE_DAMAGE_TYPE_CODE,
  );
}

function waitHopChoice(): Promise<{ key: CombatEntityKey; distance: DimensionalNumberValue } | null> {
  hopOpen.value = true;

  return new Promise((resolve) => {
    hopWait = resolve;
  });
}

function resolveHop(key: CombatEntityKey, distance: DimensionalNumberValue): void {
  hopOpen.value = false;
  hopWait?.({ key, distance });
  hopWait = null;
}

function stopHop(): void {
  hopOpen.value = false;
  hopWait?.(null);
  hopWait = null;
}

async function runPhpChain(
  chain: GamePhpSpellChain | null | undefined,
  castId: string,
  version: number,
): Promise<void> {
  let current = chain ?? null;
  let currentVersion = version;
  // Цепь ведёт эта вкладка: прыжки играем по ответам сервера, а не из чата,
  // иначе после перезагрузки/долга эффект пришёл бы дважды.
  gameSceneEffectBus.markOwned(castId);
  hopChain.value = current;
  while (current) {
    hopLastKey.value = current.lastKey as CombatEntityKey;
    const choice = await waitHopChoice();
    if (!choice) {
      await stopPhpChain(castId, currentVersion);
      hopChain.value = null;

      return;
    }
    const target = participantOf(choice.key);
    try {
      const result = await getGameApi().chainSpellHop({
        gameId: props.gameId,
        battleId: gamePhpBattleContext.battleId ?? 0,
        expectedVersion: currentVersion,
        castId,
        target: {
          ...target,
          distance: { type: 'ipari', value: { type: 'literal', value: choice.distance } },
        },
      });
      currentVersion = result.version;
      const effects = result.sceneEffect ?? null;
      emit('settled', effects);
      current = result.broke ? null : (result.chain ?? null);
      hopChain.value = current;
    } catch (caught) {
      error.value = caught instanceof Error ? caught.message : 'Цель цепи недоступна';
    }
  }
  hopChain.value = null;
}

// Цепь, открытая завершением долга, продолжается тем же диалогом.
watch(
  () => gamePhpBattleContext.pendingChain.value,
  (pending) => {
    if (!pending) return;
    gamePhpBattleContext.rememberPendingChain(null);
    void runPhpChain(pending.chain, pending.castId, pending.version);
  },
  { immediate: true },
);

async function stopPhpChain(castId: string, version: number): Promise<void> {
  const battleId = gamePhpBattleContext.battleId;
  if (battleId === null) {
    return;
  }
  try {
    await getGameApi().stopSpellChain({
      gameId: props.gameId,
      battleId,
      expectedVersion: version,
      castId,
    });
  } catch {
    // Цепь уже прервана локально: сервер снимет запись следующей командой.
  }
}
onBeforeUnmount(() => {
  if (areaAiming.value) gameSceneSpellAim.close();
});
</script>

<template>
  <v-dialog
    v-if="!areaAiming"
    :model-value="open"
    :persistent="Boolean(phpPendingCast)"
    max-width="600"
    @update:model-value="onDialogOpen"
  >
    <v-card>
      <v-card-title v-if="phpPendingCast" class="text-body-1">{{ phpSaturationSourceName }}</v-card-title>
      <v-card-title v-else-if="pendingSaturation" class="text-body-1">Динамическое энергонасыщение</v-card-title>
      <v-card-title v-else class="text-body-1 d-flex align-center justify-space-between ga-2">
        <span>Сотворение</span>
        <v-btn
          :variant="showCastOptions ? 'tonal' : 'text'"
          size="small"
          class="text-none"
          :title="showCastOptions ? 'Только нужные поля' : 'Показать все поля'"
          @click="toggleCastOptions"
        >
          <v-icon size="18" start>mdi-flash</v-icon>
          {{ powerStatName }}
          <span class="text-medium-emphasis ms-1">{{ usedPowerLabel }}</span>
          <template v-if="!selectedPath?.noControl">
            <v-icon size="18" class="ms-3">mdi-head-cog-outline</v-icon>
            {{ controlStatName }}
            <span class="text-medium-emphasis ms-1">{{ controlLabel }}</span>
          </template>
        </v-btn>
      </v-card-title>
      <v-card-text>
        <div v-if="loadPhase === 'loading'" class="d-flex justify-center py-6">
          <v-progress-circular indeterminate />
        </div>
        <template v-else-if="loadPhase === 'error'">
          <v-alert type="error" variant="tonal" density="compact" class="mb-3">{{ loadError }}</v-alert>
          <v-btn variant="text" @click="loadCastContext(true)">Повторить</v-btn>
        </template>
        <v-alert v-else-if="loadPhase === 'incomplete'" type="warning" variant="tonal" density="compact">
          Нет листа участника для этого действия.
        </v-alert>
        <template v-else>
          <template v-if="phpPendingCast">
            <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
            <v-alert
              v-if="phpPendingCast.deviation"
              :type="phpPendingCast.deviation.hasEffect ? 'warning' : 'info'"
              variant="tonal"
              density="compact"
              class="mb-3"
            >
              <div>
                2d6: {{ phpPendingCast.deviation.faceSum }} —
                {{
                  phpPendingCast.deviation.hasEffect
                    ? `сила отклонения ${phpPendingCast.deviation.strength}`
                    : 'отклонения нет'
                }}.
              </div>
              <div v-if="phpPendingCast.deviation.burst" class="mt-1">
                Взрыв: радиус {{ phpPendingCast.deviation.burst.radius ?? 0 }} ипари, РУ
                {{ phpPendingCast.deviation.burst.successRating }}.
              </div>
            </v-alert>
            <SpellBurstTargetPicker
              v-if="phpPendingCast.deviation?.burst"
              v-model="phpBurstTargets"
              :characters="characters"
              :npcs="npcs"
              :initiative-keys="initiativeKeys"
              :caster-key="resolvedCasterKey"
              :caster-name="casterModel?.name ?? ''"
              :radius="phpBurstRadius"
              :distance-of="burstDistanceOf"
              :scene-mode="spellSceneActive"
              class="mb-3"
            />
            <SpellSaturationPanel
              v-if="(phpPendingCast.saturation?.maxSteps ?? 0) > 0"
              v-model="phpSaturationSteps"
              :rating="phpPendingCast.saturation?.rating ?? 0"
              :max-steps="phpPendingCast.saturation?.maxSteps ?? 0"
              :rating-per-step="phpPendingCast.saturation?.ratingPerStep ?? 0"
              :power-per-step="phpPendingCast.saturation?.powerPerStep ?? 0"
              :source-name="phpSaturationSourceName"
              :busy="busy"
            />
          </template>
          <template v-else-if="pendingSaturation">
            <div class="text-body-2 mb-3">
              Каждый шаг стоит {{ saturationSpec?.rating_per_step ?? 0 }} РУ и увеличивает Мощь заклинания на
              {{ saturationSpec?.power_per_step ?? 0 }}.
            </div>
            <div class="text-body-2 mb-3">Сейчас: {{ saturationRating }} РУ, Мощь {{ saturationPowerLabel }}.</div>
            <ClampedNumberField
              :model-value="saturationSteps"
              label="Шаги энергонасыщения"
              :min="0"
              :max="saturationMaxSteps"
              density="compact"
              hide-details
              @update:model-value="onSaturationStepsChange"
            />
          </template>
          <template v-else>
            <v-alert v-if="chargeSustain" type="info" variant="tonal" density="compact" class="mb-3">
              Каст через электрозаряд
            </v-alert>
            <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
            <SpellCastUpgradeList
              v-model="appliedUpgradeCodes"
              v-model:parameter-values="appliedUpgradeValues"
              v-model:source-values="appliedUpgradeSources"
              :options="upgradeOptions"
              :sources="borrowSources"
              :max-values="borrowMaxValues"
              :hints="upgradeHints"
              class="mb-3"
            >
              <div class="d-flex align-center ga-1">
                <v-autocomplete
                  v-model="spellCode"
                  :items="spellItems"
                  item-title="name"
                  item-value="ruleCode"
                  label="Заклинание"
                  density="compact"
                  hide-details
                  single-line
                  auto-select-first
                  class="flex-grow-1"
                >
                  <template #item="{ props: itemProps, item }">
                    <v-list-item v-bind="itemProps">
                      <template #append>
                        <SpellCastSpellRequirementMarks
                          :power-label="item.raw.powerLabel"
                          :control-label="item.raw.controlLabel"
                        />
                      </template>
                    </v-list-item>
                  </template>
                  <template #append-inner>
                    <SpellCastSpellRequirementMarks
                      v-if="selectedSpellItem"
                      :power-label="selectedSpellItem.powerLabel"
                      :control-label="selectedSpellItem.controlLabel"
                    />
                  </template>
                </v-autocomplete>
                <v-chip
                  v-if="spellTargetFilter !== null"
                  size="small"
                  variant="tonal"
                  color="primary"
                  closable
                  close-icon="mdi-close"
                  class="flex-shrink-0"
                  :title="`Показать все заклинания (сейчас: ${spellTargetFilterLabel})`"
                  @click:close="clearSpellTargetFilter"
                >
                  {{ spellTargetFilterLabel }}
                </v-chip>
              </div>
            </SpellCastUpgradeList>
            <div v-if="instrumentOptions.length" class="d-flex ga-2 mb-3 align-center">
              <v-select
                v-model="selectedInstrumentId"
                :items="instrumentItems"
                label="Магический инструмент"
                density="compact"
                hide-details
                clearable
                class="flex-grow-1"
              />
              <div v-if="selectedInstrument" class="text-caption text-medium-emphasis">
                {{ spellCastInstrumentService.label(selectedInstrument) }}
              </div>
            </div>
            <div v-if="showCastOptions" class="d-flex ga-2 mb-3">
              <v-select
                v-model="sourceKey"
                :items="sourceItems"
                label="Источник магии"
                density="compact"
                hide-details
                class="flex-grow-1"
                :disabled="Boolean(chargeSustain)"
              />
              <v-select
                v-model="pathCode"
                :items="pathItems"
                label="Путь"
                density="compact"
                hide-details
                class="flex-grow-1"
                :disabled="Boolean(chargeSustain)"
              />
            </div>
            <DimensionalNumberInput
              v-if="showCastOptions && usedPower"
              :model-value="usedPower"
              label="Используемая мощь"
              :min="CHARACTERISTIC_BASE_RANGE.min"
              :max="CHARACTERISTIC_BASE_RANGE.max"
              class="mb-3"
              @update:model-value="setUsedPower"
            />
            <div v-else-if="showCastOptions" class="text-caption text-medium-emphasis mb-3">Используемая мощь: —</div>
            <DimensionalNumberInput
              v-if="powerIsParameter"
              :model-value="parameterPower"
              label="Мощь заклинания"
              :min="CHARACTERISTIC_BASE_RANGE.min"
              :max="CHARACTERISTIC_BASE_RANGE.max"
              :size-max="10"
              class="mb-3"
              @update:model-value="setParameterPower"
            />
            <div v-else-if="fixedSpellPower" class="text-caption text-medium-emphasis mb-3">
              Мощь заклинания: {{ fixedSpellPowerLabel }}
            </div>
            <div v-if="targetsSelf" class="text-caption text-medium-emphasis mb-2">Цель: вы</div>
            <div v-if="isAreaSpell" class="mt-2">
              <div class="text-subtitle-2 mb-1">Цели в конусе</div>
              <template v-if="sceneAreaLocked">
                <div class="d-flex align-center ga-2 flex-wrap mb-1">
                  <span class="text-caption text-medium-emphasis">Цели в конусе по сцене.</span>
                  <v-chip size="small" variant="tonal" color="success">по сцене</v-chip>
                  <span v-if="areaSizeIpari" class="text-caption text-medium-emphasis">
                    Конус: {{ areaSizeLabel }} ипари
                  </span>
                </div>
                <div v-if="sceneAreaMessage" class="text-caption text-error mb-1">{{ sceneAreaMessage }}</div>
                <template v-else>
                  <div class="d-flex align-center ga-1 flex-wrap mb-2">
                    <v-chip
                      v-for="key in areaTargetKeys"
                      :key="key"
                      size="small"
                      variant="tonal"
                      :closable="canEdit"
                      @click:close="removeAreaTarget(key)"
                    >
                      {{ areaTitle(key) }}
                    </v-chip>
                    <span v-if="areaTargetKeys.length === 0" class="text-caption text-medium-emphasis">
                      В конусе нет целей
                    </span>
                  </div>
                  <div v-if="sceneAreaPreview" class="text-caption text-medium-emphasis">
                    Направление: {{ sceneAreaPreview.direction }}°
                  </div>
                </template>
              </template>
              <template v-else>
                <div class="text-caption text-medium-emphasis mb-1">
                  Геометрия не проверяется: отметьте всех, кто попал в конус.
                </div>
                <v-autocomplete
                  v-model="areaTargetKeys"
                  :items="spellTargetOptions"
                  item-title="title"
                  item-value="value"
                  label="Выбрать цели"
                  multiple
                  chips
                  closable-chips
                  density="compact"
                  hide-details
                />
                <div v-if="spellTargetOptions.length === 0" class="text-caption text-medium-emphasis mt-1">
                  В бою нет других участников
                </div>
              </template>
            </div>
            <CombatEntitySelect
              v-if="needsSpellTarget && !isAreaSpell"
              :model-value="targetKey"
              label="Цель заклинания"
              :characters="characters"
              :npcs="npcs"
              :initiative-keys="initiativeKeys"
              :exclude="resolvedCasterKey ? [resolvedCasterKey] : []"
              :trailing="[{ title: 'Без цели', value: '' }]"
              participants-only
              class="mt-2"
              @update:model-value="onSpellTargetChange"
            />
            <div
              v-if="sceneSpellDistanceValue && needsSpellTarget && !isAreaSpell"
              class="d-flex align-center ga-2 text-caption text-medium-emphasis mt-1"
            >
              <span>Дистанция по сцене: {{ sceneSpellDistanceLabel }} ипари</span>
              <v-chip size="x-small" variant="tonal" color="success">по сцене</v-chip>
            </div>
            <div v-if="sceneSpellDistanceMessage" class="text-caption text-error mt-1">
              {{ sceneSpellDistanceMessage }}
            </div>
            <template v-if="hasTarget && !sceneSpellDistanceLocked && (rangeSelected || spellHasFalloff)">
              <DimensionalNumberInput v-model="castDistance" label="Расстояние до цели, ипари" :min="0" class="mt-2" />
            </template>
            <div
              v-if="rangeSelected && hasTarget && rangeLimit !== null"
              class="text-caption text-medium-emphasis mt-1"
            >
              Дальность улучшения: до {{ rangeLimit }} ипари.
            </div>
            <div v-if="spellHasFalloff" class="text-caption text-medium-emphasis mt-1">
              {{ falloffRuleLabel }}
            </div>
            <div
              v-if="spellHasFalloff && damagePreviewLabel && hasTarget && !sceneSpellDistanceMessage"
              class="text-caption mt-1"
              :class="damagePreview?.result === null ? 'text-error' : 'text-medium-emphasis'"
            >
              {{ damagePreviewLabel }}
            </div>
            <template v-if="needsTouchAttack">
              <v-select
                v-model="touchActionCode"
                :items="touchActions"
                label="Атака касания"
                density="compact"
                hide-details
                class="mt-3"
              />
              <v-menu v-model="touchProfileMenu" :close-on-content-click="false" location="bottom">
                <template #activator="{ props: menuProps }">
                  <v-sheet v-bind="menuProps" class="touch-profile-choice rounded border pa-2 mt-2">
                    <div class="d-flex align-center justify-space-between ga-2">
                      <span class="text-body-2 font-weight-medium text-truncate">{{ selectedTouchProfileLabel }}</span>
                      <v-icon size="18">mdi-chevron-down</v-icon>
                    </div>
                    <div v-if="selectedTouchProfile" class="text-caption text-medium-emphasis">
                      {{ selectedTouchProfile.accuracyLabel }} · {{ selectedTouchProfile.damageLabel }} ·
                      {{ selectedTouchProfile.penetrationLabel }}
                    </div>
                  </v-sheet>
                </template>
                <v-card min-width="420" max-width="560">
                  <v-list density="compact">
                    <AttackProfileOption
                      v-for="profile in strikeProfiles"
                      :key="`${profile.itemRuleCode}:${profile.profileIndex ?? 0}:${profile.instanceIndex ?? 0}`"
                      :attack="profile"
                      :selected="
                        profile.itemRuleCode === selectedTouchProfile?.itemRuleCode &&
                        profile.profileIndex === selectedTouchProfile?.profileIndex &&
                        (profile.instanceIndex ?? 0) === (selectedTouchProfile?.instanceIndex ?? 0)
                      "
                      @select="selectTouchProfile"
                    />
                    <v-list-item v-if="strikeProfiles.length === 0" title="Подходящих профилей нет" />
                  </v-list>
                </v-card>
              </v-menu>
              <div v-if="!hasFreeHandProfile" class="text-caption text-medium-emphasis mt-1">
                Профиль руки недоступен: руки заняты или их нет.
              </div>
              <CombatEntitySelect
                :model-value="touchTargetKey"
                label="Цель касания"
                :characters="characters"
                :npcs="npcs"
                :initiative-keys="initiativeKeys"
                :exclude="resolvedCasterKey ? [resolvedCasterKey] : []"
                :trailing="[{ title: 'Воздух', value: '' }]"
                participants-only
                class="mt-2"
                @update:model-value="onTouchTargetChange"
              />
            </template>
            <div class="text-caption text-medium-emphasis mt-2">
              Стоимость: {{ actionPointCost }} ОД · Доступно: {{ casterAp.base }} ОД
              <template v-if="selectedStorage && !chargeSustain">
                · Мана: {{ manaCost }} / {{ selectedStorage.mana }}
              </template>
              <template v-if="borrowManaCost > 0"> · Заём: {{ borrowManaCost }} маны </template>
            </div>
            <div v-if="borrowPowerDelta || availableControlDelta" class="text-caption text-medium-emphasis mt-1">
              Заём: используемая мощь {{ usedPowerLabel }}, доступный контроль {{ controlLabel
              }}{{ borrowManaCost > 0 ? `, ${borrowManaCost} маны` : '' }}.
            </div>
            <div v-if="turnApMax < 1" class="text-caption text-warning mt-1">
              Лимит ОД 0 — персонаж не может действовать. Передайте ход.
            </div>
            <div v-if="manaShortage" class="text-caption text-warning mt-1">
              Не хватает маны источника: нужно {{ manaCost }}, есть {{ selectedStorage?.mana }}
            </div>
            <div v-if="needsSpellTarget && !hasTarget" class="text-caption text-warning mt-1">
              Без цели заклинания сотворение автоматически провалится
            </div>
            <div class="text-body-2 mt-4">{{ castCheckLine }}</div>
            <div v-if="spellUnavailableReason" class="text-caption text-warning mt-1">
              {{ spellUnavailableReason }}
            </div>
            <ConcentrationTokenOption
              v-model="spendConcentration"
              :version="casterVersion"
              :overlay="overlays.find((item) => item.entityKey === resolvedCasterKey) ?? null"
              :rules="rules"
              :check-code="selectedPath?.checkCode ?? ''"
              :characteristic-code="checkCharacteristicCode"
            />
            <div v-if="lastSkip" class="text-caption mt-1">Бросок не выполнялся</div>
            <div v-if="lastMilk" class="text-caption mt-1">Эффект в молоко</div>
            <div v-if="lastAutoFail" class="text-caption mt-1">Автопровал сотворения</div>
          </template>
        </template>
      </v-card-text>
      <v-card-actions>
        <div v-if="!handsAvailable" class="text-caption text-error mr-auto">
          Нужно свободных рук: {{ requiredHands }}, свободно: {{ freeHands }}
        </div>
        <v-spacer />
        <template v-if="phpPendingCast">
          <v-btn
            v-if="(phpPendingCast.saturation?.maxSteps ?? 0) > 0"
            variant="text"
            :disabled="busy"
            @click="resolvePhpCast(0)"
          >
            Без насыщения
          </v-btn>
          <v-btn color="primary" :loading="busy" @click="confirmPhpSaturation">Применить</v-btn>
        </template>
        <v-btn
          v-else-if="pendingSaturation"
          color="primary"
          :loading="busy"
          :disabled="loadPhase !== 'ready' || !canEdit"
          @click="confirmSaturation"
        >
          Применить
        </v-btn>
        <template v-else>
          <v-btn variant="text" @click="close">Закрыть</v-btn>
          <v-btn
            v-if="canAimCone"
            color="primary"
            :disabled="
              loadPhase !== 'ready' ||
              !canEdit ||
              !spellCode ||
              !preview ||
              !spellAvailable ||
              !handsAvailable ||
              manaShortage ||
              turnApMax < 1
            "
            @click="startConeAim"
          >
            <v-icon size="18" start>mdi-crosshairs-gps</v-icon>
            Направить
          </v-btn>
          <v-btn
            v-else
            color="primary"
            :loading="busy"
            :disabled="
              loadPhase !== 'ready' ||
              !canEdit ||
              !spellCode ||
              !preview ||
              !spellAvailable ||
              !handsAvailable ||
              manaShortage ||
              turnApMax < 1
            "
            @click="runCast"
          >
            Сотворить
          </v-btn>
        </template>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <Teleport v-if="areaAiming" to="body">
    <v-card class="spell-cone-aim-panel" elevation="12">
      <v-card-title class="text-body-1 d-flex align-center justify-space-between ga-2">
        <span>{{ selectedSpellOption?.name ?? 'Конус' }} · наведение</span>
        <v-chip size="small" variant="tonal" color="primary">{{ sceneAreaPreview?.direction ?? 0 }}°</v-chip>
      </v-card-title>
      <v-card-text class="pb-2">
        <div class="text-caption text-medium-emphasis mb-2">
          <template v-if="coneAimLocked">
            Направление зафиксировано. Клик по карте — выбрать новое, двойной клик — сотворить. ПКМ или Esc — вернуться
            к настройкам.
          </template>
          <template v-else>
            Ведите курсором — конус следует за ним. Клик — зафиксировать направление, двойной клик — сотворить. ПКМ или
            Esc — вернуться к настройкам.
          </template>
        </div>
        <div v-if="sceneAreaMessage" class="text-caption text-error">{{ sceneAreaMessage }}</div>
        <div v-else class="d-flex align-center ga-1 flex-wrap">
          <v-chip
            v-for="key in areaTargetKeys"
            :key="key"
            size="small"
            variant="tonal"
            color="success"
            :closable="canEdit"
            @click:close="removeAreaTarget(key)"
          >
            {{ areaTitle(key) }}
          </v-chip>
          <span v-if="areaTargetKeys.length === 0" class="text-caption text-medium-emphasis">В конусе нет целей</span>
        </div>
        <div v-if="error" class="text-caption text-error mt-2">{{ error }}</div>
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="stopConeAim">Назад</v-btn>
        <v-spacer />
        <v-btn
          color="primary"
          :loading="busy"
          :disabled="
            loadPhase !== 'ready' ||
            !canEdit ||
            !spellCode ||
            !preview ||
            !spellAvailable ||
            !handsAvailable ||
            manaShortage ||
            turnApMax < 1 ||
            areaTargetKeys.length === 0
          "
          @click="runCast"
        >
          Сотворить
        </v-btn>
      </v-card-actions>
    </v-card>
  </Teleport>
  <v-dialog v-model="debtConfirmOpen" max-width="460">
    <v-card>
      <v-card-title>Сотворение займёт несколько ходов</v-card-title>
      <v-card-text>
        Цена — {{ actionPointCost }} ОД, сейчас {{ casterAp.base }}. Не хватает {{ debtNeedNow }} ОД: они спишутся в
        следующий ход. Пока долг не закрыт, другие действия недоступны. Эффект появится после полной оплаты; оплаченное
        не возвращается, если сорвать сотворение.
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="debtConfirmOpen = false">Отмена</v-btn>
        <v-btn color="primary" @click="confirmDebtCast">Начать сотворение</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <SpellChainHopDialog
    :open="hopOpen"
    :characters="characters"
    :npcs="npcs"
    :initiative-keys="initiativeKeys"
    :last-key="hopLastKey"
    :chain="hopChain"
    :exclude="excludedHopKeys"
    :distance-of="chainDistanceOf"
    @update:open="hopOpen = $event"
    @hop="resolveHop"
    @stop="stopHop"
  />
  <SpellArcaneBurstDialog
    :open="burstOpen"
    :characters="characters"
    :npcs="npcs"
    :initiative-keys="initiativeKeys"
    :caster-key="resolvedCasterKey"
    :caster-name="casterModel?.name ?? ''"
    @update:open="onBurstOpen"
    @confirm="resolveBurst"
  />
</template>

<style scoped>
.touch-profile-choice {
  cursor: pointer;
}

.spell-cone-aim-panel {
  position: fixed;
  left: 50%;
  bottom: 24px;
  z-index: 2500;
  width: min(560px, calc(100vw - 32px));
  transform: translateX(-50%);
}
</style>
