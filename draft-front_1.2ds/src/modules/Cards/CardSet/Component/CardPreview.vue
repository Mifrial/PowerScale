<script setup lang="ts">
import { computed } from 'vue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { cardDefinitionViewService } from '@/modules/Cards/CardSet/Service/Instance/cardDefinitionViewService';
import CardFieldValue from '@/modules/Cards/CardSet/Component/CardFieldValue.vue';
import CardImagePreview from '@/modules/Cards/CardSet/Component/CardImagePreview.vue';

const props = withDefaults(
  defineProps<{
    definition: CardDefinition;
    manifest: RuleSetManifest;
    compact?: boolean;
    uploadedUrls?: Record<number, string>;
  }>(),
  { compact: false, uploadedUrls: () => ({}) },
);
const emit = defineEmits<{ imageError: [fileId: number | null] }>();

const model = computed(() => cardDefinitionViewService.build(props.definition, props.manifest));
const coverPreviewUrl = computed(() => {
  const imageId = props.definition.imageId;
  if (imageId === null) return '';

  return props.uploadedUrls[imageId] ?? '';
});

function previewUrlFor(fieldCode: string, fileId: number | null): string {
  if (fileId === null) {
    const summary = model.value.blocks
      .flatMap((block) => block.fields)
      .find((field) => field.code === fieldCode)?.summary;
    if (!summary) return '';

    return props.uploadedUrls[summary.id] ?? '';
  }

  return props.uploadedUrls[fileId] ?? '';
}
</script>

<template>
  <v-card class="card-preview" :class="{ 'card-preview--compact': props.compact }" variant="outlined">
    <v-card-text>
      <div class="text-subtitle-1 font-weight-medium mb-2">{{ model.name }}</div>
      <template v-if="model.form === 'image'">
        <CardImagePreview
          :file-id="model.imageId"
          :summary="model.image"
          :preview-url="coverPreviewUrl"
          :alt="model.name"
          :compact="props.compact"
          @load-error="emit('imageError', $event)"
        />
      </template>
      <template v-else>
        <CardImagePreview
          v-if="model.imageId !== null || model.image !== null"
          class="mb-3"
          :file-id="model.imageId"
          :summary="model.image"
          :preview-url="coverPreviewUrl"
          :alt="model.name"
          :compact="props.compact"
          @load-error="emit('imageError', $event)"
        />
        <div v-for="block in model.blocks" :key="block.block" class="card-preview__block">
          <div class="card-preview__block-title text-caption text-medium-emphasis">
            {{ block.block }}
          </div>
          <div class="card-preview__fields">
            <div v-for="field in block.fields" :key="field.code" class="card-preview__field">
              <div class="text-caption text-medium-emphasis">{{ field.title }}</div>
              <CardFieldValue
                :field="field"
                :preview-url="previewUrlFor(field.code, field.fileId)"
                @load-error="emit('imageError', $event)"
              />
            </div>
          </div>
        </div>
      </template>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.card-preview__block {
  margin-bottom: 10px;
}

.card-preview__block-title {
  margin-bottom: 4px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.card-preview__fields {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.card-preview--compact .card-preview__field {
  display: flex;
  align-items: baseline;
  gap: 8px;
}
</style>
