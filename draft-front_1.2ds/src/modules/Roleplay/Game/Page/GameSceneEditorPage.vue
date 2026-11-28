<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import GameScenePiecePalette from '@/modules/Roleplay/Game/Component/Scene/GameScenePiecePalette.vue';
import { GameSceneEditorDocument } from '@/modules/Roleplay/Game/Service/GameSceneEditorDocument';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import { getGameApi, getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { useSceneEditor } from '@/modules/Roleplay/Scene/init';

const SceneEditorSurface = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneEditorSurface.vue'),
);

const route = useRoute();
const router = useRouter();
const sceneId = Number(route.params.sceneId);
const gameId = Number(route.params.id);

const document = new GameSceneEditorDocument(sceneId, router);
const editor = reactive(useSceneEditor(document));
const mapper = new GameSceneMapper();

const pieces = ref<GamePiece[]>([]);
const npcs = ref<GameNpcListItem[]>([]);
const activeNpcId = ref<number | null>(null);
const pieceError = ref<string | null>(null);
const dragPreview = ref<Record<number, { x: number; y: number }>>({});

const actors = computed(() =>
  mapper.toActors(pieces.value).map((actor) => {
    const preview = dragPreview.value[actor.id];

    return preview === undefined ? actor : { ...actor, x: preview.x, y: preview.y };
  }),
);
const draggablePieceIds = computed(() =>
  pieces.value
    .filter((piece) => piece.canMove && piece.isPlaced && piece.boardId === editor.draft.activeBoardId)
    .map((piece) => piece.id),
);
const placedNpcIds = computed(() =>
  pieces.value
    .filter((piece) => piece.pieceKind === 'npc' && piece.isPlaced && piece.actorId !== null)
    .map((piece) => piece.actorId as number),
);

document.onPieceChanged = (piece) => {
  upsertPiece(piece);
  // Одна постановка — один выбор: следующий НПС ставится из панели заново.
  cancelNpcPlacement();
};

onMounted(() => {
  void loadPieces();
  void loadNpcs();
});

onBeforeUnmount(() => {
  document.onPieceChanged = null;
});

async function loadPieces(): Promise<void> {
  try {
    pieces.value = (await getGameSceneApi().getPieces(sceneId)).pieces;
  } catch (exception) {
    const message = messageOf(exception);
    pieceError.value = message;
    editor.error = message;
  }
}

async function loadNpcs(): Promise<void> {
  try {
    npcs.value = (await getGameApi().getNpcList({ gameId, limit: 100 })).items;
  } catch (exception) {
    const message = messageOf(exception);
    pieceError.value = message;
    editor.error = message;
  }
}

function upsertPiece(piece: GamePiece): void {
  const exists = pieces.value.some((item) => item.id === piece.id);
  pieces.value = exists ? pieces.value.map((item) => (item.id === piece.id ? piece : item)) : [...pieces.value, piece];
}

function pickNpc(npc: GameNpcListItem): void {
  activeNpcId.value = npc.id;
  document.setPendingNpc(npc.id);
  editor.tool = 'piece-npc';
  pieceError.value = null;
}

function cancelNpcPlacement(): void {
  activeNpcId.value = null;
  document.setPendingNpc(null);
  if (editor.tool === 'piece-npc') editor.tool = 'select';
}

function onPieceDrag(actorId: number, point: ScenePoint): void {
  dragPreview.value = { ...dragPreview.value, [actorId]: { x: point[0], y: point[1] } };
}

async function onPieceDragEnd(actorId: number, point: ScenePoint): Promise<void> {
  const piece = pieces.value.find((item) => item.id === actorId);
  if (piece === undefined || piece.boardId === null) {
    clearDragPreview(actorId);

    return;
  }

  dragPreview.value = { ...dragPreview.value, [actorId]: { x: point[0], y: point[1] } };
  try {
    const moved = await getGameSceneApi().movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId: piece.boardId,
      x: point[0],
      y: point[1],
    });
    upsertPiece(moved.piece);
    pieceError.value = null;
  } catch (exception) {
    const message = messageOf(exception);
    pieceError.value = message;
    editor.error = message;
  } finally {
    clearDragPreview(actorId);
  }
}

function onPieceDragCancel(actorId: number): void {
  clearDragPreview(actorId);
}

function clearDragPreview(actorId: number): void {
  const next = { ...dragPreview.value };
  delete next[actorId];
  dragPreview.value = next;
}

function toScene(): void {
  void router.push({ name: 'GameSceneDetail', params: { id: gameId, sceneId } });
}

function messageOf(exception: unknown): string {
  return exception instanceof Error ? exception.message : 'Не удалось выполнить действие';
}
</script>

<template>
  <SceneEditorSurface
    :editor="editor"
    :actors="actors"
    :draggable-piece-ids="draggablePieceIds"
    @piece-drag="onPieceDrag"
    @piece-drag-end="onPieceDragEnd"
    @piece-drag-cancel="onPieceDragCancel"
  >
    <template #extra-actions>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="toScene">К сцене</v-btn>
    </template>

    <template #objects-panel>
      <v-expansion-panel value="npc">
        <v-expansion-panel-title>НПС на сцене</v-expansion-panel-title>
        <v-expansion-panel-text>
          <GameScenePiecePalette
            :npcs="npcs"
            :placed-npc-ids="placedNpcIds"
            :active-npc-id="activeNpcId"
            :error="pieceError"
            @pick="pickNpc"
            @cancel="cancelNpcPlacement"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </template>
  </SceneEditorSurface>
</template>
