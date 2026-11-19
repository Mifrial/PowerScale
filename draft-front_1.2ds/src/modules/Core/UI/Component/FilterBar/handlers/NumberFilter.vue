<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { NumberFilterValue } from '@/modules/Core/UI/Dto/Filter/Values/NumberFilterValue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import { FILTER_RANGE_MODE_OPTIONS } from '@/modules/Core/UI/Constant/Filter/Modes/rangeOptions';

const props = defineProps<{
  field: FilterField;
  modelValue?: FilterValue;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: NumberFilterValue | undefined];
}>();

const mode = ref<'equals' | 'from' | 'to' | 'interval'>('equals');
const singleValue = ref<number>(0);
const fromValue = ref<number>(0);
const toValue = ref<number>(0);

const min = computed(() => props.field.meta?.min ?? 0);
const max = computed(() => props.field.meta?.max ?? 999999);

const modeOptions = computed(() => {
  const allowedModes = props.field.modes;
  if (!allowedModes || allowedModes.length === 0) return FILTER_RANGE_MODE_OPTIONS;

  return FILTER_RANGE_MODE_OPTIONS.filter((option) => allowedModes.includes(option.value));
});

const innerValue = computed(() => {
  if (mode.value === 'equals') return singleValue.value;
  if (mode.value === 'from') return fromValue.value;

  return toValue.value;
});

function parse(v: FilterValue | undefined) {
  if (!v || typeof v !== 'object' || Array.isArray(v)) {
    if (typeof v === 'number' || typeof v === 'string') {
      mode.value = 'equals';
      singleValue.value = Number(v) || 0;
    }

    return;
  }
  mode.value = v.mode === 'from' ? 'from' : v.mode === 'to' ? 'to' : v.mode === 'interval' ? 'interval' : 'equals';
  if (v.mode === 'equals') {
    singleValue.value = Number(v.value) || 0;
  } else if (v.mode === 'from') {
    fromValue.value = Number(v.from) || 0;
  } else if (v.mode === 'to') {
    toValue.value = Number(v.to) || 0;
  } else if (v.mode === 'interval') {
    fromValue.value = Number(v.from) || 0;
    toValue.value = Number(v.to) || 0;
  }
}

function emitValue() {
  if (mode.value === 'equals') {
    emit('update:modelValue', { mode: 'equals', value: singleValue.value });
  } else if (mode.value === 'from') {
    emit('update:modelValue', { mode: 'from', from: fromValue.value });
  } else if (mode.value === 'to') {
    emit('update:modelValue', { mode: 'to', to: toValue.value });
  } else {
    emit('update:modelValue', { mode: 'interval', from: fromValue.value, to: toValue.value });
  }
}

watch(mode, () => {
  emitValue();
});

function onInnerChange(v: number | null) {
  const next = v ?? 0;
  if (mode.value === 'equals') singleValue.value = next;
  else if (mode.value === 'from') fromValue.value = next;
  else toValue.value = next;
  emitValue();
}

function onFromChange(v: number | null) {
  fromValue.value = v ?? 0;
  emitValue();
}

function onToChange(v: number | null) {
  toValue.value = v ?? 0;
  emitValue();
}

watch(
  () => props.modelValue,
  (v) => {
    parse(v);
  },
  { immediate: true },
);
</script>

<template>
  <div class="flex-grow-1">
    <template v-if="mode === 'interval'">
      <div class="d-flex ga-2 align-center">
        <v-select
          v-if="modeOptions.length > 1"
          v-model="mode"
          :items="modeOptions"
          variant="outlined"
          density="compact"
          hide-details
          class="nf-mode"
        />
        <ClampedNumberField
          :model-value="fromValue"
          :min="min"
          :max="max"
          control-variant="stacked"
          density="compact"
          hide-details
          variant="outlined"
          class="flex-grow-1"
          style="min-width: 0"
          @update:model-value="onFromChange"
        />
        <span class="text-medium-emphasis flex-shrink-0">—</span>
        <ClampedNumberField
          :model-value="toValue"
          :min="min"
          :max="max"
          control-variant="stacked"
          density="compact"
          hide-details
          variant="outlined"
          class="flex-grow-1"
          style="min-width: 0"
          @update:model-value="onToChange"
        />
      </div>
    </template>
    <div v-else class="d-flex align-center ga-2">
      <v-select
        v-if="modeOptions.length > 1"
        v-model="mode"
        :items="modeOptions"
        variant="outlined"
        density="compact"
        hide-details
        class="nf-mode"
      />
      <ClampedNumberField
        :model-value="innerValue"
        :min="min"
        :max="max"
        control-variant="stacked"
        density="compact"
        hide-details
        variant="outlined"
        class="flex-grow-1"
        @update:model-value="onInnerChange"
      />
    </div>
  </div>
</template>

<style scoped>
.nf-mode {
  width: 140px;
  flex: none;
}
</style>
