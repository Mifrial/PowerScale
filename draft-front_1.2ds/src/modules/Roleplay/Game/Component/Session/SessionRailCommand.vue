<script setup lang="ts">
import { ref } from 'vue';
import type { SessionCommand } from '@/modules/Roleplay/Game/Dto/Session/SessionCommand';
import type { SessionCommandMenuItem } from '@/modules/Roleplay/Game/Dto/Session/SessionCommandMenuItem';

const props = defineProps<{ command: SessionCommand }>();

const menuOpen = ref(false);

function runItem(item: SessionCommandMenuItem): void {
  menuOpen.value = false;
  item.run();
}
</script>

<template>
  <v-menu
    v-if="props.command.items && props.command.items.length > 0"
    v-model="menuOpen"
    location="end"
    :open-on-hover="props.command.hoverMenu === true"
    :open-delay="120"
    :close-delay="160"
    :close-on-content-click="true"
  >
    <template #activator="{ props: menuProps }">
      <v-btn
        v-bind="menuProps"
        icon
        size="small"
        :variant="props.command.active ? 'tonal' : 'text'"
        :color="props.command.color ?? (props.command.active ? 'primary' : undefined)"
        :disabled="props.command.disabled"
        :aria-label="props.command.title"
        type="button"
      >
        <v-icon size="20">{{ props.command.icon }}</v-icon>
        <v-tooltip activator="parent" location="end">{{ props.command.title }}</v-tooltip>
      </v-btn>
    </template>

    <v-list v-if="props.command.compactMenu" class="session-rail__flyout" density="compact">
      <div class="session-rail__flyout-row">
        <v-btn
          v-for="item in props.command.items"
          :key="item.id"
          icon
          size="small"
          :variant="item.active ? 'tonal' : 'text'"
          :color="item.active ? 'primary' : undefined"
          :disabled="item.disabled"
          :aria-label="item.title"
          type="button"
          @click="runItem(item)"
        >
          <v-icon size="20">{{ item.icon ?? props.command.icon }}</v-icon>
          <v-tooltip activator="parent" location="bottom">{{ item.title }}</v-tooltip>
        </v-btn>
      </div>
    </v-list>

    <v-list v-else density="compact">
      <v-list-item
        v-for="item in props.command.items"
        :key="item.id"
        :active="item.active"
        :disabled="item.disabled"
        :prepend-icon="item.icon"
        :title="item.title"
        @click="runItem(item)"
      />
    </v-list>
  </v-menu>

  <v-btn
    v-else
    icon
    size="small"
    :variant="props.command.accent ? 'flat' : props.command.active ? 'tonal' : 'text'"
    :color="props.command.color ?? (props.command.accent || props.command.active ? 'primary' : undefined)"
    :disabled="props.command.disabled"
    :aria-label="props.command.title"
    type="button"
    @click="props.command.run?.()"
  >
    <v-icon size="20">{{ props.command.icon }}</v-icon>
    <v-tooltip activator="parent" location="end">{{ props.command.title }}</v-tooltip>
  </v-btn>
</template>

<style scoped>
.session-rail__flyout {
  padding: 4px;
}

.session-rail__flyout-row {
  display: flex;
  align-items: center;
  gap: 4px;
}
</style>
