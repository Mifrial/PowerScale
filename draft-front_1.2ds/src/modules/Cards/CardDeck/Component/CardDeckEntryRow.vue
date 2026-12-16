<script setup lang="ts">
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';

const props = withDefaults(
  defineProps<{
    name: string;
    setName: string;
    count: number;
    stale?: boolean;
    staleReason?: string;
    editable?: boolean;
    countDisabled?: boolean;
    maxCount?: number;
  }>(),
  {
    stale: false,
    staleReason: '',
    editable: false,
    countDisabled: false,
  },
);

const emit = defineEmits<{
  preview: [];
  remove: [];
  'update:count': [value: number];
}>();

function onCountInput(value: number | null): void {
  if (value === null) return;
  emit('update:count', value);
}
</script>

<template>
  <v-list-item
    class="card-deck-entry-row"
    :class="{ 'card-deck-entry-row--stale': props.stale }"
    tabindex="0"
    @click="emit('preview')"
    @keydown.enter.self.prevent="emit('preview')"
    @keydown.space.self.prevent="emit('preview')"
  >
    <template #prepend>
      <v-icon icon="mdi-card-outline" size="small" />
    </template>
    <v-list-item-title class="d-flex align-center flex-wrap ga-2">
      <span class="card-deck-entry-row__name">{{ props.name }}</span>
      <v-chip v-if="props.stale" size="x-small" color="warning" variant="tonal">{{ props.staleReason }}</v-chip>
    </v-list-item-title>
    <v-list-item-subtitle class="card-deck-entry-row__set">{{ props.setName }}</v-list-item-subtitle>
    <template #append>
      <div class="card-deck-entry-row__actions" @click.stop @keydown.stop>
        <template v-if="props.editable">
          <ClampedNumberField
            :model-value="props.count"
            :min="1"
            :max="props.maxCount"
            :disabled="props.countDisabled"
            density="compact"
            variant="outlined"
            hide-details
            :append-digits="false"
            min-width="140px"
            class="card-deck-entry-row__count"
            @update:model-value="onCountInput"
          />
          <v-btn
            icon="mdi-delete-outline"
            size="small"
            variant="text"
            color="error"
            title="Убрать"
            @click.stop="emit('remove')"
          />
        </template>
        <span v-else class="card-deck-entry-row__total text-body-2 text-medium-emphasis">×{{ props.count }}</span>
      </div>
    </template>
  </v-list-item>
</template>

<style scoped>
.card-deck-entry-row {
  cursor: pointer;
}

.card-deck-entry-row:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: -2px;
}

.card-deck-entry-row--stale {
  background: rgba(var(--v-theme-warning), 0.08);
}

.card-deck-entry-row__name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.card-deck-entry-row__set {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.card-deck-entry-row__actions {
  display: flex;
  align-items: center;
  gap: 4px;
}

.card-deck-entry-row__count {
  width: 140px;
  flex: 0 0 140px;
}

.card-deck-entry-row__total {
  min-width: 32px;
  text-align: right;
}
</style>
