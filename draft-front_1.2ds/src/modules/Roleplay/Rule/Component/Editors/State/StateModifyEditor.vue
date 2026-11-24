<script setup lang="ts">
import { computed } from 'vue';
import FormulaInput from '@/modules/Roleplay/Rule/Component/FormulaInput.vue';
import DecayEditor from '@/modules/Roleplay/Rule/Component/Editors/State/DecayEditor.vue';
import type {
  StateModify,
  StateModifyOperation,
  StateModifyTarget,
} from '@/modules/Roleplay/Rule/Dto/State/StateModify';
import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import { SCALAR_FORMULA_MODES } from '@/modules/Roleplay/Rule/Constant/Ability/SCALAR_FORMULA_MODES';
import { STATE_MODIFY_TARGETS } from '@/modules/Roleplay/Rule/Constant/State/STATE_MODIFY_TARGETS';
import { STATE_MODIFY_OPERATIONS } from '@/modules/Roleplay/Rule/Constant/State/STATE_MODIFY_OPERATIONS';
import type { ParameterValueKind } from '@/modules/Roleplay/Rule/Enum/Ability/ParameterValueKind';

const props = defineProps<{
  modelValue: StateModify;
  stateOptions: { title: string; value: string }[];
  characteristics: { code: string; name: string }[];
  abilities?: { code: string; name: string }[];
  parameters?: { code: string; label: string; kind: ParameterValueKind }[];
  sources?: { title: string; value: string }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: StateModify];
}>();

const inner = computed(() => props.modelValue);
const decaySet = computed(() => inner.value.target === 'decay' && inner.value.operation === 'set');
const needsValue = computed(() => !decaySet.value);

function patch(patchValue: Partial<StateModify>): void {
  emit('update:modelValue', { ...inner.value, ...patchValue });
}

function setTarget(target: StateModifyTarget): void {
  const next: StateModify = { ...inner.value, target };
  if (target === 'decay') {
    if (next.operation !== 'set') next.operation = 'set';
    next.value = undefined;
    next.decay = next.decay ?? { kind: 'fixed', value: 0 };
  } else {
    next.decay = undefined;
    next.value = next.value ?? { type: 'fixed', value: 0 };
  }
  emit('update:modelValue', next);
}

function setOperation(operation: StateModifyOperation): void {
  const next: StateModify = { ...inner.value, operation };
  if (next.target === 'decay' && operation !== 'set') next.operation = 'set';
  if (next.target === 'decay' && operation === 'set') {
    next.value = undefined;
    next.decay = next.decay ?? { kind: 'fixed', value: 0 };
  }
  emit('update:modelValue', next);
}

function setValue(value: Formula | null): void {
  patch({ value: (value ?? undefined) as ScalarFormula | undefined });
}
</script>

<template>
  <v-autocomplete
    :model-value="inner.target_state_code"
    :items="stateOptions"
    item-title="title"
    item-value="value"
    label="Целевое состояние"
    density="compact"
    hide-details
    clearable
    @update:model-value="patch({ target_state_code: String($event ?? '') })"
  />
  <div class="d-flex ga-2 align-center mt-2">
    <v-select
      :model-value="inner.target"
      :items="STATE_MODIFY_TARGETS"
      label="Поле цели"
      density="compact"
      hide-details
      @update:model-value="setTarget"
    />
    <v-select
      :model-value="inner.operation"
      :items="STATE_MODIFY_OPERATIONS"
      label="Операция"
      density="compact"
      hide-details
      @update:model-value="setOperation"
    />
  </div>
  <FormulaInput
    v-if="needsValue"
    class="mt-2"
    :model-value="inner.value ?? null"
    :characteristics="characteristics"
    :abilities="abilities"
    :parameters="parameters"
    :modes="SCALAR_FORMULA_MODES"
    @update:model-value="setValue"
  />
  <DecayEditor v-else class="mt-2" :model-value="inner.decay" @update:model-value="patch({ decay: $event })" />
  <div class="d-flex ga-2 align-center mt-2">
    <v-switch
      :model-value="inner.per_unit === true"
      label="На единицу источника"
      density="compact"
      hide-details
      @update:model-value="patch({ per_unit: $event === true ? true : undefined })"
    />
    <v-autocomplete
      :model-value="inner.source_code ?? null"
      :items="sources ?? []"
      item-title="title"
      item-value="value"
      label="Метка источника"
      density="compact"
      hide-details
      clearable
      @update:model-value="patch({ source_code: $event ? String($event) : undefined })"
    />
  </div>
</template>
