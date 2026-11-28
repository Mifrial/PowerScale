<script setup lang="ts">
import { defineAsyncComponent, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SceneArchiveDialog from '@/modules/Roleplay/Scene/Component/Scene/SceneArchiveDialog.vue';
import SceneEditorSurface from '@/modules/Roleplay/Scene/Component/Scene/SceneEditorSurface.vue';
import SceneLocationSettings from '@/modules/Roleplay/Scene/Component/Scene/SceneLocationSettings.vue';
import SceneObjectPalette from '@/modules/Roleplay/Scene/Component/Scene/SceneObjectPalette.vue';
import SceneObjectSaveDialog from '@/modules/Roleplay/Scene/Component/Scene/SceneObjectSaveDialog.vue';
import { SCENE_ASSET_COLLECTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ASSET_COLLECTIONS';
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
const editor = reactive(useSceneEditor(new LocationEditorDocument(sceneId, sceneStore, router)));
</script>

<template>
  <SceneEditorSurface :editor="editor">
    <template #extra-actions>
      <v-btn
        variant="tonal"
        color="error"
        size="small"
        prepend-icon="mdi-trash-can-outline"
        @click="editor.archiveOpen = true"
      >
        Удалить локацию
      </v-btn>
    </template>

    <template #location-panel>
      <v-expansion-panel value="location">
        <v-expansion-panel-title class="text-subtitle-2">Локация</v-expansion-panel-title>
        <v-expansion-panel-text>
          <SceneLocationSettings
            :draft="editor.draft"
            @meta="editor.state.setMeta"
            @resolution="editor.rescaleResolution"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </template>

    <template #objects-panel>
      <v-expansion-panel value="objects">
        <v-expansion-panel-title class="text-subtitle-2">Объекты</v-expansion-panel-title>
        <v-expansion-panel-text>
          <SceneObjectPalette
            :objects="editor.objectList"
            :loading="editor.objectListLoading"
            :error="editor.objectListError"
            :pending-id="editor.pendingObject?.id ?? null"
            :resolution="editor.draft.resolution"
            @pick="editor.pickObject"
            @refresh="editor.loadObjects"
            @cancel="editor.cancelObject"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </template>

    <template #element-extra>
      <template v-if="editor.floorOwner !== null">
        <div class="text-caption text-medium-emphasis mt-2">
          Пол принадлежит {{ editor.floorOwner.kind === 'room' ? 'комнате' : 'строению' }}: перетаскивание тянет
          {{ editor.floorOwner.kind === 'room' ? 'её' : 'его' }} целиком.
        </div>
        <v-btn
          variant="tonal"
          size="small"
          prepend-icon="mdi-select-group"
          block
          class="mt-2"
          @click="editor.selectFloorOwner"
        >
          {{ editor.floorOwner.kind === 'room' ? 'Выбрать комнату' : 'Выбрать строение' }}
        </v-btn>
      </template>
    </template>

    <template #dialogs>
      <SceneObjectSaveDialog
        v-model="editor.objectSaveOpen"
        :file-public-id="editor.objectFileId"
        :collection-module="SCENE_ASSET_COLLECTIONS.decor.module"
        :collection-code="SCENE_ASSET_COLLECTIONS.decor.code"
        :collection-title="SCENE_ASSET_COLLECTIONS.decor.title"
        :meta="editor.objectMeta"
        :suggested-name="editor.objectSuggestedName"
        @saved="editor.onObjectSaved"
      />

      <AssetLibraryDialog
        v-model="editor.objectApplyOpen"
        has-meta
        :collection-module="SCENE_ASSET_COLLECTIONS.decor.module"
        :collection-code="SCENE_ASSET_COLLECTIONS.decor.code"
        :collection-title="SCENE_ASSET_COLLECTIONS.decor.title"
        @select="editor.onObjectPicked"
      />

      <SceneArchiveDialog
        v-model="editor.archiveOpen"
        :name="editor.draft.name"
        :loading="editor.archiving"
        @confirm="editor.archive"
      />
    </template>
  </SceneEditorSurface>
</template>
