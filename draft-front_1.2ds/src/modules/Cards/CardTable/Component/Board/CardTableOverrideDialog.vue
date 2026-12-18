<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  card: CardInstanceView;
  zone: CardTableZone;
  currentUserId: number | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  updated: [detail: CardTableDetail];
}>();

const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
  () => props.detail,
);
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => switching?.value === true);
watch(isSwitching, (value) => {
  if (value) emit('update:modelValue', false);
});
const selectedField = ref('');
const valueText = ref('');
const boolValue = ref(false);
const until = ref('turn');
const fieldOptions = computed(() => cardTableOverrideService.getFieldOptions(props.card, props.detail.manifest));
const selectedOption = computed(() => fieldOptions.value.find((option) => option.code === selectedField.value) ?? null);
const selectedType = computed(() => selectedOption.value?.type ?? 'text');
const isBoolInput = computed(() => selectedType.value === 'bool');
const imageHints = computed(() => {
  const definition = props.card.definition;
  if (!definition) return [] as { id: number; title: string }[];
  const hints: { id: number; title: string }[] = [];
  if (definition.image) hints.push({ id: definition.image.id, title: 'Обложка карты' });
  Object.entries(definition.files ?? {}).forEach(([field, summary]) => {
    if (!hints.some((hint) => hint.id === summary.id)) {
      hints.push({ id: summary.id, title: cardTableOverrideService.getOverrideTitle(field, props.detail.manifest) });
    }
  });

  return hints;
});
const canSave = computed(() => selectedField.value !== '' && until.value.trim() !== '');

function resetForm(): void {
  selectedField.value = fieldOptions.value[0]?.code ?? '';
  valueText.value = '';
  boolValue.value = false;
  until.value = 'turn';
}

function fillFromExisting(): void {
  const existing = props.card.overrides.find((override) => override.field === selectedField.value);
  if (!existing) {
    valueText.value = '';
    boolValue.value = false;
    until.value = 'turn';

    return;
  }

  until.value = existing.until;
  if (typeof existing.value === 'boolean') {
    boolValue.value = existing.value;
    valueText.value = '';
  } else if (Array.isArray(existing.value)) {
    valueText.value = existing.value.join(', ');
    boolValue.value = false;
  } else if (typeof existing.value === 'number' || typeof existing.value === 'string') {
    valueText.value = String(existing.value);
    boolValue.value = false;
  } else {
    valueText.value = JSON.stringify(existing.value);
    boolValue.value = false;
  }
}

function parseValue(): OverrideValue | null {
  if (isBoolInput.value) return boolValue.value;
  const type = selectedType.value;
  const raw = valueText.value;
  if (type === 'number') {
    const parsed = Number(raw);
    if (raw.trim() === '' || !Number.isFinite(parsed)) return null;

    return parsed;
  }

  if (type === 'image') {
    const parsed = Number(raw);
    if (!Number.isInteger(parsed) || parsed < 1) return null;

    return parsed;
  }

  if (type === 'tags') {
    const tags = raw
      .split(',')
      .map((tag) => tag.trim())
      .filter((tag) => tag !== '');
    const unique = Array.from(new Set(tags));
    if (unique.length > 128) return null;

    return unique;
  }

  return raw;
}

async function save(): Promise<void> {
  if (!canSave.value) return;
  const value = parseValue();
  if (value === null) {
    mutation.error.value = 'Значение не соответствует типу поля';
    mutation.conflict.value = false;

    return;
  }

  const request = cardTableCommandService.buildOverrideSetRequest(
    props.detail,
    props.card.id,
    selectedField.value,
    value,
    until.value.trim(),
  );
  await mutation.run(props.detail.table.id, () => getCardTableApi().setOverride(request));
  if (!mutation.error.value) emit('update:modelValue', false);
}

async function remove(field: string): Promise<void> {
  const request = cardTableCommandService.buildOverrideRemoveRequest(props.detail, props.card.id, field);
  await mutation.run(props.detail.table.id, () => getCardTableApi().removeOverride(request));
  if (!mutation.error.value) emit('update:modelValue', false);
}

watch(
  () => props.modelValue,
  (open) => {
    if (open) resetForm();
  },
);

watch(selectedField, () => fillFromExisting());
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="520" @update:model-value="emit('update:modelValue', $event)">
    <v-card class="override-dialog">
      <v-card-title>Оверрайды карты</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <div v-if="props.card.overrides.length > 0" class="d-flex flex-column ga-1">
          <div v-for="override in props.card.overrides" :key="override.field" class="d-flex align-center ga-2">
            <v-chip size="small" variant="tonal">
              {{ cardTableOverrideService.getOverrideTitle(override.field, props.detail.manifest) }}:
              {{ cardTableOverrideService.formatValue(override.value) }}
            </v-chip>
            <span class="text-caption text-medium-emphasis">{{
              cardTableOverrideService.getUntilLabel(override.until)
            }}</span>
            <v-btn size="x-small" variant="text" :disabled="mutation.busy.value" @click="remove(override.field)">
              Снять
            </v-btn>
          </div>
        </div>
        <v-select
          v-model="selectedField"
          :items="fieldOptions"
          item-title="title"
          item-value="code"
          label="Поле"
          density="compact"
        />
        <v-switch v-if="isBoolInput" v-model="boolValue" label="Значение" density="compact" />
        <v-textarea v-else-if="selectedType === 'html'" v-model="valueText" label="HTML" density="compact" rows="3" />
        <v-textarea v-else-if="selectedType === 'text'" v-model="valueText" label="Текст" density="compact" rows="2" />
        <v-text-field
          v-else
          v-model="valueText"
          :label="selectedType === 'tags' ? 'Признаки через запятую' : selectedType === 'image' ? 'Id файла' : 'Число'"
          :type="selectedType === 'number' || selectedType === 'image' ? 'number' : 'text'"
          density="compact"
        />
        <template v-if="selectedType === 'image'">
          <div class="text-caption text-medium-emphasis">
            Известные сводки: {{ imageHints.map((hint) => `#${hint.id} (${hint.title})`).join(', ') || 'нет' }}. Файл
            без привязки к карте показывается фолбэк-бейджем.
          </div>
          <v-alert type="info" density="compact" variant="tonal">
            Изображение #{{ valueText || '?' }} (оверрайд) — без публичной сводки будет показан фолбэк-бейдж.
          </v-alert>
        </template>
        <v-text-field
          v-model="until"
          label="Срок (until)"
          density="compact"
          :maxlength="CARD_TABLE_LIMITS.overrideUntilMax"
        />
        <v-alert v-if="mutation.error.value" type="error" density="compact">
          {{ mutation.error.value }}
          <template #append>
            <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">Повторить</v-btn>
          </template>
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
        <v-btn color="primary" :disabled="!canSave || mutation.busy.value" :loading="mutation.busy.value" @click="save">
          Сохранить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.override-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}
</style>
