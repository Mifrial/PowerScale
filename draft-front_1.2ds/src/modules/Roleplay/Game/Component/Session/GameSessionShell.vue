<script setup lang="ts">
import { toRef } from 'vue';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import { useGameSessionShell } from '@/modules/Roleplay/Game/Composables/useGameSessionShell';
import GameChatPanel from '@/modules/Roleplay/Game/Component/Detail/GameChatPanel.vue';
import GameCombatPanel from '@/modules/Roleplay/Game/Component/Detail/GameCombatPanel.vue';
import GameSceneWorkspace from '@/modules/Roleplay/Game/Component/Scene/GameSceneWorkspace.vue';
import SessionRail from '@/modules/Roleplay/Game/Component/Session/SessionRail.vue';
import SessionWorkspace from '@/modules/Roleplay/Game/Component/Session/SessionWorkspace.vue';

const props = defineProps<{ gameId: number; detail: GameDetail }>();

const gameId = toRef(props, 'gameId');
const detail = toRef(props, 'detail');

const {
  combat,
  chat,
  scenesLoading,
  scenesError,
  sceneId,
  mapWorkspace,
  panels,
  gameCommands,
  mapCommands,
  panelToggles,
  onSceneChangeRequest,
  exit,
  reloadScenes,
} = useGameSessionShell(gameId, detail);

const { layout: panelLayout, toggle: togglePanel, startResize } = panels;
</script>

<template>
  <div class="game-session-shell">
    <SessionRail :game-commands="gameCommands" :map-commands="mapCommands" :panel-toggles="panelToggles" @exit="exit" />

    <SessionWorkspace :panels="panelLayout" @resize-start="startResize" @close="togglePanel">
      <template #initiative>
        <GameCombatPanel
          :model="combat.model"
          :actions="combat.actions"
          :topbar-target="null"
          :on-turn="chat.onTurn"
          embedded
        />
      </template>

      <template #chat>
        <GameChatPanel :model="chat.model.value" :actions="chat.actions" :active="true" embedded />
      </template>

      <template #map>
        <v-progress-linear v-if="scenesLoading" indeterminate />
        <v-alert v-if="scenesError" type="error" variant="tonal" density="compact" class="ma-2">
          {{ scenesError }}
          <template #append>
            <v-btn size="small" variant="text" @click="reloadScenes">Повторить</v-btn>
          </template>
        </v-alert>
        <GameSceneWorkspace
          v-if="sceneId !== null"
          ref="mapWorkspace"
          :game-id="gameId"
          :scene-id="sceneId"
          embedded
          @scene-change-request="onSceneChangeRequest"
        />
        <v-alert v-else-if="!scenesLoading" type="info" variant="tonal" density="compact" class="ma-2">
          Нет доступной сцены для показа.
        </v-alert>
      </template>
    </SessionWorkspace>
  </div>
</template>

<style scoped>
.game-session-shell {
  display: flex;
  align-items: stretch;
  width: 100%;
  height: 100vh;
  min-height: 0;
  overflow: hidden;
  background: rgb(var(--v-theme-background));
}
</style>
