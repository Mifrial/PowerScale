<script setup lang="ts">
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';
import {
  MAP_SYMBOL_MIRROR_OPTIONS,
  MAP_SYMBOL_ROTATION_STEPS,
  MAP_SYMBOL_SCALE,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';

const props = defineProps<{
  scale: number;
  rotation: number;
  mirror: MapSymbolMirror;
}>();

const emit = defineEmits<{
  'set-scale': [value: number];
  'set-rotation': [value: number];
  'set-mirror': [value: MapSymbolMirror];
}>();

function setScale(value: number | number[]): void {
  emit('set-scale', Number(Array.isArray(value) ? value[0] : value));
}

function setRotation(value: number | number[]): void {
  emit('set-rotation', Number(Array.isArray(value) ? value[0] : value));
}

function setMirror(value: unknown): void {
  if (value === 'none' || value === 'x' || value === 'y') emit('set-mirror', value);
}
</script>

<template>
  <div class="symbol-controls">
    <div class="symbol-controls__row">
      <span class="text-caption">Размер</span>
      <span class="text-caption text-medium-emphasis">{{ props.scale }}%</span>
    </div>
    <v-slider
      :model-value="props.scale"
      :min="MAP_SYMBOL_SCALE.min"
      :max="MAP_SYMBOL_SCALE.max"
      :step="5"
      density="compact"
      hide-details
      @update:model-value="setScale"
    />

    <div class="symbol-controls__row">
      <span class="text-caption">Поворот</span>
      <span class="text-caption text-medium-emphasis">{{ props.rotation }}°</span>
    </div>
    <v-slider
      :model-value="props.rotation"
      :min="0"
      :max="359"
      :step="1"
      density="compact"
      hide-details
      @update:model-value="setRotation"
    />
    <div class="symbol-controls__angles">
      <v-btn
        v-for="angle in MAP_SYMBOL_ROTATION_STEPS"
        :key="angle"
        size="x-small"
        variant="text"
        @click="emit('set-rotation', angle)"
      >
        {{ angle }}°
      </v-btn>
    </div>

    <div class="symbol-controls__row">
      <span class="text-caption">Зеркало</span>
      <v-btn-toggle
        :model-value="props.mirror"
        density="compact"
        variant="outlined"
        divided
        mandatory
        @update:model-value="setMirror"
      >
        <v-btn
          v-for="option in MAP_SYMBOL_MIRROR_OPTIONS"
          :key="option.value"
          :value="option.value"
          size="small"
          :title="
            option.value === 'none'
              ? 'Без зеркала'
              : option.value === 'x'
                ? 'Отразить по горизонтали'
                : 'Отразить по вертикали'
          "
        >
          {{ option.title }}
        </v-btn>
      </v-btn-toggle>
    </div>
  </div>
</template>

<style scoped>
.symbol-controls {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.symbol-controls__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.symbol-controls__angles {
  display: flex;
  flex-wrap: wrap;
  gap: 2px;
  margin-bottom: 6px;
}
</style>
