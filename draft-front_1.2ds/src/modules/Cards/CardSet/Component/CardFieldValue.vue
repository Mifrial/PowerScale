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
  <div class="card-field-value" :class="`card-field-value--${props.field.type}`">
    <CardImagePreview
      v-if="props.field.isImage"
      :file-id="props.field.fileId"
      :summary="props.field.summary"
      :preview-url="props.previewUrl"
      :alt="props.field.title"
      fill
      fit="cover"
      @load-error="emit('loadError', $event)"
    />
    <div v-else-if="props.field.type === 'html'" class="card-field-value__html">
      <DescriptionHtml :html="props.field.html" />
    </div>
    <div v-else-if="props.field.type === 'tags'" class="card-field-value__tags">
      <span v-for="tag in props.field.tags" :key="tag" class="card-field-value__tag">{{ tag }}</span>
    </div>
    <div v-else-if="props.field.type === 'tokens'" class="card-field-value__tags">
      <span v-for="token in props.field.tokens" :key="token.definitionId" class="card-field-value__tag">
        {{ token.name }} ×{{ token.count }}
      </span>
    </div>
    <span v-else-if="props.field.type === 'bool'" class="card-field-value__bool">
      <span v-if="props.field.booleanValue" class="card-field-value__tag">{{ props.field.title }}</span>
    </span>
    <span v-else class="card-field-value__text">{{ props.field.text }}</span>
  </div>
</template>

<style scoped>
.card-field-value {
  min-width: 0;
}

.card-field-value__html {
}

.card-field-value__html :deep(p) {
  margin: 0 0 0.35em;
}

.card-field-value__html :deep(p:last-child) {
  margin-bottom: 0;
}

.card-field-value__html :deep(ul),
.card-field-value__html :deep(ol) {
  margin: 0.2em 0;
  padding-left: 1.15em;
}

.card-field-value__html :deep(li) {
  margin: 0 0 0.2em;
}

.card-field-value__html :deep(.description-html .description-example),
.card-field-value__html :deep(.description-html .description-flavor),
.card-field-value__html :deep(.description-html .description-hint),
.card-field-value__html :deep(.description-html [data-rule-code]) {
  color: inherit;
  opacity: 0.82;
}

.card-field-value__html :deep(.description-html table) {
  border-color: rgba(33, 27, 20, 0.28);
}

.card-field-value__html :deep(.description-html th),
.card-field-value__html :deep(.description-html td) {
  border-color: rgba(33, 27, 20, 0.28);
}

.card-field-value__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 0.7cqw;
}

.card-field-value__tag {
  display: inline-flex;
  align-items: center;
  padding: 0.25cqw 1.1cqw;
  border: 1px solid rgba(45, 33, 20, 0.24);
  border-radius: 999px;
  background: rgba(45, 33, 20, 0.1);
  color: inherit;
  font-size: clamp(7px, 2.5cqw, 11px);
  white-space: nowrap;
}

.card-field-value__bool:empty {
  display: none;
}
</style>
