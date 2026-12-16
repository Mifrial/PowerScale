import { computed, nextTick, onBeforeUnmount, onMounted, ref, toRaw, watch } from 'vue';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';
import type { GameSceneMoveTarget } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMoveTarget';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { GameSceneActorSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneActorSummary';
import type { GameSceneWorkspaceProps } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceProps';
import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { GameScenePolicyConflict } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePolicyConflict';
import type { GameBattlegroundPolicy } from '@/modules/Roleplay/Game/Dto/Scene/GameBattlegroundPolicy';
import type { SceneCanvasHandle } from '@/modules/Roleplay/Game/Dto/Scene/SceneCanvasHandle';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneWaypoint } from '@/modules/Roleplay/Scene/Dto/SceneWaypoint';
import type { SceneAreaPreview } from '@/modules/Roleplay/Scene/Dto/SceneAreaPreview';
import type { SceneFogOverlay } from '@/modules/Roleplay/Scene/Dto/SceneFogOverlay';
import type { SceneActorAura } from '@/modules/Roleplay/Scene/Dto/SceneActorAura';
import type { SceneActorCaption } from '@/modules/Roleplay/Scene/Dto/SceneActorCaption';
import type { SceneDistanceHint } from '@/modules/Roleplay/Scene/Dto/SceneDistanceHint';
import type { SceneFacingHandle } from '@/modules/Roleplay/Scene/Dto/SceneFacingHandle';
import type { SceneMovementPlanResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanResult';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPending } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPending';
import type { SceneMovementExecutionResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementExecutionResult';
import { GAME_SCENE_MOVEMENT_PLAN_FAILURES } from '@/modules/Roleplay/Game/Constant/Scene/GAME_SCENE_MOVEMENT_PLAN_FAILURES';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { useGameSceneFogPreferences } from '@/modules/Roleplay/Game/Composables/useGameSceneFogPreferences';
import { canStartPiecePlacement } from '@/modules/Roleplay/Game/Service/GameScenePlacementPolicy';
import { GameSceneChangeParser } from '@/modules/Roleplay/Game/Service/GameSceneChangeParser';
import { gameSceneErrorMessage } from '@/modules/Roleplay/Game/Service/GameSceneErrorMessages';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import { GameSceneGridSnapService } from '@/modules/Roleplay/Game/Service/GameSceneGridSnapService';
import { GameScenePlacementValidator } from '@/modules/Roleplay/Game/Service/GameScenePlacementValidator';
import { GameSceneContactSnapService } from '@/modules/Roleplay/Game/Service/GameSceneContactSnapService';
import { GameScenePathClearanceService } from '@/modules/Roleplay/Game/Service/GameScenePathClearanceService';
import { GameSceneDistanceHintService } from '@/modules/Roleplay/Game/Service/GameSceneDistanceHintService';
import { GameSceneRouteService } from '@/modules/Roleplay/Game/Service/GameSceneRouteService';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { GameRealtimeEventQueue } from '@/modules/Roleplay/Game/Service/GameRealtimeEventQueue';
import { gameScenePlayModelService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayModelService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';
import { gameScenePlayStateService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayStateService';
import { gameSceneMovementCatalogService } from '@/modules/Roleplay/Game/Service/Instance/gameSceneMovementCatalogService';
import { gameSceneMovementPlannerService } from '@/modules/Roleplay/Game/Service/Instance/gameSceneMovementPlannerService';
import { scenePerfTraceService } from '@/modules/Roleplay/Scene/init';
import { gameSceneTurnPlannerService } from '@/modules/Roleplay/Game/Service/Instance/gameSceneTurnPlannerService';
import { gameSceneMovementExecutor } from '@/modules/Roleplay/Game/Service/Instance/gameSceneMovementExecutor';
import { gameSceneMovementPendingStore } from '@/modules/Roleplay/Game/Service/Instance/gameSceneMovementPendingStore';
import { gameSceneEffectBus } from '@/modules/Roleplay/Game/Service/Instance/gameSceneEffectBus';
import { gameSceneSpellAim } from '@/modules/Roleplay/Game/Service/Instance/gameSceneSpellAim';
import { GameSceneEffectResolver } from '@/modules/Roleplay/Game/Service/GameSceneEffectResolver';
import { GAME_SCENE_EFFECT } from '@/modules/Roleplay/Game/Constant/Scene/GAME_SCENE_EFFECT';
import type { GameSceneEffectOrder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectOrder';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import { SCENE_FX_SHEETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';
import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';
import { SceneUnits, sceneEffectSheetService, useSceneRenderPreferences } from '@/modules/Roleplay/Scene/init';
import { characterBodyService } from '@/modules/Roleplay/Character/init';
import { getGameApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';

/** Состояние просмотра сцены: загрузка, CAS-действия, SSE, фазы, движение и проекции. */
export function useGameScenePlay(
  props: Pick<
    GameSceneWorkspaceProps,
    | 'gameId'
    | 'sceneId'
    | 'onStateChanged'
    | 'battleRoster'
    | 'movementBridge'
    | 'pieceStatuses'
    | 'onBattleChanged'
    | 'onMovementBegin'
    | 'onMovementEnd'
  >,
) {
  const store = useGameScenesStore();
  const parser = new GameSceneChangeParser();
  const gridSnap = new GameSceneGridSnapService();
  const placementValidator = new GameScenePlacementValidator();
  const contactSnap = new GameSceneContactSnapService();
  const distanceHintsService = new GameSceneDistanceHintService();
  const pathClearance = new GameScenePathClearanceService();
  const routeService = new GameSceneRouteService();
  const units = new SceneUnits();
  const surfaces = new GameSceneSurfaceService();
  const effectResolver = new GameSceneEffectResolver();
  const stateService = gameScenePlayStateService;
  const rosterService = gameScenePlayRosterService;
  const modelService = gameScenePlayModelService;

  const fogPreferences = useGameSceneFogPreferences();
  const geometry = computed(() => store.geometry);
  const state = computed(() => store.state);
  /** Видимые при тумане фигуры; null — фильтр не нужен. */
  const fogPieceIds = computed<ReadonlySet<number> | null>(() => {
    const fog = store.fog;
    if (fog === null || !fog.enabled) return null;
    if (fog.isMaster && fogPreferences.masterSeeAll.value) return null;
    if (!Array.isArray(fog.visiblePieceIds)) return null;

    return new Set(fog.visiblePieceIds);
  });
  const pieces = computed(() => {
    const all = Object.values(store.pieces);
    const visible = fogPieceIds.value;

    return visible === null ? all : all.filter((piece) => visible.has(piece.id));
  });
  /** Состав отдельно от фигур: только у него есть Character id для пары боя. */
  const rosterPieces = computed(() => new Map(store.roster.map((piece) => [piece.id, piece])));
  const loading = computed(() => store.loading);
  const loadError = computed(() => store.error);
  /**
   * Сцена и фигуры реально загружены.
   *
   * Сверяем `state.sceneId` с заказанной сценой: `loading = false` на старой
   * сцене не должен считаться загрузкой новой. Пустой список фигур — валидный
   * случай, поэтому `pieces.length` здесь не участвует.
   */
  const loaded = computed(
    () => !store.loading && state.value !== null && geometry.value !== null && state.value.sceneId === props.sceneId,
  );

  const canEdit = computed(() => stateService.canEdit(state.value));
  const canEditGeometry = computed(() => stateService.canEditGeometry(state.value));
  const canManageParticipants = computed(() => stateService.canManageParticipants(state.value));
  const showDeployZones = computed(() => stateService.showDeployZones(state.value));
  const canSetCurrent = computed(() => stateService.canSetCurrent(state.value));
  const sceneStatusLabel = computed(() => stateService.statusLabel(state.value));
  const sceneStatusColor = computed(() => stateService.statusColor(state.value));
  const phaseLabel = computed(() => stateService.phaseLabel(state.value));

  const activeBoardId = ref<number | null>(null);
  const canvas = ref<SceneCanvasHandle | null>(null);
  const characters = ref<GameCharacterMembership[]>([]);
  const actionLoading = ref(false);
  const actionError = ref<string | null>(null);
  const dragPreview = ref<Record<number, { x: number; y: number; boardId?: number; invalid?: boolean }>>({});
  /** Фигура, ожидающая клика по полю: постановка вместо центра. */
  const placingPieceId = ref<number | null>(null);
  const selectedPieceId = ref<number | null>(null);
  const actionMode = ref<'select' | 'move'>('select');
  const moveTarget = ref<GameSceneMoveTarget | null>(null);
  /** Призрак точки под курсором: куда клик поставит фигуру или маркер хода. */
  const hoverTarget = ref<GameSceneMoveTarget | null>(null);
  /** Фигура призрака: её радиус задаёт размер кольца и основания. */
  const hoverPiece = ref<GamePiece | null>(null);
  /** Крыша скрыта по умолчанию: её видимость решает, доступен ли верхний уровень. */
  const roofVisible = ref(false);
  /** Личные настройки вида: анимации и разрешение карты, общие с редактором. */
  const viewPreferences = useSceneRenderPreferences();
  /** Окно настроек вида открывается из рейла команд. */
  const viewSettingsOpen = ref(false);
  const pendingPhase = ref<GameScenePhase | null>(null);
  /** Старт из оболочки: после расстановки сцена должна стать текущей. */
  const pendingMakeCurrent = ref(false);
  /** Информационный маршрут: только линия и подпись, перенос им не ограничивается. */
  const moveRoute = ref<SceneNavRoute | null>(null);
  /** План проверяемого движения и причина отказа. */
  const movementPlan = ref<SceneMovementPlanResult | null>(null);
  /** Маркер шага под курсором: подсказка к плану. */
  const waypointHover = ref<SceneWaypoint | null>(null);
  /** Желаемый взгляд после шага: выбран на кольце цели. */
  const desiredFacing = ref<number | null>(null);
  /** Живой взгляд под курсором во время перетаскивания кольца. */
  const facingPreview = ref<number | null>(null);
  /** Остаток маршрута, который продолжится в следующий ход этого же актора. */
  const movementPending = ref<SceneMovementPending | null>(null);
  /** Многотуровой маршрут: выбор «остановиться / не останавливаться / отмена». */
  const movementChoiceOpen = ref(false);
  /** Конфликты, помешавшие включить проверяемую сцену. */
  const policyConflicts = ref<GameScenePolicyConflict[]>([]);
  const policyDialogOpen = ref(false);
  /** Намеренный перенос ведущего: точка и фигура до подтверждения. */
  const masterMove = ref<{
    pieceId: number;
    label: string;
    boardId: number;
    x: number;
    y: number;
    surfaceLevel: number;
  } | null>(null);

  const characterNames = computed(
    () => new Map(characters.value.map((character) => [character.characterId, character.characterName])),
  );
  const selectedPiece = computed(() => {
    const piece = selectedPieceId.value === null ? null : (store.pieces[selectedPieceId.value] ?? null);
    if (piece === null) return null;
    const visible = fogPieceIds.value;

    return visible !== null && !visible.has(piece.id) ? null : piece;
  });
  const spellAimActive = computed(() => gameSceneSpellAim.state.active);
  /** Возможности выбранной фигуры: кэш на время выбора, чтобы превью взгляда не собирало каталог. */
  const activeCapabilities = computed<SceneMovementCapability[]>(() => {
    const piece = selectedPiece.value;

    return piece === null ? [] : capabilitiesOf(piece);
  });
  const objectPieces = computed(() =>
    pieces.value
      .filter((piece) => piece.pieceKind === 'object' || piece.pieceKind === 'decor')
      .slice()
      .sort((left, right) => left.id - right.id),
  );
  const rosterEntries = computed(() => rosterService.rosterEntries(store.roster));
  const activeBoard = computed(() => geometry.value?.boards.find((board) => board.id === activeBoardId.value) ?? null);
  const activeBoardName = computed(() => activeBoard.value?.name ?? 'не выбрано');
  const roofElements = computed(() => modelService.roofElements(geometry.value, activeBoardId.value));
  const isFreeform = computed(() => geometry.value?.battlegroundPolicy === 'freeform');
  const isAssisted = computed(() => geometry.value?.battlegroundPolicy === 'assisted');
  /** Проверяемая сцена в игре: ручной перенос запрещён, ход считает сервер. */
  const isAssistedActive = computed(() => isAssisted.value && state.value?.status === 'active');
  const fogEnabled = computed(() => store.fog?.enabled ?? geometry.value?.fogEnabled ?? false);
  const isFogMaster = computed(() => store.fog?.isMaster === true);
  const canToggleMasterFog = computed(() => isFogMaster.value && fogEnabled.value);
  const fogOverlay = computed<SceneFogOverlay | null>(() => {
    const fog = store.fog;
    if (fog === null || !fog.enabled) return null;
    if (fog.isMaster && fogPreferences.masterSeeAll.value) return null;

    return { boards: fog.boards, memories: fog.memories };
  });
  /**
   * Ключ боя фигуры по составу сцены.
   *
   * В `pieces` у персонажа нет Character id: он приходит только в отдельном
   * составе. НПС адресуется своим actorId и без состава.
   */
  function combatKeyOf(piece: GamePiece): CombatEntityKey | null {
    const source = piece.rosterId == null ? (rosterPieces.value.get(piece.id) ?? piece) : piece;

    return rosterService.combatKeys([source])[0] ?? null;
  }

  /** Выбранная фигура в терминах боя: по нему открываются действия. */
  const selectedCombatKey = computed<CombatEntityKey | null>(() => {
    const piece = selectedPiece.value;

    return piece === null ? null : combatKeyOf(piece);
  });
  /**
   * Расстояние до поставленного силуэта: только во время игры.
   *
   * Для freeform берём маршрут; без маршрута и без навигации — прямую между
   * точками в тех же единицах. Пока маркер не поставлен, подписи нет.
   */
  const moveDistanceLabel = computed<string | null>(() => {
    if (state.value?.status !== 'active') return null;
    const resolution = geometry.value?.resolution ?? 64;
    if (moveRoute.value !== null) return routeService.distance(moveRoute.value, resolution);
    const piece = selectedPiece.value;
    const target = moveTarget.value;
    if (piece === null || target === null) return null;
    if (isFreeform.value || piece.boardId !== target.boardId) return null;

    return routeService.straightDistance([piece.x, piece.y], [target.x, target.y], resolution);
  });
  /** План состоит только из поворота: маршрута и дистанции нет. */
  const isTurnPlan = computed(() => {
    const plan = movementPlan.value?.plan;

    return (
      plan !== null &&
      plan !== undefined &&
      plan.steps.length > 0 &&
      plan.steps.every((step) => step.distanceUnits === 0)
    );
  });

  /**
   * Ручка взгляда на карте.
   *
   * В плане движения — на призраке цели, чтобы выбрать взгляд после шага.
   * Без маршрута — на выбранной фигуре для платного поворота на месте.
   */
  const facingHandle = computed<SceneFacingHandle | null>(() => {
    if (!isAssistedActive.value || spellAimActive.value) return null;
    const piece = selectedPiece.value;
    if (piece === null || piece.boardId === null) return null;
    const capabilities = activeCapabilities.value;
    if (capabilities.length === 0) return null;
    const plan = movementPlan.value?.plan ?? null;
    const target = moveTarget.value;
    if (target !== null) {
      const last = plan?.steps[plan.steps.length - 1];
      const free = plan === null ? null : freeTurnInfo(plan, capabilities);
      const facing = facingPreview.value ?? desiredFacing.value ?? last?.facingAfter ?? piece.facing;

      return {
        boardId: target.boardId,
        x: target.x,
        y: target.y,
        radius: piece.radius,
        facing,
        freeFrom: free?.from ?? null,
        freeDegrees: free?.degrees ?? 0,
        turnCost: free?.cost ?? cheapestTurnCost(capabilities),
        chosen: facingPreview.value !== null || desiredFacing.value !== null,
      };
    }
    if (target === null && canTurn(capabilities)) {
      const planFacing = plan?.steps[0]?.facingAfter ?? piece.facing;
      const facing = facingPreview.value ?? desiredFacing.value ?? planFacing;

      return {
        boardId: piece.boardId,
        x: piece.x,
        y: piece.y,
        radius: piece.radius,
        facing,
        freeFrom: null,
        freeDegrees: 0,
        turnCost: cheapestTurnCost(capabilities),
        chosen: facingPreview.value !== null || desiredFacing.value !== null,
      };
    }

    return null;
  });

  /** Взгляд выбранной фигуры во время платного поворота: ещё не применён. */
  const pieceFacingPreview = computed<{ pieceId: number; facing: number } | null>(() => {
    const piece = selectedPiece.value;
    if (piece === null || moveTarget.value !== null || facingHandle.value === null) return null;

    return { pieceId: piece.id, facing: facingHandle.value.facing };
  });

  /**
   * Вторая строка под именем фигуры: текущие ОД или состояние.
   *
   * Статусы приходят только по видимым листам боя, поэтому скрытый профиль
   * не получает подписи. Имя без статуса остаётся одной строкой.
   */
  const actorCaptions = computed<ReadonlyMap<number, SceneActorCaption>>(() => {
    const statuses = props.pieceStatuses;
    const captions = new Map<number, SceneActorCaption>();
    if (statuses == null) return captions;

    for (const piece of pieces.value) {
      const key = combatKeyOf(piece);
      if (key === null) continue;
      const status = statuses[key];
      if (status === undefined) continue;
      if (status.dead) {
        captions.set(piece.id, { text: 'Мёртв', alert: true });
      } else if (status.unconscious) {
        captions.set(piece.id, { text: 'Без сознания', alert: true });
      } else if (status.actionPoints !== null) {
        captions.set(piece.id, { text: `${status.actionPoints} ОД` });
      }
    }

    return captions;
  });

  /**
   * Ауры состояний на видимых фигурах.
   *
   * Источник тот же, что у подписей: листы, которые сервер отдал игроку.
   * Скрытый профиль ауру не получает, хотя бы у него и был заряд.
   */
  const actorAuras = computed<ReadonlyMap<number, SceneActorAura>>(() => {
    const statuses = props.pieceStatuses;
    const auras = new Map<number, SceneActorAura>();
    if (statuses == null) return auras;

    for (const piece of pieces.value) {
      const key = combatKeyOf(piece);
      if (key === null) continue;
      const status = statuses[key];
      if (status === undefined || status.electrocharge <= 0) continue;
      auras.set(piece.id, { id: 'electrocharge', strength: status.electrocharge });
    }

    return auras;
  });

  /** Подсказка к маркеру шага под курсором. */
  const waypointHint = computed<string | null>(() => waypointHover.value?.label ?? null);

  /** Подсказка в существующей строке плана: взгляд без маршрута. */
  const movementPlanHint = computed<string | null>(() => {
    if (waypointHint.value !== null) return waypointHint.value;
    if (facingHandle.value === null || isTurnPlan.value || moveTarget.value !== null) return null;
    if (movementPlan.value?.plan != null) return null;
    const cost = facingHandle.value.turnCost;

    return cost === null ? 'Потяните кольцо, чтобы выбрать взгляд' : `Потяните кольцо, чтобы повернуть · ${cost} ОД`;
  });

  /** Кнопка запуска: у поворота на месте действие называется иначе. */
  const movementStartLabel = computed(() => (isTurnPlan.value ? 'Повернуть' : 'В путь'));

  const spellAimPreview = computed<SceneAreaPreview | null>(() => {
    const preview = gameSceneSpellAim.state.preview;
    if (!spellAimActive.value || preview === null || preview.reason !== null || preview.boardId === null) {
      return null;
    }
    if (preview.points.length < 3) return null;
    const targets = preview.targetPieceIds
      .map((id) => pieces.value.find((piece) => piece.id === id))
      .filter((piece): piece is GamePiece => piece !== undefined)
      .map((piece) => ({ x: piece.x, y: piece.y, radius: piece.radius }));

    return { boardId: preview.boardId, points: preview.points, guide: preview.guide, targets };
  });
  const actors = computed(() =>
    modelService.actors(
      pieces.value,
      characterNames.value,
      dragPreview.value,
      selectedPieceId.value,
      selectedPiece.value,
      spellAimActive.value ? null : moveTarget.value,
      facingHandle.value?.facing ?? null,
      pieceFacingPreview.value,
      actorCaptions.value,
      actorAuras.value,
      hoverTarget.value,
      hoverPiece.value,
    ),
  );
  // Фигура в колодце лестницы видна с верхнего этажа — её тоже можно выбрать.
  const draggablePieceIds = computed(() => {
    if (spellAimActive.value) return [];
    if (isAssistedActive.value) {
      return canEdit.value ? pieces.value.filter((piece) => piece.isPlaced).map((piece) => piece.id) : [];
    }

    return modelService.draggablePieceIds(pieces.value);
  });
  // Модель уходит в навигацию и рендер: сырые элементы без Vue-прокси, иначе
  // перебор препятствий на клик и сборка навмеша в dev-режиме дороже в разы.
  const model = computed(() => modelService.model(toRaw(geometry.value), activeBoardId.value, showDeployZones.value));
  const sceneStyle = computed(() => modelService.sceneStyle(geometry.value));
  const phaseActions = computed(() => stateService.phaseActions(state.value));
  const phaseWarnings = computed(() =>
    stateService.phaseWarnings(geometry.value?.elements ?? [], pieces.value, characterNames.value),
  );
  const routeDistance = computed(() => routeService.distance(moveRoute.value, geometry.value?.resolution ?? 64));
  /**
   * Линия маршрута на карте.
   *
   * В проверяемой сцене план — единственное доказательство, что маршрут вообще
   * проходим: без него остаётся линия в никуда без шагов и без возможности
   * дойти. В freeform маршрут информационный и остаётся даже без плана.
   */
  const routeLine = computed<SceneNavRoute | null>(() => {
    if (spellAimActive.value) return null;
    if (isAssistedActive.value && movementPlan.value?.plan == null) return null;

    return moveRoute.value;
  });
  const waypoints = computed(() =>
    spellAimActive.value
      ? []
      : modelService.waypoints(movementPlan.value?.plan ?? null, geometry.value?.resolution ?? 64),
  );
  /** Фигура, которую сейчас тянут: для неё считаются подписи дистанции. */
  const dragHintSource = computed<{ piece: GamePiece; boardId: number; point: ScenePoint } | null>(() => {
    const entry = Object.entries(dragPreview.value)[0];
    if (entry === undefined) return null;
    const piece = store.pieces[Number(entry[0])];
    const preview = entry[1];
    if (piece === undefined || preview.boardId === undefined) return null;

    return { piece, boardId: preview.boardId, point: [preview.x, preview.y] };
  });
  /** Дистанции до ближайших фигур у маркера движения или призрака перетаскивания. */
  const distanceHints = computed<SceneDistanceHint[]>(() => {
    if (spellAimActive.value) return [];
    const target = moveTarget.value;
    const piece = selectedPiece.value;
    const resolution = geometry.value?.resolution ?? 64;
    if (target !== null && piece !== null) {
      if (piece.actorKind === null) return [];

      return distanceHintsService.getHints({
        point: [target.x, target.y],
        boardId: target.boardId,
        surfaceLevel: target.surfaceLevel,
        draggedPieceId: piece.id,
        radius: piece.radius,
        pieces: pieces.value,
        resolution,
      });
    }

    const drag = dragHintSource.value;
    if (drag === null || drag.piece.actorKind === null) return [];

    return distanceHintsService.getHints({
      point: drag.point,
      boardId: drag.boardId,
      surfaceLevel: surfaceLevelAt(drag.boardId, drag.point),
      draggedPieceId: drag.piece.id,
      radius: drag.piece.radius,
      pieces: pieces.value,
      resolution,
    });
  });
  const movementPlanSummary = computed<string | null>(() => {
    const plan = movementPlan.value?.plan;
    if (plan == null) return null;
    if (plan.steps.length > 0 && plan.steps.every((step) => step.distanceUnits === 0)) {
      const step = plan.steps[0];
      const delta = Math.round(angleDelta(step.from.facing, step.to.facing));

      return `Поворот на ${delta}° · ${plan.totalOd} ОД`;
    }
    const resolution = geometry.value?.resolution ?? 64;
    const distance = units.formatDecimal(units.toIpari(plan.totalDistance, resolution));

    return `${distance} ипари · ${plan.totalOd} ОД · ${plan.turns} ${turnsWord(plan.turns)}`;
  });
  const movementPlanFailure = computed<string | null>(() => {
    const reason = movementPlan.value?.reason;
    if (reason == null) return null;

    return GAME_SCENE_MOVEMENT_PLAN_FAILURES[reason];
  });

  let stopRealtime: (() => void) | null = null;
  /** Фигура, которую сейчас ведёт исполнитель: её промежуточные шаги не мигают. */
  let movingPieceId: number | null = null;
  const realtimeQueue = new GameRealtimeEventQueue(applyRealtimeEvent, missedRealtimeEvent);

  async function boot(): Promise<void> {
    movementPending.value = null;
    store.clear();
    if (!Number.isFinite(props.sceneId) || props.sceneId <= 0) {
      actionError.value = 'Некорректный id сцены';

      return;
    }

    // Перечитывание сцены (сброс разведанного, настройки, фаза) не должно
    // терять выбранного наблюдателя ведущего: иначе туман молча считает
    // глазами НПС по умолчанию, пока выбранной остаётся другая фигура.
    await store.load(props.sceneId, selectedPieceId.value);
    activeBoardId.value = store.geometry?.boards[0]?.id ?? null;
    placingPieceId.value = null;
    if (store.error !== null) actionError.value = store.error;
    restoreMovement();
    await loadRosterOptions();
  }

  /** Перечитать сцену после внешней команды: смена фазы, настроек, состава. */
  async function reload(): Promise<void> {
    await boot();
  }

  async function loadRosterOptions(): Promise<void> {
    try {
      characters.value = await getGameApi().getGameCharacters(props.gameId);
    } catch {
      characters.value = [];
    }
  }

  /** Добавляет участников, не теряя уже стоящих на карте. */
  async function addParticipants(entries: GameSceneRosterEntry[]): Promise<void> {
    const scene = state.value;
    if (scene === null || entries.length === 0) return;

    const bridge = battleRosterBridge();
    if (bridge !== null) {
      const keys = entries.map((entry) => `${entry.kind}:${entry.id}` as CombatEntityKey);
      const done = await runAction(async () => {
        const added = await bridge.add(keys);
        if (!added) throw new Error('Не удалось добавить участников в бой');
      });
      if (done) await afterRosterChange();

      return;
    }

    const roster = rosterService.addEntries(rosterEntries.value, entries);
    const done = await runAction(async () => {
      await store.setRoster({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, roster });
    });
    if (done) props.onStateChanged?.();
  }

  async function removeParticipant(piece: GamePiece): Promise<void> {
    const scene = state.value;
    if (scene === null) return;

    const bridge = battleRosterBridge();
    if (bridge !== null && piece.actorKind !== null && piece.actorId !== null) {
      const key = `${piece.actorKind}:${piece.actorId}` as CombatEntityKey;
      const done = await runAction(async () => {
        const removed = await bridge.remove(key);
        if (!removed) throw new Error('Не удалось убрать участника из боя');
      });
      if (done) await afterRosterChange();

      return;
    }

    const entry = rosterService.entryOfPiece(piece);
    const roster = rosterEntries.value.filter(
      (item) => entry === null || item.kind !== entry.kind || item.id !== entry.id,
    );
    const done = await runAction(async () => {
      await store.setRoster({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, roster });
    });
    if (done) props.onStateChanged?.();
  }

  /**
   * Бой открыт: сервер уже переписал фигуры, читаем сцену заново.
   *
   * Позиции оставшихся участников сервер сохраняет; добавленный приходит
   * неразмещённым, и ведущий ставит его сам.
   */
  async function afterRosterChange(): Promise<void> {
    await reload();
    props.onStateChanged?.();
  }

  /** Мост в бой, если он открыт; иначе состав меняется обычным составом сцены. */
  function battleRosterBridge() {
    const bridge = props.battleRoster ?? null;

    return bridge !== null && bridge.isActive() ? bridge : null;
  }

  async function toggleVisibility(piece: GamePiece): Promise<void> {
    await runAction(async () => {
      await store.setVisibility({
        pieceId: piece.id,
        expectedPieceVersion: piece.version,
        isHidden: !piece.isHidden,
      });
    });
  }

  async function removePiece(piece: GamePiece): Promise<void> {
    const scene = state.value;
    if (scene === null) return;
    await runAction(async () => {
      await store.removePiece({ pieceId: piece.id, expectedStateVersion: scene.stateVersion });
    });
  }

  /**
   * Можно ли начать постановку фигуры.
   *
   * В просмотре черновика авторством занимается редактор; в расстановке и игре
   * ведущий ставит любую фигуру, игрок — своего персонажа.
   */
  function placementAllowed(piece: GamePiece): boolean {
    const scene = state.value;
    if (scene === null || scene.status === 'draft') return false;

    return canStartPiecePlacement(piece, { phase: scene.status, canEdit: canEdit.value });
  }

  function startPlacement(piece: GamePiece): void {
    if (!placementAllowed(piece)) return;
    placingPieceId.value = piece.id;
    hoverTarget.value = null;
    hoverPiece.value = null;
    clearMoveTarget();
    actionError.value = null;
  }

  function cancelPlacement(): void {
    placingPieceId.value = null;
    hoverTarget.value = null;
    hoverPiece.value = null;
  }

  /** Сброс точки вместе с её маршрутом и линией на карте. */
  function clearMoveTarget(): void {
    moveTarget.value = null;
    moveRoute.value = null;
    movementPlan.value = null;
    waypointHover.value = null;
    desiredFacing.value = null;
    facingPreview.value = null;
  }

  /** Клик по полю: режим движения ставит/подтверждает точку, иначе — постановка. */
  async function onCanvasPoint(
    point: [number, number],
    _under: boolean,
    _at: [number, number],
    boardId: number,
  ): Promise<void> {
    if (spellAimActive.value) {
      gameSceneSpellAim.lockAt(point, boardId);

      return;
    }
    hoverTarget.value = null;
    hoverPiece.value = null;
    if (placingPieceId.value === null && actionMode.value === 'move') {
      onMovePoint(point, boardId);

      return;
    }

    const pieceId = placingPieceId.value;
    if (pieceId === null) {
      selectedPieceId.value = null;

      return;
    }
    const piece = store.pieces[pieceId];
    if (piece === undefined) {
      placingPieceId.value = null;

      return;
    }

    if (isAssistedActive.value) {
      if (!canEdit.value) {
        actionError.value = 'В проверяемой сцене фигуру ставит ведущий';

        return;
      }
      const base = snapDragPoint(boardId, point);
      const surfaceLevel = surfaceLevelAt(boardId, base);
      const snapped = snapToContact(piece, boardId, base, surfaceLevel);
      masterMove.value = {
        pieceId: piece.id,
        label: piece.label,
        boardId,
        x: snapped[0],
        y: snapped[1],
        surfaceLevel,
      };
      placingPieceId.value = null;

      return;
    }

    const base = snapDragPoint(boardId, point);
    const surfaceLevel = surfaceLevelAt(boardId, base);
    const snapped = snapToContact(piece, boardId, base, surfaceLevel);
    const placed = await runAction(async () => {
      await store.movePiece(
        {
          pieceId: piece.id,
          expectedPieceVersion: piece.version,
          boardId,
          x: snapped[0],
          y: snapped[1],
          surfaceLevel,
        },
        { snapToGrid: false },
      );
    });
    if (placed) placingPieceId.value = null;
  }

  /**
   * Призрак точки под курсором: где клик оставит силуэт.
   *
   * Считаем ту же точку, что и клик (сетка, магнит контакта, уровень), но без
   * маршрута: он нужен только после настоящей постановки. Над фигурой призрака
   * нет — клик там откроет меню или начнёт перетаскивание.
   */
  function onCanvasHover(point: ScenePoint | null, boardId: number, placeable: boolean): void {
    if (spellAimActive.value) {
      hoverTarget.value = null;
      hoverPiece.value = null;
      if (point !== null) gameSceneSpellAim.hoverAt(point, boardId);

      return;
    }
    const piece = hoverPlacementPiece();
    if (piece === null || point === null || !placeable) {
      hoverTarget.value = null;
      hoverPiece.value = null;

      return;
    }

    // Ход округляет точку клика, постановка сначала привязывает её к сетке.
    const base: ScenePoint =
      placingPieceId.value === null ? [Math.round(point[0]), Math.round(point[1])] : snapDragPoint(boardId, point);
    const surfaceLevel = surfaceLevelAt(boardId, base);
    const snapped = snapToContact(piece, boardId, base, surfaceLevel);
    const invalid = !isPlacementValid(piece, boardId, snapped, surfaceLevel);
    const previous = hoverTarget.value;
    if (
      previous !== null &&
      previous.boardId === boardId &&
      previous.x === snapped[0] &&
      previous.y === snapped[1] &&
      previous.surfaceLevel === surfaceLevel &&
      previous.invalid === invalid &&
      hoverPiece.value?.id === piece.id
    ) {
      return;
    }

    hoverTarget.value = { boardId, x: snapped[0], y: snapped[1], surfaceLevel, invalid };
    hoverPiece.value = piece;
  }

  /** Фигура, которую поставит клик: ожидающая постановки или выбранная для хода. */
  function hoverPlacementPiece(): GamePiece | null {
    const placing = placingPieceId.value;
    if (placing !== null) {
      const piece = store.pieces[placing] ?? null;
      if (piece === null || (isAssistedActive.value && !canEdit.value)) return null;

      return piece;
    }
    if (actionMode.value !== 'move') return null;
    const piece = selectedPiece.value;
    if (piece === null || !piece.isPlaced || movementBlockReason(piece) !== null) return null;

    return piece;
  }

  async function setPhase(phase: GameScenePhase): Promise<boolean> {
    const scene = state.value;
    if (scene === null) return false;
    const done = await runAction(async () => {
      await store.setPhase({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, phase });
    });
    if (done) props.onStateChanged?.();

    return done;
  }

  async function updateGridOptions(patch: { showGrid?: boolean; snapToGrid?: boolean }): Promise<void> {
    const scene = state.value;
    const sceneGeometry = geometry.value;
    if (scene === null || sceneGeometry === null) return;
    await runAction(async () => {
      await store.setGridOptions({
        sceneId: scene.sceneId,
        expectedStateVersion: scene.stateVersion,
        showGrid: patch.showGrid ?? sceneGeometry.showGrid,
        snapToGrid: patch.snapToGrid ?? sceneGeometry.snapToGrid,
      });
    });
  }

  /**
   * Переключает политику сцены. Конфликты расстановки показываем списком,
   * а не одной строкой: ведущему нужно знать, какие фигуры поправить.
   */
  async function updatePolicy(policy: GameBattlegroundPolicy): Promise<void> {
    const scene = state.value;
    if (scene === null || geometry.value?.battlegroundPolicy === policy) return;
    actionLoading.value = true;
    actionError.value = null;
    policyConflicts.value = [];
    try {
      await store.setPolicy({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, policy });
      props.onStateChanged?.();
    } catch (exception) {
      if (exception instanceof GameApiError && exception.code === 'GAME_SCENE_POLICY_CONFLICT') {
        const details = exception.details as { conflicts?: GameScenePolicyConflict[] } | null;
        policyConflicts.value = details?.conflicts ?? [];
        policyDialogOpen.value = true;
      } else {
        actionError.value = messageOf(exception);
      }
    } finally {
      actionLoading.value = false;
    }
  }

  /**
   * Переход в расстановку — шаг выбора состава, как бросок инициативы.
   *
   * Диалог не блокирует переход: ведущий видит предупреждения, может добавить
   * участников и подтвердить.
   *
   * @return true, если переход требует подтверждения в диалоге.
   */
  function requestPhase(phase: GameScenePhase, options?: { makeCurrent?: boolean }): boolean {
    if (phase === 'preparing') {
      placingPieceId.value = null;
      pendingPhase.value = phase;
      pendingMakeCurrent.value = options?.makeCurrent === true;

      return true;
    }

    void setPhase(phase);

    return false;
  }

  /**
   * Старт сцены из рейла: черновик и расстановка идут через диалог состава,
   * после подтверждения сцена становится текущей. Готовая сцена просто
   * становится текущей.
   */
  function requestSceneStart(): void {
    const scene = state.value;
    if (scene === null) return;
    if (scene.status === 'draft' || scene.status === 'preparing') {
      requestPhase('preparing', { makeCurrent: true });

      return;
    }
    if (!scene.isCurrent) void makeCurrent();
  }

  function cancelPhase(): void {
    pendingPhase.value = null;
    pendingMakeCurrent.value = false;
  }

  async function confirmPhase(): Promise<void> {
    const phase = pendingPhase.value;
    const makeCurrentAfter = pendingMakeCurrent.value;
    cancelPhase();
    if (phase === null) return;
    const done = await setPhase(phase);
    if (done && makeCurrentAfter) await makeCurrent();
  }

  async function makeCurrent(): Promise<void> {
    const scene = state.value;
    if (scene === null) return;
    const done = await runAction(async () => {
      await store.setCurrent(scene.sceneId);
    });
    if (done) props.onStateChanged?.();
  }

  async function applyRealtimeEvent(event: GameRealtimeEvent): Promise<boolean> {
    if (event.gameId !== props.gameId || event.source !== 'scene') return true;
    const change = parser.parse(event.keys);
    if (change === null) return true;
    if (change.sceneId !== store.sceneId) return true;
    // Исполнитель ведёт фигуру шаг за шагом. Промежуточные позиции не
    // показываем: в конце он сам перечитает фигуру, иначе она телепортируется
    // из точки в точку на каждом запросе.
    const pieces =
      movingPieceId === null
        ? change.changed.pieces
        : change.changed.pieces.filter((pieceId) => pieceId !== movingPieceId);
    await store.applyChanged({ ...change, changed: { ...change.changed, pieces } });
    if (change.changed.phase || change.changed.current) {
      props.onStateChanged?.();
    }

    return true;
  }

  function missedRealtimeEvent(): void {
    void boot();
  }

  async function runAction(action: () => Promise<void>): Promise<boolean> {
    actionLoading.value = true;
    actionError.value = null;
    try {
      await action();
      if (store.error !== null) actionError.value = store.error;

      return true;
    } catch (exception) {
      actionError.value = messageOf(exception);

      return false;
    } finally {
      actionLoading.value = false;
    }
  }

  /**
   * Рост фигуры в единицах сцены.
   *
   * У активного участника берётся живой лист боя: правка роста в персонаже
   * действует сразу, не дожидаясь пересоздания фигуры. У остальных — высота
   * фигуры, иначе разрешение сцены (1 ипари).
   */
  function heightUnitsOf(piece: GamePiece): number {
    const resolution = geometry.value?.resolution ?? 64;
    const bridge = props.movementBridge;
    const height = bridge?.actorKey === selectedCombatKey.value ? (bridge?.actorVersion.height ?? null) : null;
    if (height !== null) return Math.max(1, units.fromIpari(height, resolution));

    return piece.height ?? resolution;
  }

  function snapDragPoint(boardId: number, point: [number, number]): [number, number] {
    const board = geometry.value?.boards.find((item) => item.id === boardId);

    return gridSnap.snap(board, geometry.value?.snapToGrid === true, point);
  }

  /**
   * Притягивает уже привязанную к сетке точку к контакту с ближайшей фигурой.
   *
   * Магнит важнее сетки: иначе по диагонали контакт недостижим целыми
   * координатами. Валидность проверяется той же сценой, что и постановка.
   */
  function snapToContact(piece: GamePiece, boardId: number, point: ScenePoint, surfaceLevel: number): ScenePoint {
    if (piece.actorKind === null) return point;

    const snapped = contactSnap.snap({
      point,
      boardId,
      surfaceLevel,
      draggedPieceId: piece.id,
      radius: piece.radius,
      pieces: Object.values(toRaw(store.pieces)),
      resolution: geometry.value?.resolution ?? 64,
      isValid: (candidate) => isPlacementValid(piece, boardId, candidate, surfaceLevel),
    });

    return snapped ?? point;
  }

  function isPlacementValid(piece: GamePiece, boardId: number, point: ScenePoint, surfaceLevel: number): boolean {
    const raw = toRaw(geometry.value);

    return placementValidator.isValid({
      board: raw?.boards.find((item) => item.id === boardId),
      elements: raw?.elements ?? [],
      pieces: Object.values(toRaw(store.pieces)),
      point,
      radius: piece.radius,
      bodyHeight: piece.height ?? raw?.resolution ?? 64,
      surfaceLevel,
      draggedPieceId: piece.id,
      allowBlockedPlacement: raw?.allowBlockedPlacement === true,
      canEdit: canEdit.value,
      phase: state.value?.status ?? 'draft',
      resolution: raw?.resolution ?? 64,
    });
  }

  /** Уровень точки: лестница и настил доступны и при скрытой крыше. */
  function surfaceLevelAt(boardId: number, point: ScenePoint): number {
    const raw = toRaw(geometry.value);

    return surfaces.levelAtPoint(raw?.elements ?? [], boardId, point, roofVisible.value, raw?.resolution ?? 64);
  }

  function setActionMode(value: unknown): void {
    if (value !== 'select' && value !== 'move') return;
    if (value === 'move' && selectedPiece.value === null) return;
    actionMode.value = value;
    hoverTarget.value = null;
    hoverPiece.value = null;
    clearMoveTarget();
    actionError.value = null;
  }

  /** Окно настроек вида открывается из рейла: анимации и разрешение карты. */
  function openViewSettings(): void {
    viewSettingsOpen.value = true;
  }

  /** Личное «Видеть всё» ведущего; при выключении перечитываем туман под выбранного НПС. */
  function setFogMasterSeeAll(value: boolean | null): void {
    fogPreferences.setMasterSeeAll(value);
    const scene = state.value;
    if (value === true || !isFogMaster.value || !fogEnabled.value || scene === null) return;
    void store.fetchFog(scene.sceneId, selectedPieceId.value);
  }

  /**
   * Показать участника хода: этаж, крышу и камеру.
   *
   * Управление выдаётся только управляемой фигуре: игрок не должен попасть в
   * чужой ход, даже если сервер прислал его ключ. Неразмещённую, скрытую от
   * игрока фигуру и фигуру без поля не показываем.
   *
   * @returns TRUE, если камера/этаж/крыша применены (даже без управления).
   */
  function focusTurn(key: CombatEntityKey | null): boolean {
    if (key === null) return false;
    const piece = pieces.value.find((item) => combatKeyOf(item) === key);
    if (piece === undefined || !piece.isPlaced || piece.boardId === null) return false;
    // Скрытую от игроков фигуру камера не выдаёт.
    if (!canEdit.value && piece.isHidden) return false;
    if (piece.boardId !== activeBoardId.value) {
      activeBoardId.value = piece.boardId;
    }
    const boardId = piece.boardId;
    const point: ScenePoint = [piece.x, piece.y];
    // Кровлю показываем только для того, кто стоит на ней: фигура на нижнем
    // этаже под крышей иначе скрылась бы за ней.
    roofVisible.value = surfaces.onRoof(
      geometry.value?.elements ?? [],
      boardId,
      point,
      piece.surfaceLevel,
      geometry.value?.resolution ?? 64,
    );
    void nextTick(() => canvas.value?.reveal(boardId, point));
    if (piece.canMove) selectPieceForControl(piece.id);

    return true;
  }

  /** Совместимая обёртка: старые вызовы показывают ход без возврата результата. */
  function followTurn(key: CombatEntityKey | null): void {
    focusTurn(key);
  }

  /**
   * Выбрать фигуру для управления: двигать и действовать от её лица.
   *
   * Права не пересчитываем: `canMove` приходит с сервера. Клик по чужой фигуре
   * в неактивной сцене не должен включать режим движения — иначе серверный отказ.
   */
  function pieceInFogView(pieceId: number): boolean {
    const visible = fogPieceIds.value;

    return visible === null || visible.has(pieceId);
  }

  function selectPieceForControl(pieceId: number): void {
    const piece = store.pieces[pieceId];
    if (piece === undefined || !piece.isPlaced || !piece.canMove || !pieceInFogView(pieceId)) return;
    selectedPieceId.value = piece.id;
    if (piece.boardId !== null) activeBoardId.value = piece.boardId;
    actionMode.value = 'move';
    clearMoveTarget();
    actionError.value = null;
  }

  /** Что известно о фигуре под кликом: имя, адрес боя и доступность выбора. */
  function describeActor(actorId: number, screen: { clientX: number; clientY: number }): GameSceneActorSummary | null {
    const piece = store.pieces[actorId];
    if (piece === undefined || !piece.isPlaced || !pieceInFogView(actorId)) return null;

    return {
      pieceId: piece.id,
      key: combatKeyOf(piece),
      name: rosterService.nameOf(piece, characterNames.value),
      canSelect: piece.canMove && piece.id !== selectedPieceId.value,
      clientX: screen.clientX,
      clientY: screen.clientY,
    };
  }

  /**
   * Правый клик: по ещё не выделенной фигуре — выделить и включить движение без
   * маркера; по карте при выделенной фигуре — поставить/подтвердить точку так же,
   * как левый клик в режиме движения.
   */
  /** Клик по фигуре во время наведения: наводит и фиксирует конус на ней. */
  function aimSpellAtActor(actorId: number): void {
    if (!spellAimActive.value) return;
    const piece = pieces.value.find((item) => item.id === actorId);
    if (piece !== undefined && piece.boardId !== null) {
      gameSceneSpellAim.lockAt([piece.x, piece.y], piece.boardId);
    }
  }

  /** Двойной клик во время наведения: наводит конус на точку или фигуру и просит сотворить. */
  function castSpellAimAt(point: [number, number], boardId: number, actorId: number | null): void {
    if (!spellAimActive.value) return;
    const piece = actorId === null ? undefined : pieces.value.find((item) => item.id === actorId);
    if (piece !== undefined && piece.boardId !== null) {
      gameSceneSpellAim.lockAt([piece.x, piece.y], piece.boardId);
    } else {
      gameSceneSpellAim.lockAt(point, boardId);
    }
    gameSceneSpellAim.requestCast();
  }

  function onCanvasContext(point: ScenePoint, boardId: number, actorId: number | null): void {
    if (spellAimActive.value) {
      gameSceneSpellAim.close();

      return;
    }
    if (actorId !== null && actorId !== selectedPieceId.value) {
      selectedPieceId.value = actorId;
      actionMode.value = 'move';
      clearMoveTarget();
      actionError.value = null;

      return;
    }

    if (selectedPiece.value === null) return;
    actionMode.value = 'move';
    onMovePoint(point, boardId);
  }

  /** Выбор из списка участников: показываем зону фигуры и сбрасываем маркер. */
  function onPieceSelected(piece: GamePiece): void {
    selectedPieceId.value = piece.id;
    if (piece.boardId !== null) activeBoardId.value = piece.boardId;
    actionMode.value = 'select';
    clearMoveTarget();
    actionError.value = null;
  }

  /**
   * Почему проверяемая сцена не даст двигать эту фигуру.
   *
   * Возвращает null, если фигура может ходить по правилам. Иначе — короткую
   * причину для игрока вместо серверной технической ошибки.
   */
  function movementBlockReason(piece: GamePiece): string | null {
    if (!isAssistedActive.value) return null;
    const bridge = props.movementBridge;
    if (bridge === null || bridge === undefined) return 'Сейчас в бою нет активного хода';
    if (selectedCombatKey.value === null) return 'Эта фигура не участвует в бою';
    if (bridge.actorKey !== selectedCombatKey.value) return 'Сейчас ходит другой участник';
    if (piece.boardId === null) return 'Фигура не размещена на поле';

    return null;
  }

  /** Первый клик ставит маркер, второй по той же точке подтверждает перенос. */
  function onMovePoint(point: ScenePoint, boardId: number): void {
    const piece = selectedPiece.value;
    if (piece === null || !piece.isPlaced) return;
    const blocked = movementBlockReason(piece);
    if (blocked !== null) {
      movementPlan.value = null;
      moveRoute.value = null;
      actionError.value = blocked;

      return;
    }

    const targetStarted = performance.now();
    const base: ScenePoint = [Math.round(point[0]), Math.round(point[1])];
    const surfaceLevel = surfaceLevelAt(boardId, base);
    const snapped = snapToContact(piece, boardId, base, surfaceLevel);
    const target: GameSceneMoveTarget = {
      boardId,
      x: snapped[0],
      y: snapped[1],
      surfaceLevel,
      invalid: false,
    };
    scenePerfTraceService.record('target', performance.now() - targetStarted, `поле ${boardId}`);
    const previous = moveTarget.value;
    const same =
      previous !== null &&
      previous.boardId === target.boardId &&
      previous.x === target.x &&
      previous.y === target.y &&
      previous.surfaceLevel === target.surfaceLevel;
    if (same) {
      void confirmMove();

      return;
    }

    // Новая точка — новый финальный взгляд: старый угол от прошлой цели не
    // переносим, иначе маршрут неожиданно получит платный доворот.
    desiredFacing.value = null;
    facingPreview.value = null;
    const started = performance.now();
    const checkStarted = performance.now();
    target.invalid = !isPlacementValid(piece, target.boardId, [target.x, target.y], target.surfaceLevel);
    scenePerfTraceService.record('check', performance.now() - checkStarted, `поле ${boardId}`);
    moveTarget.value = target;
    refreshMoveRoute(piece, target);
    actionError.value = target.invalid ? 'В этой точке поставить фигуру нельзя' : null;
    scenePerfTraceService.record('click', performance.now() - started, `поле ${boardId}`);
  }

  /** Маршрут считается после постановки точки; отсутствие пути не мешает переносу. */
  function refreshMoveRoute(piece: GamePiece, target: GameSceneMoveTarget): void {
    movementPlan.value = null;
    waypointHover.value = null;
    if (
      piece.boardId === null ||
      (!isFreeform.value && !isAssistedActive.value) ||
      movementBlockReason(piece) !== null
    ) {
      moveRoute.value = null;

      return;
    }

    const cardsStarted = performance.now();
    const capabilities = selectedCapabilities(piece);
    scenePerfTraceService.record('cards', performance.now() - cardsStarted, `${capabilities.length} карточек`);
    moveRoute.value = routeService.route({
      model: model.value,
      from: { boardId: piece.boardId, point: [piece.x, piece.y], surfaceLevel: piece.surfaceLevel },
      to: {
        boardId: target.boardId,
        point: [target.x, target.y],
        surfaceLevel: target.surfaceLevel,
      },
      agentRadius: routeClearanceRadius(piece, capabilities),
      baseRadius: piece.radius,
      maxStep: routeMaxStep(piece, capabilities),
      levelCost: routeLevelCost(capabilities),
      bodyHeight: piece.height ?? geometry.value?.resolution ?? 64,
      bodies: movementRouteBodies(piece),
    });
    refreshMovementPlan(piece, capabilities);
    // Навмеш не нашёл пути: маркер остаётся, но полоса должна сказать причину,
    // а не исчезнуть молча.
    if (moveRoute.value === null && isAssistedActive.value && movementPlan.value === null) {
      movementPlan.value = { plan: null, reason: 'no_route' };
    }
  }

  /**
   * Возможности движения фигуры из каталога.
   *
   * Ревизия и скорость берутся у активного участника боя: для чужой фигуры
   * список пуст, даже если она стоит на сцене.
   */
  function capabilitiesOf(piece: GamePiece): SceneMovementCapability[] {
    const bridge = props.movementBridge;
    if (!isAssistedActive.value || bridge == null) return [];
    const key = combatKeyOf(piece);
    if (key === null || bridge.actorKey !== key) return [];

    return gameSceneMovementCatalogService.collect({
      rules: bridge.rules,
      actorVersion: bridge.actorVersion,
      currentSpeed: bridge.currentSpeed,
      movementStep: bridge.movementStep,
      characteristics: bridge.characteristics,
      height: units.toIpari(heightUnitsOf(piece), geometry.value?.resolution ?? 64),
      resourceCode: bridge.resourceCode,
    }).capabilities;
  }

  /** Возможности выбранной фигуры: общий вход для маршрута и плана. */
  function selectedCapabilities(piece: GamePiece): SceneMovementCapability[] {
    return capabilitiesOf(piece);
  }

  /**
   * Габарит маршрута: самый узкий разрешённый карточкой.
   *
   * Осторожное движение может пройти проём на размер уже, поэтому навмеш
   * строится под него; конкретный шаг затем проверяет свой габарит.
   */
  function routeClearanceRadius(piece: GamePiece, capabilities: readonly SceneMovementCapability[]): number {
    const resolution = geometry.value?.resolution ?? 64;
    let shift = 0;
    for (const capability of capabilities) {
      if (capability.turnDegrees !== null || capability.disabled) continue;
      if (capability.kind === 'process-step' && capability.processStart === false) continue;
      if (units.fromIpari(capability.maxDistance, resolution) < 1) continue;
      shift = Math.min(shift, capability.clearanceShift ?? 0);
    }

    return characterBodyService.shiftRadius(piece.clearanceRadius, shift);
  }

  /** Чужие фигуры для обхода маршрутом: их базы на поле и уровне. */
  function movementRouteBodies(piece: GamePiece) {
    return Object.values(toRaw(store.pieces))
      .filter((other) => other.id !== piece.id && other.isPlaced && other.boardId !== null)
      .map((other) => ({
        boardId: other.boardId as number,
        surfaceLevel: other.surfaceLevel,
        x: other.x,
        y: other.y,
        radius: other.radius,
      }));
  }

  /** Предел шага для навигации: самая смелая карточка участника. */
  function routeMaxStep(piece: GamePiece, capabilities: readonly SceneMovementCapability[]): number {
    if (capabilities.length === 0) return Math.max(1, Math.floor(heightUnitsOf(piece) / 4));

    const resolution = geometry.value?.resolution ?? 64;

    return Math.max(1, ...capabilities.map((capability) => units.fromIpari(capability.maxStep, resolution)));
  }

  /**
   * Цена смены уровня для навигации: сколько пути «стоит» подъём или спуск.
   *
   * Без неё навигация считает смену уровня бесплатной и ведёт короткой линией
   * через стол. Каталог переводит ОД карточки в единицы пути.
   */
  function routeLevelCost(capabilities: readonly SceneMovementCapability[]): ((delta: number) => number) | undefined {
    if (capabilities.length === 0) return undefined;

    return gameSceneMovementCatalogService.levelCost(capabilities, geometry.value?.resolution ?? 64);
  }

  /** Самый дешёвый поворот из доступных карточек; null — карточки нет. */
  function cheapestTurnCost(capabilities: readonly SceneMovementCapability[]): number | null {
    const costs = capabilities
      .filter((capability) => capability.turnDegrees !== null && !capability.disabled)
      .map((capability) => capability.odCost);

    return costs.length === 0 ? null : Math.min(...costs);
  }

  /** Бесплатный сектор последнего шага движения. */
  function freeTurnInfo(
    plan: SceneMovementPlan,
    capabilities: readonly SceneMovementCapability[],
  ): { from: number; degrees: number; cost: number | null } | null {
    const step = [...plan.steps].reverse().find((item) => item.distanceUnits > 0);
    if (step === undefined) return null;
    const card = capabilities.find(
      (capability) =>
        capability.turnDegrees === null &&
        capability.ruleCode === step.ruleCode &&
        (step.processStepCode === undefined || capability.processStepCode === step.processStepCode),
    );

    return { from: step.from.facing, degrees: card?.freeTurnDegrees ?? 0, cost: cheapestTurnCost(capabilities) };
  }

  /** Кратчайшая разница углов 0..180. */
  function angleDelta(from: number, to: number): number {
    let delta = (to - from) % 360;
    if (delta > 180) delta -= 360;
    if (delta < -180) delta += 360;

    return Math.abs(delta);
  }

  /** Угол в диапазоне 0..359. */
  function normalizeAngle(angle: number): number {
    const normalized = angle % 360;

    return normalized < 0 ? normalized + 360 : normalized;
  }

  /** Живой взгляд под курсором: план не пересчитываем до отпускания. */
  function previewFacing(angle: number): void {
    facingPreview.value = normalizeAngle(angle);
  }

  /** Перетаскивание кольца прервано: возвращаем прежний взгляд. */
  function cancelFacingPreview(): void {
    facingPreview.value = null;
  }

  /** Кольцо отпущено: фиксируем взгляд и пересобираем план. */
  function commitFacing(angle: number): void {
    const piece = selectedPiece.value;
    facingPreview.value = null;
    if (piece === null) return;
    desiredFacing.value = normalizeAngle(angle);
    const capabilities = activeCapabilities.value;
    if (moveTarget.value !== null && moveRoute.value !== null) {
      refreshMovementPlan(piece, capabilities);
    } else {
      refreshTurnPlan(piece, capabilities);
    }
  }

  /** Есть ли у возможностей карточка поворота. */
  function canTurn(capabilities: readonly SceneMovementCapability[]): boolean {
    return capabilities.some((capability) => capability.turnDegrees !== null && !capability.disabled);
  }

  /** Может ли фигура повернуться на месте: есть карточка и нет маршрута. */
  function canTurnPiece(pieceId: number): boolean {
    const piece = store.pieces[pieceId];
    if (piece === undefined || !piece.isPlaced || !piece.canMove) return false;
    if (moveTarget.value !== null) return false;

    return canTurn(capabilitiesOf(piece));
  }

  /** Меню «Повернуть»: выбираем фигуру, кольцо взгляда появится у неё. */
  function beginTurn(pieceId: number): void {
    if (!canTurnPiece(pieceId)) return;
    selectPieceForControl(pieceId);
    actionError.value = null;
  }

  /** План поворота на месте: один шаг без маршрута. */
  function refreshTurnPlan(piece: GamePiece, capabilities: readonly SceneMovementCapability[]): void {
    movementPlan.value = null;
    moveRoute.value = null;
    waypointHover.value = null;
    const facing = desiredFacing.value;
    const bridge = props.movementBridge;
    if (facing === null || bridge == null || piece.boardId === null || !canTurnPiece(piece.id)) {
      return;
    }

    movementPlan.value = gameSceneTurnPlannerService.plan({
      pose: {
        boardId: piece.boardId,
        x: piece.x,
        y: piece.y,
        surfaceLevel: piece.surfaceLevel,
        facing: piece.facing,
      },
      pieceId: piece.id,
      capabilities,
      actionPoints: bridge.actionPoints,
      facingAfter: facing,
    });
  }

  /**
   * План проверяемого движения для выбранной фигуры.
   *
   * Строится только для активного участника боя: остальные фигуры не двигаются
   * по инициативе, и подсказывать им маршрут нельзя.
   */
  function refreshMovementPlan(piece: GamePiece, capabilities: readonly SceneMovementCapability[]): void {
    movementPlan.value = null;
    const bridge = props.movementBridge;
    const route = moveRoute.value;
    if (!isAssistedActive.value || bridge == null || route == null) return;
    if (bridge.actorKey !== selectedCombatKey.value || piece.boardId === null) return;

    const started = performance.now();
    const measure = scenePerfTraceService.isEnabled();
    let standableCalls = 0;
    let standableMs = 0;
    // Снимок геометрии и фигур на один план: поиск зовёт проверки тысячи раз,
    // а реактивные прокси и повторный разбор элементов на каждый вызов дороги.
    const rawGeometry = toRaw(geometry.value);
    const elements = rawGeometry?.elements ?? [];
    const boards = new Map((rawGeometry?.boards ?? []).map((item) => [item.id, item]));
    const scenePieces = Object.values(toRaw(store.pieces));
    const resolution = rawGeometry?.resolution ?? 64;
    const bodyHeight = piece.height ?? resolution;
    const otherBodies = scenePieces
      .filter((other) => other.id !== piece.id && other.isPlaced && other.boardId !== null)
      .map((other) => ({
        boardId: other.boardId as number,
        surfaceLevel: other.surfaceLevel,
        x: other.x,
        y: other.y,
        radius: other.radius,
      }));
    const isStandable = (boardId: number, point: ScenePoint, surfaceLevel: number, clearanceRadius?: number): boolean =>
      placementValidator.isValid({
        board: boards.get(boardId),
        elements,
        pieces: scenePieces,
        point,
        radius: piece.radius,
        clearanceRadius: clearanceRadius ?? piece.clearanceRadius,
        bodyHeight,
        surfaceLevel,
        draggedPieceId: piece.id,
        allowBlockedPlacement: false,
        canEdit: true,
        phase: state.value?.status ?? 'draft',
        resolution,
      });
    movementPlan.value = gameSceneMovementPlannerService.plan({
      route,
      pose: {
        boardId: piece.boardId,
        x: piece.x,
        y: piece.y,
        surfaceLevel: piece.surfaceLevel,
        facing: piece.facing,
      },
      piece: {
        id: piece.id,
        radius: piece.radius,
        clearanceRadius: piece.clearanceRadius,
        combatKey: bridge.actorKey,
      },
      movementStep: bridge.movementStep,
      heightUnits: heightUnitsOf(piece),
      resolution,
      characteristics: bridge.characteristics,
      currentSpeed: bridge.currentSpeed,
      actionPoints: bridge.actionPoints,
      capabilities,
      desiredFacing: desiredFacing.value,
      standable: (boardId, point, surfaceLevel, clearanceRadius) => {
        if (!measure) {
          return isStandable(boardId, point, surfaceLevel, clearanceRadius);
        }

        const from = performance.now();
        const valid = isStandable(boardId, point, surfaceLevel, clearanceRadius);
        standableCalls += 1;
        standableMs += performance.now() - from;

        return valid;
      },
      clear: (boardId, from, to, surfaceLevel) =>
        pathClearance.clearsBodies({
          from,
          to,
          boardId,
          surfaceLevel,
          radius: piece.radius,
          bodies: otherBodies,
        }),
      passes: (boardId, from, fromLevel, to, toLevel, radius) =>
        placementValidator.passesSegment({
          board: boards.get(boardId),
          elements,
          from,
          to,
          fromLevel,
          toLevel,
          clearanceRadius: radius,
          bodyHeight,
          resolution,
        }),
    });
    scenePerfTraceService.record(
      'plan',
      performance.now() - started,
      `${route.segments.length} участков, ${capabilities.length} карточек, standable ${standableCalls}× / ${Math.round(standableMs)} ms`,
    );
  }

  /** Финальная точка остатка: куда ведёт последний шаг. */
  function planTarget(plan: SceneMovementPlan): GameSceneMoveTarget | null {
    const last = plan.steps[plan.steps.length - 1];
    if (last === undefined) return null;

    return {
      boardId: last.to.boardId,
      x: last.to.x,
      y: last.to.y,
      surfaceLevel: last.to.surfaceLevel,
      invalid: false,
    };
  }

  /** Запоминает остаток маршрута на случай перезагрузки страницы. */
  function rememberMovementPending(pending: SceneMovementPending): void {
    const target = moveTarget.value ?? planTarget(pending.plan);
    if (target === null) return;
    gameSceneMovementPendingStore.save(props.gameId, props.sceneId, { pending, target });
  }

  /**
   * Возвращает остаток после перезагрузки.
   *
   * Остаток принимается, только если фигура всё ещё стоит в начале первого
   * недоигранного шага: иначе маршрут устарел и его дешевле построить заново.
   */
  function restoreMovement(): void {
    const saved = gameSceneMovementPendingStore.load(props.gameId, props.sceneId);
    if (saved === null) return;
    const piece = store.pieces[saved.pending.plan.pieceId];
    const first = saved.pending.plan.steps[0];
    const from = first?.from;
    if (
      piece === undefined ||
      piece.boardId === null ||
      !piece.isPlaced ||
      from === undefined ||
      piece.boardId !== from.boardId ||
      piece.x !== from.x ||
      piece.y !== from.y ||
      piece.surfaceLevel !== from.surfaceLevel
    ) {
      gameSceneMovementPendingStore.clear(props.gameId, props.sceneId);

      return;
    }

    selectedPieceId.value = piece.id;
    actionMode.value = 'move';
    activeBoardId.value = piece.boardId;
    desiredFacing.value = null;
    facingPreview.value = null;
    moveTarget.value = { ...saved.target, invalid: false };
    const capabilities = selectedCapabilities(piece);
    moveRoute.value = routeService.route({
      model: model.value,
      from: { boardId: piece.boardId, point: [piece.x, piece.y], surfaceLevel: piece.surfaceLevel },
      to: {
        boardId: saved.target.boardId,
        point: [saved.target.x, saved.target.y],
        surfaceLevel: saved.target.surfaceLevel,
      },
      agentRadius: routeClearanceRadius(piece, capabilities),
      baseRadius: piece.radius,
      maxStep: routeMaxStep(piece, capabilities),
      levelCost: routeLevelCost(capabilities),
      bodyHeight: piece.height ?? geometry.value?.resolution ?? 64,
      bodies: movementRouteBodies(piece),
    });
    // План пересобираем, а не берём из сессии: он мог быть построен старой
    // версией планировщика или по прежней геометрии сцены, и тогда шаги в баре
    // не совпадают с маршрутом. Если пересобрать нечем (нет хода), остаётся
    // сохранённый остаток — он нужен для продолжения в следующий ход.
    refreshMovementPlan(piece, capabilities);
    const plan = movementPlan.value?.plan ?? saved.pending.plan;
    movementPlan.value = { plan, reason: null };
    movementPending.value = { ...saved.pending, plan, pieceVersion: piece.version };
  }

  /** Русское окончание для числа ходов. */
  function turnsWord(count: number): string {
    const tail = count % 100;
    if (tail >= 11 && tail <= 14) return 'ходов';
    const last = count % 10;
    if (last === 1) return 'ход';
    if (last >= 2 && last <= 4) return 'хода';

    return 'ходов';
  }

  /** Полный конверт исполнения текущего плана. */
  function executionMeta(): Omit<SceneMovementPending, 'plan'> | null {
    const bridge = props.movementBridge;
    const piece = selectedPiece.value;
    if (bridge == null || piece === null) return null;
    const [kind, rawId] = bridge.actorKey.split(':');
    const id = Number(rawId);
    if ((kind !== 'character' && kind !== 'npc') || !Number.isInteger(id)) return null;
    const actor: GamePhpParticipant = { type: kind, id };

    return {
      gameId: props.gameId,
      battleId: bridge.battleId,
      battleVersion: bridge.battleVersion,
      sheetVersion: bridge.sheetVersion,
      actor,
      pieceVersion: piece.version,
    };
  }

  /** Остаток плана с нумерацией ходов от первого оставшегося действия. */
  function remainderPlan(plan: SceneMovementPlan, executed: number): SceneMovementPlan {
    const rest = plan.steps.slice(executed);
    if (rest.length === 0) return { ...plan, steps: [], totalDistance: 0, totalOd: 0, turns: 1 };
    const firstTurn = rest[0].turn;
    const firstOd = rest[0].cumulativeOd;
    const steps = rest.map((step, index) => ({
      ...step,
      index,
      turn: step.turn - firstTurn,
      cumulativeOd: step.cumulativeOd - firstOd + step.odCost,
    }));

    return {
      ...plan,
      steps,
      totalDistance: steps.reduce((sum, step) => sum + step.distanceUnits, 0),
      totalOd: steps.reduce((sum, step) => sum + step.odCost, 0),
      turns: Math.max(...steps.map((step) => step.turn)) + 1,
    };
  }

  /** Запуск плана: многотуровой сначала спрашивает, что делать на границе. */
  function startMovement(): void {
    const plan = movementPlan.value?.plan;
    if (plan === null || plan === undefined || actionLoading.value) return;
    if (movementPending.value !== null) {
      void continueMovement();

      return;
    }
    if (plan.turns > 1) {
      movementChoiceOpen.value = true;

      return;
    }
    const meta = executionMeta();
    if (meta === null) return;
    void executeMovement(plan, meta, false, true);
  }

  /** Выбор на многотуровом маршруте. */
  function chooseMovement(choice: 'stop' | 'no-stop' | 'cancel'): void {
    movementChoiceOpen.value = false;
    if (choice === 'cancel') return;
    const plan = movementPlan.value?.plan;
    const meta = executionMeta();
    if (plan === null || plan === undefined || meta === null) return;
    void executeMovement(plan, meta, true, choice === 'stop');
  }

  /** Продолжение остатка в следующий ход тем же процессом. */
  async function continueMovement(): Promise<void> {
    const pending = movementPending.value;
    if (pending === null || actionLoading.value) return;
    const meta = executionMeta();
    if (meta === null) {
      actionError.value = 'Сейчас в бою нет активного хода';

      return;
    }
    await executeMovement(
      pending.plan,
      { ...meta, openProcess: pending.openProcess },
      true,
      pending.openProcess == null,
    );
  }

  /** Отмена выбора и остатка: маршрут с карты убирается, процесс не трогаем. */
  function cancelMovement(): void {
    movementChoiceOpen.value = false;
    movementPending.value = null;
    gameSceneMovementPendingStore.clear(props.gameId, props.sceneId);
    clearMoveTarget();
  }

  /** Пошаговое исполнение и разбор остатка. */
  async function executeMovement(
    plan: SceneMovementPlan,
    meta: Omit<SceneMovementPending, 'plan'>,
    stopAtTurnEnd: boolean,
    closeProcessOnStop: boolean,
  ): Promise<void> {
    actionLoading.value = true;
    actionError.value = null;
    movingPieceId = plan.pieceId;
    gameSceneMovementPendingStore.clear(props.gameId, props.sceneId);
    // Пока идёт пачка шагов, оболочку не дёргаем: листы и чат перечитаются
    // одним запросом в конце, а не на каждом промежуточном шаге.
    props.onMovementBegin?.();
    let execution: SceneMovementExecutionResult | null = null;
    try {
      execution = await gameSceneMovementExecutor.execute({
        ...meta,
        plan,
        stopAtTurnEnd,
        closeProcessOnStop,
      });
      if (execution.status === 'interrupted') actionError.value = 'Движение остановлено препятствием';
      if (execution.remaining > 0 && execution.status === 'stopped') {
        const rest = remainderPlan(plan, execution.executed);
        const nextPending: SceneMovementPending = {
          ...meta,
          battleVersion: execution.battleVersion,
          sheetVersion: execution.sheetVersion,
          pieceVersion: execution.pieceVersion,
          openProcess: execution.process,
          plan: rest,
        };
        movementPending.value = nextPending;
        movementPlan.value = { plan: rest, reason: null };
        rememberMovementPending(nextPending);
      } else {
        movementPending.value = null;
        clearMoveTarget();
      }
    } catch (exception) {
      movementPending.value = null;
      clearMoveTarget();
      actionError.value = messageOf(exception);
    } finally {
      movingPieceId = null;
      try {
        // Промежуточные шаги скрыты от карты: фигура появляется сразу в
        // конечной точке пачки, а не телепортируется по каждой ступени.
        if (execution !== null && execution.piece !== null) {
          store.applyMovementPiece(execution.piece);
        } else {
          await store.fetchPieces(props.sceneId, [plan.pieceId]);
        }
      } catch {
        // Позицию догонит следующее событие сцены.
      }
      try {
        await props.onMovementEnd?.();
      } catch {
        // Листы догонит следующее событие боя.
      }
      actionLoading.value = false;
    }
  }

  async function confirmMove(): Promise<void> {
    const piece = selectedPiece.value;
    const target = moveTarget.value;
    if (piece === null || target === null) return;
    if (target.invalid) {
      actionError.value = 'В этой точке поставить фигуру нельзя';

      return;
    }

    if (isAssistedActive.value) {
      const blocked = movementBlockReason(piece);
      if (blocked !== null) {
        actionError.value = blocked;

        return;
      }
      if (movementPlan.value?.plan !== null && movementPlan.value?.plan !== undefined) {
        startMovement();

        return;
      }
      actionError.value = movementPlanFailure.value ?? 'Маршрут не построен — выберите точку на карте';

      return;
    }

    const moved = await runAction(async () => {
      await store.movePiece(
        {
          pieceId: piece.id,
          expectedPieceVersion: piece.version,
          boardId: target.boardId,
          x: target.x,
          y: target.y,
          surfaceLevel: target.surfaceLevel,
        },
        { snapToGrid: false },
      );
    });
    if (moved) {
      clearMoveTarget();
      actionMode.value = 'select';
    }
  }

  function onPieceDrag(actorId: number, point: [number, number], boardId: number): void {
    const piece = store.pieces[actorId];
    if (piece === undefined) return;
    // Клик без движения выбор не делает: его решает меню или `actorClick`.
    if (selectedPieceId.value !== actorId) {
      selectedPieceId.value = actorId;
      clearMoveTarget();
    }
    const base = snapDragPoint(boardId, point);
    const surfaceLevel = surfaceLevelAt(boardId, base);
    const snapped = snapToContact(piece, boardId, base, surfaceLevel);
    const invalid = !isPlacementValid(piece, boardId, snapped, surfaceLevel);
    dragPreview.value = { ...dragPreview.value, [actorId]: { boardId, x: snapped[0], y: snapped[1], invalid } };
  }

  async function onPieceDragEnd(actorId: number, point: [number, number], boardId: number): Promise<void> {
    const piece = store.pieces[actorId];
    if (piece === undefined) {
      clearDragPreview(actorId);

      return;
    }

    const base = snapDragPoint(boardId, point);
    const surfaceLevel = surfaceLevelAt(boardId, base);
    const snapped = snapToContact(piece, boardId, base, surfaceLevel);
    dragPreview.value = { ...dragPreview.value, [actorId]: { boardId, x: snapped[0], y: snapped[1] } };
    if (isAssistedActive.value) {
      masterMove.value = {
        pieceId: piece.id,
        label: piece.label,
        boardId,
        x: snapped[0],
        y: snapped[1],
        surfaceLevel,
      };
      clearDragPreview(actorId);

      return;
    }
    await runAction(async () => {
      await store.movePiece(
        {
          pieceId: actorId,
          expectedPieceVersion: piece.version,
          boardId,
          x: snapped[0],
          y: snapped[1],
          surfaceLevel,
        },
        { snapToGrid: false },
      );
    });
    clearDragPreview(actorId);
  }

  /** Подтверждённый перенос ведущего вне правил. */
  async function confirmMasterMove(comment: string): Promise<void> {
    const target = masterMove.value;
    const piece = target === null ? undefined : store.pieces[target.pieceId];
    if (target === null || piece === undefined) {
      masterMove.value = null;

      return;
    }
    const moved = await runAction(async () => {
      await store.movePiece(
        {
          pieceId: piece.id,
          expectedPieceVersion: piece.version,
          boardId: target.boardId,
          x: target.x,
          y: target.y,
          surfaceLevel: target.surfaceLevel,
          override: true,
          comment: comment.trim() === '' ? undefined : comment.trim(),
        },
        { snapToGrid: false },
      );
    });
    if (moved) {
      masterMove.value = null;
      props.onBattleChanged?.();
    }
  }

  /** Отказ от переноса: фигура остаётся на месте. */
  function cancelMasterMove(): void {
    masterMove.value = null;
  }

  function clearDragPreview(actorId: number): void {
    const next = { ...dragPreview.value };
    delete next[actorId];
    dragPreview.value = next;
  }

  /** Курсор над маркером шага: подсказка под картой. */
  function onWaypointHover(waypoint: SceneWaypoint | null): void {
    waypointHover.value = waypoint;
  }

  function messageOf(exception: unknown): string {
    return gameSceneErrorMessage(exception, 'Не удалось выполнить действие');
  }

  /** При смене сцены старые фигуры и маркеры не должны переехать в новую сцену. */
  function resetTransientState(): void {
    selectedPieceId.value = null;
    actionMode.value = 'select';
    clearMoveTarget();
    movementPending.value = null;
    movingPieceId = null;
    dragPreview.value = {};
    placingPieceId.value = null;
    pendingPhase.value = null;
    actionError.value = null;
  }

  watch(
    () => props.sceneId,
    () => {
      resetTransientState();
      void boot();
    },
  );
  watch(selectedPieceId, (pieceId) => {
    if (!isFogMaster.value || !fogEnabled.value || fogPreferences.masterSeeAll.value) return;
    const scene = state.value;
    if (scene === null) return;
    void store.fetchFog(scene.sceneId, pieceId);
  });
  watch(selectedPiece, (piece) => {
    if (piece !== null) return;
    actionMode.value = 'select';
    clearMoveTarget();
  });
  // Мост боя приходит позже геометрии и выбора точки: план пересобираем, когда
  // появились правила, скорость или ОД активного участника. Во время шага и при
  // сохранённом остатке план не трогаем: маршрут ещё ведёт исполнитель.
  watch(
    () => [props.movementBridge, selectedCombatKey.value] as const,
    () => {
      if (actionLoading.value || movementPending.value !== null) return;
      const piece = selectedPiece.value;
      const target = moveTarget.value;
      if (piece === null || target === null) return;
      refreshMoveRoute(piece, target);
    },
  );
  /**
   * Крыша принадлежит конкретному этажу.
   *
   * Переключение на этаж без крыши гасит тумблер: иначе показанная крыша
   * верхнего этажа накрывает фигуры нижнего, а выключить её было бы нечем —
   * кнопка видна только там, где крыша есть.
   */
  watch(roofElements, (elements) => {
    if (elements.length === 0) roofVisible.value = false;
  });

  watch(
    () => [store.pieces, geometry.value, state.value, activeBoardId.value] as const,
    () => {
      if (gameSceneSpellAim.state.active) gameSceneSpellAim.refresh();
    },
    { deep: true },
  );

  /** Q/E вращают взгляд выбранной фигуры или цели на 15°, с Shift — на 45°. */
  function onFacingKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && spellAimActive.value) {
      if (document.querySelector('.v-overlay--active') !== null) return;
      event.preventDefault();
      gameSceneSpellAim.close();

      return;
    }
    if (spellAimActive.value) return;
    const key = event.key.toLowerCase();
    if (key !== 'q' && key !== 'e') return;
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    const target = event.target;
    if (
      target instanceof HTMLElement &&
      (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)
    ) {
      return;
    }
    if (document.querySelector('.v-overlay--active') !== null) return;
    const handle = facingHandle.value;
    if (handle === null) return;
    event.preventDefault();
    const step = event.shiftKey ? 45 : 15;
    const current = desiredFacing.value ?? handle.facing;
    commitFacing(current + (key === 'q' ? -step : step));
  }

  /** Таймеры отложенных эффектов: при уходе со сцены их надо снять. */
  const effectTimers: number[] = [];

  /** Играет эффекты правила на открытой сцене: где стоят фигуры, знает только она. */
  function playSceneEffects(request: GameSceneEffectRequest): void {
    const resolution = geometry.value?.resolution ?? 64;
    for (const order of effectResolver.resolve(request, pieces.value, resolution)) {
      if (order.delaySeconds <= 0) {
        void playOrder(order);
        continue;
      }

      effectTimers.push(window.setTimeout(() => void playOrder(order), order.delaySeconds * 1000));
    }
  }

  async function playOrder(order: GameSceneEffectOrder): Promise<void> {
    const handle = canvas.value;
    if (handle === null) {
      if (import.meta.env.DEV) {
        console.warn('[scene-fx] холста сцены нет, эффект пропущен', order.cue.id);
      }

      return;
    }
    // Эффект должен попасть в кадр: если точка удара за краем, камера подъезжает
    // к ней, как при фокусе хода. Внутри кадра reveal ничего не двигает.
    if (order.cue.boardId !== undefined && order.cue.boardId === activeBoardId.value) {
      handle.reveal(order.cue.boardId, [order.cue.x, order.cue.y]);
    }
    if (import.meta.env.DEV) {
      console.warn('[scene-fx] эффект на сцене', order.cue.id, Math.round(order.cue.x), Math.round(order.cue.y));
    }

    await handle.playEffect(order.cue);
  }

  /** Заранее тянет листы эффектов: в бою на первый удар уже нет времени ждать сеть. */
  function warmEffectSheets(): void {
    for (const id of Object.keys(SCENE_FX_SHEETS) as SceneEffectSheetId[]) {
      void sceneEffectSheetService.load(id, GAME_SCENE_EFFECT.mode).catch(() => undefined);
    }
  }

  /** Отложенный прогрев листов: не мешает первой сборке сцены. */
  let warmTimer = 0;

  onMounted(() => {
    void boot();
    gameSceneEffectBus.register(playSceneEffects);
    warmTimer = window.setTimeout(warmEffectSheets, 2500);
    window.addEventListener('keydown', onFacingKeydown);
    stopRealtime = getGameRealtimePort().subscribe(
      props.gameId,
      (event) => realtimeQueue.enqueue(event),
      (error) => {
        actionError.value = error.message;
      },
    );
  });

  onBeforeUnmount(() => {
    window.removeEventListener('keydown', onFacingKeydown);
    if (gameSceneSpellAim.state.active) gameSceneSpellAim.close();
    gameSceneEffectBus.register(null);
    window.clearTimeout(warmTimer);
    for (const timer of effectTimers) {
      window.clearTimeout(timer);
    }
    effectTimers.length = 0;
    stopRealtime?.();
    stopRealtime = null;
    store.clear();
  });

  return {
    geometry,
    state,
    loading,
    loaded,
    loadError,
    canEdit,
    canEditGeometry,
    canManageParticipants,
    canSetCurrent,
    showDeployZones,
    sceneStatusLabel,
    sceneStatusColor,
    phaseLabel,
    activeBoardId,
    activeBoard,
    activeBoardName,
    canvas,
    characters,
    actionLoading,
    actionError,
    placingPieceId,
    selectedPiece,
    actionMode,
    moveTarget,
    roofVisible,
    sceneAnimation: viewPreferences.sceneAnimation,
    waterAnimation: viewPreferences.waterAnimation,
    renderScale: viewPreferences.renderScale,
    viewSettingsOpen,
    setSceneAnimation: viewPreferences.setSceneAnimation,
    setWaterAnimation: viewPreferences.setWaterAnimation,
    setRenderScale: viewPreferences.setRenderScale,
    openViewSettings,
    fogOverlay,
    fogEnabled,
    canToggleMasterFog,
    fogMasterSeeAll: fogPreferences.masterSeeAll,
    setFogMasterSeeAll,
    pendingPhase,
    pendingMakeCurrent,
    pieces,
    objectPieces,
    characterNames,
    rosterEntries,
    roofElements,
    actors,
    draggablePieceIds,
    model,
    sceneStyle,
    phaseActions,
    phaseWarnings,
    moveRoute,
    routeLine,
    movementPlan,
    movementPlanSummary,
    movementPlanFailure,
    movementPlanHint,
    movementStartLabel,
    facingHandle,
    previewFacing,
    commitFacing,
    cancelFacingPreview,
    canTurnPiece,
    beginTurn,
    movementPending,
    movementChoiceOpen,
    startMovement,
    chooseMovement,
    continueMovement,
    cancelMovement,
    policyConflicts,
    policyDialogOpen,
    updatePolicy,
    masterMove,
    confirmMasterMove,
    cancelMasterMove,
    waypoints,
    distanceHints,
    waypointHover,
    waypointHint,
    onWaypointHover,
    isFreeform,
    isAssisted,
    isAssistedActive,
    routeDistance,
    moveDistanceLabel,
    selectedCombatKey,
    boot,
    reload,
    requestSceneStart,
    addParticipants,
    removeParticipant,
    toggleVisibility,
    removePiece,
    placementAllowed,
    startPlacement,
    cancelPlacement,
    clearMoveTarget,
    spellAimActive,
    spellAimPreview,
    cancelSpellAim: () => gameSceneSpellAim.close(),
    aimSpellAtActor,
    castSpellAimAt,
    onCanvasPoint,
    onCanvasHover,
    hoverTarget,
    setPhase,
    updateGridOptions,
    requestPhase,
    cancelPhase,
    confirmPhase,
    makeCurrent,
    setActionMode,
    focusTurn,
    followTurn,
    selectPieceForControl,
    describeActor,
    onCanvasContext,
    onPieceSelected,
    onMovePoint,
    confirmMove,
    onPieceDrag,
    onPieceDragEnd,
    clearDragPreview,
  };
}
