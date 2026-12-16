<script setup lang="ts">
import { computed, ref } from 'vue';
import type { CardImageValue } from '@/modules/Cards/CardSet/Dto/CardImageValue';
import { cardImageService } from '@/modules/Cards/CardSet/Service/Instance/cardImageService';
import CardImagePreview from '@/modules/Cards/CardSet/Component/CardImagePreview.vue';

const props = withDefaults(
  defineProps<{
    modelValue: CardImageValue;
    label?: string;
    accept?: string[];
    disabled?: boolean;
  }>(),
  { label: 'Изображение', accept: () => ['image/png', 'image/jpeg', 'image/webp'], disabled: false },
);

const emit = defineEmits<{
  'update:modelValue': [value: CardImageValue];
}>();

const uploading = ref(false);
const error = ref<string | null>(null);
const lastFile = ref<File | null>(null);
const acceptAttribute = computed(() => props.accept.join(','));

async function onFilePicked(value: File | File[] | null): Promise<void> {
  const file = Array.isArray(value) ? value[0] : value;
  if (!file) return;
  await upload(file);
}

async function upload(file: File): Promise<void> {
  lastFile.value = file;
  const validationError = cardImageService.validateSelection(file, props.accept);
  error.value = validationError;
  if (validationError) return;
  uploading.value = true;
  try {
    const summary = await cardImageService.upload(file);
    emit('update:modelValue', {
      imageId: summary.id,
      summary,
      previewUrl: cardImageService.previewUrlForUploaded(summary),
    });
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить изображение';
  } finally {
    uploading.value = false;
  }
}

function retryUpload(): void {
  if (lastFile.value) {
    void upload(lastFile.value);

    return;
  }
  error.value = null;
}

function clear(): void {
  error.value = null;
  lastFile.value = null;
  emit('update:modelValue', { imageId: null, summary: null });
}
</script>

<template>
  <div class="card-image-upload">
    <v-file-input
      :model-value="null"
      :label="props.label"
      :accept="acceptAttribute"
      :disabled="props.disabled || uploading"
      :loading="uploading"
      prepend-icon="mdi-image-plus"
      variant="outlined"
      density="comfortable"
      hide-details="auto"
      @update:model-value="onFilePicked"
    />
    <v-alert v-if="error" type="error" density="compact" class="mt-2">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" :disabled="uploading" @click="retryUpload">Повторить</v-btn>
      </template>
    </v-alert>
    <div v-if="props.modelValue.imageId !== null || props.modelValue.previewUrl" class="mt-2">
      <CardImagePreview
        :file-id="props.modelValue.imageId"
        :summary="props.modelValue.summary"
        :preview-url="props.modelValue.previewUrl"
        compact
      />
      <v-btn v-if="!props.disabled" size="small" variant="text" prepend-icon="mdi-close" @click="clear">
        Убрать изображение
      </v-btn>
    </div>
  </div>
</template>
