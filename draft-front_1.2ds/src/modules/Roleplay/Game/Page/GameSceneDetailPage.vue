<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import GameScenePieceForm from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceForm.vue';
import GameScenePieceList from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceList.vue';
import GameSceneRosterPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneRosterPanel.vue';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';
import {
  GAME_SCENE_STATUS_LABELS,
  gameSceneStatusOf,
} from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_STATUS_LABELS';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import { GameSceneChangeParser } from '@/modules/Roleplay/Game/Service/GameSceneChangeParser';
import { GameRealtimeEventQueue } from '@/modules/Roleplay/Game/Service/GameRealtimeEventQueue';
import { getGameApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';

const SceneBoardTabs = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneBoardTabs.vue'),
);
const SceneCanvas = defineAsyncComponent(() => import('@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue'));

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
const canEditGeometry = computed(() => canEdit.value && state.value?.status === 'draft');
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
const openPanels = ref<string[]>(['scene']);

const activeBoardId = ref<number | null>(null);
const canvas = ref<SceneCanvasHandle | null>(null);
const characters = ref<GameCharacterMembership[]>([]);
const npcs = ref<GameNpcListItem[]>([]);
const actionLoading = ref(false);
const actionError = ref<string | null>(null);
const dragPreview = ref<Record<number, { x: number; y: number }>>({});

const pieces = computed(() => Object.values(store.pieces));
const actors = computed(() =>
  mapper.toActors(pieces.value).map((actor) => {
    const preview = dragPreview.value[actor.id];

    return preview === undefined ? actor : { ...actor, x: preview.x, y: preview.y };
  }),
);
const draggablePieceIds = computed(() =>
  pieces.value
    .filter((piece) => piece.canMove && piece.isPlaced && piece.boardId === activeBoardId.value)
    .map((piece) => piece.id),
);
const activeBoard = computed(() => geometry.value?.boards.find((board) => board.id === activeBoardId.value) ?? null);
const model = computed<SceneRenderModel>(() => ({
  activeBoardId: activeBoardId.value ?? 0,
  resolution: geometry.value?.resolution ?? 64,
  boards: geometry.value?.boards ?? [],
  elements: (geometry.value?.elements ?? []).filter((element) => element.kind !== 'marker'),
  enclosures: geometry.value?.enclosures ?? [],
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

  return [];
});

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
  if (store.error !== null) actionError.value = store.error;
  await loadRosterOptions();
}

async function loadRosterOptions(): Promise<void> {
  if (!canEdit.value) {
    characters.value = [];
    npcs.value = [];

    return;
  }

  try {
    const [loadedCharacters, loadedNpcs] = await Promise.all([
      getGameApi().getGameCharacters(gameId.value),
      getGameApi().getNpcList({ gameId: gameId.value, limit: 100 }),
    ]);
    characters.value = loadedCharacters;
    npcs.value = loadedNpcs.items;
  } catch {
    characters.value = [];
    npcs.value = [];
  }
}

async function saveRoster(roster: GameSceneRosterEntry[]): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.setRoster({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, roster });
  });
}

async function addPiece(data: Omit<AddGameScenePieceData, 'sceneId' | 'expectedStateVersion'>): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.addPiece({ ...data, sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion });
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

async function placePiece(piece: GamePiece): Promise<void> {
  const board = activeBoard.value;
  if (board === null) return;
  await runAction(async () => {
    await store.movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId: board.id,
      x: Math.round(board.boundWidth / 2),
      y: Math.round(board.boundHeight / 2),
    });
  });
}

async function setPhase(phase: GameScenePhase): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.setPhase({ sceneId: scene.sceneId, expectedStateVersion: scene.stateVersion, phase });
  });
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

function onPieceDrag(actorId: number, point: [number, number]): void {
  dragPreview.value = { ...dragPreview.value, [actorId]: { x: point[0], y: point[1] } };
}

async function onPieceDragEnd(actorId: number, point: [number, number]): Promise<void> {
  const piece = store.pieces[actorId];
  const boardId = activeBoardId.value ?? piece?.boardId ?? null;
  if (piece === undefined || boardId === null) {
    clearDragPreview(actorId);

    return;
  }

  dragPreview.value = { ...dragPreview.value, [actorId]: { x: point[0], y: point[1] } };
  await runAction(async () => {
    await store.movePiece({
      pieceId: actorId,
      expectedPieceVersion: piece.version,
      boardId,
      x: point[0],
      y: point[1],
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
  return exception instanceof Error ? exception.message : 'Не удалось выполнить действие';
}

watch(
  () => route.params.sceneId,
  () => {
    void boot();
  },
);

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

    <v-alert v-if="actionError || store.error" type="error" variant="tonal" class="ma-4">
      {{ actionError ?? store.error }}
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

      <div class="scene-workspace">
        <div class="scene-viewer">
          <SceneCanvas
            ref="canvas"
            :model="model"
            :board="activeBoard"
            :actors="actors"
            :draggable-piece-ids="draggablePieceIds"
            :scene-style="sceneStyle"
            :interactive="false"
            @piece-drag="onPieceDrag"
            @piece-drag-end="onPieceDragEnd"
            @piece-drag-cancel="clearDragPreview"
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

                <div class="text-caption text-medium-emphasis mb-2">Временный сценарий для тестов: переходы фаз.</div>
                <div class="d-flex flex-wrap ga-2">
                  <v-btn
                    v-for="action in phaseActions"
                    :key="action.phase"
                    size="small"
                    :color="action.color"
                    variant="tonal"
                    :loading="actionLoading"
                    @click="setPhase(action.phase)"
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

            <v-expansion-panel value="roster">
              <v-expansion-panel-title>Состав сцены</v-expansion-panel-title>
              <v-expansion-panel-text>
                <GameSceneRosterPanel
                  :roster="store.roster"
                  :characters="characters"
                  :npcs="npcs"
                  :can-edit="canEdit"
                  :saving="actionLoading"
                  @save="saveRoster"
                />
              </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel v-if="canEdit" value="piece-form">
              <v-expansion-panel-title>Добавить фигуру</v-expansion-panel-title>
              <v-expansion-panel-text>
                <GameScenePieceForm :npcs="npcs" :can-edit="canEdit" :saving="actionLoading" @add="addPiece" />
              </v-expansion-panel-text>
            </v-expansion-panel>

            <v-expansion-panel value="pieces">
              <v-expansion-panel-title>Фигуры</v-expansion-panel-title>
              <v-expansion-panel-text>
                <GameScenePieceList
                  :pieces="pieces"
                  :can-edit="canEdit"
                  :saving="actionLoading"
                  @visibility="toggleVisibility"
                  @remove="removePiece"
                  @place="placePiece"
                />
              </v-expansion-panel-text>
            </v-expansion-panel>
          </v-expansion-panels>
        </aside>
      </div>
    </template>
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
