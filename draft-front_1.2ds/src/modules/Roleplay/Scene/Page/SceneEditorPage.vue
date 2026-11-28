<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SceneArchiveDialog from '@/modules/Roleplay/Scene/Component/Scene/SceneArchiveDialog.vue';
import SceneBoardSettings from '@/modules/Roleplay/Scene/Component/Scene/SceneBoardSettings.vue';
import SceneBoardTabs from '@/modules/Roleplay/Scene/Component/Scene/SceneBoardTabs.vue';
import SceneConflictDialog from '@/modules/Roleplay/Scene/Component/Scene/SceneConflictDialog.vue';
import SceneCanvas from '@/modules/Roleplay/Scene/Component/Scene/SceneCanvas.vue';
import SceneDistanceField from '@/modules/Roleplay/Scene/Component/Scene/SceneDistanceField.vue';
import SceneElementSettings from '@/modules/Roleplay/Scene/Component/Scene/SceneElementSettings.vue';
import SceneLocationSettings from '@/modules/Roleplay/Scene/Component/Scene/SceneLocationSettings.vue';
import SceneOverlayControls from '@/modules/Roleplay/Scene/Component/Scene/SceneOverlayControls.vue';
import ScenePreviewActorPanel from '@/modules/Roleplay/Scene/Component/Scene/ScenePreviewActorPanel.vue';
import SceneObjectSaveDialog from '@/modules/Roleplay/Scene/Component/Scene/SceneObjectSaveDialog.vue';
import SceneObjectPalette from '@/modules/Roleplay/Scene/Component/Scene/SceneObjectPalette.vue';
import SceneToolbar from '@/modules/Roleplay/Scene/Component/Scene/SceneToolbar.vue';
import { SCENE_ASSET_COLLECTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ASSET_COLLECTIONS';
import { SCENE_TERRAIN_KIND_OPTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_TERRAIN_KIND_OPTIONS';
import { useSceneEditor } from '@/modules/Roleplay/Scene/Composables/useSceneEditor';
import { LocationEditorDocument } from '@/modules/Roleplay/Scene/Service/LocationEditorDocument';
import { useSceneStore } from '@/modules/Roleplay/Scene/Store/scenes';

const AssetLibraryDialog = defineAsyncComponent(
  () => import('@/modules/Library/Asset/Component/AssetLibraryDialog.vue'),
);

const route = useRoute();
const router = useRouter();
const sceneStore = useSceneStore();
const sceneId = Number(route.params.id);
const editor = useSceneEditor(new LocationEditorDocument(sceneId, sceneStore, router));

const {
  canvas,
  tool,
  loading,
  saving,
  error,
  notice,
  outlineTarget,
  objectSaveOpen,
  objectApplyOpen,
  objectList,
  objectListLoading,
  objectListError,
  pendingObject,
  conflict,
  archiveOpen,
  archiving,
  boardPanelKey,
  openPanels,
  preview,
  previewCutaway,
  previewFull,
  overlayCosts,
  overlayVisibility,
  overlay,
  sceneAnimation,
  waterAnimation,
  roofsHidden,
  floorUp,
  floorHeight,
  floorLabel,
  maxFloorHeight,
  setFloorDirection,
  draft,
  selection,
  isDirty,
  activeBoard,
  activeEnclosure,
  activeViewBoard,
  sceneStyle,
  renderModel,
  selectedElement,
  previewActorList,
  previewSelectedId,
  previewSelectedActor,
  previewSelectedOnRoof,
  previewRoute,
  previewLevelMenu,
  selectPreviewActor,
  setPreviewSightRadius,
  onPreviewClick,
  previewChooseLevel,
  boardTerrainKind,
  boardIndex,
  errorVisible,
  noticeVisible,
  canSave,
  canUndo,
  canRedo,
  pathWidth,
  wallWidth,
  selectedRoom,
  selectedRoomFloor,
  roomFloorKind,
  selectionTitle,
  floorOwner,
  elementTitle,
  save,
  overwrite,
  reload,
  archive,
  onDraw,
  onShape,
  onPath,
  onVertex,
  onHandle,
  onWidth,
  onResize,
  onRotate,
  onInsertVertex,
  onRemoveVertex,
  smoothZone,
  cornerZone,
  objectMeta,
  objectFileId,
  objectSuggestedName,
  startSaveObject,
  startApplyObject,
  onObjectSaved,
  loadObjects,
  pickObject,
  cancelObject,
  onObjectPicked,
  beginEdit,
  endEdit,
  undo,
  redo,
  setWidthAll,
  setRectSize,
  selectBuilding,
  insertWallOpening,
  smoothShape,
  cornerShape,
  attachRamp,
  fillTerrain,
  stretchTerrain,
  onMove,
  onSelection,
  onPick,
  selectFloorOwner,
  onBuilding,
  setRoomFloor,
  fitRoomFloor,
  addBoard,
  removeBoard,
  renameBoard,
  updateBoard,
  updateEnclosure,
  updateBackdrop,
  updateElementProps,
  updateElementScale,
  rescaleResolution,
  updateElementTarget,
  updateElementAsset,
  removeSelected,
  onViewport,
  togglePreviewFull,
  togglePreview,
  setSceneAnimation,
  setWaterAnimation,
  effectiveRoofsHidden,
  toggleRoofs,
  startOutline,
  state,
} = editor;
</script>

<template>
  <v-container fluid class="scene-editor" :class="{ 'scene-editor--full': previewFull }">
    <v-progress-linear v-if="loading" indeterminate />

    <Teleport to="#editor-status" defer>
      <v-chip v-if="isDirty" size="small" color="warning" variant="tonal" prepend-icon="mdi-alert-circle-outline">
        Есть несохранённые изменения
      </v-chip>
    </Teleport>

    <Teleport to="#editor-actions" defer>
      <v-btn icon="mdi-undo" variant="tonal" size="small" title="Отменить" :disabled="!canUndo" @click="undo" />
      <v-btn icon="mdi-redo" variant="tonal" size="small" title="Вернуть" :disabled="!canRedo" @click="redo" />
      <v-btn
        variant="tonal"
        color="error"
        size="small"
        prepend-icon="mdi-trash-can-outline"
        @click="archiveOpen = true"
      >
        Удалить локацию
      </v-btn>
      <v-btn
        color="primary"
        size="small"
        prepend-icon="mdi-content-save"
        :loading="saving"
        :disabled="!canSave || saving"
        @click="save()"
      >
        Сохранить
      </v-btn>
    </Teleport>

    <v-snackbar v-model="errorVisible" :timeout="-1" color="error" location="top right">
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-alert-circle-outline" size="20" />
        <span class="text-body-2">{{ error }}</span>
      </div>
      <template #actions>
        <v-btn icon="mdi-close" variant="text" size="small" aria-label="Закрыть" @click="error = null" />
      </template>
    </v-snackbar>

    <v-snackbar v-model="noticeVisible" :timeout="4000" color="success" location="top right">
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-check-circle-outline" size="20" />
        <span class="text-body-2">{{ notice }}</span>
      </div>
      <template #actions>
        <v-btn icon="mdi-close" variant="text" size="small" aria-label="Закрыть" @click="notice = null" />
      </template>
    </v-snackbar>

    <SceneToolbar v-if="!preview" v-model:tool="tool" />

    <v-card v-if="!preview && tool === 'floor'" variant="outlined" class="scene-editor__floor-tool mt-2">
      <div class="scene-editor__floor-tool-row">
        <v-btn-toggle
          :model-value="floorUp ? 'up' : 'down'"
          mandatory
          density="compact"
          variant="outlined"
          divided
          @update:model-value="setFloorDirection"
        >
          <v-btn value="up" prepend-icon="mdi-arrow-up">Вверх</v-btn>
          <v-btn value="down" prepend-icon="mdi-arrow-down">Вниз</v-btn>
        </v-btn-toggle>
        <SceneDistanceField
          v-model="floorHeight"
          :resolution="draft.resolution"
          label="Высота этажа"
          hint="По умолчанию 2 ипари: этаж над этажом."
          :min="1"
          :max="maxFloorHeight"
        />
        <v-text-field
          v-model="floorLabel"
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
      :model-value="draft.activeBoardId"
      :boards="draft.boards"
      :enclosures="draft.enclosures"
      class="mb-2"
      @update:model-value="state.setActiveBoard"
      @add="addBoard"
    />

    <div class="scene-editor__workspace">
      <div class="scene-editor__canvas">
        <SceneCanvas
          ref="canvas"
          :model="renderModel"
          :board="activeViewBoard"
          :tool="tool"
          :path-width="pathWidth"
          :wall-width="wallWidth"
          :scene-animation="sceneAnimation"
          :water-animation="waterAnimation"
          :scene-style="sceneStyle"
          :roofs-hidden="effectiveRoofsHidden"
          :interactive="!preview"
          :preview="preview"
          :overlay="overlay"
          :actors="previewActorList"
          :slab-cutaway="preview ? previewCutaway : true"
          :selected-actor-id="previewSelectedId"
          :observer-on-roof="previewSelectedOnRoof"
          :route="previewRoute"
          :level-menu="previewLevelMenu"
          :shape-override="outlineTarget !== null ? 'polygon' : null"
          @point="onPreviewClick"
          @level="previewChooseLevel"
          @draw="onDraw"
          @shape="onShape"
          @path="onPath"
          @vertex="onVertex"
          @handle="onHandle"
          @width="onWidth"
          @resize="onResize"
          @rotate="onRotate"
          @insert-vertex="onInsertVertex"
          @remove-vertex="onRemoveVertex"
          @edit-start="beginEdit"
          @edit-end="endEdit"
          @move="onMove"
          @selection="onSelection"
          @pick="onPick"
          @building="onBuilding"
          @viewport="onViewport"
        />
        <SceneOverlayControls v-if="preview" v-model:costs="overlayCosts" v-model:visibility="overlayVisibility" />
        <ScenePreviewActorPanel
          v-if="preview"
          :actors="previewActorList"
          :selected="previewSelectedActor"
          :resolution="draft.resolution"
          @select="selectPreviewActor"
          @sight="setPreviewSightRadius"
        />
        <div class="scene-editor__view-bar">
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
          <v-tooltip location="bottom" :text="preview ? 'Вернуться к редактированию (Esc)' : 'Предпросмотр'">
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="preview ? 'mdi-pencil' : 'mdi-eye'"
                size="small"
                variant="flat"
                color="surface-variant"
                @click="togglePreview"
              />
            </template>
          </v-tooltip>
          <v-tooltip
            v-if="preview"
            location="bottom"
            :text="previewFull ? 'Выйти из полноэкранного режима' : 'На весь экран'"
          >
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="previewFull ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
                size="small"
                variant="flat"
                color="surface-variant"
                @click="togglePreviewFull"
              />
            </template>
          </v-tooltip>
          <v-tooltip location="bottom" :text="roofsHidden ? 'Показать крыши' : 'Скрыть крыши'">
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="roofsHidden ? 'mdi-home-outline' : 'mdi-home-roof'"
                size="small"
                variant="flat"
                :color="roofsHidden ? 'surface-variant' : 'primary'"
                @click="toggleRoofs"
              />
            </template>
          </v-tooltip>
          <v-tooltip
            v-if="preview"
            location="bottom"
            :text="previewCutaway ? 'Скрыть нижний этаж' : 'Показать нижний этаж'"
          >
            <template #activator="{ props: tooltipProps }">
              <v-btn
                v-bind="tooltipProps"
                :icon="previewCutaway ? 'mdi-layers' : 'mdi-layers-off'"
                size="small"
                variant="flat"
                :color="previewCutaway ? 'primary' : 'surface-variant'"
                @click="previewCutaway = !previewCutaway"
              />
            </template>
          </v-tooltip>
          <v-switch
            v-if="preview"
            :model-value="sceneAnimation"
            label="Анимация сцены"
            density="compact"
            hide-details
            color="primary"
            class="scene-editor__animation-switch"
            @update:model-value="setSceneAnimation"
          />
          <v-switch
            v-if="preview"
            :model-value="waterAnimation"
            label="Анимация воды"
            density="compact"
            hide-details
            color="primary"
            class="scene-editor__water-switch"
            :disabled="!sceneAnimation"
            @update:model-value="setWaterAnimation"
          />
        </div>
      </div>

      <aside v-if="!preview" class="scene-editor__panel">
        <v-expansion-panels v-model="openPanels" multiple variant="accordion" class="scene-editor__panels">
          <v-expansion-panel value="location">
            <v-expansion-panel-title class="text-subtitle-2">Локация</v-expansion-panel-title>
            <v-expansion-panel-text>
              <SceneLocationSettings :draft="draft" @meta="state.setMeta" @resolution="rescaleResolution" />
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel v-if="activeBoard !== null" value="board">
            <v-expansion-panel-title class="text-subtitle-2">
              <span>Поле</span>
              <v-spacer />
              <v-btn
                icon="mdi-arrow-left"
                size="x-small"
                variant="text"
                :disabled="boardIndex <= 0"
                title="Поле влево"
                @click.stop="state.moveBoard(activeBoard.id, -1)"
              />
              <v-btn
                icon="mdi-arrow-right"
                size="x-small"
                variant="text"
                :disabled="boardIndex >= draft.boards.length - 1"
                title="Поле вправо"
                @click.stop="state.moveBoard(activeBoard.id, 1)"
              />
              <v-btn
                icon="mdi-delete"
                size="x-small"
                variant="text"
                color="error"
                :disabled="draft.boards.length <= 1"
                title="Удалить поле"
                @click.stop="removeBoard(activeBoard.id)"
              />
            </v-expansion-panel-title>
            <v-expansion-panel-text>
              <SceneBoardSettings
                :key="`${activeBoard.id}-${boardPanelKey}`"
                :board="activeBoard"
                :enclosure="activeEnclosure"
                :resolution="draft.resolution"
                :terrain-kind="boardTerrainKind"
                @rename="renameBoard"
                @update="updateBoard"
                @enclosure="updateEnclosure"
                @backdrop="updateBackdrop"
                @terrain="fillTerrain"
              />
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel value="objects">
            <v-expansion-panel-title class="text-subtitle-2">Объекты</v-expansion-panel-title>
            <v-expansion-panel-text>
              <SceneObjectPalette
                :objects="objectList"
                :loading="objectListLoading"
                :error="objectListError"
                :pending-id="pendingObject?.id ?? null"
                :resolution="draft.resolution"
                @pick="pickObject"
                @refresh="loadObjects"
                @cancel="cancelObject"
              />
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel v-if="selectedElement !== null" value="element">
            <v-expansion-panel-title class="text-subtitle-2">
              <span>{{ elementTitle }}</span>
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
                @click.stop="removeSelected"
              />
            </v-expansion-panel-title>
            <v-expansion-panel-text>
              <SceneElementSettings
                :element="selectedElement"
                :boards="draft.boards"
                :elements="draft.elements"
                :resolution="draft.resolution"
                @update="updateElementProps"
                @scale="updateElementScale"
                @target="updateElementTarget"
                @asset="updateElementAsset"
                @stretch="stretchTerrain"
                @width-all="setWidthAll"
                @size="setRectSize"
                @insert-opening="insertWallOpening"
                @building="selectBuilding"
                @smooth="smoothShape"
                @corner="cornerShape"
                @attach-ramp="attachRamp"
                @outline="startOutline"
                @footprint-smooth="smoothZone('footprint')"
                @footprint-corner="cornerZone('footprint')"
                @silhouette-smooth="smoothZone('silhouette')"
                @silhouette-corner="cornerZone('silhouette')"
                @save-object="startSaveObject"
                @apply-object="startApplyObject"
              />
              <template v-if="floorOwner !== null">
                <div class="text-caption text-medium-emphasis mt-2">
                  Пол принадлежит {{ floorOwner.kind === 'room' ? 'комнате' : 'строению' }}: перетаскивание тянет
                  {{ floorOwner.kind === 'room' ? 'её' : 'его' }} целиком.
                </div>
                <v-btn
                  variant="tonal"
                  size="small"
                  prepend-icon="mdi-select-group"
                  block
                  class="mt-2"
                  @click="selectFloorOwner"
                >
                  {{ floorOwner.kind === 'room' ? 'Выбрать комнату' : 'Выбрать строение' }}
                </v-btn>
              </template>
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel v-else-if="selection.length > 1" value="multi">
            <v-expansion-panel-title class="text-subtitle-2">{{ selectionTitle }}</v-expansion-panel-title>
            <v-expansion-panel-text>
              <div class="text-body-2">Выбрано элементов: {{ selection.length }}</div>
              <template v-if="selectedRoom !== null">
                <v-select
                  v-model="roomFloorKind"
                  :items="SCENE_TERRAIN_KIND_OPTIONS"
                  label="Пол комнаты"
                  density="compact"
                  variant="outlined"
                  hide-details
                  class="mt-2"
                />
                <v-btn
                  v-if="selectedRoomFloor === null"
                  variant="tonal"
                  size="small"
                  prepend-icon="mdi-floor-plan"
                  block
                  class="mt-2"
                  @click="setRoomFloor(roomFloorKind)"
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
                  @click="fitRoomFloor"
                >
                  Подогнать пол под комнату
                </v-btn>
              </template>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-expansion-panels>
      </aside>
    </div>

    <SceneObjectSaveDialog
      v-model="objectSaveOpen"
      :file-public-id="objectFileId"
      :collection-module="SCENE_ASSET_COLLECTIONS.decor.module"
      :collection-code="SCENE_ASSET_COLLECTIONS.decor.code"
      :collection-title="SCENE_ASSET_COLLECTIONS.decor.title"
      :meta="objectMeta"
      :suggested-name="objectSuggestedName"
      @saved="onObjectSaved"
    />

    <AssetLibraryDialog
      v-model="objectApplyOpen"
      has-meta
      :collection-module="SCENE_ASSET_COLLECTIONS.decor.module"
      :collection-code="SCENE_ASSET_COLLECTIONS.decor.code"
      :collection-title="SCENE_ASSET_COLLECTIONS.decor.title"
      @select="onObjectPicked"
    />

    <SceneConflictDialog
      :conflict="conflict"
      :current-version="draft.version"
      @reload="reload"
      @overwrite="overwrite"
    />
    <SceneArchiveDialog v-model="archiveOpen" :name="draft.name" :loading="archiving" @confirm="archive" />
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
  background: #0b1220;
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
  border: 1px solid rgba(148, 163, 184, 0.25);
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
  background: rgba(15, 23, 42, 0.78);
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
  scrollbar-color: rgba(71, 85, 105, 0.8) rgba(100, 116, 139, 0.18);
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
  background: rgba(100, 116, 139, 0.18);
  border-radius: 999px;
}

.scene-editor__panel::-webkit-scrollbar-thumb {
  background: rgba(71, 85, 105, 0.8);
  border: 3px solid transparent;
  background-clip: content-box;
  border-radius: 999px;
}

.scene-editor__panel::-webkit-scrollbar-thumb:hover {
  background: rgba(71, 85, 105, 0.85);
  border: 3px solid transparent;
  background-clip: content-box;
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
