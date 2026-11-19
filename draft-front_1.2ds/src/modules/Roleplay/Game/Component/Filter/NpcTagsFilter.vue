<script setup lang="ts">
import { computed } from 'vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

const props = defineProps<{
  field: FilterField;
  modelValue?: unknown;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: string[]];
}>();

const items = computed(() =>
  (props.field.options ?? []).map((option) => ({
    title: option.label,
    value: String(option.value),
    color: option.color ?? '',
  })),
);

const selectedCodes = computed<string[]>(() => {
  const value = props.modelValue;
  if (!Array.isArray(value)) return [];

  return value.filter((code): code is string => typeof code === 'string');
});

function onSelect(value: string[]): void {
  emit('update:modelValue', value);
}
</script>

<template>
  <v-autocomplete
    :model-value="selectedCodes"
    :items="items"
    :label="field.label"
    item-title="title"
    item-value="value"
    multiple
    chips
    closable-chips
    hide-selected
    hide-no-data
    density="compact"
    hide-details
    variant="outlined"
    class="flex-grow-1"
    @click.stop
    @update:model-value="onSelect"
  >
    <template #item="{ item, props: itemProps }">
      <v-list-item v-bind="itemProps">
        <template #title>
          <v-chip :color="item.raw.color" size="small" variant="tonal">{{ item.title }}</v-chip>
        </template>
      </v-list-item>
    </template>
    <template #chip="{ item, props: chipProps }">
      <v-chip v-bind="chipProps" :color="item.raw.color" size="x-small" variant="tonal">{{ item.title }}</v-chip>
    </template>
  </v-autocomplete>
</template>
