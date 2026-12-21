<script setup lang="ts">
import { computed } from 'vue';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneDistanceHint } from '@/modules/Roleplay/Scene/Dto/SceneDistanceHint';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';
import SceneBoardSettings from '@/modules/Roleplay/Scene/Component/Scene/SceneBoardSettings.vue';
import SceneBoardTabs from '@/modules/Roleplay/Scene/Component/Scene/SceneBoardTabs.vue';
import SceneConflictDialog from '@/modules/Roleplay/Scene/Component/Scene/SceneConflictDialog.vue';
import SceneCanvas from '@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue';
import SceneDistanceField from '@/modules/Roleplay/Scene/Component/Scene/SceneDistanceField.vue';
import SceneElementSettings from '@/modules/Roleplay/Scene/Component/Scene/SceneElementSettings.vue';
import SceneOverlayControls from '@/modules/Roleplay/Scene/Component/Scene/SceneOverlayControls.vue';
import ScenePreviewActorPanel from '@/modules/Roleplay/Scene/Component/Scene/ScenePreviewActorPanel.vue';
import SceneToolbar from '@/modules/Roleplay/Scene/Component/Scene/SceneToolbar.vue';
import { SCENE_TERRAIN_KIND_OPTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_TERRAIN_KIND_OPTIONS';
import type { SceneEditorController } from '@/modules/Roleplay/Scene/Dto/SceneEditorController';

const props = defineProps<{
  editor: SceneEditorController;
  /** Инструменты документа; по умолчанию — все инструменты редактора. */
  tools?: readonly SceneToolDefinition[];
  /** Игровые фигуры для отрисовки в режиме правки. */
  actors?: SceneActor[];
  /** Фигуры, которые можно тянуть мышью. */
  draggablePieceIds?: readonly number[];
  /** Подписи дистанции у призрака перетаскиваемой фигуры. */
  distanceHints?: readonly SceneDistanceHint[];
  /**
   * Холст отдаёт клики наружу вместо рисования.
   *
   * Так хост ставит свои объекты (например, фигуры сцены), не добавляя
   * игровых понятий в общий редактор локации.
   */
  pointMode?: boolean;
}>();

const emit = defineEmits<{
  point: [point: ScenePoint, boardId: number];
  /** Точка под курсором для призрака постановки; `placeable` — клик её поставит. */
  pointHover: [point: ScenePoint | null, boardId: number, placeable: boolean];
  pieceDragStart: [actorId: number, point: ScenePoint];
  pieceDrag: [actorId: number, point: ScenePoint, boardId: number];
  pieceDragEnd: [actorId: number, point: ScenePoint, boardId: number];
  pieceDragCancel: [actorId: number];
}>();

const editor = props.editor;

/** Ручка холста: кнопки масштаба и вписывание. */
interface SceneCanvasHandle {
  fit(): void;
  zoomBy(factor: number): void;
}

function setCanvas(value: unknown): void {
  editor.canvas = (value as SceneCanvasHandle | null) ?? null;
}

/** Холст интерактивен для геометрии; в режиме точки клик отдаётся хосту. */
const canvasInteractive = computed(() => !editor.preview && props.pointMode !== true);

/** Фигуры режима правки: в предпросмотре ими управляет общий слой. */
const canvasActors = computed<SceneActor[]>(() => (editor.preview ? editor.previewActorList : (props.actors ?? [])));

/** Тянуть фигуру можно только выбором. */
const canvasDraggablePieceIds = computed<readonly number[]>(() =>
  editor.preview || editor.tool !== 'select' ? [] : (props.draggablePieceIds ?? []),
);

/** Клик по холсту: хост забирает точку, иначе работает предпросмотр. */
function onCanvasPoint(point: ScenePoint, under: boolean, at: ScenePoint, boardId: number): void {
  if (props.pointMode === true) {
    emit('point', point, boardId);

    return;
  }

  editor.onPreviewClick(point, under, at, boardId);
}
</script>

<template>
  <v-container fluid class="scene-editor" :class="{ 'scene-editor--full': editor.previewFull }">
    <v-progress-linear v-if="editor.loading" indeterminate />

    <Teleport to="#editor-status" defer>
      <v-chip
        v-if="editor.isDirty"
        size="small"
        color="warning"
        variant="tonal"
        prepend-icon="mdi-alert-circle-outline"
      >
        Есть несохранённые изменения
      </v-chip>
    </Teleport>

    <Teleport to="#editor-actions" defer>
      <v-btn
        icon="mdi-undo"
        variant="tonal"
        size="small"
        title="Отменить"
        :disabled="!editor.canUndo"
        @click="editor.undo"
      />
      <v-btn
        icon="mdi-redo"
        variant="tonal"
        size="small"
        title="Вернуть"
        :disabled="!editor.canRedo"
        @click="editor.redo"
      />
      <slot name="extra-actions" />
      <v-btn
        color="primary"
        size="small"
        prepend-icon="mdi-content-save"
        :loading="editor.saving"
        :disabled="!editor.canSave || editor.saving"
        @click="editor.save()"
      >
        Сохранить
      </v-btn>
    </Teleport>

    <v-snackbar v-model="editor.errorVisible" :timeout="-1" color="error" location="top right">
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-alert-circle-outline" size="20" />
        <span class="text-body-2">{{ editor.error }}</span>
      </div>
      <template #actions>
        <v-btn icon="mdi-close" variant="text" size="small" aria-label="Закрыть" @click="editor.error = null" />
      </template>
    </v-snackbar>

    <v-snackbar v-model="editor.noticeVisible" :timeout="4000" color="success" location="top right">
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-check-circle-outline" size="20" />
        <span class="text-body-2">{{ editor.notice }}</span>
      </div>
      <template #actions>
        <v-btn icon="mdi-close" variant="text" size="small" aria-label="Закрыть" @click="editor.notice = null" />
      </template>
    </v-snackbar>

    <SceneToolbar v-if="!editor.preview" v-model:tool="editor.tool" :tools="props.tools ?? editor.tools" />

    <v-card v-if="!editor.preview && editor.tool === 'floor'" variant="outlined" class="scene-editor__floor-tool mt-2">
      <div class="scene-editor__floor-tool-row">
        <v-btn-toggle
          :model-value="editor.floorUp ? 'up' : 'down'"
          mandatory
          density="compact"
          variant="outlined"
          divided
          @update:model-value="editor.setFloorDirection"
        >
          <v-btn value="up" prepend-icon="mdi-arrow-up">Вверх</v-btn>
          <v-btn value="down" prepend-icon="mdi-arrow-down">Вниз</v-btn>
        </v-btn-toggle>
        <SceneDistanceField
          v-model="editor.floorHeight"
          :resolution="editor.draft.resolution"
          label="Высота этажа"
          hint="По умолчанию 2 ипари: этаж над этажом."
          :min="1"
          :max="editor.maxFloorHeight"
        />
        <v-text-field
          v-model="editor.floorLabel"
          label="Подпись"
          placeholder="Строение или этаж"
          density="compact"
          variant="outlined"
          hide-details
          class="scene-editor__floor-label"
        />
      </div>
    </v-card>

    <SceneBoardTabs
      :model-value="editor.draft.activeBoardId"
      :boards="editor.draft.boards"
      :enclosures="editor.draft.enclosures"
      class="mb-2"
      @update:model-value="editor.state.setActiveBoard"
      @add="editor.addBoard"
    />

    <div class="scene-editor__workspace">
      <div class="scene-editor__canvas">
        <SceneCanvas
          :ref="setCanvas"
          :model="editor.renderModel"
          :board="editor.activeViewBoard"
          :tool="editor.tool"
          :tools="props.tools ?? editor.tools"
          :path-width="editor.pathWidth"
          :wall-width="editor.wallWidth"
          :scene-animation="editor.sceneAnimation"
          :water-animation="editor.waterAnimation"
          :scene-style="editor.sceneStyle"
          :roofs-hidden="editor.effectiveRoofsHidden"
          :interactive="canvasInteractive"
          :pick-elements="!props.pointMode"
          :preview="editor.preview"
          :overlay="editor.overlay"
          :actors="canvasActors"
          :draggable-piece-ids="canvasDraggablePieceIds"
          :distance-hints="props.distanceHints ?? []"
          :slab-cutaway="editor.preview ? editor.previewCutaway : true"
          :selected-actor-id="editor.previewSelectedId"
          :observer-on-roof="editor.previewSelectedOnRoof"
          :route="editor.previewRoute"
          :level-menu="editor.previewLevelMenu"
          :shape-override="editor.outlineTarget !== null ? 'polygon' : null"
          @point="onCanvasPoint"
          @point-hover="(point, boardId, placeable) => emit('pointHover', point, boardId, placeable)"
          @level="editor.previewChooseLevel"
          @draw="editor.onDraw"
          @shape="editor.onShape"
          @path="editor.onPath"
          @vertex="editor.onVertex"
          @handle="editor.onHandle"
          @width="editor.onWidth"
          @resize="editor.onResize"
          @rotate="editor.onRotate"
          @insert-vertex="editor.onInsertVertex"
          @remove-vertex="editor.onRemoveVertex"
          @edit-start="editor.beginEdit"
          @edit-end="editor.endEdit"
          @move="editor.onMove"
          @selection="editor.onSelection"
          @pick="editor.onPick"
          @building="editor.onBuilding"
          @viewport="editor.onViewport"
          @piece-drag-start="(actorId, point) => emit('pieceDragStart', actorId, point)"
          @piece-drag="(actorId, point, boardId) => emit('pieceDrag', actorId, point, boardId)"
          @piece-drag-end="(actorId, point, boardId) => emit('pieceDragEnd', actorId, point, boardId)"
          @piece-drag-cancel="(actorId) => emit('pieceDragCancel', actorId)"
        />
        <SceneOverlayControls
          v-if="editor.preview"
          v-model:costs="editor.overlayCosts"
          v-model:visibility="editor.overlayVisibility"
        />
        <ScenePreviewActorPanel
          v-if="editor.preview"
          :actors="editor.previewActorList"
          :selected="editor.previewSelectedActor"
          :resolution="editor.draft.resolution"
          @select="editor.selectPreviewActor"
          @sight="editor.setPreviewSightRadius"
        />
        <div class="scene-editor__view-bar">
          <v-btn
            icon="mdi-magnify-minus"
            size="small"
            variant="flat"
            color="surface-variant"
            title="Уменьшить"
            @click="editor.canvas?.zoomBy(0.9)"
          />
          <v-btn
            icon="mdi-magnify-plus"
            size="small"
            variant="flat"
            color="surface-variant"
            title="Увеличить"
            @click="editor.canvas?.zoomBy(1.1)"
          />
          <v-btn
            icon="mdi-fit-to-screen"
            size="small"
            variant="flat"
            color="surface-variant"
            title="Вписать"
            @click="editor.canvas?.fit()"
          />
          <v-tooltip location="bottom" :text="editor.preview ? 'Вернуться к редактированию (Esc)' : 'Предпросмотр'">
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="editor.preview ? 'mdi-pencil' : 'mdi-eye'"
                size="small"
                variant="flat"
                color="surface-variant"
                @click="editor.togglePreview"
              />
            </template>
          </v-tooltip>
          <v-tooltip
            v-if="editor.preview"
            location="bottom"
            :text="editor.previewFull ? 'Выйти из полноэкранного режима' : 'На весь экран'"
          >
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="editor.previewFull ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
                size="small"
                variant="flat"
                color="surface-variant"
                @click="editor.togglePreviewFull"
              />
            </template>
          </v-tooltip>
          <v-tooltip location="bottom" :text="editor.roofsHidden ? 'Показать крыши' : 'Скрыть крыши'">
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="editor.roofsHidden ? 'mdi-home-outline' : 'mdi-home-roof'"
                size="small"
                variant="flat"
                :color="editor.roofsHidden ? 'surface-variant' : 'primary'"
                @click="editor.toggleRoofs"
              />
            </template>
          </v-tooltip>
          <v-tooltip
            v-if="editor.preview"
            location="bottom"
            :text="editor.previewCutaway ? 'Скрыть нижний этаж' : 'Показать нижний этаж'"
          >
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="editor.previewCutaway ? 'mdi-layers' : 'mdi-layers-off'"
                size="small"
                variant="flat"
                :color="editor.previewCutaway ? 'primary' : 'surface-variant'"
                @click="editor.previewCutaway = !editor.previewCutaway"
              />
            </template>
          </v-tooltip>
          <v-switch
            v-if="editor.preview"
            :model-value="editor.sceneAnimation"
            label="Анимация сцены"
            density="compact"
            hide-details
            color="primary"
            class="scene-editor__animation-switch"
            @update:model-value="editor.setSceneAnimation"
          />
          <v-switch
            v-if="editor.preview"
            :model-value="editor.waterAnimation"
            label="Анимация воды"
            density="compact"
            hide-details
            color="primary"
            class="scene-editor__water-switch"
            :disabled="!editor.sceneAnimation"
            @update:model-value="editor.setWaterAnimation"
          />
        </div>
      </div>

      <aside v-if="!editor.preview" class="scene-editor__panel">
        <v-expansion-panels v-model="editor.openPanels" multiple variant="accordion" class="scene-editor__panels">
          <slot name="location-panel" />

          <v-expansion-panel v-if="editor.activeBoard !== null" value="board">
            <v-expansion-panel-title class="text-subtitle-2">
              <span>Поле</span>
              <v-spacer />
              <v-btn
                icon="mdi-arrow-left"
                size="x-small"
                variant="text"
                :disabled="editor.boardIndex <= 0"
                title="Поле влево"
                @click.stop="editor.state.moveBoard(editor.activeBoard.id, -1)"
              />
              <v-btn
                icon="mdi-arrow-right"
                size="x-small"
                variant="text"
                :disabled="editor.boardIndex >= editor.draft.boards.length - 1"
                title="Поле вправо"
                @click.stop="editor.state.moveBoard(editor.activeBoard.id, 1)"
              />
              <v-btn
                icon="mdi-delete"
                size="x-small"
                variant="text"
                color="error"
                :disabled="editor.draft.boards.length <= 1"
                title="Удалить поле"
                @click.stop="editor.removeBoard(editor.activeBoard.id)"
              />
            </v-expansion-panel-title>
            <v-expansion-panel-text>
              <SceneBoardSettings
                :key="`${editor.activeBoard.id}-${editor.boardPanelKey}`"
                :board="editor.activeBoard"
                :enclosure="editor.activeEnclosure"
                :resolution="editor.draft.resolution"
                :terrain-kind="editor.boardTerrainKind"
                @rename="editor.renameBoard"
                @update="editor.updateBoard"
                @enclosure="editor.updateEnclosure"
                @backdrop="editor.updateBackdrop"
                @terrain="editor.fillTerrain"
              />
            </v-expansion-panel-text>
          </v-expansion-panel>

          <slot name="objects-panel" />

          <v-expansion-panel v-if="editor.selectedElement !== null" value="element">
            <v-expansion-panel-title class="text-subtitle-2">
              <span>{{ editor.elementTitle }}</span>
              <v-tooltip location="top" max-width="320">
                <template #activator="{ props: tooltipProps }">
                  <v-icon v-bind="tooltipProps" icon="mdi-information-outline" size="16" class="ml-2" @click.stop />
                </template>
                <span class="text-caption">
                  Клик по вершине показывает её ручки. Двойной клик по ребру вставляет вершину, Alt+клик по вершине
                  удаляет её, Alt при перетаскивании ручки разрывает зеркальность. Ромб на вершине ленты задаёт ширину.
                </span>
              </v-tooltip>
              <v-spacer />
              <v-btn
                icon="mdi-delete"
                size="x-small"
                variant="text"
                color="error"
                title="Удалить элемент"
                @click.stop="editor.removeSelected"
              />
            </v-expansion-panel-title>
            <v-expansion-panel-text>
              <SceneElementSettings
                :element="editor.selectedElement"
                :boards="editor.draft.boards"
                :elements="editor.draft.elements"
                :resolution="editor.draft.resolution"
                @update="editor.updateElementProps"
                @scale="editor.updateElementScale"
                @target="editor.updateElementTarget"
                @asset="editor.updateElementAsset"
                @stretch="editor.stretchTerrain"
                @width-all="editor.setWidthAll"
                @size="editor.setRectSize"
                @insert-opening="editor.insertWallOpening"
                @building="editor.selectBuilding"
                @smooth="editor.smoothShape"
                @corner="editor.cornerShape"
                @attach-ramp="editor.attachRamp"
                @outline="editor.startOutline"
                @footprint-smooth="editor.smoothZone('footprint')"
                @footprint-corner="editor.cornerZone('footprint')"
                @silhouette-smooth="editor.smoothZone('silhouette')"
                @silhouette-corner="editor.cornerZone('silhouette')"
                @save-object="editor.startSaveObject"
                @apply-object="editor.startApplyObject"
              />
              <slot name="element-extra" />
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel v-else-if="editor.selection.length > 1" value="multi">
            <v-expansion-panel-title class="text-subtitle-2">{{ editor.selectionTitle }}</v-expansion-panel-title>
            <v-expansion-panel-text>
              <div class="text-body-2">Выбрано элементов: {{ editor.selection.length }}</div>
              <template v-if="editor.selectedRoom !== null">
                <v-select
                  v-model="editor.roomFloorKind"
                  :items="SCENE_TERRAIN_KIND_OPTIONS"
                  label="Пол комнаты"
                  density="compact"
                  variant="outlined"
                  hide-details
                  class="mt-2"
                />
                <v-btn
                  v-if="editor.selectedRoomFloor === null"
                  variant="tonal"
                  size="small"
                  prepend-icon="mdi-floor-plan"
                  block
                  class="mt-2"
                  @click="editor.setRoomFloor(editor.roomFloorKind)"
                >
                  Установить пол
                </v-btn>
                <v-btn
                  v-else
                  variant="tonal"
                  size="small"
                  prepend-icon="mdi-floor-plan"
                  block
                  class="mt-2"
                  @click="editor.fitRoomFloor"
                >
                  Подогнать пол под комнату
                </v-btn>
              </template>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-expansion-panels>
      </aside>
    </div>

    <SceneConflictDialog
      :conflict="editor.conflict"
      :current-version="editor.draft.version"
      @reload="editor.reload"
      @overwrite="editor.overwrite"
    />
    <slot name="dialogs" />
  </v-container>
</template>

<style scoped>
.scene-editor {
  display: flex;
  flex-direction: column;
  height: calc(100vh - var(--v-layout-top, 0px));
  height: calc(100dvh - var(--v-layout-top, 0px));
  min-height: 0;
  overflow: hidden;
}

.scene-editor--full {
  position: fixed;
  inset: 0;
  z-index: 4000;
  width: auto;
  max-width: none;
  height: 100dvh;
  margin: 0;
  padding: 10px;
  background: rgb(var(--v-theme-background));
}

.scene-editor--full .scene-board-tabs {
  display: none;
}

.scene-editor__workspace {
  display: flex;
  gap: 16px;
  flex: 1 1 auto;
  min-height: 0;
}

.scene-editor__canvas {
  position: relative;
  flex: 1 1 auto;
  height: 100%;
  min-height: 0;
  border-radius: 12px;
  overflow: hidden;
  border: 1px solid rgb(var(--v-theme-border));
}

.scene-editor__view-bar {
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

.scene-editor__view-bar > * {
  pointer-events: auto;
}

.scene-editor__water-switch {
  padding: 0 10px;
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
}

.scene-editor__floor-tool {
  padding: 8px 12px;
}

.scene-editor__floor-tool-row {
  display: flex;
  align-items: flex-end;
  gap: 12px;
  flex-wrap: wrap;
}

.scene-editor__floor-tool-row > * {
  min-width: 0;
  flex: 1 1 200px;
}

.scene-editor__floor-tool-row > :first-child {
  flex: 0 0 auto;
}

.scene-editor__floor-label {
  flex: 1 1 200px;
}

.scene-editor__panel {
  flex: 0 0 380px;
  min-width: 300px;
  height: 100%;
  max-height: 100%;
  display: flex;
  flex-direction: column;
  gap: 12px;
  overflow-y: auto;
  overflow-x: hidden;
  padding-right: 8px;
  scrollbar-gutter: stable;
  scrollbar-width: auto;
  scrollbar-color: rgb(var(--v-theme-scrollbar)) rgba(var(--v-theme-on-surface), 0.08);
}

.scene-editor__panel > * {
  flex: 0 0 auto;
}

.scene-editor__panels {
  flex: 0 0 auto;
}

.scene-editor__panel::-webkit-scrollbar {
  width: 14px;
}

.scene-editor__panel::-webkit-scrollbar-track {
  background: rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 999px;
}

.scene-editor__panel::-webkit-scrollbar-thumb {
  background: rgb(var(--v-theme-scrollbar));
  border: 3px solid transparent;
  background-clip: content-box;
  border-radius: 999px;
}

.scene-editor__panel::-webkit-scrollbar-thumb:hover {
  background: rgb(var(--v-theme-primary));
  border: 3px solid transparent;
  background-clip: content-box;
  border-radius: 999px;
}

@media (max-width: 1100px) {
  .scene-editor__panel {
    flex-basis: 320px;
  }
}

@media (max-width: 720px) {
  .scene-editor {
    height: auto;
    overflow: visible;
  }

  .scene-editor__workspace {
    flex-direction: column;
  }

  .scene-editor__canvas {
    height: 60vh;
  }

  .scene-editor__panel {
    flex-basis: auto;
    min-width: 0;
    height: auto;
    max-height: 60vh;
    overflow-y: auto;
  }
}
</style>
