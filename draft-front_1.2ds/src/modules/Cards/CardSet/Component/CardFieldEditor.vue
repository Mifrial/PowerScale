<script setup lang="ts">
import { computed, ref } from 'vue';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { TokenSpec } from '@/modules/Cards/Card/Dto/TokenSpec';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardImageValue } from '@/modules/Cards/CardSet/Dto/CardImageValue';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import { RichTextEditor, richTextCompatibilityService } from '@/modules/Messages/Inline/init';
import CardImageUploadField from '@/modules/Cards/CardSet/Component/CardImageUploadField.vue';
import CardReferencePickerDialog from '@/modules/Cards/CardSet/Component/CardReferencePickerDialog.vue';

const props = withDefaults(
  defineProps<{
    field: ManifestField;
    modelValue: JsonValue;
    imageValue?: CardImageValue | null;
    error?: string;
    ruleset?: string;
    manifest?: RuleSetManifest | null;
  }>(),
  { imageValue: null, error: '', ruleset: '', manifest: null },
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

const pickerOpen = ref(false);
const tokenValues = computed<TokenSpec[]>(() => {
  if (!Array.isArray(props.modelValue)) return [];

  return props.modelValue.filter(
    (item): item is TokenSpec =>
      item !== null &&
      typeof item === 'object' &&
      !Array.isArray(item) &&
      typeof item.definitionId === 'number' &&
      typeof item.count === 'number' &&
      typeof item.name === 'string',
  );
});
const canAddToken = computed(
  () =>
    props.ruleset !== '' && props.manifest !== null && tokenValues.value.length < CardDefinitionLimits.tokensMaxCount,
);

function emitTokens(tokens: TokenSpec[]): void {
  emit('update:modelValue', tokens);
}

function onTokenPicked(definition: CardDefinition): void {
  pickerOpen.value = false;
  if (tokenValues.value.some((token) => token.definitionId === definition.id)) return;
  emitTokens([...tokenValues.value, { definitionId: definition.id, count: 1, name: definition.name }]);
}

function setTokenCount(index: number, value: string | number | null): void {
  const parsed = Math.trunc(Number(value));
  if (!Number.isFinite(parsed)) return;
  const count = Math.min(Math.max(parsed, 1), CardDefinitionLimits.startingCountMax);
  emitTokens(tokenValues.value.map((token, position) => (position === index ? { ...token, count } : token)));
}

function removeToken(index: number): void {
  emitTokens(tokenValues.value.filter((_, position) => position !== index));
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
    <div v-else-if="props.field.type === 'tokens'">
      <div class="text-caption text-medium-emphasis mb-1">{{ props.field.title }}</div>
      <div v-for="(token, index) in tokenValues" :key="token.definitionId" class="d-flex align-center ga-2 mb-1">
        <v-chip size="small" variant="tonal">{{ token.name }}</v-chip>
        <v-text-field
          :model-value="token.count"
          label="Количество"
          type="number"
          density="compact"
          variant="outlined"
          hide-details
          style="max-width: 140px"
          @update:model-value="setTokenCount(index, $event)"
        />
        <v-btn icon="mdi-delete-outline" size="small" variant="text" title="Убрать фишку" @click="removeToken(index)" />
      </div>
      <v-btn size="small" variant="tonal" :disabled="!canAddToken" @click="pickerOpen = true"> Добавить фишку </v-btn>
      <CardReferencePickerDialog
        v-if="props.manifest"
        v-model="pickerOpen"
        :ruleset="props.ruleset"
        :manifest="props.manifest"
        :excluded-ids="tokenValues.map((token) => token.definitionId)"
        title="Выбрать фишку"
        @picked="onTokenPicked"
      />
    </div>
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
