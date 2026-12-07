<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';

const MapPickerDialog = defineAsyncComponent(
  () => import('@/modules/Roleplay/Map/Component/Map/MapPickerDialog.vue'),
);

const open = defineModel<boolean>('open', { default: false });

defineProps<{
  ownerId: number;
  excludeMapIds: number[];
}>();

const emit = defineEmits<{
  select: [map: MapSummary];
}>();
</script>

<template>
  <MapPickerDialog
    v-model:open="open"
    :owner-id="ownerId"
    :exclude-map-ids="excludeMapIds"
    title="Добавить карту в игру"
    @select="emit('select', $event)"
  />
</template>
