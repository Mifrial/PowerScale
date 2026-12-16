import { computed, nextTick, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import { displayName, useCurrentUser, useUserCatalog } from '@/modules/Core/User/init';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';
import { useChatStore } from '@/modules/Messages/Chat/init';
import {
  gameAccessService,
  gameStrikeDefenseService,
  gameWideDefenseService,
  getGameApi,
  getGameRealtimePort,
} from '@/modules/Roleplay/Game/init';
import { getMechanicApi } from '@/modules/Roleplay/Mechanic/init';
import { gameMembershipEligibilityService } from '@/modules/Roleplay/Game/Service/Instance/gameMembershipEligibilityService';

import { gameStatusTransitionsService } from '@/modules/Roleplay/Game/Service/Instance/gameStatusTransitionsService';

import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameStateSnapshot } from '@/modules/Roleplay/Game/Dto/GameStateSnapshot';
import type { GamePhpOpenStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrike';
import type { GamePhpOpenWideStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenWideStrike';
import type { GamePhpOpenWideStrikeTarget } from '@/modules/Roleplay/Game/Dto/GamePhpOpenWideStrikeTarget';
import type { GamePhpStrikeAwaiting } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeAwaiting';
import type { GamePhpStrikeAwaitingOption } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeAwaiting';
import type { GamePhpOpenStrikeCoverer } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrikeCoverer';
import type { GameLifecycleResult } from '@/modules/Roleplay/Game/Dto/GameLifecycleResult';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterModerationProjection } from '@/modules/Roleplay/Game/Dto/CharacterModerationProjection';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { SpellCastLaunchContext } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastLaunchContext';
import type { ActionLaunchHint } from '@/modules/Roleplay/Game/Dto/ActionLaunchHint';
import { findRuleByRef } from '@/modules/Roleplay/Game/Utils/combatActions';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { lastStrikeService } from '@/modules/Roleplay/Game/Service/Instance/lastStrikeService';
import { strikeManeuverService } from '@/modules/Roleplay/Game/Service/Instance/strikeManeuverService';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import { gameBattleSheetVersionService } from '@/modules/Roleplay/Game/Service/Instance/gameBattleSheetVersionService';
import { GameRealtimeEventQueue } from '@/modules/Roleplay/Game/Service/GameRealtimeEventQueue';
import { GameRefreshCoalescer } from '@/modules/Roleplay/Game/Service/GameRefreshCoalescer';
import { gameBattleSheetMergeService } from '@/modules/Roleplay/Game/Service/Instance/gameBattleSheetMergeService';
import { gameBattleSheetsCache } from '@/modules/Roleplay/Game/Service/Instance/gameBattleSheetsCache';
import { GameSceneStrikeDistanceService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeDistanceService';
import { GameSceneAreaTargetService } from '@/modules/Roleplay/Game/Service/GameSceneAreaTargetService';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { gameSceneEffectBus } from '@/modules/Roleplay/Game/Service/Instance/gameSceneEffectBus';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import type { ISpatialResolver } from '@/modules/Roleplay/Game/Interface/ISpatialResolver';
import { GAME_BATTLE_REFRESH_DELAY_MS } from '@/modules/Roleplay/Game/Constant/Game/GAME_BATTLE_REFRESH_DELAY_MS';
import { GAME_CHAT_REFRESH_DELAY_MS } from '@/modules/Roleplay/Game/Constant/Game/GAME_CHAT_REFRESH_DELAY_MS';
import { processSessionSourceService } from '@/modules/Roleplay/Game/Service/Instance/processSessionSourceService';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import type {
  CurrentHorizontalDirection,
  CurrentSpeed,
  CurrentVerticalDirection,
} from '@/modules/Roleplay/Game/Dto/CurrentSpeed';

import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import { characterOverviewService } from '@/modules/Roleplay/Character/init';
import type { ProcessActionContext } from '@/modules/Roleplay/Game/Dto/ProcessActionContext';
import type { ProcessContinueHint } from '@/modules/Roleplay/Game/Dto/ProcessContinueHint';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { ProcessNotice } from '@/modules/Roleplay/Game/Dto/ProcessNotice';
import type { GameCombatStrikeHint } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatStrikeHint';
import { processNoticeService } from '@/modules/Roleplay/Game/Service/Instance/processNoticeService';
import type { AttackAction } from '@/modules/Roleplay/Game/Dto/AttackAction';
import type { GamePhpSpellCastPayload } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastPayload';
import { checkResolutionService } from '@/modules/Roleplay/Rule/init';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';
import type { ReactionOffer } from '@/modules/Roleplay/Game/Dto/ReactionOffer';
import type { ReactionSubmit } from '@/modules/Roleplay/Game/Service/StrikeReactionService';
import { strikeReactionService } from '@/modules/Roleplay/Game/Service/Instance/strikeReactionService';

import { useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import { scenePerfTraceService } from '@/modules/Roleplay/Scene/init';
import { reactive } from 'vue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';
import type { GameCombatPanelInput } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelInput';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';
import type { GameCombatBridge } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameCombatBridge';
import { gameChatSpeakerService } from '@/modules/Roleplay/Game/Service/Instance/gameChatSpeakerService';
import { gamePendingOfferService } from '@/modules/Roleplay/Game/Service/Instance/gamePendingOfferService';
import { gameCombatRefreshService } from '@/modules/Roleplay/Game/Service/Instance/gameCombatRefreshService';
import { spellTargetAvailabilityService } from '@/modules/Roleplay/Game/Service/Instance/spellTargetAvailabilityService';
import type { SpellTargetKind } from '@/modules/Roleplay/Game/Service/SpellTargetAvailabilityService';
import { useLastTargetsStore } from '@/modules/Roleplay/Game/Store/lastTargets';

/** Загрузка, SSE и боевые действия игровой вкладки: всё состояние вне компонента. */
export function useGameCombatPanel(props: GameCombatPanelInput) {
  const { currentUser } = useCurrentUser();
  const store = useGameStore();
  const chatStore = useChatStore();
  const spaceRevision = useSpaceRevision();
  const lastTargets = useLastTargetsStore();

  const chatId = computed(() => props.detail.gameChatId);
  const gameId = computed(() => props.detail.game.id);
  const spaceId = computed(() => props.detail.game.spaceId);
  const rulesRevision = computed(() => props.detail.game.rulesRevision);
  const canEdit = computed(() => props.canEdit);
  const currentUserId = computed(() => currentUser.value?.id ?? null);
  const sessionRunning = computed(() => props.detail.game.sessionRunning);

  function setActiveSpeakerKey(key: string | null): void {
    activeSpeakerKey.value = key;
  }
  const statusUpdating = ref(false);
  const statusError = ref<string | null>(null);
  const statusNotice = ref<string | null>(null);

  const processSessionsByEntity = shallowRef<Record<CombatEntityKey, ProcessSession>>({});
  const concomitantByKey = shallowRef<Record<string, ConcomitantRider[]>>({});
  const processNotice = ref<ProcessNotice | null>(null);
  let processNoticeReady = false;

  const showStartGame = computed(
    () =>
      props.canEdit &&
      gameStatusTransitionsService.canStartGame(props.detail.game.status) &&
      !props.detail.game.sessionRunning,
  );
  const showStopSession = computed(
    () => props.canEdit && gameStatusTransitionsService.canStopSession(props.detail.game.sessionRunning),
  );

  async function ensureSessionForInitiative(participantKeys: CombatEntityKey[] = []): Promise<void> {
    if (!props.canEdit) throw new Error('Только ведущий может запустить игровую сессию');
    if (gamePhpMode.isEnabled()) {
      return;
    }

    if (!gameStateSnapshot.value?.session && gameStatusTransitionsService.canStartGame(props.detail.game.status)) {
      await startSession();
      if (statusError.value) throw new Error(statusError.value);
    }

    if (!gameStateSnapshot.value?.session) {
      const lifecycleResult = await getGameApi().startGameSession({
        commandId: createRandomId(),
        commandType: 'startSession',
        gameId: gameId.value,
        sessionId: null,
        battleId: null,
        participantAdmission: 'currentEligible',
        payload: {},
      });
      if (lifecycleResult.kind === 'conflict') {
        throw new Error(lifecycleResult.conflict.code);
      }
      gameStateSnapshot.value = lifecycleResult.snapshot;
    }
    if (!gameStateSnapshot.value.session) throw new Error('Игровая session не создана');
    if (participantKeys.length === 0) {
      throw new Error('Выберите хотя бы одного участника');
    }
    if (gameStateSnapshot.value.battle) return;

    const battleResult = await getGameApi().startGameBattle({
      commandId: createRandomId(),
      commandType: 'startBattle',
      gameId: gameId.value,
      sessionId: gameStateSnapshot.value.session.sessionId,
      battleId: null,
      expectedSessionStateVersion: gameStateSnapshot.value.session.sessionStateVersion,
      payload: {},
      participants: participantKeys.map((key) => {
        const parsed = combatCardModelService.parseCombatEntityKey(key);

        return { type: parsed.kind, id: parsed.id };
      }),
    });
    if (battleResult.kind === 'conflict') throw new Error(battleResult.conflict.code);
    gameStateSnapshot.value = battleResult.snapshot;
  }

  async function startSession(): Promise<void> {
    statusUpdating.value = true;
    statusError.value = null;
    statusNotice.value = null;
    try {
      const lifecycleResult: GameLifecycleResult = await getGameApi().startGameSession({
        commandId: createRandomId(),
        commandType: 'startSession',
        gameId: gameId.value,
        sessionId: null,
        battleId: null,
        participantAdmission: 'currentEligible',
        payload: {},
      });
      if (lifecycleResult.kind === 'conflict') {
        throw new Error(lifecycleResult.conflict.code);
      }
      if (lifecycleResult.status === 'already_active') {
        statusNotice.value = 'Сессия уже была запущена. Используется существующее состояние сессии.';
      }
      gameStateSnapshot.value = lifecycleResult.snapshot;
      store.applyGameUpdate(await getGameApi().getGame(gameId.value));
    } catch (e) {
      statusError.value = e instanceof Error ? e.message : 'Не удалось начать сессию';
    } finally {
      statusUpdating.value = false;
    }
  }

  async function stopSession(): Promise<void> {
    statusUpdating.value = true;
    statusError.value = null;
    statusNotice.value = null;
    try {
      const updated = await getGameApi().stopGameSession(gameId.value);
      store.applyGameUpdate(updated);
      gameStateSnapshot.value = await getGameApi().getGameStateSnapshot(gameId.value);
    } catch (e) {
      // Сессию могли снять в другой вкладке или до открытия карточки: перечитываем
      // карточку, иначе кнопка остановки остаётся на уже остановленной сессии.
      const refreshed = await refreshGameCard();
      if (refreshed?.game.sessionRunning === false) {
        statusNotice.value = 'Сессия уже остановлена.';
      } else {
        statusError.value = e instanceof Error ? e.message : 'Не удалось остановить сессию';
      }
    } finally {
      statusUpdating.value = false;
    }
  }

  async function refreshGameCard(): Promise<GameDetail | null> {
    const updated = await gameCombatRefreshService.refreshGameCard(gameId.value);
    if (updated !== null) store.applyGameUpdate(updated);

    return updated;
  }

  // Ревизия игры: правила и механики → контекст чата (чипы [[rule:...]], «Вставить ссылку»,
  // броски через RollEngine). Собирается общим buildChatRulesContext.
  const revisionRules = shallowRef<Rule[]>([]);
  const pendingSpellCast = computed(() => gamePhpBattleContext.pendingSpellCast.value);
  const saturationDialogOpen = ref(false);
  const pendingSpellCastName = computed(() => {
    const code = pendingSpellCast.value?.spellCode;
    if (!code) return '';

    return findRuleByRef(revisionRules.value, code)?.name ?? code;
  });
  const canResolvePendingSpell = computed(() => {
    const pending = pendingSpellCast.value;
    if (!pending) return false;

    return pending.userId === (currentUser.value?.id ?? -1) || props.canEdit;
  });

  async function refreshAfterSpellCast(): Promise<void> {
    const isPerf = scenePerfTraceService.isEnabled();
    const fetchStarted = isPerf ? performance.now() : 0;
    const result = await gameCombatRefreshService.refreshAfterSpellCast(gameId.value, gamePhpBattleContext.battleId);
    if (isPerf) scenePerfTraceService.record('combat.refresh.fetch', performance.now() - fetchStarted);

    const applyStarted = isPerf ? performance.now() : 0;
    if (result.detail !== null) store.applyGameUpdate(result.detail);
    if (result.sheets !== null) applyBattleSheets(result.sheets);
    // Раньше ожидание эффектов и оверлеи обновлял overlay-changed; успешный
    // каст больше не дублирует перечитывание листов, поэтому делаем это здесь.
    void refreshPendingEffects();
    overlayRevision.value += 1;
    if (isPerf) {
      // Ждём рендер-флаш Vue: тяжёлые computed считаются там, а не в applyBattleSheets.
      await nextTick();
      scenePerfTraceService.record(
        'combat.refresh.apply',
        performance.now() - applyStarted,
        `${result.sheets?.sheets.length ?? 0} листов`,
      );
    }
  }

  /**
   * Каст мог записать состояния (магическое отклонение, эффекты) в лист.
   * Без перезагрузки листов диалог следующего каста видел бы старые состояния
   * и полный потолок мощи.
   */
  async function onSpellSettled(effects: GameSceneEffectRequest | null = null): Promise<void> {
    // Сначала данные: карточка и листы должны быть свежими сразу. Эффект играем
    // после — иначе обновление на том же потоке замораживает кадры на середине
    // анимации.
    await refreshAfterSpellCast();
    await refreshPendingOffers();
    if (effects !== null) gameSceneEffectBus.play(effects);
  }
  const hitCheckCode = computed(() => checkResolutionService.firstCheckCode(revisionRules.value, 'hit_check'));
  const mechanics = shallowRef<Mechanic[]>([]);

  const memberships = shallowRef<GameCharacterMembership[]>([]);
  const userCatalog = useUserCatalog();
  const warmedUserIds = new Set<number>();
  const canWriteStrike = computed(() => gameAccessService.canWriteStrike(currentUser.value, props.detail));
  const userNames = computed<Record<number, string>>(() =>
    Object.fromEntries(
      userCatalog.users.value.map((user) => [user.id, displayName(user.name, user.surname, user.login)]),
    ),
  );
  const actualById = shallowRef<Record<number, CharacterVersion>>({});
  const moderationByCharacterId = ref<Record<number, CharacterModerationProjection>>({});
  const npcs = shallowRef<GameNpc[]>([]);
  const runtimeByKey = shallowRef<Record<CombatEntityKey, GameRuntimeEntityProjection>>({});
  const gameStateSnapshot = ref<GameStateSnapshot | null>(null);
  const loading = ref(false);
  const loadError = ref<string | null>(null);
  let loadSequence = 0;
  const projectionSequences = new Map<CombatEntityKey, number>();
  const staleNpcProjectionKeys = new Set<CombatEntityKey>();
  const pendingNpcProjectionKeys = new Set<CombatEntityKey>();
  let projectionEpoch = 0;
  let realtimeCursor = 0;
  /** Поколение окна удара: ответ старого вызова не должен закрыть новое окно. */
  let strikeWindowGeneration = 0;
  let stopRealtimeSubscription: (() => void) | null = null;
  const realtimeQueue = new GameRealtimeEventQueue(applyRealtimeEvent, (event) => {
    const entityKey = event.entityKey;
    if (entityKey && isKnownRealtimeEntity(entityKey)) {
      void loadRuntimeProjections([entityKey], event.gameId, true);
    }
  });
  // Сеть живёт вне очереди событий: очередь только помечает листы и чат
  // устаревшими, а коалесцеры перечитывают их один раз на пачку кадров.
  const battleRefresh = new GameRefreshCoalescer(refreshBattleState, GAME_BATTLE_REFRESH_DELAY_MS);
  const chatRefresh = new GameRefreshCoalescer(refreshChatLatest, GAME_CHAT_REFRESH_DELAY_MS);

  const runtimeParticipantKeys = computed(() => new Set(gameStateSnapshot.value?.session?.participantEntityKeys ?? []));

  const eligibleMemberships = computed(() => {
    const isPlaying = props.detail.game.sessionRunning;
    const hasRuntimeSession = Boolean(gameStateSnapshot.value?.session);

    return memberships.value.filter((membership) => {
      const phpCandidate = gameMembershipEligibilityService.isPhpSessionCandidate(membership, isPlaying);
      if (phpCandidate !== null) {
        return phpCandidate;
      }
      const actual = moderationByCharacterId.value[membership.characterId]?.actualCharacterVersion ?? null;
      if (isPlaying) {
        return (
          gameMembershipEligibilityService.isActiveSessionParticipant({
            membershipStatus: membership.membershipStatus,
            sessionParticipant: hasRuntimeSession
              ? runtimeParticipantKeys.value.has(`character:${membership.characterId}`)
              : false,
            returned: membership.reviewState === 'returned',
          }) && !gameMembershipEligibilityService.sheetNeedsModeration(membership.approvedCharacterVersion, actual)
        );
      }

      return gameMembershipEligibilityService.canStartSession({
        membershipStatus: membership.membershipStatus,
        returned: membership.reviewState === 'returned',
        approved: membership.approvedCharacterVersion,
        actual,
        gameSpaceCode: props.detail.game.spaceCode,
        gameRulesRevision: props.detail.game.rulesRevision,
        needsFix: false,
      });
    });
  });

  // Макросы быстрых бросков per entityKey (CD-8): звёздочка в карточке и блок в сайдбаре.
  const quickRolls = shallowRef<Record<string, string[]>>({});
  const liveSheetByKey = shallowRef<Record<string, CharacterVersion>>({});
  /** Скорость участников боя из getBattleSheets: планировщик движения читает её. */
  const currentSpeedByKey = shallowRef<Record<string, CurrentSpeed>>({});
  /** Отпечатки строк getBattleSheets: по ним сохраняются ссылки у неизменившихся листов. */
  let battleSheetFingerprints = new Map<string, string>();
  /** Контекст, в котором собраны текущие листы: смена ревизии/мира требует пересборки всех строк. */
  let battleSheetContext: { rules: Rule[]; spaceId: number; spaceCode: string } | null = null;
  /** Сцена проверяемая и активна: карточки движения уходят на карту. */
  const movementFromMap = ref(false);

  // «От лица кого» писать: игрок — только свои approved-персонажи; ведущий — роль ведущего,
  // свои approved-персонажи и НПС игры (ТР §8 «Чат игры»).
  async function warmStrikeUserNames(rows: GameCharacterMembership[]): Promise<void> {
    const ids = [
      ...new Set(
        rows.map((membership) => membership.characterOwnerId).filter((id) => id > 0 && !warmedUserIds.has(id)),
      ),
    ];
    if (ids.length === 0) return;
    for (const id of ids) warmedUserIds.add(id);
    await userCatalog.ensureUsers(ids);
  }

  async function load(): Promise<void> {
    const requestSequence = ++loadSequence;
    processNoticeReady = false;
    const requestGameId = gameId.value;
    gameBattleSheetsCache.invalidate(requestGameId);
    const requestSpaceId = props.detail.game.spaceId;
    const requestRulesRevision = props.detail.game.rulesRevision;
    loading.value = true;
    loadError.value = null;
    try {
      let snapshot: GameStateSnapshot | null = null;
      try {
        snapshot = await getGameApi().getGameStateSnapshot(requestGameId);
      } catch {
        // Legacy Game API не имеет snapshot boundary; сохраняем совместимость до его подключения.
        snapshot = null;
      }
      const membershipsResult = gamePhpMode.isEnabled()
        ? await getGameApi().getCharacterList({ gameId: requestGameId })
        : await getGameApi().getGameCharacters(requestGameId);
      if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
      const characterKeys = membershipsResult.map(
        (membership) => `character:${membership.characterId}` as CombatEntityKey,
      );
      const projectionLevel = 'summary';
      const [runtimeResult, npcResult, moderationProjections] = await Promise.all([
        gamePhpMode.isEnabled()
          ? Promise.resolve({ projections: [] as GameRuntimeEntityProjection[] })
          : getGameApi().getRuntimeEntities(requestGameId, { entityKeys: characterKeys, projectionLevel }),
        getGameApi()
          .getNpcList({ gameId: requestGameId, status: 'active', limit: 100 })
          .catch(() => ({ items: [] })),
        gamePhpMode.isEnabled()
          ? Promise.resolve(
              membershipsResult.map((membership) => ({
                characterId: membership.characterId,
                approvedCharacterVersion: membership.approvedCharacterVersion,
                actualCharacterVersion: membership.approvedCharacterVersion,
                actualVersion: null,
                diff: null,
                reviewState: membership.reviewState,
              })),
            )
          : getGameApi().getCharacterModerationProjections(
              requestGameId,
              membershipsResult.map((membership) => membership.characterId),
            ),
      ]);
      if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
      gameStateSnapshot.value = snapshot;
      memberships.value = membershipsResult;
      void warmStrikeUserNames(membershipsResult);
      const actuals: Record<number, CharacterVersion> = { ...actualById.value };
      const nextRuntimeProjections: Record<CombatEntityKey, GameRuntimeEntityProjection> = {
        ...runtimeByKey.value,
      };
      for (const projection of runtimeResult.projections) {
        const currentProjection = nextRuntimeProjections[projection.entityKey];
        if (
          currentProjection?.projectionLevel === 'full' &&
          projection.projectionLevel === 'summary' &&
          projection.actualVersion <= currentProjection.actualVersion
        ) {
          continue;
        }
        nextRuntimeProjections[projection.entityKey] = projection;
        if (projection.kind === 'character') {
          if (projection.version) actuals[projection.id] = projection.version;
          else delete actuals[projection.id];
        }
      }
      actualById.value = actuals;
      moderationByCharacterId.value = Object.fromEntries(
        moderationProjections.map((projection) => [projection.characterId, projection]),
      );
      runtimeByKey.value = nextRuntimeProjections;
      npcs.value = npcResult.items.map(toLegacyNpc);
      void loadRuntimeProjections(
        snapshot?.battle?.initiative?.participants.map((participant) => participant.id) ?? [],
        requestGameId,
      );
      const nextQuickRolls = await getGameApi()
        .getQuickRolls(requestGameId)
        .catch(() => ({}) as Record<string, string[]>);
      if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
      quickRolls.value = nextQuickRolls;
      await refreshProcessSessions(requestGameId, requestSequence);
      if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
      const nextMechanics = await getMechanicApi().getMechanics();
      if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
      mechanics.value = nextMechanics;
      await loadRevision(requestSpaceId, requestRulesRevision, requestGameId, requestSequence);
      if (gamePhpMode.isEnabled()) {
        await loadPhpBattleSheetProjections(
          [
            ...initiativeKeys.value,
            ...npcs.value.map((npc) => `npc:${npc.id}` as CombatEntityKey),
            ...(gamePhpBattleContext.getScale()?.participants.map((participant) => participant.id as CombatEntityKey) ??
              []),
          ],
          requestGameId,
        );
        await getGameApi().getGame(requestGameId);
        if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
        await tryOpenPhpStrike();
      }
      connectRealtime(requestGameId);
      if (gamePhpMode.isEnabled()) {
        // Между первым getGame и подпиской на SSE мог открыться удар.
        // Догоняем состояние, иначе окно защиты не появится до перезагрузки.
        store.applyGameUpdate(await getGameApi().getGame(requestGameId));
        if (requestSequence !== loadSequence || requestGameId !== gameId.value) return;
        await tryOpenPhpStrike();
      }
    } catch (e) {
      if (requestSequence === loadSequence) {
        loadError.value = e instanceof Error ? e.message : 'Не удалось загрузить данные чата';
      }
    } finally {
      if (requestSequence === loadSequence) {
        loading.value = false;
        processNoticeReady = true;
        void refreshPendingEffects();
      }
    }
  }

  function toLegacyNpc(summary: GameNpcListItem): GameNpc {
    return {
      id: summary.id,
      gameId: gameId.value,
      name: summary.name,
      shortDescription: null,
      fullDescription: null,
      tags: summary.tags,
      version: null,
      actualVersion: summary.actualVersion,
      status: 'active',
      proposedBy: null,
      visibility: [],
      updatedAt: '',
    };
  }

  function disconnectRealtime(): void {
    stopRealtimeSubscription?.();
    stopRealtimeSubscription = null;
  }

  function isKnownRealtimeEntity(entityKey: CombatEntityKey): boolean {
    if (runtimeByKey.value[entityKey] || runtimeParticipantKeys.value.has(entityKey)) return true;
    if (!entityKey.startsWith('npc:')) return false;
    const npcId = Number(entityKey.slice('npc:'.length));

    return npcs.value.some((npc) => npc.id === npcId);
  }

  function visibleAttacksOf(version: CharacterVersion | null | undefined): AttackOverview[] {
    if (!version) return [];
    try {
      return characterOverviewService.build(version, revisionRules.value).attacks;
    } catch {
      // Скрытый лист атакующего может не дать собрать профиль. Это не повод
      // отменять окно реакции: расчёт удара всё равно идёт на сервере.
      return [];
    }
  }

  async function tryOpenPhpWideStrike(wide: GamePhpOpenWideStrike): Promise<void> {
    if (!gamePhpMode.isEnabled()) return;
    const user = currentUser.value;
    if (!user) return;
    openWideStrike.value = wide;
    if (hitOpen.value) return;
    if (!gameWideDefenseService.shouldAutoOpen(wide, user.id, memberships.value, canWriteStrike.value)) {
      openWideReactionOffer(wide);

      return;
    }
    closeReactionOffer();
    const attackerKey = gameWideDefenseService.attackerKey(wide);
    const targetKeys = wide.targets.map((target) => gameWideDefenseService.targetKey(target));
    await loadRuntimeProjections([attackerKey, ...targetKeys]);
    const version = runtimeByKey.value[attackerKey]?.version;
    const attacks = visibleAttacksOf(version);
    // Атакующий может быть виден защитнику без инвентаря: тогда профиль удара
    // не собрать, но окно реакции всё равно нужно открыть.
    const attack =
      attacks.find(
        (item) =>
          item.itemRuleCode === wide.itemRuleCode &&
          item.inventoryItemId === wide.itemInventoryId &&
          (item.profileIndex ?? 0) === wide.profileIndex,
      ) ??
      attacks.find(
        (item) =>
          item.itemRuleCode === wide.itemRuleCode &&
          item.profileType === wide.profileType &&
          (item.profileIndex ?? 0) === wide.profileIndex,
      ) ??
      null;
    hitResumeOffer.value = null;
    attackAction.value = null;
    hitAttackerKey.value = attackerKey;
    hitAttack.value = attack;
    hitResumePhpStrike.value = true;
    hitPhpStrikeMode.value = true;
    hitPhpDefenderKey.value = targetKeys[0] ?? null;
    hitPhpBound.value = true;
    hitOpen.value = true;
  }

  function closeReactionOffer(): void {
    reactionOpen.value = false;
    reactionOptions.value = [];
    reactionStrike.value = null;
    reactionWide.value = null;
    reactionOfferKey.value = null;
    reactionError.value = null;
  }

  const singleReactionCandidates = computed<ReactionOffer[]>(() => {
    void battleRevision.value;
    const strike = phpOpenStrike.value ?? gamePhpBattleContext.openStrike;
    if (!strike) return [];

    return strikeReactionService.offers(
      strike,
      currentUser.value?.id ?? null,
      memberships.value,
      npcs.value,
      revisionRules.value,
      canWriteStrike.value,
    );
  });

  const wideReactionCandidates = computed<ReactionOffer[]>(() => {
    void battleRevision.value;
    const wide = openWideStrike.value;
    if (!wide) return [];
    const offers: ReactionOffer[] = [];
    for (const target of wide.targets) {
      if (target.answered) continue;
      offers.push(
        ...strikeReactionService.wideOffers(
          wide,
          target,
          currentUser.value?.id ?? null,
          memberships.value,
          npcs.value,
          revisionRules.value,
          canWriteStrike.value,
        ),
      );
    }

    return offers;
  });

  const reactionCandidates = computed<ReactionOffer[]>(() =>
    singleReactionCandidates.value.length > 0 ? singleReactionCandidates.value : wideReactionCandidates.value,
  );

  function openWideReactionOffer(wide: GamePhpOpenWideStrike, manual = false): void {
    const key = `wide:${wide.id}`;
    if (!manual && (dismissedReactionKey.value === key || minimizedReactionKey.value === key)) {
      closeReactionOffer();

      return;
    }
    const options = wideReactionCandidates.value;
    if (options.length === 0) {
      closeReactionOffer();

      return;
    }
    if (reactionOpen.value && reactionOfferKey.value === key) {
      reactionOptions.value = options;

      return;
    }
    reactionStrike.value = null;
    reactionWide.value = wide;
    reactionOfferKey.value = key;
    reactionOptions.value = options;
    reactionError.value = null;
    reactionOpen.value = true;
  }

  const hasReaction = computed(() => reactionCandidates.value.length > 0);
  const reactionLabel = computed(() => {
    const actors = new Set(reactionCandidates.value.map((offer) => offer.actor.key));

    return actors.size > 1 ? `Реакции (${actors.size})` : 'Реакции';
  });

  const strikeAwaiting = computed(() => (phpOpenStrike.value ?? gamePhpBattleContext.openStrike)?.awaiting ?? []);

  const battleMarks = computed(() => {
    void battleRevision.value;

    return gamePhpBattleContext.battleMarks;
  });

  const wideAwaiting = computed(() => {
    void battleRevision.value;
    const wide = openWideStrike.value;
    if (!wide) return [];
    const rows: { entry: GamePhpStrikeAwaiting; row: GamePhpOpenWideStrikeTarget }[] = [];
    for (const row of wide.targets) {
      for (const entry of row.awaiting ?? []) rows.push({ entry, row });
    }

    return rows;
  });

  const actualTargetWindow = computed(() => {
    const entry = strikeAwaiting.value.find((row) => row.kind === 'actual_target');
    if (entry && isMyStrikeActor(entry.actor.type, entry.actor.id)) {
      return {
        key: null as string | null,
        options: entry.options,
        covererNames:
          (phpOpenStrike.value ?? gamePhpBattleContext.openStrike)?.coverers?.map((coverer: GamePhpOpenStrikeCoverer) =>
            strikeActorName(coverer.actor.type, coverer.actor.id),
          ) ?? [],
      };
    }
    const wideStrike = openWideStrike.value;
    const wide = wideAwaiting.value.find(({ entry: wideEntry }) => {
      if (wideEntry.kind !== 'actual_target') return false;
      const type = wideEntry.actor?.type ?? wideStrike?.attacker.type ?? '';
      const id = wideEntry.actor?.id ?? wideStrike?.attacker.id ?? 0;

      return isMyStrikeActor(type, id);
    });
    if (!wide) return null;

    return {
      key: `${wide.row.type}:${wide.row.id}`,
      options: wide.entry.options,
      covererNames: (wide.row.coverers ?? []).map((coverer: GamePhpOpenStrikeCoverer) =>
        strikeActorName(coverer.actor.type, coverer.actor.id),
      ),
    };
  });

  const maneuverAwaiting = computed(
    () =>
      strikeAwaiting.value.find(
        (entry) =>
          entry.kind === 'maneuver_reveal' &&
          (canWriteStrike.value || isMyStrikeActor(entry.actor.type, entry.actor.id)),
      ) ?? null,
  );

  const maneuverWindow = computed(() => {
    const entry = maneuverAwaiting.value;
    if (!entry) return null;
    const strike = phpOpenStrike.value ?? gamePhpBattleContext.openStrike;

    return {
      entry,
      attack: strike?.maneuver ?? null,
    };
  });

  const maneuverDecision = ref<'keep' | 'refuse'>('keep');
  /** Ручной выбор проверки; null — берём первую предложенную. */
  const maneuverPicked = ref<GamePhpStrikeAwaitingOption | null>(null);
  const maneuverOption = computed<GamePhpStrikeAwaitingOption | null>({
    get: () => maneuverPicked.value ?? maneuverAwaiting.value?.options[0] ?? null,
    set: (value) => {
      maneuverPicked.value = value;
    },
  });

  function maneuverOptionLabel(option: GamePhpStrikeAwaitingOption): string {
    const check = revisionRules.value.find((rule) => rule.code === option.check)?.name ?? option.check ?? '';
    const characteristic =
      revisionRules.value.find((rule) => rule.code === option.characteristic)?.name ?? option.characteristic ?? '';

    return `${check} · ${characteristic}`;
  }

  async function submitManeuver(decision?: 'keep' | 'refuse'): Promise<void> {
    const entry = maneuverAwaiting.value;
    const battleId = gamePhpBattleContext.battleId;
    if (!entry || battleId === null) return;

    reactionBusy.value = true;
    reactionError.value = null;
    try {
      let window:
        | { actor: { type: string; id: number }; check: string; characteristic: string }
        | { actor: { type: string; id: number }; decision: 'keep' | 'refuse' };
      if (entry.phase === 'decision') {
        window = { actor: entry.actor, decision: decision ?? maneuverDecision.value };
      } else {
        const option = maneuverOption.value ?? entry.options[0];
        if (!option?.check || !option.characteristic) throw new Error('Проверка манёвра не найдена');
        window = { actor: entry.actor, check: option.check, characteristic: option.characteristic };
      }

      await getGameApi().resolveStrikeWindow({
        gameId: gameId.value,
        battleId,
        idempotencyKey: createRandomId(),
        expectedVersion: gamePhpBattleContext.battleVersion,
        window,
      });
      gamePhpBattleContext.rememberOpenStrike(null);
      phpOpenStrike.value = null;
      maneuverPicked.value = null;
      closeReactionOffer();
      store.applyGameUpdate(await getGameApi().getGame(gameId.value));
      applyBattleSheets(await getGameApi().getBattleSheets({ gameId: gameId.value, battleId }));
      openWideStrike.value = gamePhpBattleContext.openWideStrike;
      phpOpenStrike.value = gamePhpBattleContext.openStrike;
      await tryOpenPhpStrike();
      battleRevision.value += 1;
    } catch (cause) {
      reactionError.value = cause instanceof Error ? cause.message : 'Не удалось раскрыть манёвр';
    } finally {
      reactionBusy.value = false;
    }
  }

  function isMyStrikeActor(type: string, id: number): boolean {
    if (type === 'character') {
      return memberships.value.some(
        (membership) => membership.characterId === id && membership.characterOwnerId === currentUser.value?.id,
      );
    }

    return canWriteStrike.value;
  }

  function strikeActorName(type: string, id: number): string {
    if (type === 'character') {
      return memberships.value.find((membership) => membership.characterId === id)?.characterName ?? `Персонаж ${id}`;
    }

    return npcs.value.find((npc) => npc.id === id)?.name ?? `НПС ${id}`;
  }

  async function chooseActualTarget(key: string): Promise<void> {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) return;
    const rowKey = actualTargetWindow.value?.key ?? null;

    reactionBusy.value = true;
    reactionError.value = null;
    try {
      await getGameApi().resolveStrikeWindow({
        gameId: gameId.value,
        battleId,
        idempotencyKey: createRandomId(),
        expectedVersion: gamePhpBattleContext.battleVersion,
        window: rowKey === null ? { actualTarget: key } : { row: rowKey, actualTarget: key },
      });
      gamePhpBattleContext.rememberOpenStrike(null);
      phpOpenStrike.value = null;
      closeReactionOffer();
      store.applyGameUpdate(await getGameApi().getGame(gameId.value));
      if (rowKey !== null) {
        // Широкий удар живёт в отдельной проекции: без её перечитывания
        // окно выбора висело с уже закрытым ударом.
        applyBattleSheets(await getGameApi().getBattleSheets({ gameId: gameId.value, battleId }));
        openWideStrike.value = gamePhpBattleContext.openWideStrike;
      }
      await tryOpenPhpStrike();
      battleRevision.value += 1;
    } catch (cause) {
      reactionError.value = cause instanceof Error ? cause.message : 'Не удалось выбрать цель';
    } finally {
      reactionBusy.value = false;
    }
  }

  /** Перечитывает открытый удар, если окно осталось от устаревшей проекции. */
  async function refreshStrikeWindow(): Promise<void> {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) return;

    reactionBusy.value = true;
    reactionError.value = null;
    try {
      applyBattleSheets(await getGameApi().getBattleSheets({ gameId: gameId.value, battleId }));
      openWideStrike.value = gamePhpBattleContext.openWideStrike;
      phpOpenStrike.value = gamePhpBattleContext.openStrike;
      if (!gamePhpBattleContext.openWideStrike && !gamePhpBattleContext.openStrike) closeReactionOffer();
      battleRevision.value += 1;
    } catch (cause) {
      reactionError.value = cause instanceof Error ? cause.message : 'Не удалось обновить удар';
    } finally {
      reactionBusy.value = false;
    }
  }

  function openReactionOffer(strike: GamePhpOpenStrike, manual = false): void {
    const strikeKey = strikeReactionService.strikeKey(strike);
    if (!manual && (dismissedReactionKey.value === strikeKey || minimizedReactionKey.value === strikeKey)) {
      closeReactionOffer();

      return;
    }
    const options = strikeReactionService.offers(
      strike,
      currentUser.value?.id ?? null,
      memberships.value,
      npcs.value,
      revisionRules.value,
      canWriteStrike.value,
    );
    if (options.length === 0) {
      closeReactionOffer();

      return;
    }
    if (
      reactionOpen.value &&
      reactionStrike.value &&
      strikeReactionService.strikeKey(reactionStrike.value) === strikeKey
    ) {
      reactionOptions.value = options;

      return;
    }
    reactionStrike.value = strike;
    reactionWide.value = null;
    reactionOfferKey.value = strikeKey;
    reactionOptions.value = options;
    reactionError.value = null;
    reactionOpen.value = true;
  }

  function openReactionFromMenu(): void {
    const strike = phpOpenStrike.value ?? gamePhpBattleContext.openStrike;
    if (strike) {
      openReactionOffer(strike, true);

      return;
    }
    const wide = openWideStrike.value;
    if (wide) openWideReactionOffer(wide, true);
  }

  function onReactionClosed(value: boolean): void {
    if (value) return;
    if (reactionOfferKey.value) minimizedReactionKey.value = reactionOfferKey.value;
    closeReactionOffer();
  }

  function onReactionRefused(): void {
    if (reactionOfferKey.value) dismissedReactionKey.value = reactionOfferKey.value;
    closeReactionOffer();
  }

  async function onReactionSubmit(payload: { offer: ReactionOffer; submit: ReactionSubmit }): Promise<void> {
    const wide = reactionWide.value;
    const battleId = gamePhpBattleContext.battleId;
    const actorKey = payload.offer.actor.key;
    const offerKey = reactionOfferKey.value;
    if ((!reactionStrike.value && !wide) || battleId === null) return;

    reactionBusy.value = true;
    reactionError.value = null;
    try {
      const expectedSheet =
        runtimeByKey.value[actorKey]?.actualVersion ?? gamePhpBattleContext.sheetVersionByKey[actorKey] ?? 1;
      await getGameApi().runAction(
        strikeReactionService.request(
          gameId.value,
          payload.offer,
          payload.submit,
          battleId,
          gamePhpBattleContext.battleVersion,
          expectedSheet,
          createRandomId(),
          payload.offer.target,
        ),
      );
      // Сначала дочитываем состояние, и только потом закрываем окно: сбой
      // чтения не должен оставлять игрока без реакции и без объяснения.
      const game = await getGameApi().getGame(gameId.value);
      const sheets = wide ? await getGameApi().getBattleSheets({ gameId: gameId.value, battleId }) : null;
      if (offerKey !== null) dismissedReactionKey.value = offerKey;
      closeReactionOffer();
      store.applyGameUpdate(game);
      if (wide && sheets !== null) {
        applyBattleSheets(sheets);
        await tryOpenPhpStrike();
      } else {
        phpOpenStrike.value = gamePhpBattleContext.openStrike;
      }
      battleRevision.value += 1;
    } catch (cause) {
      reactionError.value = cause instanceof Error ? cause.message : 'Не удалось объявить реакцию';
      await restoreReactionAfterFailure();
    } finally {
      reactionBusy.value = false;
    }
  }

  /**
   * Возвращает окно реакции после сбоя объявления.
   *
   * Фоновое обновление боя могло закрыть окно, пока запрос падал; если удар
   * всё ещё открыт, предложения возвращаются на место, чтобы игрок повторил
   * выбор без перезагрузки страницы.
   */
  async function restoreReactionAfterFailure(): Promise<void> {
    try {
      store.applyGameUpdate(await getGameApi().getGame(gameId.value));
      const wide = gamePhpBattleContext.openWideStrike;
      const strike = gamePhpBattleContext.openStrike;
      phpOpenStrike.value = strike;
      openWideStrike.value = wide;
      if (wide === null && strike === null) {
        closeReactionOffer();

        return;
      }

      const options = reactionCandidates.value;
      if (options.length === 0) return;
      reactionOptions.value = options;
      reactionOpen.value = true;
    } catch {
      // Состояние не прочиталось: оставляем окно как есть и не теряем ошибку.
    }
  }

  async function tryOpenPhpStrike(force = false): Promise<void> {
    if (!gamePhpMode.isEnabled()) {
      return;
    }
    const generation = ++strikeWindowGeneration;
    const wide = gamePhpBattleContext.openWideStrike;
    if (wide) {
      phpOpenStrike.value = null;
      closeReactionOffer();
      await tryOpenPhpWideStrike(wide);

      return;
    }
    const strike = gamePhpBattleContext.openStrike;
    const isPhpDialog = hitOpen.value && hitPhpStrikeMode.value;
    if (!strike) {
      phpOpenStrike.value = null;
      closeReactionOffer();
      if (isPhpDialog && hitPhpBound.value) onHitClosed(false, false);

      return;
    }
    // Данные удара живут в рефе родителя: диалог не зависит от глобального
    // контекста, который может обновиться или сброситься между событиями.
    phpOpenStrike.value = strike;
    const attackerKey = `${strike.attackerKind}:${strike.attackerId}` as CombatEntityKey;
    const defenderKey = `${strike.defenderKind}:${strike.defenderId}` as CombatEntityKey;
    const maneuverPending = (strike.awaiting ?? []).some((entry) => entry.kind === 'maneuver_reveal');
    if (maneuverPending) {
      // Защита уже записана: шаг защиты закрыт, решение идёт в окне манёвра.
      closeReactionOffer();
      if (hitOpen.value && hitPhpBound.value && hitPhpDefenderKey.value === defenderKey) {
        onHitClosed(false, false);
      }

      return;
    }
    const canDefend = gameStrikeDefenseService.shouldAutoOpen(
      strike,
      currentUser.value?.id ?? null,
      memberships.value,
      canWriteStrike.value,
    );
    if (!force && !canDefend) {
      openReactionOffer(strike);

      return;
    }
    closeReactionOffer();
    if (!force) {
      const action = gameStrikeDefenseService.windowAction(
        strike,
        currentUser.value?.id ?? null,
        memberships.value,
        canWriteStrike.value,
        { open: hitOpen.value, defenderKey: hitPhpDefenderKey.value, bound: hitPhpBound.value },
      );
      if (action === 'keep') {
        hitPhpBound.value = true;

        return;
      }
      if (action === 'switch') {
        // Окно привязано к другому удару: освобождаем его под новый.
        onHitClosed(false, false);
      }
      if (action === 'wait') {
        // Окно набора нового удара не трогаем: серверный удар не про него.
        // Внутри окна висит баннер «Есть открытый удар — ответить».
        return;
      }
    }
    await loadRuntimeProjections([attackerKey, defenderKey]);
    // Пока грузились листы, окно могло открыть более свежее событие. Явное
    // «ответить» (force) не отменяем: это действие пользователя.
    if (!force && generation !== strikeWindowGeneration) return;
    const version = runtimeByKey.value[attackerKey]?.version;
    const attacks = visibleAttacksOf(version);
    // Атакующий может быть виден защитнику без инвентаря: тогда профиль удара
    // не собрать, но окно реакции всё равно нужно открыть.
    const attack =
      attacks.find(
        (item) =>
          item.itemRuleCode === strike.itemRuleCode &&
          item.inventoryItemId === strike.itemInventoryId &&
          (item.profileIndex ?? 0) === strike.profileIndex,
      ) ??
      attacks.find(
        (item) =>
          item.itemRuleCode === strike.itemRuleCode &&
          item.profileType === strike.profileType &&
          (item.profileIndex ?? 0) === strike.profileIndex,
      ) ??
      null;
    hitResumeOffer.value = null;
    attackAction.value = null;
    hitAttackerKey.value = attackerKey;
    hitAttack.value = attack;
    hitResumePhpStrike.value = true;
    hitPhpStrikeMode.value = true;
    hitPhpDefenderKey.value = defenderKey;
    hitPhpBound.value = true;
    hitOpen.value = true;
  }

  /** Баннер в окне набора удара: пользователь сам переключает окно на защиту. */
  async function onAnswerPhpStrike(): Promise<void> {
    await tryOpenPhpStrike(true);
  }

  function sheetsCoverRealtime(event: GameRealtimeEvent): boolean {
    const keys = Array.isArray(event.keys) ? event.keys : [];
    if (keys.length === 0) {
      const remembered = event.entityKey ? gamePhpBattleContext.sheetVersionByKey[event.entityKey] : undefined;

      return typeof remembered === 'number' && remembered >= event.actualVersion;
    }

    return keys.every((row) => {
      if (!row || typeof row !== 'object') return false;
      const rec = row as { type?: string; id?: number; actualVersion?: number };
      if (
        (rec.type !== 'character' && rec.type !== 'npc') ||
        typeof rec.id !== 'number' ||
        typeof rec.actualVersion !== 'number'
      ) {
        return false;
      }

      return (gamePhpBattleContext.sheetVersionByKey[`${rec.type}:${rec.id}`] ?? 0) >= rec.actualVersion;
    });
  }

  /** Перечитывает листы боя одной пачкой. */
  async function refreshBattleState(): Promise<void> {
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null || battleId <= 0) return;
    try {
      const sheets = await getGameApi().getBattleSheets({ gameId: gameId.value, battleId });
      applyBattleSheets(sheets);
      battleRevision.value += 1;
      await tryOpenPhpStrike();
    } catch {
      // Следующее событие или ручное обновление догонит.
    }
  }

  /** Перечитывает последние сообщения открытого чата. */
  async function refreshChatLatest(): Promise<void> {
    if (chatId.value === null) return;
    try {
      await chatStore.refreshLatest(chatId.value);
    } catch {
      // Чат догонит следующее событие.
    }
  }

  /** Исполнитель движения приостанавливает фоновые перечитывания. */
  function beginMovementRefresh(): void {
    battleRefresh.pause();
    chatRefresh.pause();
  }

  /** Конец движения: один раз перечитываем листы и чат. */
  async function endMovementRefresh(): Promise<void> {
    await Promise.all([battleRefresh.resume(true), chatRefresh.resume(true)]);
  }

  /** Лёгкое обновление после внеправильного переноса ведущего. */
  function refreshAfterAction(): void {
    battleRefresh.request();
    chatRefresh.request();
  }

  async function applyRealtimeEvent(event: GameRealtimeEvent): Promise<boolean> {
    if (event.gameId !== gameId.value || event.cursor <= realtimeCursor) return true;
    if (event.source === 'check') {
      const battleId = Number(event.battleId ?? gamePhpBattleContext.battleId);
      if (Number.isInteger(battleId) && battleId > 0) {
        gamePhpBattleContext.rememberBattle(battleId, gamePhpBattleContext.battleVersion);
        gameBattleSheetsCache.invalidate(event.gameId, battleId);
        applyBattleSheets(await getGameApi().getBattleSheets({ gameId: event.gameId, battleId }));
        store.applyGameUpdate(await getGameApi().getGame(event.gameId));
        battleRevision.value += 1;
      }
      if (chatId.value !== null) {
        await chatStore.refreshLatest(chatId.value);
      }
      await refreshPendingOffers();
      realtimeCursor = event.cursor;

      return true;
    }
    if (event.source === 'battle') {
      // Старт и конец боя меняют саму карточку: она же обновляет контекст боя.
      await refreshGameCard();
      if (gamePhpBattleContext.battleId !== null) {
        gameBattleSheetsCache.invalidate(event.gameId, gamePhpBattleContext.battleId);
        battleRefresh.request();
      }
      await refreshProcessSessions(event.gameId);
      void refreshPendingEffects();
      void refreshPendingOffers();
      battleRevision.value += 1;
      chatRefresh.request();
      realtimeCursor = event.cursor;

      return true;
    }
    if (
      event.source === 'strike' ||
      event.source === 'turn' ||
      event.source === 'wound' ||
      event.source === 'action' ||
      event.source === 'manual_sheet'
    ) {
      const battleId = typeof event.battleId === 'number' ? event.battleId : Number(event.battleId);
      const knownBattleId = Number.isInteger(battleId) && battleId > 0 ? battleId : gamePhpBattleContext.battleId;
      if (event.source === 'manual_sheet' && sheetsCoverRealtime(event)) {
        chatRefresh.request();
        realtimeCursor = event.cursor;

        return true;
      }
      if (knownBattleId !== null && knownBattleId > 0) {
        gamePhpBattleContext.rememberBattle(knownBattleId, gamePhpBattleContext.battleVersion);
        gameBattleSheetsCache.invalidate(event.gameId, knownBattleId);
        battleRefresh.request();
      } else {
        gameBattleSheetsCache.invalidate(event.gameId);
      }
      chatRefresh.request();
      realtimeCursor = event.cursor;

      return true;
    }
    if (!event.entityKey || !isKnownRealtimeEntity(event.entityKey)) {
      realtimeCursor = event.cursor;

      return true;
    }
    const knownProjection = runtimeByKey.value[event.entityKey];
    const projection = await getGameApi().getRuntimeEntity(
      event.gameId,
      event.entityKey,
      knownProjection?.projectionLevel === 'full' || initiativeKeys.value.includes(event.entityKey)
        ? 'full'
        : 'summary',
    );
    if (!projection) {
      // Сущность ушла из игры: проекция больше не нужна, кадр очередь не держит.
      forgetRuntimeEntity(event.entityKey);
      realtimeCursor = event.cursor;

      return true;
    }
    if (projection.actualVersion < event.actualVersion) return false;

    applyRuntimeProjection(projection);
    realtimeCursor = event.cursor;

    return true;
  }

  /**
   * Кадр — только сигнал «перечитай», истина клиента — прочитанные данные.
   * Поэтому неудачный кадр не блокирует очередь: отставшую проекцию догоняем
   * отдельно, а курсор двигают следующие кадры или переподключение.
   */
  function enqueueRealtimeEvent(event: GameRealtimeEvent): void {
    realtimeQueue.enqueue(event);
  }

  function realtimeEntityKeys(): CombatEntityKey[] {
    return [
      ...new Set([
        ...memberships.value.map((membership) => `character:${membership.characterId}` as CombatEntityKey),
        ...npcs.value.map((npc) => `npc:${npc.id}` as CombatEntityKey),
        ...(Object.keys(runtimeByKey.value) as CombatEntityKey[]),
      ]),
    ];
  }

  function connectRealtime(requestGameId: number): void {
    disconnectRealtime();
    if (!props.active) return;
    stopRealtimeSubscription = getGameRealtimePort().subscribe(
      requestGameId,
      (event) => {
        enqueueRealtimeEvent(event);
      },
      (realtimeError) => {
        loadError.value = realtimeError.message;
      },
    );
  }

  /**
   * Возврат во вкладку: снова подписаться на поток и проверить открытый удар.
   * Пропущенные события придут курсором, поэтому полный reload не нужен.
   */
  function resumeRealtime(): void {
    const requestGameId = gameId.value;
    if (!requestGameId) return;
    connectRealtime(requestGameId);
    void tryOpenPhpStrike();
  }

  async function loadRuntimeProjection(entityKey: CombatEntityKey): Promise<void> {
    const requestSequence = (projectionSequences.get(entityKey) ?? 0) + 1;
    const requestGameId = gameId.value;
    const requestLoadSequence = loadSequence;
    const requestProjectionEpoch = projectionEpoch;
    projectionSequences.set(entityKey, requestSequence);
    if (entityKey.startsWith('npc:')) pendingNpcProjectionKeys.add(entityKey);
    try {
      const projection = await getGameApi().getRuntimeEntity(requestGameId, entityKey, 'full');
      if (
        requestGameId !== gameId.value ||
        requestLoadSequence !== loadSequence ||
        requestProjectionEpoch !== projectionEpoch
      )
        return;
      if (projectionSequences.get(entityKey) !== requestSequence) return;
      if (!projection) return;

      applyRuntimeProjection(projection);
    } finally {
      if (projectionSequences.get(entityKey) === requestSequence) {
        pendingNpcProjectionKeys.delete(entityKey);
      }
    }
  }

  async function ensureRuntimeProjection(entityKey: CombatEntityKey): Promise<void> {
    if (!entityKey.startsWith('npc:')) return;
    const projection = runtimeByKey.value[entityKey];
    if (projection?.kind === 'npc' && projection.projectionLevel === 'full' && !staleNpcProjectionKeys.has(entityKey)) {
      return;
    }

    try {
      await loadRuntimeProjection(entityKey);
    } catch {
      // The dialog keeps its summary fallback when a full projection is unavailable.
    }
  }

  /** Сравнивает JSON-совместимые части ответа боя: маленькие карты не пересоздаём зря. */
  function isSameJsonValue(left: unknown, right: unknown): boolean {
    return JSON.stringify(left) === JSON.stringify(right);
  }

  function applyBattleSheets(payload: GameBattleSheets): void {
    const rules = revisionRules.value;
    const spaceId = props.detail.game.spaceId;
    const spaceCode = props.detail.game.spaceCode;
    const isReuseAllowed =
      battleSheetContext !== null &&
      battleSheetContext.rules === rules &&
      battleSheetContext.spaceId === spaceId &&
      battleSheetContext.spaceCode === spaceCode;

    const merged = gameBattleSheetMergeService.merge(
      { liveSheets: liveSheetByKey.value, runtimeByKey: runtimeByKey.value, fingerprints: battleSheetFingerprints },
      payload,
      { isReuseAllowed },
      (row) =>
        gameBattleSheetVersionService.toVersion(row, {
          spaceId: row.spaceId ?? spaceId,
          spaceCode,
          rules,
        }),
    );
    battleSheetFingerprints = merged.fingerprints;
    battleSheetContext = { rules, spaceId, spaceCode };

    if (merged.isChanged) {
      liveSheetByKey.value = merged.liveSheets;
      runtimeByKey.value = merged.runtimeByKey;
    }
    for (const row of merged.appliedSheets) gamePhpBattleContext.rememberSheet(row.key, row.actualVersion);

    const nextNpcs = mergeBattleNpcSheets(npcs.value, merged.runtimeByKey, payload);
    if (nextNpcs !== npcs.value) npcs.value = nextNpcs;
    if (payload.openWideStrike !== undefined) openWideStrike.value = payload.openWideStrike;
    if (payload.processSessions !== undefined) {
      const nextSessions = processSessionSourceService.fromBattleSheets(gameId.value, payload.processSessions);
      if (!isSameJsonValue(processSessionsByEntity.value, nextSessions)) {
        notifyCompletedProcessStep(processSessionsByEntity.value, nextSessions);
        processSessionsByEntity.value = nextSessions;
      }
    }
    if (payload.concomitant !== undefined) {
      const next: Record<string, ConcomitantRider[]> = {};
      for (const [key, value] of Object.entries(payload.concomitant)) {
        if (Array.isArray(value?.riders)) next[key] = value.riders;
      }
      if (!isSameJsonValue(concomitantByKey.value, next)) concomitantByKey.value = next;
    }
    if (payload.currentSpeed !== undefined) {
      const nextSpeed: Record<string, CurrentSpeed> = {};
      for (const [key, axes] of Object.entries(payload.currentSpeed)) {
        nextSpeed[key] = {
          horizontal: {
            direction: horizontalDirection(axes.horizontal?.direction),
            stepsPerActionPoint: axes.horizontal?.stepsPerActionPoint ?? 0,
          },
          vertical: {
            direction: verticalDirection(axes.vertical?.direction),
            stepsPerActionPoint: axes.vertical?.stepsPerActionPoint ?? 0,
          },
        };
      }
      if (!isSameJsonValue(currentSpeedByKey.value, nextSpeed)) currentSpeedByKey.value = nextSpeed;
    }
  }

  /** Направление по горизонтали; незнакомое значение считаем остановкой. */
  function horizontalDirection(value: string | null | undefined): CurrentHorizontalDirection {
    return value === 'front' || value === 'flank' || value === 'rear' || value === 'mixed' ? value : null;
  }

  /** Направление по вертикали; незнакомое значение считаем остановкой. */
  function verticalDirection(value: string | null | undefined): CurrentVerticalDirection {
    return value === 'up' || value === 'down' || value === 'mixed' ? value : null;
  }

  function notifyCompletedProcessStep(
    previous: Record<CombatEntityKey, ProcessSession>,
    next: Record<CombatEntityKey, ProcessSession>,
  ): void {
    if (!processNoticeReady) return;
    const keys = new Set<CombatEntityKey>([
      ...(Object.keys(previous) as CombatEntityKey[]),
      ...(Object.keys(next) as CombatEntityKey[]),
    ]);
    for (const key of keys) {
      if (
        !combatCardModelService.combatCardCanEdit(key, props.canEdit, currentUser.value?.id ?? null, memberships.value)
      ) {
        continue;
      }
      const notice = processNoticeService.completedStep(previous[key], next[key], key, revisionRules.value);
      if (notice) {
        processNotice.value = notice;

        return;
      }
    }
  }

  function forgetRuntimeEntity(entityKey: CombatEntityKey): void {
    if (!(entityKey in runtimeByKey.value)) return;
    const next = { ...runtimeByKey.value };
    delete next[entityKey];
    runtimeByKey.value = next;
    staleNpcProjectionKeys.delete(entityKey);
    pendingNpcProjectionKeys.delete(entityKey);
  }

  function applyRuntimeProjection(projection: GameRuntimeEntityProjection): void {
    const current = runtimeByKey.value[projection.entityKey];
    if (
      current?.projectionLevel === 'full' &&
      projection.projectionLevel === 'summary' &&
      projection.actualVersion <= current.actualVersion
    ) {
      return;
    }
    runtimeByKey.value = { ...runtimeByKey.value, [projection.entityKey]: projection };
    if (projection.kind === 'character' && projection.version) {
      actualById.value = { ...actualById.value, [projection.id]: projection.version };
    }
    if (projection.kind !== 'npc' || projection.projectionLevel !== 'full') return;
    staleNpcProjectionKeys.delete(projection.entityKey);

    npcs.value = npcs.value.map((npc) =>
      npc.id === projection.id ? { ...npc, version: projection.version, actualVersion: projection.actualVersion } : npc,
    );
  }

  async function loadPhpBattleSheetProjections(
    projectionKeys: CombatEntityKey[],
    targetGameId: number,
  ): Promise<boolean> {
    if (gamePhpBattleContext.battleId === null) {
      await getGameApi().getGame(targetGameId);
    }
    const battleId = gamePhpBattleContext.battleId;
    if (battleId === null) return false;
    try {
      const sheets = await getGameApi().getBattleSheets({ gameId: targetGameId, battleId });
      applyBattleSheets(sheets);

      return projectionKeys.every((key) => Boolean(runtimeByKey.value[key]?.version));
    } catch {
      return false;
    }
  }

  async function loadRuntimeProjections(
    entityKeys: readonly string[],
    targetGameId: number = gameId.value,
    force = false,
  ): Promise<boolean> {
    const projectionKeys = [
      ...new Set(
        entityKeys
          .filter((key) => {
            const candidateKey = key as CombatEntityKey;
            const projection = runtimeByKey.value[candidateKey];

            return (
              projection?.projectionLevel !== 'full' ||
              force ||
              (candidateKey.startsWith('npc:') && staleNpcProjectionKeys.has(candidateKey))
            );
          })
          .map((key) => key as CombatEntityKey),
      ),
    ];
    if (projectionKeys.length === 0) return true;
    if (gamePhpMode.isEnabled()) {
      return loadPhpBattleSheetProjections(projectionKeys, targetGameId);
    }

    const requestSequences = new Map<CombatEntityKey, number>();
    for (const key of projectionKeys) {
      const requestSequence = (projectionSequences.get(key) ?? 0) + 1;
      projectionSequences.set(key, requestSequence);
      requestSequences.set(key, requestSequence);
      if (key.startsWith('npc:')) pendingNpcProjectionKeys.add(key);
    }

    try {
      const requestGameId = targetGameId;
      const requestLoadSequence = loadSequence;
      const requestProjectionEpoch = projectionEpoch;
      const result = await getGameApi().getRuntimeEntities(requestGameId, {
        entityKeys: projectionKeys,
        projectionLevel: 'full',
      });
      if (
        requestGameId !== gameId.value ||
        requestLoadSequence !== loadSequence ||
        requestProjectionEpoch !== projectionEpoch
      )
        return false;
      for (const projection of result.projections) {
        if (projectionSequences.get(projection.entityKey) === requestSequences.get(projection.entityKey)) {
          applyRuntimeProjection(projection);
        }
      }

      return result.missingEntityKeys.length === 0;
    } catch {
      // A projection is best-effort; the summary remains usable when the full read is unavailable.
      return false;
    } finally {
      for (const key of projectionKeys) {
        if (projectionSequences.get(key) === requestSequences.get(key)) {
          if (key.startsWith('npc:')) pendingNpcProjectionKeys.delete(key);
        }
      }
    }
  }

  async function ensureRuntimeProjectionsForInitiative(entityKeys: string[]): Promise<void> {
    const loaded = await loadRuntimeProjections(entityKeys);
    if (!loaded && !gamePhpMode.isEnabled()) throw new Error('Не удалось загрузить полные листы выбранных участников');
  }

  function invalidateRuntimeProjections(): void {
    projectionEpoch += 1;
    const fullProjectionEntries = Object.entries(runtimeByKey.value).filter(
      ([, projection]) => projection.projectionLevel === 'full',
    );

    const staleKeys: CombatEntityKey[] = [];
    for (const [entityKey] of fullProjectionEntries) {
      const combatEntityKey = entityKey as CombatEntityKey;
      if (combatEntityKey.startsWith('npc:')) staleNpcProjectionKeys.add(combatEntityKey);
      projectionSequences.set(combatEntityKey, (projectionSequences.get(combatEntityKey) ?? 0) + 1);
      staleKeys.push(combatEntityKey);
    }
    for (const pendingKey of pendingNpcProjectionKeys) {
      if (!staleKeys.includes(pendingKey)) {
        staleNpcProjectionKeys.add(pendingKey);
        projectionSequences.set(pendingKey, (projectionSequences.get(pendingKey) ?? 0) + 1);
        staleKeys.push(pendingKey);
      }
    }
    if (staleKeys.length === 0) return;
    void loadRuntimeProjections(staleKeys, gameId.value, true);
  }

  // Правила ревизии игры: чипы и источники «Вставить ссылку» резолвятся из неё (D72).
  async function loadRevision(
    spaceId: number = props.detail.game.spaceId,
    rulesRevision: number = props.detail.game.rulesRevision,
    targetGameId: number = gameId.value,
    targetLoadSequence: number = loadSequence,
  ): Promise<void> {
    const revision = await spaceRevision.fetchRevision(spaceId, rulesRevision);
    if (targetGameId !== gameId.value || targetLoadSequence !== loadSequence) return;
    revisionRules.value = revision.rules;
    rematerializeRuntimeSheets();
  }

  // Ревизия игры могла смениться на сервере (новая публикация контента).
  // Без перезагрузки страницы подтягиваем правила, чтобы окна боя видели
  // актуальные эффективности и прочие поля спек.
  watch(
    () => props.detail?.game.rulesRevision,
    async (next, prev) => {
      if (next == null || prev == null || next === prev || !props.detail) return;
      await loadRevision(props.detail.game.spaceId, next, gameId.value, loadSequence);
    },
  );

  function rematerializeRuntimeSheets(): void {
    const rules = revisionRules.value;
    if (rules.length === 0) return;
    const spaceId = props.detail.game.spaceId;
    const spaceCode = props.detail.game.spaceCode;
    const nextRuntime: Record<CombatEntityKey, GameRuntimeEntityProjection> = { ...runtimeByKey.value };
    for (const [key, projection] of Object.entries(nextRuntime)) {
      if (projection.projectionLevel !== 'full' || !projection.version) continue;
      try {
        nextRuntime[key as CombatEntityKey] = {
          ...projection,
          version: gameBattleSheetVersionService.rematerialize(projection.version, { spaceId, spaceCode, rules }),
        };
      } catch {
        nextRuntime[key as CombatEntityKey] = projection;
      }
    }
    runtimeByKey.value = nextRuntime;
    npcs.value = mergeBattleNpcSheets(npcs.value, nextRuntime);
  }

  function mergeBattleNpcSheets(
    current: GameNpc[],
    runtime: Record<CombatEntityKey, GameRuntimeEntityProjection>,
    payload?: GameBattleSheets,
  ): GameNpc[] {
    const byId = new Map(current.map((npc) => [npc.id, npc]));
    const npcRows = [
      ...(payload?.npcs ?? []),
      ...(payload?.sheets ?? []).filter((row) => row.type === 'npc').map((row) => ({ id: row.id, name: row.name })),
    ];
    let isChanged = false;
    for (const row of npcRows) {
      if (!byId.has(row.id)) {
        byId.set(row.id, toLegacyNpc({ id: row.id, name: row.name, actualVersion: 0, tags: [], folderCode: '' }));
        isChanged = true;
      }
    }

    const next = [...byId.values()].map((npc) => {
      const projection = runtime[`npc:${npc.id}` as CombatEntityKey];
      if (projection?.kind !== 'npc' || projection.projectionLevel !== 'full') return npc;
      if (npc.version === projection.version && npc.actualVersion === projection.actualVersion) return npc;
      isChanged = true;

      return { ...npc, version: projection.version, actualVersion: projection.actualVersion };
    });

    return isChanged ? next : current;
  }

  watch(
    () => props.active,
    (value) => {
      if (value) {
        void load();
      } else {
        disconnectRealtime();
      }
    },
    { immediate: true },
  );
  watch(
    () => props.detail.game.sessionRunning,
    () => {
      if (props.active) void load();
    },
  );

  watch(gameId, () => {
    realtimeCursor = 0;
    disconnectRealtime();
    gameBattleSheetsCache.invalidate();
    runtimeByKey.value = {};
    actualById.value = {};
    moderationByCharacterId.value = {};
    openWideStrike.value = null;
    if (props.active) void load();
  });

  // Авто-переключение селектора «от лица кого» на активного персонажа инициативы:
  // только если этот источник речи доступен текущему пользователю (его персонаж/НПС/роль).
  // Канонический выбор живёт здесь (ChatInput эмитит ручной выбор обратно) — его же
  // использует блок быстрых бросков вместо собственного селектора.
  const activeSpeakerKey = ref<string | null>(null);
  const lastTurnId = ref<string | null>(null);

  const initiativeKeys = ref<CombatEntityKey[]>([]);

  function onInitiativeParticipants(keys: string[]): void {
    initiativeKeys.value = keys as CombatEntityKey[];
    void loadRuntimeProjections(keys);
  }

  function onInitiativeRuntimeProjections(projections: GameRuntimeEntityProjection[]): void {
    for (const projection of projections) applyRuntimeProjection(projection);
  }

  // Боевая карточка: слайд-овер по клику на участника шкалы инициативы (CD-5).
  const cardOpen = ref(false);
  const cardKey = ref<CombatEntityKey | null>(null);

  // Ревизия оверлеев — счётчик мутаций боевых изменений: шкала инициативы перечитывает
  // оверлеи (Истощение) после правок в боевой карточке.
  const overlayRevision = ref(0);
  const battleRevision = ref(0);

  function onOverlayChanged(): void {
    overlayRevision.value += 1;
    // Состояния/эффекты пишутся отдельными командами и могут не двигать
    // battleVersion, поэтому кэш листов сбрасываем явно.
    if (gamePhpBattleContext.battleId !== null) {
      gameBattleSheetsCache.invalidate(gameId.value, gamePhpBattleContext.battleId);
    } else {
      gameBattleSheetsCache.invalidate(gameId.value);
    }
    if (!gamePhpMode.isEnabled()) {
      invalidateRuntimeProjections();
      void refreshProcessSessions();

      return;
    }
    const keys = cardKey.value ? [cardKey.value] : realtimeEntityKeys();
    void loadPhpBattleSheetProjections(keys, gameId.value);
    void refreshPendingEffects();
  }

  function onProcessAborted(payload: { entityKey: CombatEntityKey; name: string }): void {
    const next = { ...processSessionsByEntity.value };
    delete next[payload.entityKey];
    processSessionsByEntity.value = next;
    processNotice.value = processNoticeService.aborted(payload.name, payload.entityKey);
    battleRevision.value += 1;
    void refreshProcessSessions();
  }

  function continueNotifiedProcess(): void {
    const key = processNotice.value?.entityKey;
    processNotice.value = null;
    if (key) void onOpenCard(`process:continue:${key}`);
  }

  async function onStrikeRefresh(): Promise<void> {
    const keys = [hitAttackerKey.value, hitPhpDefenderKey.value].filter((key): key is CombatEntityKey => key !== null);
    await loadPhpBattleSheetProjections(keys, gameId.value);
    store.applyGameUpdate(await getGameApi().getGame(gameId.value));
    battleRevision.value += 1;
    void refreshPendingEffects();
    await tryOpenPhpStrike();
  }

  async function refreshProcessSessions(
    targetGameId: number = gameId.value,
    targetLoadSequence: number = loadSequence,
  ): Promise<void> {
    const processSessions = await getGameApi()
      .getProcessSessions(targetGameId)
      .catch(() => ({}));
    if (targetGameId !== gameId.value || targetLoadSequence !== loadSequence) return;
    processSessionsByEntity.value = processSessions;
  }

  async function onOpenCard(entityKey: string): Promise<void> {
    if (entityKey.startsWith('process:continue:')) {
      const processEntityKey = entityKey.slice('process:continue:'.length) as CombatEntityKey;
      if (
        !combatCardModelService.combatCardCanEdit(
          processEntityKey,
          props.canEdit,
          currentUser.value?.id ?? null,
          memberships.value,
        )
      )
        return;
      const nextStep = processSessionsByEntity.value[processEntityKey]?.availableSteps?.[0] ?? null;
      if (gamePhpMode.isEnabled() && nextStep && nextStep.execution !== 'strike') {
        if (
          gameChatSpeakerService.canSpeakAsEntity(
            processEntityKey,
            gameChatSpeakerService.buildOptions({
              user: currentUser.value,
              memberships: memberships.value,
              moderationByCharacterId: moderationByCharacterId.value,
              npcs: npcs.value,
              canEdit: props.canEdit,
            }),
          )
        ) {
          activeSpeakerKey.value = processEntityKey;
        }
        actionLaunchHint.value = null;
        actionOpen.value = true;

        return;
      }
      attackActorKey.value = processEntityKey;
      attackOpen.value = true;

      return;
    }
    const key = entityKey as CombatEntityKey;
    if (!combatCardModelService.combatCardCanEdit(key, props.canEdit, currentUser.value?.id ?? null, memberships.value))
      return;
    cardKey.value = key;
    cardOpen.value = true;
    try {
      await loadRuntimeProjection(key);
    } catch {
      // Legacy card remains available if the on-demand projection is unavailable.
    }
  }

  function onCloseCard(): void {
    cardOpen.value = false;
    cardKey.value = null;
  }

  function onContinueProcess(entityKey: CombatEntityKey): void {
    void onOpenCard(`process:continue:${entityKey}`);
  }

  // Действие у селектора «от лица кого»: открыть карточку выбранного участника (CD-5).
  async function toggleQuickRoll(entityKey: string, ruleCode: string): Promise<void> {
    const key = entityKey as CombatEntityKey;
    try {
      const current = quickRolls.value[key] ?? [];
      const next = current.includes(ruleCode)
        ? await getGameApi().removeQuickRoll(gameId.value, key, ruleCode)
        : await getGameApi().addQuickRoll(gameId.value, key, ruleCode);
      quickRolls.value = { ...quickRolls.value, [key]: next };
    } catch {
      // Прототип: сбой тумблера не блокирует интерфейс (запись остаётся прежней).
    }
  }

  watch(activeSpeakerKey, (key) => {
    if (key && key !== 'gm') void loadRuntimeProjections([key]);
  });

  const checkOpen = ref(false);
  /** Преднастроенная пара проверки из меню фигуры: цель клика. */
  const checkInitiatorKey = ref<CombatEntityKey | null>(null);
  const checkOpponentKey = ref<CombatEntityKey | null>(null);
  const actionOpen = ref(false);
  const actionLaunchHint = ref<ActionLaunchHint | null>(null);
  const attackOpen = ref(false);
  const attackActorKey = ref<CombatEntityKey | null>(null);
  const hitOpen = ref(false);
  const injuryOpen = ref(false);
  const spellOpen = ref(false);
  watch(
    () => [pendingSpellCast.value?.castId ?? null, spellOpen.value] as const,
    ([castId]) => {
      const pending = pendingSpellCast.value;
      if (castId === null || !pending || !canResolvePendingSpell.value) return;
      if (!pending.touch && spellOpen.value) return;
      saturationDialogOpen.value = true;
    },
    { immediate: true },
  );
  watch(pendingSpellCast, (pending) => {
    if (pending === null) saturationDialogOpen.value = false;
  });
  const spellCasterKey = ref<CombatEntityKey | null>(null);
  const spellLaunchContext = ref<SpellCastLaunchContext>({ kind: 'free' });
  /** Кого выбрал клик по фигуре: окно покажет только заклинания этого типа. */
  const spellTargetKind = ref<SpellTargetKind | null>(null);
  const resumeOffer = ref<CheckOffer | null>(null);
  const hitResumeOffer = ref<CheckOffer | null>(null);
  const hitAttackerKey = ref<CombatEntityKey | null>(null);
  const hitAttack = ref<AttackOverview | null>(null);
  const openWideStrike = ref<GamePhpOpenWideStrike | null>(null);
  /** Открытый серверный удар 1 → 1: источник данных шага защиты в диалоге. */
  const phpOpenStrike = ref<GamePhpOpenStrike | null>(null);
  const hitResumePhpStrike = ref(false);
  const hitPhpStrikeMode = ref(false);
  const hitPhpSpellCast = ref<GamePhpSpellCastPayload | null>(null);
  const hitPhpDefenderKey = ref<CombatEntityKey | null>(null);
  const hitPhpBound = ref(false);
  /** Реакция третьей стороны: окно поддержки открытого удара. */
  const reactionOpen = ref(false);
  const reactionOptions = ref<ReactionOffer[]>([]);
  const reactionStrike = ref<GamePhpOpenStrike | null>(null);
  /** Реакция на строку широкого удара: цель заявки в `context.target`. */
  const reactionWide = ref<GamePhpOpenWideStrike | null>(null);
  const reactionOfferKey = ref<string | null>(null);
  const reactionBusy = ref(false);
  const reactionError = ref<string | null>(null);
  const dismissedReactionKey = ref<string | null>(null);
  const minimizedReactionKey = ref<string | null>(null);
  const processActionContext = ref<ProcessActionContext | null>(null);
  const attackAction = ref<AttackAction | null>(null);
  const pendingOffers = ref<CheckOffer[]>([]);
  const dismissedOfferIds = ref<Set<number>>(new Set());
  /** Оферта, привязанная к открытому окну проверки: закрываем, когда она перестала быть pending. */
  const boundCheckOfferId = ref<number | null>(null);

  const speakerEntityKey = computed<CombatEntityKey | null>(() => {
    const key = activeSpeakerKey.value;
    if (key === null || key === 'gm') return null;

    return key as CombatEntityKey;
  });

  const pendingEffectsByKey = ref<Record<string, PendingActionEffect[]>>({});

  async function refreshPendingEffects(): Promise<void> {
    if (!gamePhpMode.isEnabled()) return;
    try {
      pendingEffectsByKey.value = await getGameApi().getPendingActionEffects(gameId.value);
    } catch {
      pendingEffectsByKey.value = {};
    }
  }

  /** Полная версия листа участника для подсказки о манёврах. */
  function versionOfEntityKey(key: CombatEntityKey | null): CharacterVersion | null {
    if (key === null) return null;
    if (key.startsWith('character:')) {
      return actualById.value[Number(key.slice('character:'.length))] ?? null;
    }
    if (key.startsWith('npc:')) {
      return npcs.value.find((entry) => entry.id === Number(key.slice('npc:'.length)))?.version ?? null;
    }

    return null;
  }

  /** Манёвры, которые можно совершить сразу после прошлого удара. */
  const maneuverHintOptions = computed(() => {
    if (!gamePhpMode.isEnabled()) return [];
    const key = speakerEntityKey.value;
    if (key === null) return [];
    const snapshot = lastStrikeService.snapshotOf(pendingEffectsByKey.value[key] ?? []);
    if (!snapshot) return [];
    const projection = runtimeByKey.value[key];
    const version = projection?.version ?? versionOfEntityKey(key);
    if (!version) return [];

    return strikeManeuverService.listAvailable(version.abilities ?? [], revisionRules.value, snapshot);
  });

  /** Процесс текущего участника, который ждёт выбора следующего шага. */
  const processAwaitingHint = computed<ProcessContinueHint | null>(() => {
    if (!gamePhpMode.isEnabled()) return null;
    // Пока открыт выбор действия, атаки или удар, человек уже выбирает:
    // вторая кнопка «Продолжить» поверх окна только мешает.
    if (actionOpen.value || attackOpen.value || hitOpen.value) return null;
    const key = speakerEntityKey.value;
    if (key === null) return null;
    if (
      !combatCardModelService.combatCardCanEdit(key, props.canEdit, currentUser.value?.id ?? null, memberships.value)
    ) {
      return null;
    }

    return processNoticeService.continueHint(processSessionsByEntity.value[key], revisionRules.value);
  });

  /**
   * Открытый удар, на который нужен ответ, но окно защиты закрыто.
   *
   * Плашка — точка входа после «Закрыть»: окно само больше не всплывёт,
   * а внутри окна набора атаки баннер уже есть.
   */
  const strikeAwaitingHint = computed<GameCombatStrikeHint | null>(() => {
    if (!gamePhpMode.isEnabled() || hitOpen.value) return null;
    const userId = currentUser.value?.id ?? null;
    const wide = gamePhpBattleContext.openWideStrike ?? openWideStrike.value;
    if (wide) {
      if (gameWideDefenseService.pendingTargets(wide).length === 0) return null;
      const canAnswer =
        gameWideDefenseService.canAnswerAny(wide, userId, memberships.value, canWriteStrike.value) ||
        canWriteStrike.value;
      if (!canAnswer) return null;

      return {
        text: 'Вас ждут: широкий удар ждёт ответа защитников.',
        actionLabel: 'Ответить на удар',
      };
    }
    const strike = gamePhpBattleContext.openStrike ?? phpOpenStrike.value;
    if (!strike) return null;
    // Защита уже записана: решение идёт в окне манёвра, а не в защите.
    if ((strike.awaiting ?? []).length > 0) return null;
    if (!gameStrikeDefenseService.canAnswerPending(strike, userId, memberships.value, canWriteStrike.value))
      return null;
    const owner = gameStrikeDefenseService.isDefenderOwner(strike, userId, memberships.value);
    const defenderName =
      strike.defenderKind === 'character'
        ? (gameStrikeDefenseService.defenderMembership(strike, memberships.value)?.characterName ??
          `#${strike.defenderId}`)
        : (npcs.value.find((npc) => npc.id === strike.defenderId)?.name ?? `НПС #${strike.defenderId}`);

    return {
      text: `Вас ждут: удар по «${defenderName}» ждёт защиты. Выберите реакцию.`,
      actionLabel: owner ? 'Ответить на удар' : 'Показать удар',
    };
  });

  const actionableOfferCount = computed(
    () =>
      pendingOffers.value.filter(
        (offer) =>
          gamePendingOfferService.isWaitingOnYou(offer, speakerEntityKey.value) &&
          !dismissedOfferIds.value.has(offer.id),
      ).length,
  );

  function isHitOffer(offer: CheckOffer): boolean {
    return gamePendingOfferService.isHitOffer(offer, hitCheckCode.value);
  }

  function pendingToResume(): CheckOffer | undefined {
    return (
      gamePendingOfferService.selectResume(
        pendingOffers.value,
        dismissedOfferIds.value,
        speakerEntityKey.value,
        props.canEdit,
        hitCheckCode.value,
        revisionRules.value.length > 0,
      ) ?? undefined
    );
  }

  let pendingBusy = false;
  let pendingQueued = false;

  async function refreshPendingOffers(): Promise<void> {
    if (pendingBusy) {
      pendingQueued = true;

      return;
    }
    pendingBusy = true;
    try {
      do {
        pendingQueued = false;
        await refreshPendingOffersNow();
      } while (pendingQueued);
    } finally {
      pendingBusy = false;
    }
  }

  async function refreshPendingOffersNow(): Promise<void> {
    const key = speakerEntityKey.value;
    const asGm = props.canEdit;
    if (!props.active || (key === null && !asGm)) {
      pendingOffers.value = [];

      return;
    }
    let loaded = false;
    try {
      pendingOffers.value = asGm
        ? await getGameApi().getCheckOffersForGame(gameId.value)
        : await getGameApi().getCheckOffersForEntity(gameId.value, key as CombatEntityKey);
      loaded = true;
    } catch {
      pendingOffers.value = [];
    }
    if (loaded) closeResolvedDialogs();
    if (revisionRules.value.length === 0) return;
    const first = gamePendingOfferService.selectResume(
      pendingOffers.value,
      dismissedOfferIds.value,
      key,
      asGm,
      hitCheckCode.value,
      true,
    );
    if (!checkOpen.value && !hitOpen.value && first) {
      await loadRuntimeProjections([first.initiator, first.opponent]);
      if (isHitOffer(first)) {
        hitResumeOffer.value = first;
        hitAttackerKey.value = first.initiator;
        hitAttack.value = null;
        hitOpen.value = true;
      } else {
        resumeOffer.value = first;
        checkOpen.value = true;
      }
    }
  }

  function closeResolvedDialogs(): void {
    const resolved = gamePendingOfferService.resolveClosedDialogs({
      pendingOffers: pendingOffers.value,
      checkOpen: checkOpen.value,
      boundCheckOfferId: boundCheckOfferId.value,
      resumeOffer: resumeOffer.value,
      hitOpen: hitOpen.value,
      hitResumeOffer: hitResumeOffer.value,
      hitAttack: hitAttack.value,
      hitAttackerKey: hitAttackerKey.value,
    });
    boundCheckOfferId.value = resolved.boundCheckOfferId;
    resumeOffer.value = resolved.resumeOffer;
    checkOpen.value = resolved.checkOpen;
    hitResumeOffer.value = resolved.hitResumeOffer;
    hitAttack.value = resolved.hitAttack;
    hitAttackerKey.value = resolved.hitAttackerKey;
    hitOpen.value = resolved.hitOpen;
  }

  function onCheckOfferBound(offerId: number | null): void {
    boundCheckOfferId.value = offerId;
  }

  function reopenOffer(offer: CheckOffer): void {
    if (revisionRules.value.length === 0) return;
    dismissedOfferIds.value = new Set([...dismissedOfferIds.value].filter((id) => id !== offer.id));
    if (isHitOffer(offer)) {
      hitResumeOffer.value = offer;
      hitAttackerKey.value = offer.initiator;
      hitAttack.value = null;
      hitOpen.value = true;

      return;
    }
    resumeOffer.value = offer;
    checkOpen.value = true;
  }

  async function openCheckLaunch(): Promise<void> {
    if (revisionRules.value.length === 0) return;
    if (speakerEntityKey.value) await loadRuntimeProjections([speakerEntityKey.value]);
    const existing = pendingToResume();
    if (existing) {
      reopenOffer(existing);

      return;
    }
    openNewCheck();
  }

  function openNewCheck(): void {
    resumeOffer.value = null;
    boundCheckOfferId.value = null;
    checkInitiatorKey.value = null;
    checkOpponentKey.value = null;
    checkOpen.value = true;
  }

  /**
   * Атака от выбранного лица по конкретной фигуре.
   *
   * Цель запоминается в `lastTargets`: окно атаки само подставит её, если она
   * есть среди доступных целей, и оставит возможность сменить.
   */
  async function openAttackFor(actorKey: CombatEntityKey, targetKey: CombatEntityKey): Promise<void> {
    await loadRuntimeProjections([actorKey]);
    lastTargets.setTarget(gameId.value, actorKey, targetKey);
    attackActorKey.value = actorKey;
    attackOpen.value = true;
  }

  /** Сотворение от выбранного лица с подстановкой цели клика. */
  async function openSpellFor(actorKey: CombatEntityKey, targetKey: CombatEntityKey): Promise<void> {
    await loadRuntimeProjections([actorKey]);
    lastTargets.setTarget(gameId.value, actorKey, targetKey);
    spellCasterKey.value = actorKey;
    spellLaunchContext.value = { kind: 'free' };
    // Цель клика решает, какие заклинания показывать: на себя — только self,
    // на другого — целевые и касания.
    spellTargetKind.value = actorKey === targetKey ? 'self' : 'entity';
    spellOpen.value = true;
  }

  /**
   * Проверка из меню фигуры: по другому — совместная, по себе — одиночная.
   *
   * Сброс `resumeOffer`/`boundCheckOfferId` обязателен: иначе окно покажет
   * ранее привязанное предложение вместо выбранной цели.
   */
  async function openCheckFor(actorKey: CombatEntityKey, targetKey: CombatEntityKey): Promise<void> {
    if (revisionRules.value.length === 0) return;
    await loadRuntimeProjections([actorKey]);
    resumeOffer.value = null;
    boundCheckOfferId.value = null;
    checkInitiatorKey.value = actorKey;
    checkOpponentKey.value = targetKey === actorKey ? null : targetKey;
    checkOpen.value = true;
  }

  /** Есть ли у действующего лица заклинание под выбранный тип цели. */
  function canCastSpellAt(casterKey: CombatEntityKey, targetKey: CombatEntityKey): boolean {
    // Сначала живой лист: проекция может быть частичной и без инвентаря,
    // а записанные заклинания живут именно в строках предметов.
    const version =
      versionOfEntityKey(casterKey) ??
      runtimeByKey.value[casterKey]?.version ??
      combatCardModelService.combatCardModel(
        casterKey,
        memberships.value,
        npcs.value,
        props.canEdit,
        currentUser.value?.id ?? null,
        null,
        runtimeByKey.value[casterKey] ?? null,
      ).effectiveVersion;

    return spellTargetAvailabilityService.hasSpellForTarget(
      version,
      revisionRules.value,
      casterKey === targetKey ? 'self' : 'entity',
    );
  }

  /** Может ли пользователь говорить от лица фигуры: источник речи из чата. */
  function canActAs(key: string): boolean {
    return gameChatSpeakerService.canSpeakAsEntity(
      key,
      gameChatSpeakerService.buildOptions({
        user: currentUser.value,
        memberships: memberships.value,
        moderationByCharacterId: moderationByCharacterId.value,
        npcs: npcs.value,
        canEdit: props.canEdit,
      }),
    );
  }

  async function openActionLaunch(): Promise<void> {
    if (speakerEntityKey.value) await loadRuntimeProjections([speakerEntityKey.value]);
    actionLaunchHint.value = null;
    actionOpen.value = true;
  }

  async function onLaunchStateAction(hint: ActionLaunchHint): Promise<void> {
    await loadRuntimeProjections(
      [speakerEntityKey.value, hint.targetKey].filter((key): key is CombatEntityKey => key !== null),
    );
    actionLaunchHint.value = hint;
    actionOpen.value = true;
  }

  function onActionClosed(open: boolean): void {
    actionOpen.value = open;
    if (!open) actionLaunchHint.value = null;
  }

  function onCheckClosed(open: boolean): void {
    if (open) return;
    if (resumeOffer.value) dismissedOfferIds.value = new Set([...dismissedOfferIds.value, resumeOffer.value.id]);
    resumeOffer.value = null;
    boundCheckOfferId.value = null;
    checkInitiatorKey.value = null;
    checkOpponentKey.value = null;
    checkOpen.value = false;
    void refreshPendingOffers();
  }

  function onHitClosed(open: boolean, refresh = true): void {
    if (open) return;
    const current = hitResumeOffer.value;
    const key = speakerEntityKey.value;
    const waitingKey =
      current && current.status === 'pending'
        ? current.waitingOn === 'covering'
          ? (current.waitingOnCoverers?.[0] ?? null)
          : current.waitingOn === 'opponent'
            ? current.opponent
            : current.initiator
        : null;
    if (current && (props.canEdit || (key !== null && key === waitingKey))) {
      dismissedOfferIds.value = new Set([...dismissedOfferIds.value, current.id]);
    }
    hitResumeOffer.value = null;
    hitAttack.value = null;
    processActionContext.value = null;
    attackAction.value = null;
    hitAttackerKey.value = null;
    hitResumePhpStrike.value = false;
    hitPhpStrikeMode.value = false;
    hitPhpSpellCast.value = null;
    hitPhpDefenderKey.value = null;
    hitPhpBound.value = false;
    hitOpen.value = false;
    if (refresh) void refreshPendingOffers();
  }

  /** После действия в PHP-окне удара помнит, что окно привязано к серверному удару. */
  function onHitSettled(): void {
    openWideStrike.value = gamePhpBattleContext.openWideStrike;
    if (
      hitPhpStrikeMode.value &&
      (gamePhpBattleContext.openStrike !== null || gamePhpBattleContext.openWideStrike !== null)
    ) {
      hitPhpBound.value = true;
    }
    if (gamePhpMode.isEnabled()) onOverlayChanged();
    void refreshPendingOffers();
  }

  async function onLaunchHit(payload: { attackerKey: CombatEntityKey; attack: AttackOverview }): Promise<void> {
    await loadRuntimeProjections([payload.attackerKey]);
    hitResumeOffer.value = null;
    attackAction.value = null;
    hitAttackerKey.value = payload.attackerKey;
    hitAttack.value = payload.attack;
    hitResumePhpStrike.value = false;
    hitPhpDefenderKey.value = null;
    hitOpen.value = true;
  }

  async function onLaunchProcessStep(payload: ProcessActionContext & { attack: AttackOverview }): Promise<void> {
    await loadRuntimeProjections([payload.session.entityKey]);
    hitResumeOffer.value = null;
    attackAction.value = null;
    hitAttackerKey.value = payload.session.entityKey;
    hitAttack.value = payload.attack;
    processActionContext.value = { session: payload.session, stepCode: payload.stepCode };
    hitOpen.value = true;
  }

  async function openAttackLaunch(): Promise<void> {
    const initiativeActorKey =
      props.canEdit && lastTurnId.value && lastTurnId.value !== 'gm'
        ? (lastTurnId.value as CombatEntityKey)
        : speakerEntityKey.value;
    if (initiativeActorKey) await loadRuntimeProjections([initiativeActorKey]);
    attackActorKey.value = initiativeActorKey;
    attackOpen.value = true;
  }

  function onAttackClosed(open: boolean): void {
    attackOpen.value = open;
    if (!open) attackActorKey.value = null;
  }

  async function onLaunchAttack(payload: AttackAction): Promise<void> {
    await loadRuntimeProjections([payload.initiator, ...payload.strikes.map((strike) => strike.targetKey)]);
    attackAction.value = payload;
    hitAttackerKey.value = payload.initiator;
    hitAttack.value = payload.strikes[0]?.profile ?? null;
    hitPhpSpellCast.value = null;
    processActionContext.value = payload.source.kind === 'process' ? payload.source.process : null;
    hitResumeOffer.value = null;
    hitResumePhpStrike.value = false;
    hitPhpStrikeMode.value = gamePhpMode.isEnabled();
    hitPhpDefenderKey.value = payload.strikes[0]?.targetKey ?? null;
    hitPhpBound.value = false;
    hitOpen.value = true;
  }

  async function onLaunchTouchCast(payload: {
    attack: AttackAction;
    spellCast: GamePhpSpellCastPayload;
  }): Promise<void> {
    await onLaunchAttack(payload.attack);
    hitPhpSpellCast.value = payload.spellCast;
  }

  function onLaunchInjury(): void {
    injuryOpen.value = true;
  }

  async function openSpellLaunch(): Promise<void> {
    if (speakerEntityKey.value) await loadRuntimeProjections([speakerEntityKey.value]);
    spellCasterKey.value = null;
    spellLaunchContext.value = { kind: 'free' };
    spellTargetKind.value = null;
    spellOpen.value = true;
  }

  async function onLaunchChargeCast(payload: { casterKey: CombatEntityKey; sustainId: string }): Promise<void> {
    await loadRuntimeProjections([payload.casterKey]);
    spellCasterKey.value = payload.casterKey;
    spellLaunchContext.value = { kind: 'charge_spend', sustainId: payload.sustainId };
    spellTargetKind.value = null;
    spellOpen.value = true;
  }

  /**
   * Фоновая вкладка не держит воркер сервера: поток закрывается, а при
   * возврате подписка восстанавливается с последнего курсора.
   */
  function onVisibilityChange(): void {
    if (document.visibilityState === 'hidden') {
      disconnectRealtime();

      return;
    }
    void refreshPendingOffers();
    if (props.active) resumeRealtime();
  }

  watch(
    () => [props.active, activeSpeakerKey.value, gameId.value] as const,
    ([active]) => {
      if (!active) return;
      void refreshPendingOffers();
    },
    { immediate: true },
  );

  onMounted(() => {
    document.addEventListener('visibilitychange', onVisibilityChange);
  });

  onUnmounted(() => {
    document.removeEventListener('visibilitychange', onVisibilityChange);
    battleRefresh.dispose();
    chatRefresh.dispose();
    disconnectRealtime();
  });
  const sceneStore = useGameScenesStore();
  const strikeDistance = new GameSceneStrikeDistanceService();
  const areaTargets = new GameSceneAreaTargetService();

  /** Предпросмотр конуса по сцене: читает стор лениво, как и дистанция удара. */
  const resolveAreaPreview = (
    initiator: CombatEntityKey,
    size: DimensionalNumberValue,
    direction: number | null = null,
  ): SceneSpellAreaPreview | null => {
    const sceneId = gamePhpBattleContext.sceneId;
    if (sceneId === null) return null;
    if (sceneStore.state === null || sceneStore.geometry === null || sceneStore.state.sceneId !== sceneId) {
      return areaTargets.empty('scene_mismatch');
    }
    if (sceneStore.geometry.battlegroundPolicy !== 'assisted') return null;

    return areaTargets.resolvePreview({
      pieces: Object.values(sceneStore.pieces),
      boards: sceneStore.geometry.boards,
      elements: sceneStore.geometry.elements,
      enclosures: sceneStore.geometry.enclosures,
      resolution: sceneStore.geometry.resolution,
      geometryVersion: sceneStore.geometry.geometryVersion,
      casterKey: initiator,
      size,
      direction,
    });
  };

  /**
   * Дистанция удара по сцене для окна удара.
   *
   * Метод читает стор лениво: снимок в замыкании застыл бы на моменте
   * открытия панели и не заметил сдвиг фигуры.
   */
  const spatialResolver: ISpatialResolver = {
    resolveStrikeDistance: (initiator, target) => {
      const sceneId = gamePhpBattleContext.sceneId;
      if (sceneId === null) return null;
      if (sceneStore.state === null || sceneStore.geometry === null || sceneStore.state.sceneId !== sceneId) {
        return { distance: null, reason: 'scene_mismatch' };
      }

      return strikeDistance.resolve({
        pieces: Object.values(sceneStore.pieces),
        boards: sceneStore.geometry.boards,
        elements: sceneStore.geometry.elements,
        enclosures: sceneStore.geometry.enclosures,
        resolution: sceneStore.geometry.resolution,
        geometryVersion: sceneStore.geometry.geometryVersion,
        initiatorKey: initiator,
        targetKey: target,
      });
    },
    resolveSpellDistance: (initiator, target) => {
      const sceneId = gamePhpBattleContext.sceneId;
      if (sceneId === null) return null;
      if (sceneStore.state === null || sceneStore.geometry === null || sceneStore.state.sceneId !== sceneId) {
        return { distance: null, reason: 'scene_mismatch' };
      }
      if (sceneStore.geometry.battlegroundPolicy !== 'assisted') return null;

      return strikeDistance.resolve({
        pieces: Object.values(sceneStore.pieces),
        boards: sceneStore.geometry.boards,
        elements: sceneStore.geometry.elements,
        enclosures: sceneStore.geometry.enclosures,
        resolution: sceneStore.geometry.resolution,
        geometryVersion: sceneStore.geometry.geometryVersion,
        initiatorKey: initiator,
        targetKey: target,
      });
    },
    isSpellSceneActive: () => {
      const sceneId = gamePhpBattleContext.sceneId;
      if (sceneId === null) return false;
      if (sceneStore.state === null || sceneStore.geometry === null || sceneStore.state.sceneId !== sceneId) {
        return false;
      }

      return sceneStore.geometry.battlegroundPolicy === 'assisted';
    },
    resolveSpellAreaTargets: (initiator, size, direction = null) => {
      const preview = resolveAreaPreview(initiator, size, direction);
      if (preview === null) return null;

      return { keys: preview.keys, reason: preview.reason };
    },
    resolveSpellAreaPreview: resolveAreaPreview,
  };

  const model = reactive({
    gameId,
    chatId,
    spaceId,
    rulesRevision,
    canEdit,
    canWriteStrike,
    currentUserId,
    userNames,
    sessionRunning,
    showStartGame,
    showStopSession,
    statusUpdating,
    statusNotice,
    statusError,
    loadError,
    actionableOfferCount,
    hasReaction,
    reactionLabel,
    maneuverHintOptions,
    processAwaitingHint,
    strikeAwaitingHint,
    pendingSpellCast,
    pendingSpellCastName,
    canResolvePendingSpell,
    saturationDialogOpen,
    eligibleMemberships,
    memberships,
    npcs,
    moderationByCharacterId,
    revisionRules,
    mechanics,
    runtimeByKey,
    quickRolls,
    liveSheetByKey,
    currentSpeedByKey,
    movementFromMap,
    processSessionsByEntity,
    concomitantByKey,
    battleMarks,
    overlayRevision,
    battleRevision,
    activeSpeakerKey,
    initiativeKeys,
    cardOpen,
    cardKey,
    checkOpen,
    checkInitiatorKey,
    checkOpponentKey,
    actionOpen,
    attackOpen,
    hitOpen,
    injuryOpen,
    spellOpen,
    reactionOpen,
    reactionBusy,
    reactionError,
    reactionOptions,
    actualTargetWindow,
    maneuverWindow,
    maneuverOption,
    actionLaunchHint,
    attackActorKey,
    hitAttackerKey,
    hitAttack,
    attackAction,
    resumeOffer,
    hitResumeOffer,
    hitResumePhpStrike,
    openWideStrike,
    phpOpenStrike,
    hitPhpDefenderKey,
    hitPhpSpellCast,
    processActionContext,
    spellCasterKey,
    spellLaunchContext,
    spellTargetKind,
    ensureSessionForInitiative,
    ensureRuntimeProjection,
    ensureRuntimeProjectionsForInitiative,
    maneuverOptionLabel,
    strikeActorName,
    canCastSpellAt,
    canActAs,
    setActiveSpeakerKey,
    spatialResolver,
  }) as unknown as GameCombatPanelModel;

  const bridge = reactive({
    memberships,
    npcs,
    moderationByCharacterId,
    revisionRules,
    mechanics,
    activeSpeakerKey,
    statusNotice,
    statusError,
    loadError,
    processNotice,
    setActiveSpeakerKey,
    openEntity: onOpenCard,
    reload: load,
    clearProcessNotice: () => {
      processNotice.value = null;
    },
    continueProcess: continueNotifiedProcess,
  }) as unknown as GameCombatBridge;

  const actions: GameCombatPanelActions = {
    load,
    startSession,
    stopSession,
    openCheckLaunch,
    openNewCheck,
    openCheckFor,
    openActionLaunch,
    openAttackLaunch,
    openAttackFor,
    openSpellLaunch,
    openSpellFor,
    openReactionFromMenu,
    toggleQuickRoll,
    onOpenCard,
    onCloseCard,
    onContinueProcess,
    onOverlayChanged,
    onStrikeRefresh,
    onInitiativeParticipants,
    onInitiativeRuntimeProjections,
    onProcessAborted,
    continueNotifiedProcess,
    onCheckClosed,
    onCheckOfferBound,
    refreshPendingOffers,
    onActionClosed,
    onLaunchProcessStep,
    onAttackClosed,
    onLaunchAttack,
    onHitClosed,
    onHitSettled,
    onLaunchHit,
    onAnswerPhpStrike,
    onReactionClosed,
    onReactionRefused,
    onReactionSubmit,
    chooseActualTarget,
    refreshStrikeWindow,
    submitManeuver,
    onLaunchTouchCast,
    onLaunchInjury,
    onLaunchChargeCast,
    onLaunchStateAction,
    onSpellSettled,
    refreshAfterSpellCast,
    refreshAfterAction,
    beginMovement: beginMovementRefresh,
    endMovement: endMovementRefresh,
    setSaturationDialogOpen: (open) => {
      saturationDialogOpen.value = open;
    },
    setSpellOpen: (open) => {
      spellOpen.value = open;
    },
    setInjuryOpen: (open) => {
      injuryOpen.value = open;
    },
    setManeuverOption: (option) => {
      maneuverPicked.value = option;
    },
    clearProcessNotice: () => {
      processNotice.value = null;
    },
    setMovementFromMap: (active: boolean) => {
      movementFromMap.value = active;
    },
  };

  return { model, bridge, actions };
}
