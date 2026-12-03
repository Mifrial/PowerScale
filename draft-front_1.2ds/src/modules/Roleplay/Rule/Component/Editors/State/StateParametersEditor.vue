<script setup lang="ts">
import { computed } from 'vue';
import type { StateParameter, StateParameterType } from '@/modules/Roleplay/Rule/Dto/State/StateParameter';

const props = defineProps<{
  modelValue: StateParameter[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: StateParameter[]];
}>();

const typeOptions: { title: string; value: StateParameterType }[] = [
  { title: 'Целое число', value: 'int' },
  { title: 'Флаг', value: 'bool' },
  { title: 'Строка', value: 'string' },
  { title: 'Код эффекта', value: 'code' },
  { title: 'Держатель', value: 'holder' },
  { title: 'Тип урона', value: 'damage_type' },
  { title: 'Периодичность', value: 'periodicity' },
  { title: 'Затухание', value: 'decay' },
  { title: 'Размерное число', value: 'dimensional' },
  { title: 'Срок', value: 'duration' },
];

const rows = computed(() => props.modelValue ?? []);

function replace(next: StateParameter[]): void {
  emit('update:modelValue', next);
}

function patchAt(index: number, patch: Partial<StateParameter>): void {
  replace(rows.value.map((row, itemIndex) => (itemIndex === index ? { ...row, ...patch } : row)));
}

function addParameter(): void {
  replace([...rows.value, { code: '', type: 'int', default: 0 }]);
}

function removeParameter(index: number): void {
  replace(rows.value.filter((_, itemIndex) => itemIndex !== index));
}

function setType(index: number, type: StateParameterType): void {
  const patch: Partial<StateParameter> = { type };
  patch.default = type === 'int' ? 0 : type === 'bool' ? false : type === 'string' ? '' : type === 'code' ? [] : null;
  if (type === 'code') {
    patch.max_choices = 1;
  } else {
    patch.max_choices = undefined;
  }
  if (type !== 'int') {
    patch.min = undefined;
    patch.max = undefined;
  }
  patchAt(index, patch);
}

function defaultText(parameter: StateParameter): string {
  const value = parameter.default;

  return value === null || value === undefined ? '' : String(value);
}

function setDefaultText(index: number, raw: unknown): void {
  const text = String(raw ?? '').trim();
  patchAt(index, { default: text === '' ? null : text });
}

function defaultCodes(parameter: StateParameter): string {
  return Array.isArray(parameter.default) ? parameter.default.join(', ') : '';
}

function setDefaultCodes(index: number, raw: unknown): void {
  const codes = String(raw ?? '')
    .split(/[,\s]+/)
    .map((code) => code.trim())
    .filter(Boolean);
  patchAt(index, { default: codes });
}

function maxChoices(parameter: StateParameter): number | string {
  return typeof parameter.max_choices === 'number' ? parameter.max_choices : 1;
}

function setMaxChoices(index: number, raw: unknown): void {
  const value = Math.trunc(Number(raw));
  patchAt(index, { max_choices: Number.isFinite(value) && value >= 1 ? value : 1 });
}

function defaultNumber(parameter: StateParameter): number | string {
  return typeof parameter.default === 'number' ? parameter.default : '';
}

function setDefaultNumber(index: number, raw: unknown): void {
  const value = Number(raw);
  patchAt(index, { default: Number.isFinite(value) ? value : null });
}

function defaultBool(parameter: StateParameter): boolean {
  return parameter.default === true;
}
</script>

<template>
  <div>
    <v-card v-for="(parameter, index) in rows" :key="index" variant="outlined" class="pa-2 mb-2">
      <div class="d-flex ga-2 align-center">
        <v-text-field
          :model-value="parameter.code"
          label="Код"
          density="compact"
          hide-details
          @update:model-value="patchAt(index, { code: String($event ?? '') })"
        />
        <v-select
          :model-value="parameter.type"
          :items="typeOptions"
          label="Тип"
          density="compact"
          hide-details
          @update:model-value="setType(index, $event)"
        />
        <v-btn icon="mdi-delete" variant="text" size="small" @click="removeParameter(index)" />
      </div>

      <div class="d-flex ga-2 align-center mt-2">
        <template v-if="parameter.type === 'int'">
          <v-text-field
            :model-value="defaultNumber(parameter)"
            label="По умолчанию"
            type="number"
            density="compact"
            hide-details
            @update:model-value="setDefaultNumber(index, $event)"
          />
          <v-text-field
            :model-value="parameter.min ?? ''"
            label="Минимум"
            type="number"
            density="compact"
            hide-details
            @update:model-value="patchAt(index, { min: $event === '' ? undefined : Number($event) })"
          />
          <v-text-field
            :model-value="parameter.max ?? ''"
            label="Максимум"
            type="number"
            density="compact"
            hide-details
            @update:model-value="patchAt(index, { max: $event === '' ? undefined : Number($event) })"
          />
        </template>
        <v-switch
          v-else-if="parameter.type === 'bool'"
          :model-value="defaultBool(parameter)"
          label="По умолчанию включён"
          density="compact"
          hide-details
          @update:model-value="patchAt(index, { default: $event === true })"
        />
        <v-text-field
          v-else-if="parameter.type === 'string' || parameter.type === 'damage_type'"
          :model-value="defaultText(parameter)"
          label="По умолчанию"
          density="compact"
          hide-details
          @update:model-value="setDefaultText(index, $event)"
        />
        <template v-else-if="parameter.type === 'code'">
          <v-text-field
            :model-value="defaultCodes(parameter)"
            label="Коды по умолчанию (через запятую)"
            density="compact"
            hide-details
            @update:model-value="setDefaultCodes(index, $event)"
          />
          <v-text-field
            :model-value="maxChoices(parameter)"
            label="Максимум кодов"
            type="number"
            min="1"
            density="compact"
            hide-details
            style="max-width: 170px"
            @update:model-value="setMaxChoices(index, $event)"
          />
        </template>
        <span v-else class="text-caption text-medium-emphasis">
          Значение задаётся при создании строки или записью эффекта.
        </span>
        <v-switch
          :model-value="parameter.required === true"
          label="Обязателен"
          density="compact"
          hide-details
          @update:model-value="patchAt(index, { required: $event === true })"
        />
      </div>
    </v-card>
    <v-btn variant="text" color="primary" size="small" prepend-icon="mdi-plus" @click="addParameter">
      Добавить параметр
    </v-btn>
  </div>
</template>
