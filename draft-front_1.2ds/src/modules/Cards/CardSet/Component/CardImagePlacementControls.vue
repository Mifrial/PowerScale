<script setup lang="ts">
import { computed } from 'vue';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import type { CardImageTransform } from '@/modules/Cards/CardSet/Dto/CardImageTransform';
import { CardImageDisplayLimits } from '@/modules/Cards/CardSet/Constant/CardImageDisplayLimits';
import { cardImageDisplayService } from '@/modules/Cards/CardSet/Service/Instance/cardImageDisplayService';

const props = defineProps<{
  modelValue: CardImageDisplay;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: CardImageDisplay];
}>();

const scale = computed(() => cardImageDisplayService.getTransform(props.modelValue, props.modelValue.mode).scale);
const isArtOnly = computed(() => props.modelValue.mode === 'art');

function setMode(value: boolean | null): void {
  emit('update:modelValue', cardImageDisplayService.withMode(props.modelValue, value === true ? 'art' : 'full'));
}

function setScale(value: number | null): void {
  if (typeof value !== 'number') return;
  emit('update:modelValue', cardImageDisplayService.withScale(props.modelValue, props.modelValue.mode, value));
}

function zoom(delta: number): void {
  setScale(scale.value + delta);
}

function reset(): void {
  const identity: CardImageTransform = { scale: CardImageDisplayLimits.scaleMin, x: 0, y: 0 };
  emit('update:modelValue', cardImageDisplayService.withTransform(props.modelValue, props.modelValue.mode, identity));
}
</script>

<template>
  <v-card variant="tonal" class="card-image-placement-controls pa-3 mt-3">
    <v-checkbox
      :model-value="isArtOnly"
      label="Только в зоне картинки"
      density="compact"
      hide-details
      @update:model-value="setMode($event)"
    />
    <div class="d-flex align-center ga-2 mt-1">
      <v-btn
        icon="mdi-minus"
        size="small"
        variant="text"
        title="Уменьшить"
        :disabled="scale <= CardImageDisplayLimits.scaleMin"
        @click="zoom(-0.1)"
      />
      <v-slider
        :model-value="scale"
        :min="CardImageDisplayLimits.scaleMin"
        :max="CardImageDisplayLimits.scaleMax"
        :step="0.01"
        hide-details
        @update:model-value="setScale($event as number)"
      />
      <v-btn
        icon="mdi-plus"
        size="small"
        variant="text"
        title="Увеличить"
        :disabled="scale >= CardImageDisplayLimits.scaleMax"
        @click="zoom(0.1)"
      />
    </div>
    <div class="d-flex align-center justify-space-between ga-2">
      <span class="text-caption text-medium-emphasis">
        Перетаскивайте изображение на превью, колесо мыши — масштаб
      </span>
      <v-btn size="small" variant="text" @click="reset">Сбросить</v-btn>
    </div>
  </v-card>
</template>
