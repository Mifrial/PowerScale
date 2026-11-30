<script setup lang="ts">
import type { SessionCommand } from '@/modules/Roleplay/Game/Dto/Session/SessionCommand';

const props = defineProps<{ command: SessionCommand }>();
</script>

<template>
  <v-menu v-if="props.command.items && props.command.items.length > 0" location="end" :close-on-content-click="true">
    <template #activator="{ props: menuProps }">
      <v-btn
        v-bind="menuProps"
        icon
        size="small"
        :variant="props.command.active ? 'tonal' : 'text'"
        :color="props.command.active ? 'primary' : undefined"
        :disabled="props.command.disabled"
        :aria-label="props.command.title"
        type="button"
      >
        <v-icon size="20">{{ props.command.icon }}</v-icon>
        <v-tooltip activator="parent" location="end">{{ props.command.title }}</v-tooltip>
      </v-btn>
    </template>
    <v-list density="compact">
      <v-list-item
        v-for="item in props.command.items"
        :key="item.id"
        :active="item.active"
        :title="item.title"
        @click="item.run()"
      />
    </v-list>
  </v-menu>

  <v-btn
    v-else
    icon
    size="small"
    :variant="props.command.active ? 'tonal' : 'text'"
    :color="props.command.active ? 'primary' : undefined"
    :disabled="props.command.disabled"
    :aria-label="props.command.title"
    type="button"
    @click="props.command.run?.()"
  >
    <v-icon size="20">{{ props.command.icon }}</v-icon>
    <v-tooltip activator="parent" location="end">{{ props.command.title }}</v-tooltip>
  </v-btn>
</template>
