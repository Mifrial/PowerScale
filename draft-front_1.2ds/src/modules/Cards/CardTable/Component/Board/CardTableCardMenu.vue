<script setup lang="ts">
import type { CardTableCardAction } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardAction';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';

const props = withDefaults(
  defineProps<{
    actions: CardTableCardAction[];
    disabled?: boolean;
    size?: 'x-small' | 'small';
    label?: string;
    modelValue?: boolean;
  }>(),
  {
    disabled: false,
    size: 'x-small',
    label: 'Действия',
    modelValue: false,
  },
);

const emit = defineEmits<{
  select: [id: CardTableCardActionId];
  'update:modelValue': [value: boolean];
}>();

function iconFor(id: CardTableCardActionId): string {
  if (id.startsWith('token:')) return 'mdi-skull-outline';
  if (id.startsWith('unlink:')) return 'mdi-link-off';

  return (CARD_TABLE_BOARD.cardActionIcons as Record<string, string>)[id] ?? 'mdi-dots-horizontal';
}
</script>

<template>
  <v-menu
    :model-value="props.modelValue"
    location="bottom end"
    :close-on-content-click="true"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <template #activator="{ props: activatorProps }">
      <span v-bind="activatorProps" class="card-menu__anchor">
        <v-btn
          class="card-menu__button"
          icon="mdi-dots-horizontal"
          :size="props.size"
          variant="text"
          density="comfortable"
          :disabled="props.disabled"
          :title="props.label"
          :aria-label="props.label"
        />
      </span>
    </template>
    <v-list density="compact" class="card-menu__list">
      <template v-for="action in props.actions" :key="action.id">
        <v-menu v-if="action.children?.length" location="end" open-on-hover :close-on-content-click="true">
          <template #activator="{ props: submenuProps }">
            <v-list-item
              v-bind="submenuProps"
              :prepend-icon="iconFor(action.id)"
              :title="action.label"
              append-icon="mdi-chevron-right"
            />
          </template>
          <v-list density="compact" class="card-menu__list">
            <v-list-item
              v-for="child in action.children"
              :key="child.id"
              :prepend-icon="iconFor(child.id)"
              :title="child.label"
              @click="emit('select', child.id)"
            />
          </v-list>
        </v-menu>
        <v-list-item
          v-else
          :prepend-icon="iconFor(action.id)"
          :title="action.label"
          @click="emit('select', action.id)"
        />
      </template>
    </v-list>
  </v-menu>
</template>

<style scoped>
.card-menu__anchor {
  display: inline-flex;
}

.card-menu__list {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  min-width: 220px;
  background: #1d2522;
  color: #e7ece8;
}
</style>
