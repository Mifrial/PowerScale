<script setup lang="ts">
import { computed } from 'vue';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { CardImageValue } from '@/modules/Cards/CardSet/Dto/CardImageValue';
import { RichTextEditor, richTextCompatibilityService } from '@/modules/Messages/Inline/init';
import CardImageUploadField from '@/modules/Cards/CardSet/Component/CardImageUploadField.vue';

const props = withDefaults(
  defineProps<{
    field: ManifestField;
    modelValue: JsonValue;
    imageValue?: CardImageValue | null;
    error?: string;
  }>(),
  { imageValue: null, error: '' },
);

const emit = defineEmits<{
  'update:modelValue': [value: JsonValue];
  'update:imageValue': [value: CardImageValue];
}>();

const textValue = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''));
const unsupportedHtml = computed(() =>
  props.field.type === 'html' && typeof props.modelValue === 'string'
    ? richTextCompatibilityService.detect(props.modelValue)
    : [],
);
const numberText = computed(() => (typeof props.modelValue === 'number' ? String(props.modelValue) : ''));
const boolValue = computed(() => props.modelValue === true);
const tagsText = computed(() =>
  Array.isArray(props.modelValue) ? props.modelValue.filter((item) => typeof item === 'string').join(', ') : '',
);
const imageModel = computed<CardImageValue>(() => {
  if (props.imageValue) return props.imageValue;
  const imageId = typeof props.modelValue === 'number' ? props.modelValue : null;

  return { imageId, summary: null };
});

function onText(value: string | null): void {
  emit('update:modelValue', value ?? '');
}

function onNumber(value: string | number | null): void {
  const raw = String(value ?? '').trim();
  if (raw === '') {
    emit('update:modelValue', null);

    return;
  }

  const parsed = Number(raw);
  emit('update:modelValue', Number.isFinite(parsed) ? parsed : null);
}

function onTags(value: string | null): void {
  const tags = (value ?? '')
    .split(/[,\n]/)
    .map((tag) => tag.trim())
    .filter((tag) => tag !== '');
  emit('update:modelValue', tags);
}

function onBool(value: boolean | null): void {
  emit('update:modelValue', value === true);
}

function onHtml(value: string): void {
  if (
    richTextCompatibilityService.wouldLoseUnsupported(textValue.value, value) &&
    !window.confirm('Визуальный редактор не сохранит неподдерживаемую разметку. Продолжить?')
  ) {
    return;
  }
  emit('update:modelValue', value);
}

function onImage(value: CardImageValue): void {
  emit('update:imageValue', value);
  emit('update:modelValue', value.imageId);
}
</script>

<template>
  <div class="card-field-editor">
    <CardImageUploadField
      v-if="props.field.type === 'image'"
      :model-value="imageModel"
      :label="props.field.title"
      @update:model-value="onImage"
    />
    <div v-else-if="props.field.type === 'html'">
      <div class="text-caption text-medium-emphasis mb-1">{{ props.field.title }}</div>
      <v-alert v-if="unsupportedHtml.length > 0" type="warning" density="compact" class="mb-2">
        Визуальный редактор не сохраняет: {{ unsupportedHtml.join(', ') }}. При сохранении эта разметка будет потеряна.
      </v-alert>
      <RichTextEditor :model-value="textValue" :allow-links="true" @update:model-value="onHtml" />
    </div>
    <v-textarea
      v-else-if="props.field.type === 'text'"
      :model-value="textValue"
      :label="props.field.title"
      :rows="2"
      auto-grow
      density="compact"
      variant="outlined"
      hide-details="auto"
      @update:model-value="onText"
    />
    <v-text-field
      v-else-if="props.field.type === 'number'"
      :model-value="numberText"
      :label="props.field.title"
      type="number"
      density="compact"
      variant="outlined"
      hide-details="auto"
      @update:model-value="onNumber"
    />
    <v-textarea
      v-else-if="props.field.type === 'tags'"
      :model-value="tagsText"
      :label="`${props.field.title} (через запятую)`"
      :rows="2"
      auto-grow
      density="compact"
      variant="outlined"
      hide-details="auto"
      @update:model-value="onTags"
    />
    <v-checkbox
      v-else-if="props.field.type === 'bool'"
      :model-value="boolValue"
      :label="props.field.title"
      density="compact"
      hide-details
      @update:model-value="onBool"
    />
    <div v-if="props.error" class="text-error text-caption mt-1">{{ props.error }}</div>
  </div>
</template>
