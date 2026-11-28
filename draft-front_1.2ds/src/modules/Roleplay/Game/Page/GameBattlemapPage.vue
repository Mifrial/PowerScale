<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneSummary } from '@/modules/Roleplay/Scene/Dto/SceneSummary';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import GameSceneCreateDialog from '@/modules/Roleplay/Game/Component/Scene/GameSceneCreateDialog.vue';
import GameScenePieceForm from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceForm.vue';
import GameScenePieceList from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceList.vue';
import GameSceneRosterPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneRosterPanel.vue';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import { GameSceneChangeParser } from '@/modules/Roleplay/Game/Service/GameSceneChangeParser';
import { GameRealtimeEventQueue } from '@/modules/Roleplay/Game/Service/GameRealtimeEventQueue';
import { getGameApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';
import { getSceneApi } from '@/modules/Roleplay/Scene/init';

const SceneBoardTabs = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneBoardTabs.vue'),
);
const SceneCanvas = defineAsyncComponent(() => import('@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue'));

const route = useRoute();
const router = useRouter();
const store = useGameScenesStore();
const mapper = new GameSceneMapper();
const parser = new GameSceneChangeParser();

const gameId = computed(() => Number(route.params.id));
const geometry = computed(() => store.geometry);
const state = computed(() => store.state);
const canEdit = computed(() => state.value?.canEdit === true);
const activeBoardId = ref<number | null>(null);
const characters = ref<GameCharacterMembership[]>([]);
const npcs = ref<GameNpcListItem[]>([]);
const locations = ref<SceneSummary[]>([]);
const createOpen = ref(false);
const locationsLoading = ref(false);
const locationsError = ref<string | null>(null);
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
  elements: geometry.value?.elements ?? [],
  enclosures: geometry.value?.enclosures ?? [],
  selection: [],
  mode: 'play',
}));
const sceneStyle = computed(() => ({
  lighting: geometry.value?.lighting ?? 'day',
  weather: geometry.value?.weather ?? 'none',
}));
const currentScene = computed(() => store.scenes.find((scene) => scene.id === store.sceneId) ?? null);
const canSetCurrent = computed(
  () =>
    canEdit.value &&
    state.value !== null &&
    !state.value.isCurrent &&
    ['preparing', 'active'].includes(state.value.status),
);
const canEditGeometry = computed(() => canEdit.value && state.value?.status === 'draft');

let stopRealtime: (() => void) | null = null;
const realtimeQueue = new GameRealtimeEventQueue(applyRealtimeEvent, missedRealtimeEvent);

async function loadScene(sceneId: number): Promise<void> {
  await store.load(sceneId);
  activeBoardId.value = store.geometry?.boards[0]?.id ?? null;
}

async function refreshScenes(): Promise<void> {
  try {
    await store.fetchScenes(gameId.value);
    const current = store.scenes.find((scene) => scene.isCurrent);
    if (current !== undefined && current.id !== store.sceneId) {
      await loadScene(current.id);

      return;
    }
    if (store.sceneId === null && store.scenes.length > 0) await loadScene(store.scenes[0].id);
  } catch (exception) {
    actionError.value = messageOf(exception);
  }
}

async function openScene(sceneId: unknown): Promise<void> {
  if (typeof sceneId !== 'number') return;
  await loadScene(sceneId);
}

async function loadRosterOptions(): Promise<void> {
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

async function openCreateDialog(): Promise<void> {
  createOpen.value = true;
  if (locations.value.length > 0) return;
  locationsLoading.value = true;
  locationsError.value = null;
  try {
    const page = await getSceneApi().findPage({ limit: 100, offset: 0, isArchived: false });
    locations.value = page.items;
  } catch {
    locationsError.value = 'Не удалось загрузить локации';
  } finally {
    locationsLoading.value = false;
  }
}

async function createScene(locationId: number, name: string): Promise<void> {
  actionLoading.value = true;
  actionError.value = null;
  try {
    const created = await store.copy({
      gameId: gameId.value,
      locationId,
      ...(name === '' ? {} : { name }),
    });
    createOpen.value = false;
    await store.fetchScenes(gameId.value);
    await loadScene(created.id);
  } catch (exception) {
    actionError.value = messageOf(exception);
  } finally {
    actionLoading.value = false;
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
  await runAction(() => store.removePiece({ pieceId: piece.id, expectedStateVersion: scene.stateVersion }));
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
    await store.fetchScenes(gameId.value);
  });
}

async function applyRealtimeEvent(event: GameRealtimeEvent): Promise<boolean> {
  if (event.gameId !== gameId.value || event.source !== 'scene') return true;
  const change = parser.parse(event.keys);
  if (change === null) return true;
  if (change.changed.current) {
    await refreshScenes();

    return true;
  }
  if (change.sceneId !== store.sceneId) return true;
  await store.applyChanged(change);

  return true;
}

function missedRealtimeEvent(): void {
  void refreshScenes();
}

async function runAction(action: () => Promise<void>): Promise<boolean> {
  actionLoading.value = true;
  actionError.value = null;
  try {
    await action();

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

function messageOf(exception: unknown): string {
  return exception instanceof Error ? exception.message : 'Не удалось выполнить действие';
}

function toEditor(): void {
  const sceneId = store.sceneId;
  if (sceneId === null) return;
  void router.push({ name: 'GameSceneEditor', params: { id: gameId.value, sceneId } });
}

watch(
  () => route.params.id,
  () => {
    void boot();
  },
);

async function boot(): Promise<void> {
  store.clear();
  await refreshScenes();
  await loadRosterOptions();
}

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
  <v-container fluid>
    <div class="d-flex align-center flex-wrap ga-2 mb-3">
      <div class="text-h6">Сцена игры</div>
      <v-select
        :model-value="store.sceneId"
        :items="store.scenes"
        item-title="name"
        item-value="id"
        density="compact"
        hide-details
        placeholder="Сцена"
        style="max-width: 320px"
        @update:model-value="openScene"
      />
      <v-btn variant="tonal" size="small" prepend-icon="mdi-plus" @click="openCreateDialog">Из локации</v-btn>
      <v-spacer />
      <v-btn v-if="canEditGeometry" variant="tonal" size="small" prepend-icon="mdi-pencil" @click="toEditor">
        Редактор
      </v-btn>
    </div>

    <v-alert v-if="actionError || store.error" type="error" variant="tonal" density="compact" class="mb-3">
      {{ actionError ?? store.error }}
    </v-alert>

    <div v-if="store.loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate color="primary" />
    </div>

    <v-card v-else-if="geometry === null || state === null" variant="outlined" class="pa-8 text-center">
      <v-icon icon="mdi-map-outline" size="56" class="mb-3" />
      <p class="text-body-1 mb-4">У игры ещё нет сцены.</p>
      <v-btn color="primary" prepend-icon="mdi-plus" @click="openCreateDialog">Создать из локации</v-btn>
    </v-card>

    <template v-else>
      <div class="d-flex align-center flex-wrap ga-2 mb-3">
        <v-chip size="small" variant="tonal">{{ currentScene?.status ?? state.status }}</v-chip>
        <v-chip v-if="state.isCurrent" size="small" color="primary" variant="tonal">текущая</v-chip>
        <v-btn
          v-if="canEdit && state.status === 'draft'"
          size="small"
          variant="tonal"
          :loading="actionLoading"
          @click="setPhase('preparing')"
        >
          К расстановке
        </v-btn>
        <v-btn
          v-if="canEdit && state.status === 'preparing'"
          size="small"
          variant="tonal"
          :loading="actionLoading"
          @click="setPhase('draft')"
        >
          В черновик
        </v-btn>
        <v-btn
          v-if="canEdit && state.status === 'preparing'"
          size="small"
          color="primary"
          variant="tonal"
          :loading="actionLoading"
          @click="setPhase('active')"
        >
          Начать сцену
        </v-btn>
        <v-btn
          v-if="canEdit && state.status === 'active'"
          size="small"
          color="error"
          variant="tonal"
          :loading="actionLoading"
          @click="setPhase('finished')"
        >
          Завершить
        </v-btn>
        <v-btn v-if="canSetCurrent" size="small" variant="tonal" :loading="actionLoading" @click="makeCurrent">
          Сделать текущей
        </v-btn>
        <v-spacer />
        <div class="text-caption text-medium-emphasis">
          геометрия {{ state.geometryVersion }} · состояние {{ state.stateVersion }}
        </div>
      </div>

      <SceneBoardTabs
        v-model="activeBoardId"
        :boards="geometry.boards"
        :enclosures="geometry.enclosures"
        :show-add="false"
      />

      <div class="battlemap">
        <div class="battlemap__canvas">
          <SceneCanvas
            :model="model"
            :board="activeBoard"
            :actors="actors"
            :draggable-piece-ids="draggablePieceIds"
            :scene-style="sceneStyle"
            :interactive="true"
            @piece-drag="onPieceDrag"
            @piece-drag-end="onPieceDragEnd"
          />
        </div>
        <div class="battlemap__side">
          <GameSceneRosterPanel
            :roster="store.roster"
            :characters="characters"
            :npcs="npcs"
            :can-edit="canEdit"
            :saving="actionLoading"
            @save="saveRoster"
          />
          <GameScenePieceForm :npcs="npcs" :can-edit="canEdit" :saving="actionLoading" @add="addPiece" />
          <GameScenePieceList
            :pieces="pieces"
            :can-edit="canEdit"
            :saving="actionLoading"
            @visibility="toggleVisibility"
            @remove="removePiece"
          />
        </div>
      </div>
    </template>

    <GameSceneCreateDialog
      v-model="createOpen"
      :locations="locations"
      :loading="locationsLoading"
      :error="locationsError"
      @create="createScene"
    />
  </v-container>
</template>

<style scoped>
.battlemap {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(280px, 360px);
  gap: 16px;
  align-items: start;
}

.battlemap__canvas {
  min-height: 520px;
}

.battlemap__side {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

@media (max-width: 900px) {
  .battlemap {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
