<script setup lang="ts">
import { defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';
import type { GameSceneActorSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneActorSummary';
import type { GameSceneWorkspaceProps } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceProps';
import type {
  GameSceneActionMode,
  GameSceneWorkspaceHandle,
} from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle';
import type { SceneCanvasHandle } from '@/modules/Roleplay/Game/Dto/Scene/SceneCanvasHandle';
import { useGameScenePlay } from '@/modules/Roleplay/Game/Composables/useGameScenePlay';
import { useFullscreen } from '@/modules/Core/UI/Composables/useFullscreen';
import GameSceneParticipantsPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneParticipantsPanel.vue';
import GameSceneMovementPlanBar from '@/modules/Roleplay/Game/Component/Scene/GameSceneMovementPlanBar.vue';
import GameSceneMovementTurnDialog from '@/modules/Roleplay/Game/Component/Scene/GameSceneMovementTurnDialog.vue';
import GameScenePolicyDialog from '@/modules/Roleplay/Game/Component/Scene/GameScenePolicyDialog.vue';
import GameSceneMasterMoveDialog from '@/modules/Roleplay/Game/Component/Scene/GameSceneMasterMoveDialog.vue';
import GameSceneStartDialog from '@/modules/Roleplay/Game/Component/Scene/GameSceneStartDialog.vue';
import GameSceneViewSettingsDialog from '@/modules/Roleplay/Game/Component/Scene/GameSceneViewSettingsDialog.vue';
import GameSceneWorkspacePanels from '@/modules/Roleplay/Game/Component/Scene/Workspace/GameSceneWorkspacePanels.vue';

const SceneBoardTabs = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneBoardTabs.vue'),
);
const SceneCanvas = defineAsyncComponent(() => import('@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue'));

const props = defineProps<GameSceneWorkspaceProps>();

const emit = defineEmits<{
  sceneChangeRequest: [request: GameSceneChangeRequest];
  /** Клик по фигуре в игре: оболочка решает, открыть меню или выбрать. */
  actorClick: [summary: GameSceneActorSummary];
}>();

/** Внешний рейл вызывает этот метод через ref, чтобы переключить локацию. */
function requestSceneChange(request: GameSceneChangeRequest): void {
  emit('sceneChangeRequest', request);
}

/** Тумблер крыши поверх карты: состояние живёт в рабочей области сцены. */
function toggleRoof(): void {
  play.roofVisible = !play.roofVisible;
}

/** Режим действий переключается из рейла: в оболочке у сцены нет своей панели. */
function setActionMode(mode: GameSceneActionMode): void {
  play.setActionMode(mode);
}

/** Единый блок участников: оболочка открывает его из рейла. */
const participantsOpen = ref(false);

function openParticipants(): void {
  participantsOpen.value = true;
}

/** Постановка из диалога: закрываем его, чтобы клик по полю попал на карту. */
function placeFromDialog(piece: GamePiece): void {
  participantsOpen.value = false;
  play.startPlacement(piece);
}

/** Состояние отдаём геттерами: рейл читает его реактивно. */
const exposed: GameSceneWorkspaceHandle = {
  requestSceneChange,
  setActionMode,
  requestStart: () => play.requestSceneStart(),
  reload: () => play.reload(),
  openParticipants,
  followTurn: (key) => play.followTurn(key),
  focusTurn: (key) => play.focusTurn(key),
  get loaded() {
    return play.loaded;
  },
  selectPieceForControl: (pieceId) => play.selectPieceForControl(pieceId),
  canTurnPiece: (pieceId) => play.canTurnPiece(pieceId),
  beginTurn: (pieceId) => play.beginTurn(pieceId),
  openViewSettings: () => play.openViewSettings(),
  describeActor: (actorId, screen) => play.describeActor(actorId, screen),
  get actionMode() {
    return play.actionMode;
  },
  get selectedCombatKey() {
    return play.selectedCombatKey;
  },
  get canMove() {
    return play.selectedPiece !== null;
  },
  get phase() {
    return play.state?.status ?? null;
  },
  get phaseLabel() {
    return play.phaseLabel;
  },
  get sceneId() {
    return play.state?.sceneId ?? null;
  },
};
defineExpose(exposed);

const play = reactive(useGameScenePlay(props));
const openPanels = ref<string[]>(['actions', 'scene', 'participants']);
/** Карта на весь экран: разворачиваем сам просмотр, а не всю оболочку. */
const viewer = ref<HTMLElement | null>(null);
// Только CSS-оверлей: нативный fullscreen скрыл бы меню и диалоги, которые живут в `body`.
const {
  full: mapFull,
  toggle: toggleViewerFullscreen,
  close: closeViewerFullscreen,
} = useFullscreen(() => viewer.value, undefined, { native: false });

/** После разворота вписываем поле в новый размер; при выходе вид не трогаем. */
async function toggleMapFullscreen(): Promise<void> {
  const expanding = !mapFull.value;
  await toggleViewerFullscreen();
  if (expanding) window.requestAnimationFrame(() => play.canvas?.fit());
}

/** Esc снимает полноэкранную карту, если сверху нет диалога или меню. */
function onViewerKeydown(event: KeyboardEvent): void {
  if (!mapFull.value || event.key !== 'Escape') return;
  if (document.querySelector('.v-overlay--active, [data-scene-actor-menu]') !== null) return;
  void closeViewerFullscreen();
}

onMounted(() => window.addEventListener('keydown', onViewerKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onViewerKeydown));

/**
 * Клик по фигуре: в игре оболочка открывает меню, вне игры — выбирает фигуру.
 *
 * В `active` клик сам по себе не выбирает: выбор — отдельный пункт меню.
 */
function onActorClick(actorId: number, screen: { clientX: number; clientY: number }): void {
  if (play.spellAimActive) {
    play.aimSpellAtActor(actorId);

    return;
  }
  if (props.embedded && play.state?.status === 'active') {
    const summary = play.describeActor(actorId, screen);
    if (summary !== null) emit('actorClick', summary);

    return;
  }
  play.selectPieceForControl(actorId);
}

/** Двойной клик в режиме прицеливания творит заклинание по точке или фигуре. */
function onSceneDoubleClick(point: [number, number], boardId: number, actorId: number | null): void {
  if (play.spellAimActive) {
    play.castSpellAimAt(point, boardId, actorId);
  }
}

/** ПКМ в режиме прицеливания отменяет конус, а не открывает меню. */
function onSceneContext(point: [number, number], boardId: number, actorId: number | null): void {
  if (play.spellAimActive) {
    play.cancelSpellAim();

    return;
  }
  play.onCanvasContext(point, boardId, actorId);
}

function setCanvas(value: unknown): void {
  play.canvas = (value as SceneCanvasHandle | null) ?? null;
}
</script>

<template>
  <div
    class="scene-workspace"
    :class="{ 'scene-workspace--compact': props.compact, 'scene-workspace--embedded': props.embedded }"
  >
    <v-progress-linear v-if="play.loading" indeterminate />

    <v-alert v-if="play.loadError" type="error" variant="tonal" class="ma-4">
      {{ play.loadError }}
      <v-btn variant="text" size="small" @click="play.boot">Повторить</v-btn>
    </v-alert>

    <template v-if="play.geometry !== null && play.state !== null">
      <SceneBoardTabs
        v-if="!props.embedded && play.geometry.boards.length > 1"
        v-model="play.activeBoardId"
        :boards="play.geometry.boards"
        :enclosures="play.geometry.enclosures"
        :show-add="false"
        class="px-4 mb-2"
      />

      <div v-if="play.roofElements.length > 0 && !props.embedded" class="d-flex align-center px-4 mb-2">
        <v-switch v-model="play.roofVisible" label="Крыша" density="compact" color="primary" hide-details />
      </div>

      <v-alert
        v-if="play.placingPieceId !== null && !props.embedded"
        type="info"
        variant="tonal"
        density="compact"
        class="mx-4 mb-2"
      >
        Кликните по полю, чтобы поставить фигуру.
        <template #append>
          <v-btn size="small" variant="text" @click="play.cancelPlacement">Отмена</v-btn>
        </template>
      </v-alert>

      <div class="scene-workspace__body">
        <div ref="viewer" class="scene-viewer" :class="{ 'scene-viewer--full': mapFull }">
          <SceneCanvas
            :ref="setCanvas"
            :model="play.model"
            :board="play.activeBoard"
            :actors="play.actors"
            :draggable-piece-ids="play.draggablePieceIds"
            :route="play.routeLine"
            :waypoints="play.waypoints"
            :distance-hints="play.distanceHints"
            :facing-handle="play.facingHandle"
            :area-preview="play.spellAimPreview"
            :fog="play.fogOverlay"
            :scene-style="play.sceneStyle"
            :scene-animation="play.sceneAnimation"
            :water-animation="play.waterAnimation"
            :render-scale="play.renderScale"
            :interactive="false"
            :roofs-hidden="!play.roofVisible"
            :legend="!props.embedded"
            @context-action="onSceneContext"
            @actor-click="onActorClick"
            @double-click="onSceneDoubleClick"
            @piece-drag="play.onPieceDrag"
            @piece-drag-end="play.onPieceDragEnd"
            @piece-drag-cancel="play.clearDragPreview"
            @waypoint-hover="play.onWaypointHover"
            @facing-preview="play.previewFacing"
            @facing="play.commitFacing"
            @facing-cancel="play.cancelFacingPreview"
            @point="play.onCanvasPoint"
            @point-hover="play.onCanvasHover"
          />
          <GameSceneMovementPlanBar
            v-if="play.isAssistedActive && !play.spellAimActive"
            :summary="play.movementPlanSummary"
            :failure="play.movementPlanFailure"
            :hint="play.movementPlanHint"
            :can-start="play.movementPlan !== null"
            :can-continue="play.movementPending !== null"
            :busy="play.actionLoading"
            :start-label="play.movementStartLabel"
            @start="play.startMovement"
            @continue="play.continueMovement"
            @cancel="play.cancelMovement"
          />
          <GameSceneMovementTurnDialog
            :open="play.movementChoiceOpen"
            :turns="play.movementPlan?.plan?.turns ?? 1"
            @update:open="
              (open) => {
                if (!open) play.cancelMovement();
              }
            "
            @stop="play.chooseMovement('stop')"
            @no-stop="play.chooseMovement('no-stop')"
            @cancel="play.cancelMovement"
          />
          <div
            v-if="props.embedded && play.geometry.boards.length > 1"
            class="scene-overlay-bar scene-overlay-bar--left"
          >
            <SceneBoardTabs
              v-model="play.activeBoardId"
              variant="buttons"
              :boards="play.geometry.boards"
              :enclosures="play.geometry.enclosures"
              :show-add="false"
            />
          </div>

          <div class="scene-overlay-bar scene-overlay-bar--right">
            <v-btn
              v-if="props.embedded && play.roofElements.length > 0"
              icon="mdi-home-roof"
              size="small"
              variant="flat"
              :color="play.roofVisible ? 'primary' : 'surface-variant'"
              title="Крыша"
              @click="toggleRoof"
            />
            <v-btn
              icon="mdi-magnify-minus"
              size="small"
              variant="flat"
              color="surface-variant"
              title="Уменьшить"
              @click="play.canvas?.zoomBy(0.9)"
            />
            <v-btn
              icon="mdi-magnify-plus"
              size="small"
              variant="flat"
              color="surface-variant"
              title="Увеличить"
              @click="play.canvas?.zoomBy(1.1)"
            />
            <v-btn
              v-if="props.embedded"
              :icon="mapFull ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
              size="small"
              variant="flat"
              color="surface-variant"
              :title="mapFull ? 'Выйти из полноэкранного режима' : 'На весь экран'"
              @click="toggleMapFullscreen"
            />
            <v-btn
              v-else
              icon="mdi-fit-to-screen"
              size="small"
              variant="flat"
              color="surface-variant"
              title="Вписать"
              @click="play.canvas?.fit()"
            />
          </div>

          <div v-if="props.embedded && play.placingPieceId !== null" class="scene-viewer__placement">
            <span class="text-body-2">Кликните по полю, чтобы поставить фигуру.</span>
            <v-btn size="small" variant="text" color="primary" @click="play.cancelPlacement">Отмена</v-btn>
          </div>
        </div>

        <aside v-if="!props.embedded" class="scene-panel">
          <GameSceneWorkspacePanels
            v-model:open-panels="openPanels"
            :play="play"
            :geometry="play.geometry"
            :state="play.state"
            :game-id="props.gameId"
            :phase-label="play.phaseLabel"
            :scene-status-label="play.sceneStatusLabel"
            :active-board-name="play.activeBoardName"
            @request-phase="play.requestPhase"
            @update-grid-options="play.updateGridOptions"
            @make-current="play.makeCurrent"
            @clear-move-target="play.clearMoveTarget"
            @set-action-mode="play.setActionMode"
            @add-participants="play.addParticipants"
            @select-piece="play.onPieceSelected"
            @remove-participant="play.removeParticipant"
            @start-placement="play.startPlacement"
            @cancel-placement="play.cancelPlacement"
            @toggle-visibility="play.toggleVisibility"
            @remove-piece="play.removePiece"
            @set-policy="play.updatePolicy"
          />
        </aside>
      </div>
    </template>

    <GameSceneStartDialog
      :open="play.pendingPhase === 'preparing'"
      :pieces="play.pieces"
      :characters="play.characters"
      :game-id="props.gameId"
      :warnings="play.phaseWarnings"
      :loading="play.actionLoading"
      :error="play.actionError"
      :can-manage="play.canEdit"
      :confirm-label="play.pendingMakeCurrent ? 'Запустить' : 'Продолжить'"
      @update:open="
        (open) => {
          if (!open) play.cancelPhase();
        }
      "
      @add-participants="play.addParticipants"
      @remove-participant="play.removeParticipant"
      @confirm="play.confirmPhase"
    />

    <GameScenePolicyDialog v-model:open="play.policyDialogOpen" :conflicts="play.policyConflicts" />
    <GameSceneMasterMoveDialog
      :open="play.masterMove !== null"
      :label="play.masterMove?.label ?? ''"
      :x="play.masterMove?.x ?? 0"
      :y="play.masterMove?.y ?? 0"
      @update:open="
        (open) => {
          if (!open) play.cancelMasterMove();
        }
      "
      @confirm="play.confirmMasterMove"
      @cancel="play.cancelMasterMove"
    />

    <v-dialog v-model="participantsOpen" max-width="560" scrollable>
      <v-card>
        <v-card-title class="d-flex align-center ga-2">
          <v-icon size="20">mdi-account-multiple-outline</v-icon>
          <span>Участники сцены</span>
          <v-spacer />
          <v-btn
            icon="mdi-close"
            size="small"
            variant="text"
            aria-label="Закрыть участников"
            @click="participantsOpen = false"
          />
        </v-card-title>
        <v-card-text>
          <GameSceneParticipantsPanel
            :pieces="play.pieces"
            :characters="play.characters"
            :game-id="props.gameId"
            :can-manage="play.canEdit"
            :can-place="play.placementAllowed"
            :placing-piece-id="play.placingPieceId"
            :saving="play.actionLoading"
            :error="play.actionError"
            @add="play.addParticipants"
            @select="play.onPieceSelected"
            @remove="play.removeParticipant"
            @place="placeFromDialog"
            @cancel-placement="play.cancelPlacement"
          />
        </v-card-text>
      </v-card>
    </v-dialog>

    <v-snackbar
      :model-value="play.actionError !== null"
      :timeout="6000"
      color="error"
      location="top right"
      @update:model-value="play.actionError = null"
    >
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-alert-circle-outline" size="20" />
        <span class="text-body-2">{{ play.actionError }}</span>
      </div>
      <template #actions>
        <v-btn icon="mdi-close" variant="text" size="small" aria-label="Закрыть" @click="play.actionError = null" />
      </template>
    </v-snackbar>

    <GameSceneViewSettingsDialog
      v-model:open="play.viewSettingsOpen"
      :scene-animation="play.sceneAnimation"
      :water-animation="play.waterAnimation"
      :render-scale="play.renderScale"
      :can-toggle-master-fog="play.canToggleMasterFog"
      :master-fog-see-all="play.fogMasterSeeAll"
      @update:scene-animation="play.setSceneAnimation"
      @update:water-animation="play.setWaterAnimation"
      @update:render-scale="play.setRenderScale"
      @update:master-fog-see-all="play.setFogMasterSeeAll"
    />
  </div>
</template>

<style scoped>
.scene-overlay-bar {
  position: absolute;
  top: 12px;
  z-index: 3;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  max-width: calc(100% - 24px);
}

/* Этажи — слева, управление картой — справа, на одной высоте. */
.scene-overlay-bar--left {
  left: 12px;
  justify-content: flex-start;
}

.scene-overlay-bar--right {
  right: 12px;
  justify-content: flex-end;
}

/* Кнопки не заслоняют поле: плотность возвращается под курсором.
   Подсветку наведения Vuetify отключаем: глобальное правило плоских кнопок
   затемняет их поверх проявления прозрачности, из-за чего получается мерцание. */
.scene-overlay-bar :deep(.v-btn) {
  --v-hover-opacity: 0;
  --v-focus-opacity: 0;
  opacity: 0.7;
  transition: opacity 0.15s ease;
}

.scene-overlay-bar :deep(.v-btn:hover .v-btn__overlay),
.scene-overlay-bar :deep(.v-btn:focus-visible .v-btn__overlay) {
  opacity: 0;
}

.scene-overlay-bar :deep(.v-btn:hover),
.scene-overlay-bar :deep(.v-btn:focus-visible) {
  opacity: 1;
}

.scene-viewer__placement {
  position: absolute;
  bottom: 16px;
  left: 50%;
  z-index: 3;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 8px 6px 12px;
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 4px 16px rgba(var(--v-theme-scrim), 0.24);
  transform: translateX(-50%);
}

.scene-workspace__body {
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
  border: 1px solid rgba(var(--v-theme-on-surface), 0.25);
}

.scene-panel {
  flex: 0 0 clamp(320px, 30vw, 420px);
  min-width: 300px;
  /* Блок, а не flex: иначе раскрытые панели сжимаются под max-height. */
  display: block;
  overflow-y: auto;
  max-height: calc(100vh - 180px);
}

.scene-workspace--compact .scene-viewer {
  height: 320px;
  min-height: 260px;
}

.scene-workspace--compact .scene-panel {
  max-height: 320px;
}

.scene-workspace--embedded {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-height: 0;
}

.scene-workspace--embedded .scene-workspace__body {
  flex: 1 1 auto;
  min-height: 0;
  padding: 0;
}

.scene-workspace--embedded .scene-viewer {
  height: 100%;
  min-height: 0;
}

/* Карта на весь экран: разворачивается сам просмотр, панели остаются скрытыми. */
.scene-viewer.scene-viewer--full {
  position: fixed;
  inset: 0;
  /* Ниже стека Vuetify (диалоги от 2000): меню и окна остаются поверх карты. */
  z-index: 1900;
  width: auto;
  height: 100dvh;
  max-height: none;
  border: 0;
  border-radius: 0;
  background: rgb(var(--v-theme-background));
}

@media (max-width: 900px) {
  .scene-workspace__body {
    flex-direction: column;
  }

  .scene-panel {
    flex-basis: auto;
    max-height: none;
  }
}
</style>
