<script setup lang="ts">
import { computed } from 'vue';
import FormulaInput from '@/modules/Roleplay/Rule/Component/FormulaInput.vue';
import PeriodicityEditor from '@/modules/Roleplay/Rule/Component/Editors/State/PeriodicityEditor.vue';
import DecayEditor from '@/modules/Roleplay/Rule/Component/Editors/State/DecayEditor.vue';
import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { StateParameter } from '@/modules/Roleplay/Rule/Dto/State/StateParameter';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import { SCALAR_FORMULA_MODES } from '@/modules/Roleplay/Rule/Constant/Ability/SCALAR_FORMULA_MODES';
import type { ParameterValueKind } from '@/modules/Roleplay/Rule/Enum/Ability/ParameterValueKind';

const props = defineProps<{
  modelValue: StateTickEffect;
  stateOptions: { title: string; value: string }[];
  checkOptions: { title: string; value: string }[];
  damageTypeOptions: { title: string; value: string }[];
  stateParameters: StateParameter[];
  characteristics: { code: string; name: string }[];
  abilities?: { code: string; name: string }[];
  parameters?: { code: string; label: string; kind: ParameterValueKind }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: StateTickEffect];
}>();

const inner = computed(() => props.modelValue);

const parameterCodes = computed(() =>
  props.stateParameters.map((parameter) => ({ title: parameter.code, value: parameter.code })),
);

const writeOptions = [
  { title: 'Рейтинг', value: 'rating' },
  { title: 'Только успех', value: 'success' },
  { title: 'Только провал', value: 'failure' },
];

const whenOptions = [
  { title: 'При приросте', value: 'increased' },
  { title: 'Каждый ход', value: 'always' },
];

const valueFieldOptions = [
  { title: 'Значение', value: 'value' },
  { title: 'Срок', value: 'duration' },
];

const damageKindOptions = [
  { title: 'Значение строки', value: 'value' },
  { title: 'Фиксированное', value: 'fixed' },
  { title: 'Параметр', value: 'parameter' },
];

function patch(patchValue: Record<string, unknown>): void {
  emit('update:modelValue', { ...inner.value, ...patchValue } as StateTickEffect);
}

function setFormula(key: 'amount' | 'difficulty', value: Formula | null): void {
  if (value === null) return;
  patch({ [key]: value as ScalarFormula });
}

function setDamageKind(kind: 'value' | 'fixed' | 'parameter'): void {
  const tick = inner.value;
  if (tick.type !== 'damage_over_time') return;
  const damage =
    kind === 'fixed'
      ? { kind, amount: 1 }
      : kind === 'parameter'
        ? { kind, parameter: tick.damage.kind === 'parameter' ? tick.damage.parameter : '' }
        : { kind };
  patch({ damage });
}

function setClampIsValue(isValue: boolean | null): void {
  patch({ clamp_max: isValue === true ? 'value' : 1 });
}

function setRemoveAtZero(value: boolean | null): void {
  patch({ remove_at_zero: value === true ? true : undefined });
}
</script>

<template>
  <div>
    <template v-if="inner.type === 'state_add'">
      <v-autocomplete
        :model-value="inner.target_state_code"
        :items="stateOptions"
        item-title="title"
        item-value="value"
        label="Целевое состояние"
        density="compact"
        hide-details
        @update:model-value="patch({ target_state_code: String($event ?? '') })"
      />
      <FormulaInput
        class="mt-2"
        :model-value="inner.amount"
        :characteristics="characteristics"
        :abilities="abilities"
        :parameters="parameters"
        :modes="SCALAR_FORMULA_MODES"
        @update:model-value="setFormula('amount', $event)"
      />
      <v-switch
        class="mt-1"
        :model-value="inner.per_unit === true"
        label="Умножить на значение строки"
        density="compact"
        hide-details
        @update:model-value="patch({ per_unit: $event === true ? true : undefined })"
      />
    </template>

    <template v-else-if="inner.type === 'state_remove'">
      <v-autocomplete
        :model-value="inner.target_state_code"
        :items="stateOptions"
        item-title="title"
        item-value="value"
        label="Снимаемое состояние"
        density="compact"
        hide-details
        @update:model-value="patch({ target_state_code: String($event ?? '') })"
      />
      <FormulaInput
        class="mt-2"
        :model-value="inner.amount"
        :characteristics="characteristics"
        :abilities="abilities"
        :parameters="parameters"
        :modes="SCALAR_FORMULA_MODES"
        @update:model-value="setFormula('amount', $event)"
      />
      <v-switch
        class="mt-1"
        :model-value="inner.per_unit === true"
        label="Умножить на значение строки"
        density="compact"
        hide-details
        @update:model-value="patch({ per_unit: $event === true ? true : undefined })"
      />
    </template>

    <template v-else-if="inner.type === 'state_raise'">
      <v-autocomplete
        :model-value="inner.target_state_code"
        :items="stateOptions"
        item-title="title"
        item-value="value"
        label="Целевое состояние"
        density="compact"
        hide-details
        @update:model-value="patch({ target_state_code: String($event ?? '') })"
      />
      <div class="d-flex ga-2 align-center mt-2">
        <v-text-field
          :model-value="inner.every"
          label="Каждые N единиц"
          type="number"
          min="1"
          density="compact"
          hide-details
          @update:model-value="patch({ every: Math.max(1, Number($event) || 1) })"
        />
        <v-text-field
          :model-value="inner.offset ?? ''"
          label="Смещение"
          type="number"
          density="compact"
          hide-details
          @update:model-value="patch({ offset: $event === '' ? undefined : Number($event) })"
        />
      </div>
    </template>

    <template v-else-if="inner.type === 'state_value_step'">
      <v-select
        :model-value="inner.field"
        :items="valueFieldOptions"
        label="Поле"
        density="compact"
        hide-details
        @update:model-value="patch({ field: $event })"
      />
      <FormulaInput
        class="mt-2"
        :model-value="inner.amount"
        :characteristics="characteristics"
        :abilities="abilities"
        :parameters="parameters"
        :modes="SCALAR_FORMULA_MODES"
        @update:model-value="setFormula('amount', $event)"
      />
      <v-switch
        v-if="inner.field === 'value'"
        class="mt-1"
        :model-value="inner.remove_at_zero === true"
        label="Снимать строку при нуле"
        density="compact"
        hide-details
        @update:model-value="setRemoveAtZero"
      />
    </template>

    <template v-else-if="inner.type === 'parameter_check'">
      <div class="d-flex ga-2 align-center">
        <v-autocomplete
          :model-value="inner.check_code"
          :items="checkOptions"
          item-title="title"
          item-value="value"
          label="Проверка"
          density="compact"
          hide-details
          @update:model-value="patch({ check_code: String($event ?? '') })"
        />
        <v-autocomplete
          :model-value="inner.parameter"
          :items="parameterCodes"
          item-title="title"
          item-value="value"
          label="Параметр"
          density="compact"
          hide-details
          @update:model-value="patch({ parameter: String($event ?? '') })"
        />
      </div>
      <div class="d-flex ga-2 align-center mt-2">
        <v-switch
          :model-value="inner.clamp_max === 'value'"
          label="Потолок — значение строки"
          density="compact"
          hide-details
          @update:model-value="setClampIsValue"
        />
        <v-text-field
          v-if="inner.clamp_max !== 'value'"
          :model-value="inner.clamp_max"
          label="Потолок"
          type="number"
          density="compact"
          hide-details
          @update:model-value="patch({ clamp_max: Number($event) || 0 })"
        />
      </div>
      <FormulaInput
        v-if="inner.difficulty"
        class="mt-2"
        :model-value="inner.difficulty"
        :characteristics="characteristics"
        :abilities="abilities"
        :parameters="parameters"
        :modes="SCALAR_FORMULA_MODES"
        @update:model-value="setFormula('difficulty', $event)"
      />
      <v-btn
        v-else
        class="mt-1"
        variant="text"
        size="small"
        prepend-icon="mdi-plus"
        @click="patch({ difficulty: { type: 'fixed', value: 0 } })"
      >
        Сложность формулой
      </v-btn>
    </template>

    <template v-else-if="inner.type === 'state_check'">
      <div class="d-flex ga-2 align-center">
        <v-autocomplete
          :model-value="inner.check_code"
          :items="checkOptions"
          item-title="title"
          item-value="value"
          label="Проверка"
          density="compact"
          hide-details
          @update:model-value="patch({ check_code: String($event ?? '') })"
        />
        <v-autocomplete
          :model-value="inner.target_state_code"
          :items="stateOptions"
          item-title="title"
          item-value="value"
          label="Цель"
          density="compact"
          hide-details
          @update:model-value="patch({ target_state_code: String($event ?? '') })"
        />
      </div>
      <div class="d-flex ga-2 align-center mt-2">
        <v-text-field
          :model-value="inner.at_least"
          label="Порог"
          type="number"
          density="compact"
          hide-details
          @update:model-value="patch({ at_least: Number($event) || 0 })"
        />
        <v-text-field
          :model-value="inner.step"
          label="Шаг"
          type="number"
          min="1"
          density="compact"
          hide-details
          @update:model-value="patch({ step: Math.max(1, Number($event) || 1) })"
        />
        <v-text-field
          :model-value="inner.difficulty.base"
          label="База сложности"
          type="number"
          density="compact"
          hide-details
          @update:model-value="patch({ difficulty: { kind: 'exponential', base: Number($event) || 1 } })"
        />
      </div>
      <div class="d-flex ga-2 align-center mt-2">
        <v-select
          :model-value="inner.write"
          :items="writeOptions"
          label="Писать"
          density="compact"
          hide-details
          @update:model-value="patch({ write: $event })"
        />
        <v-select
          :model-value="inner.when ?? 'increased'"
          :items="whenOptions"
          label="Когда"
          density="compact"
          hide-details
          @update:model-value="patch({ when: $event === 'always' ? 'always' : undefined })"
        />
      </div>
    </template>

    <template v-else>
      <div class="d-flex ga-2 align-center">
        <v-select
          :model-value="inner.damage.kind"
          :items="damageKindOptions"
          label="Урон из"
          density="compact"
          hide-details
          @update:model-value="setDamageKind"
        />
        <v-autocomplete
          v-if="inner.damage.kind === 'parameter'"
          :model-value="inner.damage.parameter"
          :items="parameterCodes"
          item-title="title"
          item-value="value"
          label="Параметр"
          density="compact"
          hide-details
          @update:model-value="patch({ damage: { kind: 'parameter', parameter: String($event ?? '') } })"
        />
        <v-text-field
          v-if="inner.damage.kind === 'fixed'"
          :model-value="inner.damage.amount"
          label="Урон"
          type="number"
          density="compact"
          hide-details
          @update:model-value="patch({ damage: { kind: 'fixed', amount: Number($event) || 0 } })"
        />
        <v-autocomplete
          :model-value="inner.damage_type_code ?? null"
          :items="damageTypeOptions"
          item-title="title"
          item-value="value"
          label="Тип урона"
          density="compact"
          hide-details
          clearable
          @update:model-value="patch({ damage_type_code: $event ? String($event) : undefined })"
        />
      </div>
      <PeriodicityEditor
        class="mt-2"
        :model-value="inner.periodicity"
        @update:model-value="patch({ periodicity: $event })"
      />
      <DecayEditor class="mt-2" :model-value="inner.decay" @update:model-value="patch({ decay: $event })" />
    </template>
  </div>
</template>
