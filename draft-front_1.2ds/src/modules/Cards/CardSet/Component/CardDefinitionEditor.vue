<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { CARD_LAYOUT_SLOT_TITLES } from '@/modules/Cards/Card/Constant/Manifest/CARD_LAYOUT_SLOT_TITLES';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import type { CardImageTransform } from '@/modules/Cards/CardSet/Dto/CardImageTransform';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardStartingCard } from '@/modules/Cards/CardSet/Dto/CardStartingCard';
import type { CardStartingCounter } from '@/modules/Cards/CardSet/Dto/CardStartingCounter';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardImageValue } from '@/modules/Cards/CardSet/Dto/CardImageValue';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { cardDefinitionFormService } from '@/modules/Cards/CardSet/Service/Instance/cardDefinitionFormService';
import CardFieldEditor from '@/modules/Cards/CardSet/Component/CardFieldEditor.vue';
import CardImageUploadField from '@/modules/Cards/CardSet/Component/CardImageUploadField.vue';
import CardPreview from '@/modules/Cards/CardSet/Component/CardPreview.vue';
import CardImagePlacementControls from '@/modules/Cards/CardSet/Component/CardImagePlacementControls.vue';
import CardReferencePickerDialog from '@/modules/Cards/CardSet/Component/CardReferencePickerDialog.vue';
import { cardImageDisplayService } from '@/modules/Cards/CardSet/Service/Instance/cardImageDisplayService';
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
const types = ref<string[]>([]);
const fields = ref<Record<string, JsonValue>>({});
const coverImage = ref<CardImageValue>({ imageId: null, summary: null });
const imageDisplay = ref<CardImageDisplay>(cardImageDisplayService.default());
const startingCards = ref<CardStartingCard[]>([]);
const startingCounters = ref<CardStartingCounter[]>([]);
const requiredCards = ref<number[]>([]);
const deckable = ref(true);
const referenceNames = ref<Record<number, string>>({});
const pickerOpen = ref(false);
const pickerMode = ref<'starting' | 'required'>('starting');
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
  try {
    return getTypeSchemaService().resolve(props.manifest, types.value, allowedInactiveTypes.value);
  } catch {
    return null;
  }
});
const schemaError = computed(() => {
  try {
    getTypeSchemaService().resolve(props.manifest, types.value, allowedInactiveTypes.value);

    return '';
  } catch (caught) {
    return caught instanceof Error ? caught.message : 'Некорректный набор типов';
  }
});
const editableSlots = computed(() => {
  const currentSchema = schema.value;
  if (!currentSchema) return [];
  const fieldsByCode = new Map(currentSchema.fields.map((field) => [field.code, field]));

  return currentSchema.slots
    .map((slot) => ({
      slot: slot.slot,
      title: CARD_LAYOUT_SLOT_TITLES[slot.slot],
      fields: slot.fields
        .map((code) => fieldsByCode.get(code))
        .filter((field): field is ManifestField => field !== undefined),
    }))
    .filter((slot) => slot.fields.length > 0);
});
const hasCoverImage = computed(() => coverImage.value.imageId !== null || Boolean(coverImage.value.previewUrl));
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
    form: 'typed',
    types: [...types.value],
    name: name.value.trim() || 'Без названия',
    fields: { ...fields.value },
    imageId: coverImage.value.imageId,
    imageDisplay: cardImageDisplayService.normalize(imageDisplay.value),
    startingCards: startingCards.value.map((card) => ({ ...card })),
    startingCounters: startingCounters.value.map((counter) => ({ ...counter })),
    requiredCards: [...requiredCards.value],
    deckable: deckable.value,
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
    types: types.value,
    fields: fields.value,
    imageId: coverImage.value.imageId,
    imageDisplay: cardImageDisplayService.normalize(imageDisplay.value),
    startingCards: startingCards.value,
    startingCounters: startingCounters.value,
    requiredCards: requiredCards.value,
    deckable: deckable.value,
    fieldImageIds: Object.fromEntries(Object.entries(fieldImages.value).map(([code, value]) => [code, value.imageId])),
  });
}

function normalizeStartingCards(list: CardStartingCard[] | undefined): CardStartingCard[] {
  return (list ?? []).map((card) => ({ definitionId: card.definitionId, count: card.count }));
}

function normalizeStartingCounters(list: CardStartingCounter[] | undefined): CardStartingCounter[] {
  return (list ?? []).map((counter) => ({ type: counter.type, count: counter.count }));
}

async function loadReferenceNames(ids: number[]): Promise<void> {
  const missing = Array.from(new Set(ids)).filter((id) => referenceNames.value[id] === undefined);
  for (const id of missing) {
    try {
      const card = await getCardSetsApi().getCard(id);
      referenceNames.value = { ...referenceNames.value, [id]: card.name };
    } catch {
      referenceNames.value = { ...referenceNames.value, [id]: `Карта #${id}` };
    }
  }
}

function resetFromProps(): void {
  const definition = props.definition;
  if (definition) {
    name.value = definition.name;
    types.value = [...definition.types];
    fields.value = cloneData(definition.fields);
    coverImage.value = { imageId: definition.imageId, summary: definition.image ?? null };
    imageDisplay.value = cardImageDisplayService.normalize(definition.imageDisplay);
    startingCards.value = normalizeStartingCards(definition.startingCards);
    startingCounters.value = normalizeStartingCounters(definition.startingCounters);
    requiredCards.value = [...(definition.requiredCards ?? [])];
    deckable.value = definition.deckable ?? true;
    referenceNames.value = {};
    void loadReferenceNames([...startingCards.value.map((card) => card.definitionId), ...requiredCards.value]);
    const images: Record<string, CardImageValue> = {};
    for (const [code, summary] of Object.entries(definition.files ?? {})) {
      images[code] = { imageId: summary.id, summary };
    }
    fieldImages.value = images;
  } else {
    name.value = '';
    types.value = [];
    fields.value = {};
    coverImage.value = { imageId: null, summary: null };
    imageDisplay.value = cardImageDisplayService.default();
    startingCards.value = [];
    startingCounters.value = [];
    requiredCards.value = [];
    deckable.value = true;
    referenceNames.value = {};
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

function setImageTransform(transform: CardImageTransform): void {
  imageDisplay.value = cardImageDisplayService.withTransform(imageDisplay.value, imageDisplay.value.mode, transform);
}

function openPicker(mode: 'starting' | 'required'): void {
  pickerMode.value = mode;
  pickerOpen.value = true;
}

function onPicked(card: CardDefinition): void {
  referenceNames.value = { ...referenceNames.value, [card.id]: card.name };
  if (pickerMode.value === 'starting') {
    if (!startingCards.value.some((entry) => entry.definitionId === card.id)) {
      startingCards.value = [...startingCards.value, { definitionId: card.id, count: 1 }];
    }

    return;
  }
  if (!requiredCards.value.includes(card.id)) {
    requiredCards.value = [...requiredCards.value, card.id];
  }
}

function setStartingCount(index: number, raw: string | number | null): void {
  const parsed = Number(raw ?? 0);
  if (!Number.isInteger(parsed) || parsed < 1 || parsed > CardDefinitionLimits.startingCountMax) return;
  startingCards.value = startingCards.value.map((entry, i) => (i === index ? { ...entry, count: parsed } : entry));
}

function removeStarting(index: number): void {
  startingCards.value = startingCards.value.filter((_, i) => i !== index);
}

function addCounter(): void {
  const token = props.manifest.tokenTypes.find((entry) => !startingCounters.value.some((c) => c.type === entry.code));
  if (!token) return;
  startingCounters.value = [...startingCounters.value, { type: token.code, count: 1 }];
}

function setCounterType(index: number, type: string | null): void {
  if (!type) return;
  startingCounters.value = startingCounters.value.map((entry, i) => (i === index ? { ...entry, type } : entry));
}

function setCounterCount(index: number, raw: string | number | null): void {
  const parsed = Number(raw ?? 0);
  if (!Number.isInteger(parsed) || parsed < 1 || parsed > CardDefinitionLimits.startingCountMax) return;
  startingCounters.value = startingCounters.value.map((entry, i) =>
    i === index ? { ...entry, count: parsed } : entry,
  );
}

function removeCounter(index: number): void {
  startingCounters.value = startingCounters.value.filter((_, i) => i !== index);
}

function removeRequired(id: number): void {
  requiredCards.value = requiredCards.value.filter((entry) => entry !== id);
}

function pickerExcludedIds(): number[] {
  return pickerMode.value === 'starting' ? startingCards.value.map((entry) => entry.definitionId) : requiredCards.value;
}

async function save(): Promise<void> {
  serverError.value = null;
  errors.value = {};
  const baseInput = {
    form: 'typed' as const,
    types: [...types.value],
    name: name.value,
    fields: { ...fields.value },
    imageId: coverImage.value.imageId,
    imageDisplay: cardImageDisplayService.normalize(imageDisplay.value),
    startingCards: startingCards.value.map((card) => ({ ...card })),
    startingCounters: startingCounters.value.map((counter) => ({ ...counter })),
    requiredCards: [...requiredCards.value],
    deckable: deckable.value,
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

    <div class="card-definition-editor__layout">
      <v-card class="card-definition-editor__form pa-4">
        <div class="card-definition-editor__section-title">Карта</div>
        <v-text-field
          v-model="name"
          label="Название"
          :error-messages="errors.name"
          maxlength="255"
          density="comfortable"
        />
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
          label="Иллюстрация карты (необязательно)"
          @update:model-value="setCoverImage"
        />
        <div v-if="errors.imageId" class="text-error text-caption mt-1">{{ errors.imageId }}</div>
        <template v-for="slot in editableSlots" :key="slot.slot">
          <div class="card-definition-editor__section">
            <div class="card-definition-editor__section-title">{{ slot.title }}</div>
            <div class="card-definition-editor__fields">
              <div
                v-for="field in slot.fields"
                :key="field.code"
                class="card-definition-editor__field"
                :class="{
                  'card-definition-editor__field--wide':
                    field.type === 'html' || field.type === 'image' || field.type === 'tokens',
                }"
              >
                <CardFieldEditor
                  :field="field"
                  :model-value="fields[field.code] ?? null"
                  :image-value="field.type === 'image' ? fieldImageValue(field) : null"
                  :error="errors[`fields.${field.code}`] ?? ''"
                  :ruleset="props.manifest.code"
                  :manifest="props.manifest"
                  @update:model-value="setFieldValue(field.code, $event)"
                  @update:image-value="setFieldImageValue(field, $event)"
                />
              </div>
            </div>
          </div>
        </template>
        <div class="card-definition-editor__section">
          <div class="card-definition-editor__section-title">Стартовые карты и колода</div>
          <v-checkbox
            :model-value="deckable"
            label="Доступна в конструкторе колоды"
            density="compact"
            hide-details
            @update:model-value="deckable = $event === true"
          />
          <div class="d-flex align-center ga-2 mt-3 mb-1">
            <div class="text-subtitle-2">Стартовые карты комплекта</div>
            <v-spacer />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="openPicker('starting')">
              Добавить
            </v-btn>
          </div>
          <div v-if="errors.startingCards" class="text-error text-caption mb-1">{{ errors.startingCards }}</div>
          <div
            v-for="(card, index) in startingCards"
            :key="`starting-${card.definitionId}`"
            class="d-flex flex-wrap align-center ga-2 mb-2"
          >
            <span class="text-body-2">{{ referenceNames[card.definitionId] ?? `Карта #${card.definitionId}` }}</span>
            <v-text-field
              :model-value="card.count"
              label="Количество"
              type="number"
              min="1"
              density="compact"
              hide-details
              style="max-width: 120px"
              @update:model-value="setStartingCount(index, $event)"
            />
            <v-btn
              icon="mdi-delete-outline"
              size="small"
              variant="text"
              color="error"
              title="Убрать"
              @click="removeStarting(index)"
            />
          </div>
          <div v-if="startingCards.length === 0" class="text-caption text-medium-emphasis">Комплект не задан</div>

          <div class="d-flex align-center ga-2 mt-4 mb-1">
            <div class="text-subtitle-2">Стартовые жетоны</div>
            <v-spacer />
            <v-btn
              size="small"
              variant="tonal"
              prepend-icon="mdi-plus"
              :disabled="startingCounters.length >= props.manifest.tokenTypes.length"
              @click="addCounter"
            >
              Добавить
            </v-btn>
          </div>
          <div v-if="errors.startingCounters" class="text-error text-caption mb-1">{{ errors.startingCounters }}</div>
          <div
            v-for="(counter, index) in startingCounters"
            :key="`counter-${index}`"
            class="d-flex flex-wrap align-center ga-2 mb-2"
          >
            <v-select
              :model-value="counter.type"
              :items="props.manifest.tokenTypes.map((token) => ({ title: token.title, value: token.code }))"
              label="Тип жетона"
              density="compact"
              hide-details
              style="max-width: 240px; min-width: 180px"
              @update:model-value="setCounterType(index, $event as string | null)"
            />
            <v-text-field
              :model-value="counter.count"
              label="Количество"
              type="number"
              min="1"
              density="compact"
              hide-details
              style="max-width: 120px"
              @update:model-value="setCounterCount(index, $event)"
            />
            <v-btn
              icon="mdi-delete-outline"
              size="small"
              variant="text"
              color="error"
              title="Убрать"
              @click="removeCounter(index)"
            />
          </div>
          <div v-if="startingCounters.length === 0" class="text-caption text-medium-emphasis">Жетоны не заданы</div>

          <div class="d-flex align-center ga-2 mt-4 mb-1">
            <div class="text-subtitle-2">Требуемые карты в колоде</div>
            <v-spacer />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="openPicker('required')">
              Добавить
            </v-btn>
          </div>
          <div v-if="errors.requiredCards" class="text-error text-caption mb-1">{{ errors.requiredCards }}</div>
          <div class="d-flex flex-wrap ga-1">
            <v-chip
              v-for="id in requiredCards"
              :key="`required-${id}`"
              size="small"
              closable
              @click:close="removeRequired(id)"
            >
              {{ referenceNames[id] ?? `Карта #${id}` }}
            </v-chip>
            <span v-if="requiredCards.length === 0" class="text-caption text-medium-emphasis"> Требований нет </span>
          </div>
        </div>
      </v-card>

      <aside class="card-definition-editor__preview">
        <div class="card-definition-editor__preview-sticky">
          <CardPreview
            :definition="previewDefinition"
            :manifest="props.manifest"
            :uploaded-urls="uploadedUrls"
            image-editable
            @image-transform-change="setImageTransform"
          />
          <CardImagePlacementControls v-if="hasCoverImage" v-model="imageDisplay" />
        </div>
      </aside>
    </div>
    <CardReferencePickerDialog
      v-model="pickerOpen"
      :ruleset="props.manifest.code"
      :manifest="props.manifest"
      :excluded-ids="pickerExcludedIds()"
      :title="pickerMode === 'starting' ? 'Стартовая карта комплекта' : 'Требуемая карта'"
      @picked="onPicked"
    />
  </div>
</template>

<style scoped>
.card-definition-editor__layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(300px, 380px);
  gap: 24px;
  align-items: start;
}

.card-definition-editor__section {
  margin-top: 20px;
  padding-top: 16px;
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}

.card-definition-editor__section-title {
  margin-bottom: 10px;
  color: rgba(var(--v-theme-on-surface), 0.72);
  font-size: 0.78rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.card-definition-editor__fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
  gap: 10px 14px;
  align-items: start;
}

.card-definition-editor__field {
  min-width: 0;
}

.card-definition-editor__field--wide {
  grid-column: 1 / -1;
}

.card-definition-editor__preview-sticky {
  position: sticky;
  top: 16px;
}

@media (max-width: 960px) {
  .card-definition-editor__layout {
    grid-template-columns: minmax(0, 1fr);
  }

  .card-definition-editor__preview-sticky {
    position: static;
    max-width: 360px;
    margin-inline: auto;
  }
}
</style>
