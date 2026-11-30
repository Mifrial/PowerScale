<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import GameSceneGridSettings from '@/modules/Roleplay/Game/Component/Scene/GameSceneGridSettings.vue';
import GameSceneParticipantsPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneParticipantsPanel.vue';
import GameScenePieceList from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceList.vue';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';
import {
  GAME_SCENE_STATUS_LABELS,
  gameSceneStatusOf,
} from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_STATUS_LABELS';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import { canStartPiecePlacement } from '@/modules/Roleplay/Game/Service/GameScenePlacementPolicy';
import { GameSceneChangeParser } from '@/modules/Roleplay/Game/Service/GameSceneChangeParser';
import { GameSceneGridSnapService } from '@/modules/Roleplay/Game/Service/GameSceneGridSnapService';
import { GameScenePlacementValidator } from '@/modules/Roleplay/Game/Service/GameScenePlacementValidator';
import { GameSceneRouteService } from '@/modules/Roleplay/Game/Service/GameSceneRouteService';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { gameSceneErrorMessage } from '@/modules/Roleplay/Game/Service/GameSceneErrorMessages';
import { GameRealtimeEventQueue } from '@/modules/Roleplay/Game/Service/GameRealtimeEventQueue';
import { getGameApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';

const SceneBoardTabs = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneBoardTabs.vue'),
);
const SceneCanvas = defineAsyncComponent(() => import('@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue'));

type ActionMode = 'select' | 'move';

interface MoveTarget {
  boardId: number;
  x: number;
  y: number;
  surfaceLevel: number;
  invalid: boolean;
}

/** Ручка холста: кнопки масштаба. */
interface SceneCanvasHandle {
  fit(): void;
  zoomBy(factor: number): void;
}

const route = useRoute();
const router = useRouter();
const store = useGameScenesStore();
const mapper = new GameSceneMapper();
const parser = new GameSceneChangeParser();

const gameId = computed(() => Number(route.params.id));
const sceneId = computed(() => Number(route.params.sceneId));
const geometry = computed(() => store.geometry);
const state = computed(() => store.state);
const canEdit = computed(() => state.value?.canEdit === true);
/** Геометрию правим в любой фазе, кроме завершённой. */
const canEditGeometry = computed(() => canEdit.value && state.value?.status !== 'finished');
/** Участников в просмотре ведёт ведущий, начиная с расстановки. */
const canManageParticipants = computed(
  () => canEdit.value && (state.value?.status === 'preparing' || state.value?.status === 'active'),
);
/** Зона расстановки нужна только в черновике и подготовке. */
const showDeployZones = computed(
  () => state.value !== null && (state.value.status === 'draft' || state.value.status === 'preparing'),
);
const canSetCurrent = computed(
  () =>
    canEdit.value &&
    state.value !== null &&
    !state.value.isCurrent &&
    ['preparing', 'active'].includes(state.value.status),
);
const sceneStatusLabel = computed(() =>
  state.value === null ? '' : GAME_SCENE_STATUS_LABELS[gameSceneStatusOf(state.value.status)],
);
const sceneStatusColor = computed(() =>
  state.value !== null && gameSceneStatusOf(state.value.status) === 'ready' ? 'primary' : 'info',
);
const openPanels = ref<string[]>(['actions', 'scene', 'participants']);

const activeBoardId = ref<number | null>(null);
const canvas = ref<SceneCanvasHandle | null>(null);
const characters = ref<GameCharacterMembership[]>([]);
const actionLoading = ref(false);
const actionError = ref<string | null>(null);
const dragPreview = ref<Record<number, { x: number; y: number; boardId?: number; invalid?: boolean }>>({});
/** Фигура, ожидающая клика по полю: постановка вместо центра. */
const placingPieceId = ref<number | null>(null);
const selectedPieceId = ref<number | null>(null);
const actionMode = ref<ActionMode>('select');
const moveTarget = ref<MoveTarget | null>(null);
/** Крыша скрыта по умолчанию: её видимость решает, доступен ли верхний уровень. */
const roofVisible = ref(false);

const pieces = computed(() => Object.values(store.pieces));
const selectedPiece = computed(() =>
  selectedPieceId.value === null ? null : (store.pieces[selectedPieceId.value] ?? null),
);
const objectPieces = computed(() =>
  pieces.value
    .filter((piece) => piece.pieceKind === 'object' || piece.pieceKind === 'decor')
    .slice()
    .sort((left, right) => left.id - right.id),
);
const characterNames = computed(
  () => new Map(characters.value.map((character) => [character.characterId, character.characterName])),
);
const surfaces = new GameSceneSurfaceService();
const roofElements = computed(() =>
  activeBoardId.value === null ? [] : surfaces.roofs(geometry.value?.elements ?? [], activeBoardId.value),
);
const actors = computed<SceneActor[]>(() => {
  const list: SceneActor[] = mapper.toActors(pieces.value.map(withDisplayName)).map((actor) => {
    const preview = dragPreview.value[actor.id];

    return {
      ...actor,
      ...(preview === undefined
        ? {}
        : {
            x: preview.x,
            y: preview.y,
            ...(preview.boardId === undefined ? {} : { boardId: preview.boardId }),
            invalid: preview.invalid,
          }),
      selected: actor.id === selectedPieceId.value,
    };
  });
  const target = moveTarget.value;
  if (target !== null) {
    list.push({
      id: -1,
      boardId: target.boardId,
      x: target.x,
      y: target.y,
      facing: 0,
      radius: selectedPiece.value?.radius ?? 16,
      tint: 0xfacc15,
      label: '',
      ghost: true,
      target: true,
      invalid: target.invalid,
      level: target.surfaceLevel,
    });
  }

  return list;
});
// Фигура в колодце лестницы видна с верхнего этажа — её тоже можно выбрать.
const draggablePieceIds = computed(() =>
  pieces.value.filter((piece) => piece.canMove && piece.isPlaced).map((piece) => piece.id),
);
const activeBoard = computed(() => geometry.value?.boards.find((board) => board.id === activeBoardId.value) ?? null);
const model = computed<SceneRenderModel>(() => ({
  activeBoardId: activeBoardId.value ?? 0,
  resolution: geometry.value?.resolution ?? 64,
  boards: geometry.value?.boards ?? [],
  elements: (geometry.value?.elements ?? []).filter(
    (element) => element.kind !== 'marker' && (element.kind !== 'deploy_zone' || showDeployZones.value),
  ),
  enclosures: geometry.value?.enclosures ?? [],
  gridOnTop: geometry.value?.battlegroundPolicy === 'freeform',
  showGrid: geometry.value?.showGrid,
  snapToGrid: geometry.value?.snapToGrid,
  selection: [],
  mode: 'play',
}));
const sceneStyle = computed<SceneStyle>(() => ({
  lighting: geometry.value?.lighting ?? 'day',
  weather: geometry.value?.weather ?? 'none',
}));
const phaseActions = computed<{ phase: GameScenePhase; label: string; color?: string }[]>(() => {
  const phase = state.value?.status;
  if (!canEdit.value || phase === undefined) return [];
  if (phase === 'draft') return [{ phase: 'preparing', label: 'К расстановке' }];
  if (phase === 'preparing') {
    return [
      { phase: 'draft', label: 'В черновик' },
      { phase: 'active', label: 'Начать сцену', color: 'primary' },
    ];
  }
  if (phase === 'active') return [{ phase: 'finished', label: 'Завершить', color: 'error' }];
  if (phase === 'finished') return [{ phase: 'preparing', label: 'Перезапустить сцену', color: 'primary' }];

  return [];
});

/** Предупреждения перед расстановкой: без зоны игрок не встанет, НПС должны стоять. */
const phaseWarnings = computed(() => {
  const warnings: string[] = [];
  if (!(geometry.value?.elements ?? []).some((element) => element.kind === 'deploy_zone')) {
    warnings.push('Нет зоны расстановки: игроки не смогут поставить персонажей.');
  }
  const unplacedNpc = pieces.value.filter((piece) => piece.pieceKind === 'npc' && !piece.isPlaced);
  if (unplacedNpc.length > 0) {
    warnings.push(`Не размещены НПС: ${unplacedNpc.map(nameOf).join(', ')}.`);
  }

  return warnings;
});
const phaseWarningOpen = ref(false);
const pendingPhase = ref<GameScenePhase | null>(null);

/** Имя персонажа живёт в членстве игры, а у фигуры подпись пустая. */
function withDisplayName(piece: GamePiece): GamePiece {
  if (piece.pieceKind !== 'character' || piece.rosterId == null) return piece;
  const name = characterNames.value.get(piece.rosterId);
  if (name === undefined || name === '') return piece;

  return { ...piece, label: name };
}

function nameOf(piece: GamePiece): string {
  return withDisplayName(piece).label || `#${piece.id}`;
}

/** Пара состава для обратной записи: у персонажа — Character id, у НПС — NPC id. */
function entryOfPiece(piece: GamePiece): GameSceneRosterEntry | null {
  if (piece.rosterId == null) return null;
  if (piece.pieceKind === 'character') return { kind: 'character', id: piece.rosterId };
  if (piece.pieceKind === 'npc') return { kind: 'npc', id: piece.rosterId };

  return null;
}

const rosterEntries = computed<GameSceneRosterEntry[]>(() =>
  pieces.value.map(entryOfPiece).filter((entry): entry is GameSceneRosterEntry => entry !== null),
);

let stopRealtime: (() => void) | null = null;
const realtimeQueue = new GameRealtimeEventQueue(applyRealtimeEvent, missedRealtimeEvent);

async function boot(): Promise<void> {
  store.clear();
  if (!Number.isFinite(sceneId.value) || sceneId.value <= 0) {
    actionError.value = 'Некорректный id сцены';

    return;
  }

  await store.load(sceneId.value);
  activeBoardId.value = store.geometry?.boards[0]?.id ?? null;
  placingPieceId.value = null;
  if (store.error !== null) actionError.value = store.error;
  await loadRosterOptions();
}

async function loadRosterOptions(): Promise<void> {
  try {
    characters.value = await getGameApi().getGameCharacters(gameId.value);
  } catch {
    characters.value = [];
  }
}

/** Добавляет участников, не теряя уже стоящих на карте. */
async function addParticipants(entries: GameSceneRosterEntry[]): Promise<void> {
  const scene = state.value;
  if (scene === null || entries.length === 0) return;

  const seen = new Set(rosterEntries.value.map((entry) => `${entry.kind}:${entry.id}`));
  const next = [...rosterEntries.value, ...entries.filter((entry) => !seen.has(`${entry.kind}:${entry.id}`))];
  await runAction(async () => {
    await store.setRoster({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, roster: next });
  });
}

async function removeParticipant(piece: GamePiece): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  const entry = entryOfPiece(piece);
  const next = rosterEntries.value.filter((item) => entry === null || item.kind !== entry.kind || item.id !== entry.id);
  await runAction(async () => {
    await store.setRoster({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, roster: next });
  });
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
  clearMoveTarget();
  actionError.value = null;
}

function cancelPlacement(): void {
  placingPieceId.value = null;
}

/** Сброс точки вместе с её маршрутом и линией на карте. */
function clearMoveTarget(): void {
  moveTarget.value = null;
  moveRoute.value = null;
}

/** Клик по полю: режим движения ставит/подтверждает точку, иначе — постановка. */
async function onCanvasPoint(
  point: [number, number],
  _under: boolean,
  _at: [number, number],
  boardId: number,
): Promise<void> {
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

  const placed = await runAction(async () => {
    await store.movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId,
      x: point[0],
      y: point[1],
      surfaceLevel: surfaceLevelAt(boardId, point),
    });
  });
  if (placed) placingPieceId.value = null;
}

async function setPhase(phase: GameScenePhase): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.setPhase({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, phase });
  });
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
 * Переход в расстановку — шаг выбора состава, как бросок инициативы.
 *
 * Диалог не блокирует переход: ведущий видит предупреждения, может добавить
 * участников и подтвердить.
 */
function requestPhase(phase: GameScenePhase): void {
  if (phase === 'preparing') {
    placingPieceId.value = null;
    pendingPhase.value = phase;
    phaseWarningOpen.value = true;

    return;
  }

  void setPhase(phase);
}

function cancelPhase(): void {
  pendingPhase.value = null;
  phaseWarningOpen.value = false;
}

function confirmPhase(): void {
  const phase = pendingPhase.value;
  cancelPhase();
  if (phase !== null) void setPhase(phase);
}

async function makeCurrent(): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.setCurrent(scene.sceneId);
  });
}

async function applyRealtimeEvent(event: GameRealtimeEvent): Promise<boolean> {
  if (event.gameId !== gameId.value || event.source !== 'scene') return true;
  const change = parser.parse(event.keys);
  if (change === null) return true;
  if (change.sceneId !== store.sceneId) return true;
  await store.applyChanged(change);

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

const gridSnap = new GameSceneGridSnapService();
const placementValidator = new GameScenePlacementValidator();
const routeService = new GameSceneRouteService();
/** Информационный маршрут: только линия и подпись, перенос им не ограничивается. */
const moveRoute = ref<SceneNavRoute | null>(null);
const isFreeform = computed(() => geometry.value?.battlegroundPolicy === 'freeform');
const routeDistance = computed(() =>
  moveRoute.value === null ? null : routeService.distance(moveRoute.value, geometry.value?.resolution ?? 64),
);

function snapDragPoint(boardId: number, point: [number, number]): [number, number] {
  const board = geometry.value?.boards.find((item) => item.id === boardId);

  return gridSnap.snap(board, geometry.value?.snapToGrid === true, point);
}

function isPlacementValid(piece: GamePiece, boardId: number, point: ScenePoint, surfaceLevel: number): boolean {
  return placementValidator.isValid({
    board: geometry.value?.boards.find((item) => item.id === boardId),
    elements: geometry.value?.elements ?? [],
    pieces: Object.values(store.pieces),
    point,
    radius: piece.radius,
    bodyHeight: piece.height ?? geometry.value?.resolution ?? 64,
    surfaceLevel,
    draggedPieceId: piece.id,
    allowBlockedPlacement: geometry.value?.allowBlockedPlacement === true,
    canEdit: canEdit.value,
    phase: state.value?.status ?? 'draft',
  });
}

/** Уровень точки: при показанной крыше клик по ней ставит фигуру на крышу. */
function surfaceLevelAt(boardId: number, point: ScenePoint): number {
  if (!roofVisible.value || surfaces.roofs(geometry.value?.elements ?? [], boardId).length === 0) return 0;
  const levels = surfaces.levels(geometry.value?.elements ?? [], point);

  return levels.length > 1 ? levels.length - 1 : 0;
}

function setActionMode(value: unknown): void {
  if (value !== 'select' && value !== 'move') return;
  if (value === 'move' && selectedPiece.value === null) return;
  actionMode.value = value;
  clearMoveTarget();
  actionError.value = null;
}

/**
 * Правый клик: по ещё не выделенной фигуре — выделить и включить движение без
 * маркера; по карте при выделенной фигуре — поставить/подтвердить точку так же,
 * как левый клик в режиме движения.
 */
function onCanvasContext(point: ScenePoint, boardId: number, actorId: number | null): void {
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

function onPieceDragStart(actorId: number): void {
  selectedPieceId.value = actorId;
}

/** Выбор из списка участников: показываем зону фигуры и сбрасываем маркер. */
function onPieceSelected(piece: GamePiece): void {
  selectedPieceId.value = piece.id;
  if (piece.boardId !== null) activeBoardId.value = piece.boardId;
  actionMode.value = 'select';
  clearMoveTarget();
  actionError.value = null;
}

/** Первый клик ставит маркер, второй по той же точке подтверждает перенос. */
function onMovePoint(point: ScenePoint, boardId: number): void {
  const piece = selectedPiece.value;
  if (piece === null || !piece.isPlaced) return;

  const target: MoveTarget = {
    boardId,
    x: Math.round(point[0]),
    y: Math.round(point[1]),
    surfaceLevel: surfaceLevelAt(boardId, point),
    invalid: false,
  };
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

  target.invalid = !isPlacementValid(piece, target.boardId, [target.x, target.y], target.surfaceLevel);
  moveTarget.value = target;
  refreshMoveRoute(piece, target);
  actionError.value = target.invalid ? 'В этой точке поставить фигуру нельзя' : null;
}

/** Маршрут считается только после постановки точки; отсутствие пути не мешает переносу. */
function refreshMoveRoute(piece: GamePiece, target: MoveTarget): void {
  if (!isFreeform.value || piece.boardId === null) {
    moveRoute.value = null;

    return;
  }

  moveRoute.value = routeService.route({
    model: model.value,
    from: { boardId: piece.boardId, point: [piece.x, piece.y], surfaceLevel: piece.surfaceLevel },
    to: {
      boardId: target.boardId,
      point: [target.x, target.y],
      surfaceLevel: target.surfaceLevel,
    },
    agentRadius: piece.radius,
  });
}

async function confirmMove(): Promise<void> {
  const piece = selectedPiece.value;
  const target = moveTarget.value;
  if (piece === null || target === null) return;
  if (target.invalid) {
    actionError.value = 'В этой точке поставить фигуру нельзя';

    return;
  }

  const moved = await runAction(async () => {
    await store.movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId: target.boardId,
      x: target.x,
      y: target.y,
      surfaceLevel: target.surfaceLevel,
    });
  });
  if (moved) {
    clearMoveTarget();
    actionMode.value = 'select';
  }
}

function onPieceDrag(actorId: number, point: [number, number], boardId: number): void {
  const piece = store.pieces[actorId];
  if (piece === undefined) return;
  const snapped = snapDragPoint(boardId, point);
  const surfaceLevel = surfaceLevelAt(boardId, snapped);
  const invalid = !isPlacementValid(piece, boardId, snapped, surfaceLevel);
  dragPreview.value = { ...dragPreview.value, [actorId]: { boardId, x: snapped[0], y: snapped[1], invalid } };
}

async function onPieceDragEnd(actorId: number, point: [number, number], boardId: number): Promise<void> {
  const piece = store.pieces[actorId];
  if (piece === undefined) {
    clearDragPreview(actorId);

    return;
  }

  const snapped = snapDragPoint(boardId, point);
  dragPreview.value = { ...dragPreview.value, [actorId]: { boardId, x: snapped[0], y: snapped[1] } };
  await runAction(async () => {
    await store.movePiece({
      pieceId: actorId,
      expectedPieceVersion: piece.version,
      boardId,
      x: point[0],
      y: point[1],
      surfaceLevel: surfaceLevelAt(boardId, snapped),
    });
  });
  clearDragPreview(actorId);
}

function clearDragPreview(actorId: number): void {
  const next = { ...dragPreview.value };
  delete next[actorId];
  dragPreview.value = next;
}

function toEditor(): void {
  void router.push({
    name: 'GameSceneEditor',
    params: { id: gameId.value, sceneId: sceneId.value },
  });
}

function toScenes(): void {
  void router.push({ name: 'GameDetail', params: { id: gameId.value, tab: 'scenes' } });
}

function messageOf(exception: unknown): string {
  return gameSceneErrorMessage(exception, 'Не удалось выполнить действие');
}

watch(
  () => route.params.sceneId,
  () => {
    void boot();
  },
);
watch(selectedPiece, (piece) => {
  if (piece !== null) return;
  actionMode.value = 'select';
  clearMoveTarget();
});

onMounted(() => {
  void boot();
  stopRealtime = getGameRealtimePort().subscribe(
    gameId.value,
    (event) => realtimeQueue.enqueue(event),
    (error) => {
      actionError.value = error.message;
    },
  );
});

onBeforeUnmount(() => {
  stopRealtime?.();
  stopRealtime = null;
  store.clear();
});
</script>

<template>
  <v-container fluid class="pa-0 scene-detail">
    <Teleport to="#editor-actions" defer>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="toScenes">К сценам</v-btn>
      <v-btn
        v-if="canEditGeometry"
        variant="tonal"
        color="primary"
        size="small"
        prepend-icon="mdi-pencil"
        @click="toEditor"
      >
        Редактор
      </v-btn>
    </Teleport>

    <v-progress-linear v-if="store.loading" indeterminate />

    <v-alert v-if="store.error" type="error" variant="tonal" class="ma-4">
      {{ store.error }}
      <v-btn variant="text" size="small" @click="boot">Повторить</v-btn>
    </v-alert>

    <template v-if="geometry !== null && state !== null">
      <Teleport to="#editor-status" defer>
        <v-chip size="small" variant="tonal" :color="sceneStatusColor">{{ sceneStatusLabel }}</v-chip>
        <v-chip v-if="state.isCurrent" size="small" color="primary" variant="tonal">текущая</v-chip>
      </Teleport>

      <SceneBoardTabs
        v-if="geometry.boards.length > 1"
        v-model="activeBoardId"
        :boards="geometry.boards"
        :enclosures="geometry.enclosures"
        :show-add="false"
        class="px-4 mb-2"
      />

      <div v-if="roofElements.length > 0" class="d-flex align-center px-4 mb-2">
        <v-switch v-model="roofVisible" label="Крыша" density="compact" color="primary" hide-details />
      </div>

      <v-alert v-if="placingPieceId !== null" type="info" variant="tonal" density="compact" class="mx-4 mb-2">
        Кликните по полю, чтобы поставить фигуру.
        <template #append>
          <v-btn size="small" variant="text" @click="cancelPlacement">Отмена</v-btn>
        </template>
      </v-alert>

      <div class="scene-workspace">
        <div class="scene-viewer">
          <SceneCanvas
            ref="canvas"
            :model="model"
            :board="activeBoard"
            :actors="actors"
            :draggable-piece-ids="draggablePieceIds"
            :route="moveRoute"
            :scene-style="sceneStyle"
            :interactive="false"
            :roofs-hidden="!roofVisible"
            @context-action="onCanvasContext"
            @piece-drag-start="onPieceDragStart"
            @piece-drag="onPieceDrag"
            @piece-drag-end="onPieceDragEnd"
            @piece-drag-cancel="clearDragPreview"
            @point="onCanvasPoint"
          />
          <div class="scene-detail__view-bar">
            <v-btn
              icon="mdi-magnify-minus"
              size="small"
              variant="flat"
              color="surface-variant"
              title="Уменьшить"
              @click="canvas?.zoomBy(0.9)"
            />
            <v-btn
              icon="mdi-magnify-plus"
              size="small"
              variant="flat"
              color="surface-variant"
              title="Увеличить"
              @click="canvas?.zoomBy(1.1)"
            />
            <v-btn
              icon="mdi-fit-to-screen"
              size="small"
              variant="flat"
              color="surface-variant"
              title="Вписать"
              @click="canvas?.fit()"
            />
          </div>
        </div>

        <aside class="scene-panel">
          <v-expansion-panels v-model="openPanels" multiple variant="accordion">
            <v-expansion-panel value="actions">
              <v-expansion-panel-title>Действия</v-expansion-panel-title>
              <v-expansion-panel-text>
                <v-btn-toggle
                  :model-value="actionMode"
                  mandatory
                  density="compact"
                  variant="outlined"
                  divided
                  @update:model-value="setActionMode"
                >
                  <v-btn value="select" prepend-icon="mdi-cursor-default">Выделение</v-btn>
                  <v-btn value="move" prepend-icon="mdi-translate" :disabled="selectedPiece === null">Движение</v-btn>
                </v-btn-toggle>
                <div class="text-caption text-medium-emphasis mt-2">
                  ЛКМ по фигуре — выделить; ПКМ по фигуре — выделить и включить движение. При выделенной фигуре ЛКМ или
                  ПКМ по карте ставят точку, повторный клик по ней подтверждает перенос. Выбор зоны вкладкой не
                  сбрасывает фигуру. В freeform маршрут информационный: расстояние и линия не ограничивают перенос.
                </div>
                <v-alert v-if="moveTarget !== null" type="info" variant="tonal" density="compact" class="mt-2">
                  <div>Точка: {{ moveTarget.x }}, {{ moveTarget.y }} · уровень {{ moveTarget.surfaceLevel }}</div>
                  <div v-if="isFreeform" class="mt-1">
                    <template v-if="routeDistance !== null">Маршрут: {{ routeDistance }}</template>
                    <template v-else>Маршрут не найден — перенос в freeform не ограничен</template>
                  </div>
                  <template #append>
                    <v-btn size="small" variant="text" @click="clearMoveTarget">Сбросить</v-btn>
                  </template>
                </v-alert>
              </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="scene">
              <v-expansion-panel-title>Сцена</v-expansion-panel-title>
              <v-expansion-panel-text>
                <div class="d-flex flex-column ga-2 text-body-2">
                  <div class="d-flex justify-space-between ga-2">
                    <span>Статус</span><strong class="text-right">{{ sceneStatusLabel }}</strong>
                  </div>
                  <div class="d-flex justify-space-between ga-2">
                    <span>Фаза</span><strong class="text-right">{{ GAME_SCENE_PHASE_LABELS[state.status] }}</strong>
                  </div>
                  <div class="d-flex justify-space-between ga-2">
                    <span>Политика</span><strong class="text-right">{{ geometry.battlegroundPolicy }}</strong>
                  </div>
                  <div class="d-flex justify-space-between ga-2">
                    <span>Текущая</span><strong class="text-right">{{ state.isCurrent ? 'да' : 'нет' }}</strong>
                  </div>
                  <div class="d-flex justify-space-between ga-2">
                    <span>Поле</span><strong class="text-right">{{ activeBoard?.name ?? 'не выбрано' }}</strong>
                  </div>
                  <div class="d-flex justify-space-between ga-2">
                    <span>Геометрия</span><strong class="text-right">{{ state.geometryVersion }}</strong>
                  </div>
                  <div class="d-flex justify-space-between ga-2">
                    <span>Состояние</span><strong class="text-right">{{ state.stateVersion }}</strong>
                  </div>
                </div>

                <v-divider class="my-3" />

                <GameSceneGridSettings
                  :show-grid="geometry.showGrid"
                  :snap-to-grid="geometry.snapToGrid"
                  :disabled="!canEdit || actionLoading"
                  @change="updateGridOptions"
                />

                <v-divider class="my-3" />

                <div class="text-caption text-medium-emphasis mb-2">Временный сценарий для тестов: переходы фаз.</div>
                <div class="d-flex flex-wrap ga-2">
                  <v-btn
                    v-for="action in phaseActions"
                    :key="action.phase"
                    size="small"
                    :color="action.color"
                    variant="tonal"
                    :loading="actionLoading"
                    @click="requestPhase(action.phase)"
                  >
                    {{ action.label }}
                  </v-btn>
                  <v-btn
                    v-if="canSetCurrent"
                    size="small"
                    variant="tonal"
                    :loading="actionLoading"
                    @click="makeCurrent"
                  >
                    Сделать текущей
                  </v-btn>
                </div>
              </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="participants">
              <v-expansion-panel-title>Участники</v-expansion-panel-title>
              <v-expansion-panel-text>
                <div v-if="!canManageParticipants" class="text-caption text-medium-emphasis mb-2">
                  {{
                    state.status === 'draft'
                      ? 'Добавление и предрасстановка — в редакторе сцены.'
                      : 'Состав сцены зафиксирован.'
                  }}
                </div>
                <GameSceneParticipantsPanel
                  :pieces="pieces"
                  :characters="characters"
                  :game-id="gameId"
                  :can-manage="canManageParticipants"
                  :can-place="placementAllowed"
                  :placing-piece-id="placingPieceId"
                  :saving="actionLoading"
                  :error="null"
                  @add="addParticipants"
                  @select="onPieceSelected"
                  @remove="removeParticipant"
                  @place="startPlacement"
                  @cancel-placement="cancelPlacement"
                />
              </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="objectPieces.length > 0" value="objects">
              <v-expansion-panel-title>Объекты</v-expansion-panel-title>
              <v-expansion-panel-text>
                <GameScenePieceList
                  :pieces="objectPieces"
                  :can-edit="canEdit"
                  :can-place="placementAllowed"
                  :saving="actionLoading"
                  @visibility="toggleVisibility"
                  @remove="removePiece"
                  @place="startPlacement"
                />
              </v-expansion-panel-text>
            </v-expansion-panel>
          </v-expansion-panels>
        </aside>
      </div>
    </template>

    <v-dialog v-model="phaseWarningOpen" max-width="520">
      <v-card>
        <v-card-title>Начать расстановку?</v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-alert v-if="phaseWarnings.length > 0" type="warning" variant="tonal" density="compact">
            <div class="font-weight-medium mb-1">Проверьте сцену перед расстановкой:</div>
            <ul class="text-body-2">
              <li v-for="warning in phaseWarnings" :key="warning">{{ warning }}</li>
            </ul>
          </v-alert>

          <GameSceneParticipantsPanel
            :pieces="pieces"
            :characters="characters"
            :game-id="gameId"
            :can-manage="canEdit"
            :can-place="() => false"
            :placing-piece-id="null"
            :saving="actionLoading"
            :error="actionError"
            @add="addParticipants"
            @remove="removeParticipant"
            @cancel-placement="cancelPlacement"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="cancelPhase">Отмена</v-btn>
          <v-btn color="primary" variant="tonal" @click="confirmPhase">Продолжить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar
      :model-value="actionError !== null"
      :timeout="6000"
      color="error"
      location="top right"
      @update:model-value="actionError = null"
    >
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-alert-circle-outline" size="20" />
        <span class="text-body-2">{{ actionError }}</span>
      </div>
      <template #actions>
        <v-btn icon="mdi-close" variant="text" size="small" aria-label="Закрыть" @click="actionError = null" />
      </template>
    </v-snackbar>
  </v-container>
</template>

<style scoped>
.scene-detail {
  min-height: 100%;
}

.scene-detail__view-bar {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 3;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  max-width: calc(100% - 24px);
  pointer-events: none;
}

.scene-detail__view-bar > * {
  pointer-events: auto;
}

.scene-workspace {
  display: flex;
  gap: 16px;
  padding: 0 16px 16px;
  min-height: 0;
}

.scene-viewer {
  position: relative;
  flex: 1 1 auto;
  height: calc(100vh - 180px);
  min-height: 420px;
  border-radius: 12px;
  overflow: hidden;
  border: 1px solid rgba(148, 163, 184, 0.25);
}

.scene-panel {
  flex: 0 0 clamp(320px, 30vw, 420px);
  min-width: 300px;
  /* Блок, а не flex: иначе раскрытые панели сжимаются под max-height. */
  display: block;
  overflow-y: auto;
  max-height: calc(100vh - 180px);
}

@media (max-width: 900px) {
  .scene-workspace {
    flex-direction: column;
  }

  .scene-panel {
    flex-basis: auto;
    max-height: none;
  }
}
</style>
