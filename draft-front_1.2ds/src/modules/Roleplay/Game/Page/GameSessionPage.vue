<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useGameSessionPage } from '@/modules/Roleplay/Game/Composables/useGameSessionPage';
import GameSessionShell from '@/modules/Roleplay/Game/Component/Session/GameSessionShell.vue';

const route = useRoute();
const gameId = computed(() => Number(route.params.id));
const { detail, loading, error, retry } = useGameSessionPage(gameId);
</script>

<template>
  <v-main class="game-session-page">
    <div v-if="loading && !detail" class="game-session-page__center">
      <v-progress-circular indeterminate width="2" size="32" color="primary" />
    </div>

    <div v-else-if="error" class="game-session-page__center">
      <v-icon icon="mdi-alert-circle" size="56" color="error" class="mb-3" />
      <p class="text-body-1 mb-4">{{ error }}</p>
      <v-btn color="primary" @click="retry">Попробовать снова</v-btn>
    </div>

    <GameSessionShell v-else-if="detail && detail.game.sessionRunning" :game-id="gameId" :detail="detail" />
  </v-main>
</template>

<style scoped>
.game-session-page {
  height: 100vh;
  padding: 0 !important;
  overflow: hidden;
}

.game-session-page__center {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  height: 100vh;
}
</style>
