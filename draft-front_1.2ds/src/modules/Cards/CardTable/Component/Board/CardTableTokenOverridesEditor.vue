<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { CardTableOverrideInput } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideInput';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';

const props = defineProps<{
  definition: CardDefinition | null;
  manifest: RuleSetManifest;
  modelValue: CardTableOverrideInput[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: CardTableOverrideInput[]];
  valid: [value: boolean];
}>();

const rows = ref<{ field: string; valueText: string; boolValue: boolean; until: string }[]>([]);
const fieldOptions = computed(() =>
  cardTableOverrideService.getFieldOptionsForDefinition(props.definition, props.manifest, false),
);
const canAddRow = computed(() =>
  fieldOptions.value.some((option) => !rows.value.some((row) => row.field === option.code)),
);

function optionFor(fieldCode: string) {
  return fieldOptions.value.find((option) => option.code === fieldCode) ?? null;
}

function fieldType(row: { field: string }): CardFieldType | null {
  return optionFor(row.field)?.type ?? null;
}

function availableOptions(index: number) {
  const used = new Set(
    rows.value.filter((row, rowIndex) => rowIndex !== index && row.field !== '').map((row) => row.field),
  );

  return fieldOptions.value.filter((option) => !used.has(option.code));
}

function addRow(): void {
  const next = fieldOptions.value.find((option) => !rows.value.some((row) => row.field === option.code));
  if (!next) return;
  rows.value = [...rows.value, { field: next.code, valueText: '', boolValue: false, until: 'turn' }];
}

function removeRow(index: number): void {
  rows.value = rows.value.filter((_, rowIndex) => rowIndex !== index);
}

function setField(index: number, field: string): void {
  const row = rows.value[index];
  if (!row) return;
  row.field = field;
  row.valueText = '';
  row.boolValue = false;
}

function setValueText(index: number, value: string): void {
  const row = rows.value[index];
  if (row) row.valueText = value;
}

function setBoolValue(index: number, value: boolean): void {
  const row = rows.value[index];
  if (row) row.boolValue = value;
}

function setUntil(index: number, value: string): void {
  const row = rows.value[index];
  if (row) row.until = value;
}

function parsedValue(row: { field: string; valueText: string; boolValue: boolean }): OverrideValue | null {
  const type = fieldType(row);
  if (!type) return null;

  return cardTableOverrideService.normalizeInputValue(type, type === 'bool' ? row.boolValue : row.valueText);
}

function rowError(
  row: { field: string; valueText: string; boolValue: boolean; until: string },
  index: number,
): string | null {
  if (row.field === '') return 'Выберите поле';
  if (!optionFor(row.field)) return 'Поле не из активной схемы';
  if (rows.value.some((other, otherIndex) => otherIndex !== index && other.field === row.field)) {
    return 'Поле повторяется';
  }

  if (parsedValue(row) === null) return 'Значение не соответствует типу поля';
  if (cardTableOverrideService.normalizeUntilInput(row.until) === null) return 'Укажите срок (1..255)';

  return null;
}

function imageHints(): { id: number; title: string }[] {
  const definition = props.definition;
  if (!definition) return [];
  const hints: { id: number; title: string }[] = [];
  if (definition.image) hints.push({ id: definition.image.id, title: 'Обложка карты' });
  Object.entries(definition.files ?? {}).forEach(([field, summary]) => {
    if (!hints.some((hint) => hint.id === summary.id)) {
      hints.push({ id: summary.id, title: cardTableOverrideService.getOverrideTitle(field, props.manifest) });
    }
  });

  return hints;
}

function imageSummary(row: { field: string; valueText: string; boolValue: boolean }): CardFileSummary | null {
  if (!props.definition) return null;
  const value = parsedValue(row);
  if (typeof value !== 'number') return null;

  return cardTableOverrideService.findImageSummary(props.definition, value);
}

function hasImageFallback(row: { field: string; valueText: string; boolValue: boolean }): boolean {
  if (fieldType(row) !== 'image') return false;
  const value = parsedValue(row);
  if (typeof value !== 'number') return false;

  return imageSummary(row) === null;
}

watch(
  () => props.definition?.id ?? null,
  () => {
    rows.value = [];
  },
);

watch(
  rows,
  () => {
    const valid = rows.value.every((row, index) => rowError(row, index) === null);
    emit('valid', valid);
    if (!valid) {
      emit('update:modelValue', []);

      return;
    }

    const result: CardTableOverrideInput[] = [];
    rows.value.forEach((row) => {
      const value = parsedValue(row);
      const until = cardTableOverrideService.normalizeUntilInput(row.until);
      if (value !== null && until !== null) {
        result.push({ field: row.field.trim(), value, until });
      }
    });
    emit('update:modelValue', result);
  },
  { deep: true, immediate: true },
);
</script>

<template>
  <div class="token-overrides d-flex flex-column ga-2">
    <div class="text-caption text-medium-emphasis">Стартовые оверрайды (опционально)</div>
    <v-card v-for="(row, index) in rows" :key="index" variant="outlined" class="pa-2 d-flex flex-column ga-2">
      <div class="d-flex align-center ga-2">
        <v-select
          :model-value="row.field"
          :items="availableOptions(index)"
          item-title="title"
          item-value="code"
          label="Поле"
          density="compact"
          hide-details
          @update:model-value="setField(index, $event)"
        />
        <v-btn
          icon="mdi-delete-outline"
          size="small"
          variant="text"
          title="Убрать оверрайд"
          @click="removeRow(index)"
        />
      </div>
      <template v-if="fieldType(row) === 'bool'">
        <v-switch
          :model-value="row.boolValue"
          label="Значение"
          density="compact"
          hide-details
          @update:model-value="setBoolValue(index, Boolean($event))"
        />
      </template>
      <v-textarea
        v-else-if="fieldType(row) === 'html'"
        :model-value="row.valueText"
        label="HTML"
        rows="3"
        density="compact"
        hide-details
        @update:model-value="setValueText(index, $event)"
      />
      <v-textarea
        v-else-if="fieldType(row) === 'text'"
        :model-value="row.valueText"
        label="Текст"
        rows="2"
        density="compact"
        hide-details
        @update:model-value="setValueText(index, $event)"
      />
      <template v-else>
        <v-text-field
          :model-value="row.valueText"
          :label="
            fieldType(row) === 'tags' ? 'Признаки через запятую' : fieldType(row) === 'image' ? 'Id файла' : 'Число'
          "
          :type="fieldType(row) === 'number' || fieldType(row) === 'image' ? 'number' : 'text'"
          density="compact"
          hide-details
          @update:model-value="setValueText(index, $event)"
        />
        <template v-if="fieldType(row) === 'image'">
          <div class="text-caption text-medium-emphasis">
            Известные сводки:
            {{
              imageHints()
                .map((hint) => `#${hint.id} (${hint.title})`)
                .join(', ') || 'нет'
            }}.
          </div>
          <v-alert v-if="imageSummary(row)" type="info" density="compact" variant="tonal">
            Изображение #{{ parsedValue(row) }} — сводка из определения (публичный файл).
          </v-alert>
          <v-chip v-else-if="hasImageFallback(row)" size="x-small" color="warning" variant="outlined">
            {{
              cardTableOverrideService.getImageFallbackLabel(props.definition, {
                field: row.field,
                fileId: Number(parsedValue(row)),
              })
            }}
          </v-chip>
        </template>
      </template>
      <v-text-field
        :model-value="row.until"
        label="Срок (until)"
        density="compact"
        hide-details
        @update:model-value="setUntil(index, $event)"
      />
      <v-alert v-if="rowError(row, index)" type="error" density="compact" variant="tonal">
        {{ rowError(row, index) }}
      </v-alert>
    </v-card>
    <div>
      <v-btn size="small" variant="tonal" :disabled="!canAddRow" @click="addRow">Добавить оверрайд</v-btn>
    </div>
  </div>
</template>
