<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { gameScenePlayStateService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayStateService';
import GameSceneWorkspace from '@/modules/Roleplay/Game/Component/Scene/GameSceneWorkspace.vue';

const route = useRoute();
const router = useRouter();
const store = useGameScenesStore();

const gameId = computed(() => Number(route.params.id));
const sceneId = computed(() => Number(route.params.sceneId));
const hasState = computed(() => store.geometry !== null && store.state !== null);
const canEditGeometry = computed(() => gameScenePlayStateService.canEditGeometry(store.state));
const statusLabel = computed(() => gameScenePlayStateService.statusLabel(store.state));
const statusColor = computed(() => gameScenePlayStateService.statusColor(store.state));

function toEditor(): void {
  void router.push({
    name: 'GameSceneEditor',
    params: { id: gameId.value, sceneId: sceneId.value },
  });
}

function toScenes(): void {
  void router.push({ name: 'GameDetail', params: { id: gameId.value, tab: 'scenes' } });
}

function onSceneChangeRequest(request: GameSceneChangeRequest): void {
  if (request.sceneId === sceneId.value) return;
  void router.push({
    name: 'GameSceneDetail',
    params: { id: gameId.value, sceneId: request.sceneId },
  });
}

onBeforeUnmount(() => {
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

    <Teleport to="#editor-status" defer>
      <template v-if="hasState">
        <v-chip size="small" variant="tonal" :color="statusColor">{{ statusLabel }}</v-chip>
        <v-chip v-if="store.state?.isCurrent" size="small" color="primary" variant="tonal">текущая</v-chip>
      </template>
    </Teleport>

    <GameSceneWorkspace :game-id="gameId" :scene-id="sceneId" @scene-change-request="onSceneChangeRequest" />
  </v-container>
</template>

<style scoped>
.scene-detail {
  min-height: 100%;
}
</style>
