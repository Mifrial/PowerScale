<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardImageValue } from '@/modules/Cards/CardSet/Dto/CardImageValue';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { cardDefinitionFormService } from '@/modules/Cards/CardSet/Service/Instance/cardDefinitionFormService';
import CardFieldEditor from '@/modules/Cards/CardSet/Component/CardFieldEditor.vue';
import CardImageUploadField from '@/modules/Cards/CardSet/Component/CardImageUploadField.vue';
import CardPreview from '@/modules/Cards/CardSet/Component/CardPreview.vue';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const props = defineProps<{
  setId: number;
  definition: CardDefinition | null;
  manifest: RuleSetManifest;
}>();

const emit = defineEmits<{
  saved: [definition: CardDefinition];
}>();

const router = useRouter();
const name = ref('');
const form = ref<CardForm>('typed');
const types = ref<string[]>([]);
const fields = ref<Record<string, JsonValue>>({});
const coverImage = ref<CardImageValue>({ imageId: null, summary: null });
const fieldImages = ref<Record<string, CardImageValue>>({});
const uploadedUrls = ref<Record<number, string>>({});
const errors = ref<Record<string, string>>({});
const serverError = ref<string | null>(null);
const saving = ref(false);
const baseline = ref('');

const allowedInactiveTypes = computed(() => props.definition?.types ?? []);
const typeItems = computed(() =>
  props.manifest.types
    .filter((type) => type.active !== false || types.value.includes(type.code))
    .map((type) => ({ title: type.active === false ? `${type.title} (выкл.)` : type.title, value: type.code })),
);
const schema = computed(() => {
  if (form.value !== 'typed') return null;
  try {
    return getTypeSchemaService().resolve(props.manifest, types.value, allowedInactiveTypes.value);
  } catch {
    return null;
  }
});
const schemaError = computed(() => {
  if (form.value !== 'typed') return '';
  try {
    getTypeSchemaService().resolve(props.manifest, types.value, allowedInactiveTypes.value);

    return '';
  } catch (caught) {
    return caught instanceof Error ? caught.message : 'Некорректный набор типов';
  }
});
const editableBlocks = computed(() => {
  const currentSchema = schema.value;
  if (!currentSchema) return [];
  const fieldsByCode = new Map(currentSchema.fields.map((field) => [field.code, field]));

  return currentSchema.blocks
    .map((block) => ({
      block: block.block,
      fields: block.fields
        .map((code) => fieldsByCode.get(code))
        .filter((field): field is ManifestField => field !== undefined),
    }))
    .filter((block) => block.fields.length > 0);
});
const previewDefinition = computed<CardDefinition>(() => {
  const files: Record<string, CardFileSummary> = {};
  const currentSchema = schema.value;
  if (currentSchema) {
    for (const field of currentSchema.fields) {
      if (field.type !== 'image') continue;
      const value = fields.value[field.code];
      const imageValue = fieldImages.value[field.code];
      const summary = imageValue?.summary ?? null;
      if (typeof value === 'number' && summary) files[field.code] = summary;
    }
  }
  const stamp = props.definition?.createdAt ?? 0;

  return {
    id: props.definition?.id ?? 0,
    setId: props.setId,
    ruleset: props.manifest.code,
    form: form.value,
    types: [...types.value],
    name: name.value.trim() || 'Без названия',
    fields: { ...fields.value },
    imageId: coverImage.value.imageId,
    active: true,
    createdAt: stamp,
    updatedAt: stamp,
    image: coverImage.value.summary,
    files,
  };
});
const errorList = computed(() => Object.values(errors.value));
const dirty = computed(() => currentSnapshot() !== baseline.value);

function currentSnapshot(): string {
  return JSON.stringify({
    name: name.value,
    form: form.value,
    types: types.value,
    fields: fields.value,
    imageId: coverImage.value.imageId,
    fieldImageIds: Object.fromEntries(Object.entries(fieldImages.value).map(([code, value]) => [code, value.imageId])),
  });
}

function resetFromProps(): void {
  const definition = props.definition;
  if (definition) {
    name.value = definition.name;
    form.value = definition.form;
    types.value = [...definition.types];
    fields.value = cloneData(definition.fields);
    coverImage.value = { imageId: definition.imageId, summary: definition.image ?? null };
    const images: Record<string, CardImageValue> = {};
    for (const [code, summary] of Object.entries(definition.files ?? {})) {
      images[code] = { imageId: summary.id, summary };
    }
    fieldImages.value = images;
  } else {
    name.value = '';
    form.value = 'typed';
    types.value = [];
    fields.value = {};
    coverImage.value = { imageId: null, summary: null };
    fieldImages.value = {};
  }
  uploadedUrls.value = {};
  errors.value = {};
  serverError.value = null;
  baseline.value = currentSnapshot();
}

watch(
  () => [props.definition?.id, props.definition?.updatedAt, props.manifest.code] as const,
  () => resetFromProps(),
  { immediate: true },
);

function onTypesChange(value: string[]): void {
  types.value = value;
  delete errors.value.types;
  if (value.length === 0) return;
  try {
    const nextSchema = getTypeSchemaService().resolve(props.manifest, value, allowedInactiveTypes.value);
    fields.value = cardDefinitionFormService.keepSchemaFields(fields.value, nextSchema) as Record<string, JsonValue>;
  } catch {
    // Ошибку покажет schemaError; введённые значения не теряем до исправления типов.
  }
}

function onFormChange(value: CardForm): void {
  form.value = value;
  if (value === 'image') {
    types.value = [];
    fields.value = {};
    fieldImages.value = {};
  }
}

function setFieldValue(code: string, value: JsonValue): void {
  const next = { ...fields.value };
  if (value === null) delete next[code];
  else next[code] = value;
  fields.value = next;
  delete errors.value[`fields.${code}`];
}

function fieldImageValue(field: ManifestField): CardImageValue {
  const existing = fieldImages.value[field.code];
  if (existing) return existing;
  const imageId = typeof fields.value[field.code] === 'number' ? (fields.value[field.code] as number) : null;

  return { imageId, summary: props.definition?.files?.[field.code] ?? null };
}

function setFieldImageValue(field: ManifestField, value: CardImageValue): void {
  const nextImages = { ...fieldImages.value, [field.code]: value };
  fieldImages.value = nextImages;
  if (value.previewUrl && value.imageId !== null) {
    uploadedUrls.value = { ...uploadedUrls.value, [value.imageId]: value.previewUrl };
  }
}

function setCoverImage(value: CardImageValue): void {
  coverImage.value = value;
  delete errors.value.imageId;
  if (value.previewUrl && value.imageId !== null) {
    uploadedUrls.value = { ...uploadedUrls.value, [value.imageId]: value.previewUrl };
  }
}

async function save(): Promise<void> {
  serverError.value = null;
  errors.value = {};
  const baseInput = {
    form: form.value,
    types: [...types.value],
    name: name.value,
    fields: { ...fields.value },
    imageId: form.value === 'image' ? coverImage.value.imageId : coverImage.value.imageId,
  };
  const compatibilityWarning = cardDefinitionFormService.htmlCompatibilityWarning(props.manifest, baseInput);
  if (compatibilityWarning && !window.confirm(`${compatibilityWarning}. Сохранить всё равно?`)) return;
  if (props.definition) {
    const result = cardDefinitionFormService.validateUpdate(
      props.manifest,
      { id: props.definition.id, ...baseInput },
      props.definition.types,
    );
    if (!result.payload) {
      errors.value = result.errors;

      return;
    }
    saving.value = true;
    try {
      const saved = await getCardSetsApi().updateCard(result.payload);
      uploadedUrls.value = {};
      baseline.value = currentSnapshot();
      emit('saved', saved);
    } catch (caught) {
      applyServerError(caught);
    } finally {
      saving.value = false;
    }

    return;
  }

  const result = cardDefinitionFormService.validateCreate(props.manifest, { setId: props.setId, ...baseInput });
  if (!result.payload) {
    errors.value = result.errors;

    return;
  }
  saving.value = true;
  try {
    const saved = await getCardSetsApi().createCard(result.payload);
    uploadedUrls.value = {};
    baseline.value = currentSnapshot();
    emit('saved', saved);
  } catch (caught) {
    applyServerError(caught);
  } finally {
    saving.value = false;
  }
}

function applyServerError(caught: unknown): void {
  if (caught instanceof ActionFailure) {
    const details = caught.details;
    if (details && typeof details === 'object' && 'field' in details && typeof details.field === 'string') {
      errors.value = { [details.field]: caught.message };
    } else {
      serverError.value = caught.message;
    }

    return;
  }
  serverError.value = caught instanceof Error ? caught.message : 'Не удалось сохранить карту';
}

function goBack(): void {
  if (dirty.value && !window.confirm('Есть несохранённые изменения. Выйти без сохранения?')) return;
  void router.push({ name: 'CardSet', params: { setId: props.setId } });
}
</script>

<template>
  <div class="card-definition-editor">
    <div class="d-flex flex-wrap ga-2 align-center mb-4">
      <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="goBack">К набору</v-btn>
      <v-spacer />
      <span v-if="dirty" class="text-caption text-medium-emphasis">Есть несохранённые правки</span>
      <v-btn color="primary" :loading="saving" @click="save">
        {{ props.definition ? 'Сохранить' : 'Создать карту' }}
      </v-btn>
    </div>

    <v-alert v-if="serverError" type="error" class="mb-3">{{ serverError }}</v-alert>
    <v-alert v-if="errorList.length > 0" type="warning" class="mb-3">
      <div v-for="error in errorList" :key="error">{{ error }}</div>
    </v-alert>

    <v-row>
      <v-col cols="12" md="6">
        <v-card class="pa-3">
          <v-text-field
            v-model="name"
            label="Название"
            :error-messages="errors.name"
            maxlength="255"
            density="comfortable"
          />
          <v-select
            :model-value="form"
            :items="[
              { title: 'Типизированная карта', value: 'typed' },
              { title: 'Карта-картинка', value: 'image' },
            ]"
            label="Форма"
            density="comfortable"
            :error-messages="errors.form"
            @update:model-value="onFormChange"
          />

          <template v-if="form === 'image'">
            <CardImageUploadField
              :model-value="coverImage"
              label="Картинка карты (обязательно)"
              @update:model-value="setCoverImage"
            />
            <div v-if="errors.imageId" class="text-error text-caption mt-1">{{ errors.imageId }}</div>
          </template>

          <template v-else>
            <v-select
              :model-value="types"
              :items="typeItems"
              label="Типы карты"
              multiple
              chips
              density="comfortable"
              :error-messages="errors.types || schemaError"
              @update:model-value="onTypesChange"
            />
            <CardImageUploadField
              :model-value="coverImage"
              label="Обложка / изображение слота art (необязательно)"
              @update:model-value="setCoverImage"
            />
            <div v-if="errors.imageId" class="text-error text-caption mt-1">{{ errors.imageId }}</div>
            <div v-for="block in editableBlocks" :key="block.block" class="mt-4">
              <div class="text-subtitle-2 mb-2">{{ block.block }}</div>
              <div v-for="field in block.fields" :key="field.code" class="mb-3">
                <CardFieldEditor
                  :field="field"
                  :model-value="fields[field.code] ?? null"
                  :image-value="field.type === 'image' ? fieldImageValue(field) : null"
                  :error="errors[`fields.${field.code}`] ?? ''"
                  @update:model-value="setFieldValue(field.code, $event)"
                  @update:image-value="setFieldImageValue(field, $event)"
                />
              </div>
            </div>
          </template>
        </v-card>
      </v-col>
      <v-col cols="12" md="6">
        <CardPreview :definition="previewDefinition" :manifest="props.manifest" :uploaded-urls="uploadedUrls" />
      </v-col>
    </v-row>
  </div>
</template>
