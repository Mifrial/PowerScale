<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { CardPreview } from '@/modules/Cards/CardSet/init';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  card: CardInstanceView | null;
  zone: CardTableZone | null;
  back?: boolean;
  handTop?: number | null;
  passive?: boolean;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();

const definition = computed(() => {
  if (props.card === null || props.zone === null) return null;
  if (!cardTableBoardService.isCardFaceVisible(props.zone, props.card)) return null;

  return cardTableOverrideService.applyToDefinition(props.card.definition, props.card.overrides, props.detail.manifest);
});
const showBack = computed(() => props.back === true);
const handTop = computed(() => {
  if (props.handTop !== null && props.handTop !== undefined) return props.handTop;

  return typeof window === 'undefined' ? 600 : Math.round(window.innerHeight * 0.78);
});
const availableHeight = computed(() => Math.max(160, handTop.value - 20));
const cardWidth = computed(() => {
  const viewport = typeof window === 'undefined' ? 1200 : window.innerWidth;

  return Math.max(120, Math.min((availableHeight.value * 63) / 88, viewport - 20));
});
const cardStyle = computed(() => ({
  top: '10px',
  width: `${Math.round(cardWidth.value)}px`,
  height: `${Math.round((cardWidth.value * 88) / 63)}px`,
}));
const catcherStyle = computed(() => ({ height: `${handTop.value}px` }));
const spotlightStyle = computed(() => ({ top: `${handTop.value}px` }));

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && props.modelValue) emit('update:modelValue', false);
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
  <div
    v-if="props.modelValue && (definition || showBack)"
    class="card-preview-dialog"
    :class="{ 'card-preview-dialog--passive': props.passive }"
  >
    <div class="card-preview-dialog__catcher" :style="catcherStyle" @click="emit('update:modelValue', false)" />
    <div class="card-preview-dialog__spotlight" :style="spotlightStyle" aria-hidden="true" />
    <div class="card-preview-dialog__card" :style="cardStyle" @click.stop>
      <CardPreview v-if="definition" :definition="definition" :manifest="props.detail.manifest" />
      <CardTableCardBack v-else size="active" />
    </div>
  </div>
</template>

<style scoped>
.card-preview-dialog {
  position: fixed;
  inset: 0;
  z-index: 2400;
  pointer-events: none;
}

.card-preview-dialog__catcher {
  position: fixed;
  top: 0;
  right: 0;
  left: 0;
  pointer-events: auto;
  cursor: pointer;
}

.card-preview-dialog__spotlight {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  box-shadow: 0 0 0 200vmax rgba(8, 11, 10, 0.82);
  pointer-events: none;
}

.card-preview-dialog__card {
  position: fixed;
  top: 10px;
  left: 50%;
  display: flex;
  justify-content: center;
  pointer-events: auto;
  transform: translateX(-50%);
}

.card-preview-dialog--passive,
.card-preview-dialog--passive .card-preview-dialog__catcher,
.card-preview-dialog--passive .card-preview-dialog__card {
  pointer-events: none;
}

.card-preview-dialog__card :deep(.card-preview) {
  width: 100%;
  max-width: none;
  height: 100%;
}

.card-preview-dialog__card :deep(.card-back) {
  width: 100%;
  height: 100%;
}
</style>
