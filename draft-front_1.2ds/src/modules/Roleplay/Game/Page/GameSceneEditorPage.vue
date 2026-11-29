<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import GameSceneParticipantsPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneParticipantsPanel.vue';
import GameScenePieceBoardControl from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceBoardControl.vue';
import GameScenePieceForm from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceForm.vue';
import GameScenePieceList from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceList.vue';
import GameSceneZonePanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneZonePanel.vue';
import { GAME_SCENE_SETUP_TOOLS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_TOOLS';
import { GameSceneEditorDocument } from '@/modules/Roleplay/Game/Service/GameSceneEditorDocument';
import { GameSceneGridSnapService } from '@/modules/Roleplay/Game/Service/GameSceneGridSnapService';
import { GameScenePlacementValidator } from '@/modules/Roleplay/Game/Service/GameScenePlacementValidator';
import { gameSceneErrorMessage } from '@/modules/Roleplay/Game/Service/GameSceneErrorMessages';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import { canStartPiecePlacement } from '@/modules/Roleplay/Game/Service/GameScenePlacementPolicy';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { useSceneEditor } from '@/modules/Roleplay/Scene/init';

const SceneEditorSurface = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneEditorSurface.vue'),
);

type EditorMode = 'map' | 'setup';

const route = useRoute();
const router = useRouter();
const sceneId = Number(route.params.sceneId);
const gameId = Number(route.params.id);

const document = new GameSceneEditorDocument(sceneId, router);
const editor = reactive(useSceneEditor(document));
const store = useGameScenesStore();
const mapper = new GameSceneMapper();

const mode = ref<EditorMode>('setup');
const characters = ref<GameCharacterMembership[]>([]);
const piecesLoading = ref(false);
const saving = ref(false);
const pieceError = ref<string | null>(null);
const dragPreview = ref<Record<number, { x: number; y: number; boardId?: number; invalid?: boolean }>>({});
const placingPieceId = ref<number | null>(null);
const selectedPieceId = ref<number | null>(null);

const state = computed(() => store.state);
const canEdit = computed(() => state.value?.canEdit === true);
const canManageParticipants = computed(() => canEdit.value && state.value?.status !== 'finished');
const pieces = computed(() => Object.values(store.pieces));
const selectedPiece = computed(() =>
  selectedPieceId.value === null ? null : (store.pieces[selectedPieceId.value] ?? null),
);
const participantPieces = computed(() =>
  pieces.value.filter((piece) => piece.pieceKind === 'character' || piece.pieceKind === 'npc'),
);
const objectPieces = computed(() =>
  pieces.value
    .filter((piece) => piece.pieceKind === 'object' || piece.pieceKind === 'decor')
    .slice()
    .sort((left, right) => left.id - right.id),
);
const zones = computed(() => editor.draft.elements.filter((element) => element.kind === 'deploy_zone'));
const selectedZoneId = computed(() =>
  editor.selectedElement?.kind === 'deploy_zone' ? editor.selectedElement.id : null,
);
const characterNames = computed(
  () => new Map(characters.value.map((character) => [character.characterId, character.characterName])),
);

const tools = computed(() => (mode.value === 'map' ? editor.tools : GAME_SCENE_SETUP_TOOLS));
/** В расстановке холст не трогает геометрию: клики и выбор токенов остаются хосту. */
const pointMode = computed(() => mode.value === 'setup' || placingPieceId.value !== null);
const actors = computed(() =>
  mapper.toActors(pieces.value.map(withDisplayName)).map((actor) => {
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
  }),
);
const draggablePieceIds = computed(() =>
  pieces.value
    .filter((piece) => piece.canMove && piece.isPlaced && piece.boardId === editor.draft.activeBoardId)
    .map((piece) => piece.id),
);

onMounted(() => {
  setMode('setup');
  void loadSceneData();
});

async function loadSceneData(): Promise<void> {
  piecesLoading.value = true;
  try {
    await store.fetchState(sceneId);
    await Promise.all([store.fetchPieces(sceneId), store.fetchRoster(sceneId), loadCharacters()]);
  } catch (exception) {
    pieceError.value = gameSceneErrorMessage(exception, 'Не удалось загрузить участников сцены');
  } finally {
    piecesLoading.value = false;
  }
}

async function loadCharacters(): Promise<void> {
  try {
    characters.value = await getGameApi().getGameCharacters(gameId);
  } catch {
    characters.value = [];
  }
}

/** Имя персонажа живёт в членстве игры, а у фигуры подпись пустая. */
function withDisplayName(piece: GamePiece): GamePiece {
  if (piece.pieceKind !== 'character' || piece.rosterId == null) return piece;
  const name = characterNames.value.get(piece.rosterId);
  if (name === undefined || name === '') return piece;

  return { ...piece, label: name };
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

function placementAllowed(piece: GamePiece): boolean {
  const scene = state.value;
  if (scene === null) return false;

  return canStartPiecePlacement(piece, { phase: scene.status, canEdit: canEdit.value });
}

function startPlacement(piece: GamePiece): void {
  if (!placementAllowed(piece)) return;
  if (mode.value === 'map') setMode('setup');
  placingPieceId.value = piece.id;
  pieceError.value = null;
}

function cancelPlacement(): void {
  placingPieceId.value = null;
}

/** Клик по карте завершает постановку выбранной фигуры. */
async function onMapPoint(point: ScenePoint, boardId: number): Promise<void> {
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

  saving.value = true;
  try {
    await store.movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId,
      x: point[0],
      y: point[1],
    });
    placingPieceId.value = null;
    selectedPieceId.value = piece.id;
    pieceError.value = null;
    editor.notice = 'Фигура поставлена';
  } catch (exception) {
    pieceError.value = gameSceneErrorMessage(exception, 'Не удалось поставить фигуру');
  } finally {
    saving.value = false;
  }
}

/** Нажатие выбирает фигуру; preview запускается только настоящим движением. */
function onPieceDragStart(actorId: number): void {
  selectedPieceId.value = actorId;
}

const gridSnap = new GameSceneGridSnapService();
const placementValidator = new GameScenePlacementValidator();

function snapDragPoint(boardId: number, point: ScenePoint): ScenePoint {
  const board = store.geometry?.boards.find((item) => item.id === boardId);

  return gridSnap.snap(board, store.geometry?.snapToGrid === true, point);
}

function isPlacementValid(piece: GamePiece, boardId: number, point: ScenePoint): boolean {
  return placementValidator.isValid({
    board: store.geometry?.boards.find((item) => item.id === boardId),
    elements: store.geometry?.elements ?? [],
    pieces: Object.values(store.pieces),
    point,
    radius: piece.radius,
    draggedPieceId: piece.id,
    allowBlockedPlacement: store.geometry?.allowBlockedPlacement === true,
    canEdit: canEdit.value,
    phase: state.value?.status ?? 'draft',
  });
}

function onPieceDrag(actorId: number, point: ScenePoint, boardId: number): void {
  const piece = store.pieces[actorId];
  if (piece === undefined) return;
  const snapped = snapDragPoint(boardId, point);
  const invalid = !isPlacementValid(piece, boardId, snapped);
  dragPreview.value = { ...dragPreview.value, [actorId]: { boardId, x: snapped[0], y: snapped[1], invalid } };
}

async function onPieceDragEnd(actorId: number, point: ScenePoint, boardId: number): Promise<void> {
  const piece = store.pieces[actorId];
  if (piece === undefined) {
    clearDragPreview(actorId);

    return;
  }

  const snapped = snapDragPoint(boardId, point);
  dragPreview.value = { ...dragPreview.value, [actorId]: { boardId, x: snapped[0], y: snapped[1] } };
  saving.value = true;
  try {
    await store.movePiece({
      pieceId: actorId,
      expectedPieceVersion: piece.version,
      boardId,
      x: point[0],
      y: point[1],
    });
    pieceError.value = null;
  } catch (exception) {
    pieceError.value = gameSceneErrorMessage(exception, 'Не удалось переставить фигуру');
  } finally {
    saving.value = false;
    clearDragPreview(actorId);
  }
}

/** Явный перенос выбранной фигуры на другое поле сцены. */
async function moveSelectedToBoard(boardId: number): Promise<void> {
  const piece = selectedPiece.value;
  if (piece === null || !piece.isPlaced || piece.boardId === boardId) return;
  const point: ScenePoint = [piece.x, piece.y];
  if (!isPlacementValid(piece, boardId, point)) {
    pieceError.value = 'В этой точке нельзя поставить фигуру на выбранном поле';

    return;
  }

  await runAction(async () => {
    await store.movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId,
      x: point[0],
      y: point[1],
    });
  });
}

function onPieceDragCancel(actorId: number): void {
  clearDragPreview(actorId);
}

function clearDragPreview(actorId: number): void {
  const next = { ...dragPreview.value };
  delete next[actorId];
  dragPreview.value = next;
}

async function createObject(data: Omit<AddGameScenePieceData, 'sceneId' | 'expectedStateVersion'>): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.addPiece({
      ...data,
      sceneId: scene.sceneId,
      expectedStateVersion: scene.stateVersion,
    });
  });
}

async function toggleObjectVisibility(piece: GamePiece): Promise<void> {
  await runAction(async () => {
    await store.setVisibility({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      isHidden: !piece.isHidden,
    });
  });
}

async function removeObject(piece: GamePiece): Promise<void> {
  const scene = state.value;
  if (scene === null) return;
  await runAction(async () => {
    await store.removePiece({ pieceId: piece.id, expectedStateVersion: scene.stateVersion });
  });
}

function setMode(next: unknown): void {
  if (next !== 'map' && next !== 'setup') return;
  mode.value = next;
  placingPieceId.value = null;
  selectedPieceId.value = null;
  // В расстановке объекты карты не выбираются: снимаем выделение, чтобы
  // панель свойств не продолжала показывать элемент карты.
  if (next === 'setup') editor.onSelection([]);
  editor.tool = 'select';
  editor.openPanels = next === 'setup' ? ['piece', 'participants', 'zones', 'objects'] : ['board', 'element', 'zones'];
}

function selectZone(id: number): void {
  editor.onSelection([id]);
}

function drawZone(): void {
  setMode('map');
  editor.tool = 'deploy-zone';
}

function removeZone(id: number): void {
  editor.onSelection([id]);
  editor.removeSelected();
}

function updateZone(id: number, patch: SceneElementProps): void {
  const zone = zones.value.find((element) => element.id === id);
  if (zone === undefined) return;
  editor.state.updateElementProps(id, { ...zone.props, ...patch });
}

async function runAction(action: () => Promise<void>): Promise<void> {
  saving.value = true;
  pieceError.value = null;
  try {
    await action();
  } catch (exception) {
    pieceError.value = gameSceneErrorMessage(exception, 'Не удалось выполнить действие');
  } finally {
    saving.value = false;
  }
}

function toScene(): void {
  void router.push({ name: 'GameSceneDetail', params: { id: gameId, sceneId } });
}
</script>

<template>
  <Teleport to="#editor-mode" defer>
    <v-btn-toggle
      class="scene-mode-toggle"
      :model-value="mode"
      mandatory
      density="compact"
      variant="outlined"
      divided
      @update:model-value="setMode"
    >
      <v-btn value="map" prepend-icon="mdi-map-outline">Карта</v-btn>
      <v-btn value="setup" prepend-icon="mdi-account-group-outline">Расстановка</v-btn>
    </v-btn-toggle>
  </Teleport>

  <SceneEditorSurface
    :editor="editor"
    :tools="tools"
    :point-mode="pointMode"
    :actors="actors"
    :draggable-piece-ids="draggablePieceIds"
    @point="onMapPoint"
    @piece-drag-start="onPieceDragStart"
    @piece-drag="onPieceDrag"
    @piece-drag-end="onPieceDragEnd"
    @piece-drag-cancel="onPieceDragCancel"
  >
    <template #extra-actions>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="toScene">К сцене</v-btn>
    </template>

    <template #location-panel>
      <v-expansion-panel value="piece">
        <v-expansion-panel-title>Фигура</v-expansion-panel-title>
        <v-expansion-panel-text>
          <GameScenePieceBoardControl
            :piece="selectedPiece"
            :boards="editor.draft.boards"
            :disabled="!canEdit || state?.status === 'finished'"
            :saving="piecesLoading || saving"
            @change="moveSelectedToBoard"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="participants">
        <v-expansion-panel-title>Участники</v-expansion-panel-title>
        <v-expansion-panel-text>
          <GameSceneParticipantsPanel
            :pieces="participantPieces"
            :characters="characters"
            :game-id="gameId"
            :can-manage="canManageParticipants"
            :can-place="placementAllowed"
            :placing-piece-id="placingPieceId"
            :saving="piecesLoading || saving"
            :error="pieceError"
            @add="addParticipants"
            @remove="removeParticipant"
            @place="startPlacement"
            @cancel-placement="cancelPlacement"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="zones">
        <v-expansion-panel-title>Зоны расстановки</v-expansion-panel-title>
        <v-expansion-panel-text>
          <GameSceneZonePanel
            :zones="zones"
            :selected-id="selectedZoneId"
            :can-edit="canEdit"
            @select="selectZone"
            @draw="drawZone"
            @remove="removeZone"
            @update="updateZone"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="objects">
        <v-expansion-panel-title>Объекты</v-expansion-panel-title>
        <v-expansion-panel-text>
          <GameScenePieceForm :can-edit="canEdit" :saving="piecesLoading || saving" @add="createObject" />
          <v-divider class="my-3" />
          <GameScenePieceList
            :pieces="objectPieces"
            :can-edit="canEdit"
            :can-place="placementAllowed"
            :saving="piecesLoading || saving"
            @visibility="toggleObjectVisibility"
            @remove="removeObject"
            @place="startPlacement"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </template>
  </SceneEditorSurface>
</template>

<style scoped>
/* Кнопки режима живут в глобальном топбаре: стили доезжают через :deep(). */
.scene-mode-toggle {
  height: 28px;
}

.scene-mode-toggle :deep(.v-btn) {
  height: 28px !important;
  min-width: 0;
  padding-inline: 10px;
  font-size: 13px;
  border-radius: 0 !important;
}

.scene-mode-toggle :deep(.v-btn:first-child) {
  border-top-left-radius: 4px !important;
  border-bottom-left-radius: 4px !important;
}

.scene-mode-toggle :deep(.v-btn:last-child) {
  border-top-right-radius: 4px !important;
  border-bottom-right-radius: 4px !important;
}
</style>
