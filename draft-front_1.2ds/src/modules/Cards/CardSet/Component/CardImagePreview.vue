<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import { cardImageService } from '@/modules/Cards/CardSet/Service/Instance/cardImageService';

const props = withDefaults(
  defineProps<{
    fileId?: number | null;
    summary?: CardFileSummary | null;
    previewUrl?: string;
    alt?: string;
    compact?: boolean;
    fill?: boolean;
    fit?: 'contain' | 'cover';
  }>(),
  {
    fileId: null,
    summary: null,
    previewUrl: '',
    alt: 'Изображение карты',
    compact: false,
    fill: false,
    fit: 'contain',
  },
);

const emit = defineEmits<{ loadError: [fileId: number | null] }>();
const failed = ref(false);

const source = computed(() => {
  if (props.previewUrl) return props.previewUrl;
  if (!props.summary) return '';
  const fileId = props.fileId ?? props.summary.id;

  return cardImageService.getCardImageUrl(fileId);
});
const src = computed(() => (failed.value ? '' : source.value));

function onError(): void {
  failed.value = true;
  emit('loadError', props.fileId ?? props.summary?.id ?? null);
}

watch(
  () => [source.value, props.fileId, props.summary?.id] as const,
  () => {
    failed.value = false;
  },
);
</script>

<template>
  <div
    class="card-image-preview"
    :class="[
      `card-image-preview--${props.fit}`,
      { 'card-image-preview--compact': props.compact, 'card-image-preview--fill': props.fill },
    ]"
  >
    <img v-if="src" :src="src" :alt="props.alt" loading="lazy" decoding="async" @error="onError" />
    <div v-else class="card-image-preview__placeholder">
      <v-icon icon="mdi-image-off-outline" size="36" />
    </div>
  </div>
</template>

<style scoped>
.card-image-preview {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  min-height: 120px;
  overflow: hidden;
  border-radius: 4px;
  background: rgba(var(--v-theme-on-surface), 0.06);
}

.card-image-preview img {
  display: block;
  max-width: 100%;
  max-height: 360px;
  object-fit: contain;
}

.card-image-preview--compact {
  min-height: 72px;
}

.card-image-preview--compact img {
  max-height: 140px;
}

.card-image-preview--fill {
  height: 100%;
  min-height: 0;
  border-radius: 0;
}

.card-image-preview--fill img {
  width: 100%;
  height: 100%;
  max-width: none;
  max-height: none;
  object-fit: contain;
}

.card-image-preview--fill.card-image-preview--cover img {
  object-fit: cover;
}

.card-image-preview__placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  min-height: inherit;
  color: rgba(var(--v-theme-on-surface), 0.45);
}

.card-image-preview--fill .card-image-preview__placeholder {
  height: 100%;
}
</style>
