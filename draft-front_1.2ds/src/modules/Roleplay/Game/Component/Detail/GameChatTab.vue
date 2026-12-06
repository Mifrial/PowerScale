<script setup lang="ts">
import { reactive, toRefs } from 'vue';
import GameChatPanel from '@/modules/Roleplay/Game/Component/Detail/GameChatPanel.vue';
import GameCombatPanel from '@/modules/Roleplay/Game/Component/Detail/GameCombatPanel.vue';
import { useGameCombatPanel } from '@/modules/Roleplay/Game/Composables/useGameCombatPanel';
import { useGameChatPanel } from '@/modules/Roleplay/Game/Composables/useGameChatPanel';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';

const props = defineProps<{
  /** Активна ли вкладка: чат монтируется только при открытии (D7 — освобождает глобальный чат при уходе). */
  active: boolean;
  detail: GameDetail;
  canEdit: boolean;
  topbarTarget?: string | null;
}>();

const { active, detail, canEdit } = toRefs(props);
const combat = useGameCombatPanel(reactive({ active, detail, canEdit, topbarTarget: '#editor-actions' }));
const chat = useGameChatPanel(reactive({ active, detail, canEdit, combat: combat.bridge }));
</script>

<template>
  <div class="game-chat-tab">
    <div class="game-chat-body">
      <div class="game-chat-side">
        <GameCombatPanel
          :model="combat.model"
          :actions="combat.actions"
          topbar-target="#editor-actions"
          :on-turn="chat.onTurn"
        />
      </div>
      <GameChatPanel :model="chat.model.value" :actions="chat.actions" :active="props.active" />
    </div>
  </div>
</template>

<style scoped>
.game-chat-tab {
  width: 100%;
  min-width: 0;
}
.game-chat-body {
  display: flex;
  align-items: stretch;
  gap: 12px;
  width: 100%;
  min-width: 0;
}
/*
 * Боковая колонка чата: плашки боя и инициатива — одна колонка.
 * Без обёртки каждая плашка становилась отдельным flex-ребёнком строки
 * и растягивалась на всю ширину чата.
 */
.game-chat-side {
  flex: 21 1 0;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  height: calc(100vh - var(--v-layout-top) - 70px);
  min-height: 360px;
}
.game-chat-side :deep(div.game-chat-sidebar) {
  flex: 1 1 auto;
  height: auto;
  min-height: 0;
}
</style>

<style>
/* Teleport в #editor-actions: scoped-стили на группу не доезжают. */
.check-split.v-btn-group {
  --v-btn-height: 28px;
  height: var(--v-btn-height);
  overflow: hidden;
  gap: 0 !important;
  align-self: center;
}
.check-split.v-btn-group .v-btn {
  border-radius: 0 !important;
  height: var(--v-btn-height) !important;
  min-width: 0;
}
.check-split.v-btn-group .v-btn:first-child {
  border-top-left-radius: 8px !important;
  border-bottom-left-radius: 8px !important;
}
.check-split.v-btn-group .v-btn:last-child {
  border-top-right-radius: 8px !important;
  border-bottom-right-radius: 8px !important;
}
.check-split__plus {
  padding-inline: 4px !important;
}
.check-split .check-split__count {
  display: inline-flex;
  min-width: 18px;
  height: 18px;
  margin-left: 6px;
  border-radius: 50%;
  background: rgb(var(--v-theme-info));
  color: rgb(var(--v-theme-on-info));
  font-size: 11px;
  font-weight: 600;
  align-items: center;
  justify-content: center;
}
</style>
