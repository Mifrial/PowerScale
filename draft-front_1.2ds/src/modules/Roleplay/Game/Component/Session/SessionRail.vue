<script setup lang="ts">
import type { SessionCommand } from '@/modules/Roleplay/Game/Dto/Session/SessionCommand';
import SessionRailCommand from '@/modules/Roleplay/Game/Component/Session/SessionRailCommand.vue';

const props = defineProps<{
  lifecycleCommands: SessionCommand[];
  gameCommands: SessionCommand[];
  sceneCommands: SessionCommand[];
  panelToggles: SessionCommand[];
}>();

const emit = defineEmits<{ exit: [] }>();
</script>

<template>
  <aside class="session-rail" aria-label="Команды игровой сессии">
    <div class="session-rail__group">
      <v-btn icon size="small" variant="text" aria-label="Выйти из игрового режима" type="button" @click="emit('exit')">
        <v-icon size="20">mdi-arrow-left</v-icon>
        <v-tooltip activator="parent" location="end">Выйти в карточку игры</v-tooltip>
      </v-btn>
      <SessionRailCommand v-for="command in props.lifecycleCommands" :key="command.id" :command="command" />
    </div>

    <v-divider class="my-2" />

    <div class="session-rail__group">
      <SessionRailCommand v-for="command in props.gameCommands" :key="command.id" :command="command" />
    </div>

    <template v-if="props.sceneCommands.length > 0">
      <v-divider class="my-2" />
      <div class="session-rail__group">
        <SessionRailCommand v-for="command in props.sceneCommands" :key="command.id" :command="command" />
      </div>
    </template>

    <v-spacer />

    <v-divider class="my-2" />
    <div class="session-rail__group">
      <SessionRailCommand v-for="command in props.panelToggles" :key="command.id" :command="command" />
    </div>
  </aside>
</template>

<style scoped>
.session-rail {
  display: flex;
  flex: 0 0 56px;
  flex-direction: column;
  width: 56px;
  height: 100%;
  padding: 8px 0;
  overflow-y: auto;
  border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
}

.session-rail__group {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
}
</style>
