<script setup lang="ts">
import { defineAsyncComponent, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useSceneEditor } from '@/modules/Roleplay/Scene/init';
import { GameSceneEditorDocument } from '@/modules/Roleplay/Game/Service/GameSceneEditorDocument';

const SceneEditorSurface = defineAsyncComponent(
  () => import('@/modules/Roleplay/Scene/Component/Scene/SceneEditorSurface.vue'),
);

const route = useRoute();
const router = useRouter();
const sceneId = Number(route.params.sceneId);
const gameId = Number(route.params.id);
const editor = reactive(useSceneEditor(new GameSceneEditorDocument(sceneId, router)));

function toScene(): void {
  void router.push({ name: 'GameSceneDetail', params: { id: gameId, sceneId } });
}
</script>

<template>
  <SceneEditorSurface :editor="editor">
    <template #extra-actions>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="toScene">К сцене</v-btn>
    </template>
  </SceneEditorSurface>
</template>
