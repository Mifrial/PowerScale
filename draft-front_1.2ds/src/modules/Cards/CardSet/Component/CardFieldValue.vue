<script setup lang="ts">
import type { CardPreviewField } from '@/modules/Cards/CardSet/Dto/CardPreviewField';
import DescriptionHtml from '@/modules/Core/UI/Component/DescriptionHtml.vue';
import CardImagePreview from '@/modules/Cards/CardSet/Component/CardImagePreview.vue';

const props = withDefaults(
  defineProps<{
    field: CardPreviewField;
    previewUrl?: string;
  }>(),
  { previewUrl: '' },
);
const emit = defineEmits<{ loadError: [fileId: number | null] }>();
</script>

<template>
  <div class="card-field-value">
    <CardImagePreview
      v-if="props.field.isImage"
      :file-id="props.field.fileId"
      :summary="props.field.summary"
      :preview-url="props.previewUrl"
      :alt="props.field.title"
      @load-error="emit('loadError', $event)"
    />
    <div v-else-if="props.field.type === 'html'" class="card-field-value__html">
      <DescriptionHtml :html="props.field.html" />
    </div>
    <div v-else-if="props.field.type === 'tags'" class="d-flex flex-wrap ga-1">
      <v-chip v-for="tag in props.field.tags" :key="tag" size="small" variant="tonal">{{ tag }}</v-chip>
    </div>
    <v-chip
      v-else-if="props.field.type === 'bool'"
      size="small"
      :color="props.field.booleanValue ? 'success' : 'default'"
    >
      <v-icon :icon="props.field.booleanValue ? 'mdi-check' : 'mdi-close'" start />
      {{ props.field.booleanValue ? 'Да' : 'Нет' }}
    </v-chip>
    <div v-else class="text-body-2">{{ props.field.text }}</div>
  </div>
</template>

<style scoped>
.card-field-value__html :deep(p) {
  margin: 0 0 4px;
}
</style>
