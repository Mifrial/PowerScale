<script setup lang="ts">
const props = defineProps<{
  showGrid: boolean;
  snapToGrid: boolean;
  disabled?: boolean;
}>();

const emit = defineEmits<{
  change: [patch: { showGrid?: boolean; snapToGrid?: boolean }];
}>();
</script>

<template>
  <div class="d-flex flex-column ga-1">
    <v-switch
      :model-value="props.showGrid"
      label="Показывать сетку"
      density="compact"
      color="primary"
      hide-details
      :disabled="props.disabled"
      @update:model-value="(value) => emit('change', { showGrid: value === true })"
    />
    <v-switch
      :model-value="props.snapToGrid"
      label="Ставить фигуры по сетке"
      density="compact"
      color="primary"
      hide-details
      :disabled="props.disabled || !props.showGrid"
      @update:model-value="(value) => emit('change', { snapToGrid: value === true })"
    />
    <div class="text-caption text-medium-emphasis">
      Шаг сетки задаётся на поле карты. Привязка округляет точку постановки и перемещения.
    </div>
  </div>
</template>
