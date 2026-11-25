<script setup lang="ts">
import { computed } from 'vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';

const props = withDefaults(
  defineProps<{
    modelValue: StateDecay | undefined;
    /** Подпись поля режима. */
    label?: string;
  }>(),
  { label: 'Затухание' },
);

const emit = defineEmits<{
  'update:modelValue': [value: StateDecay];
}>();

const modeItems = [
  { title: 'Число', value: 'fixed' },
  { title: 'Размерное число', value: 'dimensional' },
] as const;

const decay = computed<StateDecay>(() => props.modelValue ?? { kind: 'fixed', value: 0 });

const kind = computed<'fixed' | 'dimensional'>(() => (decay.value.kind === 'dimensional' ? 'dimensional' : 'fixed'));

const fixedValue = computed<number>(() => (decay.value.kind === 'fixed' ? decay.value.value : 0));
const base = computed<number>(() => (decay.value.kind === 'dimensional' ? decay.value.base : 0));
const size = computed<number>(() => (decay.value.kind === 'dimensional' ? decay.value.size : 0));

function setFixedValue(value: number | null): void {
  emit('update:modelValue', { kind: 'fixed', value: normalize(value) });
}

function setBase(value: number | null): void {
  emit('update:modelValue', {
    kind: 'dimensional',
    base: normalize(value),
    size: decay.value.kind === 'dimensional' ? decay.value.size : 0,
  });
}

function setSize(value: number | null): void {
  emit('update:modelValue', {
    kind: 'dimensional',
    base: decay.value.kind === 'dimensional' ? decay.value.base : 0,
    size: normalize(value),
  });
}

function normalize(value: number | null): number {
  return Number.isFinite(value) ? Math.trunc(value as number) : 0;
}

function setKind(next: unknown): void {
  const target = next === 'dimensional' ? 'dimensional' : 'fixed';
  if (target === kind.value) return;
  if (target === 'fixed') {
    emit('update:modelValue', { kind: 'fixed', value: 0 });

    return;
  }
  emit('update:modelValue', { kind: 'dimensional', base: 1, size: 0 });
}
</script>

<template>
  <div>
    <v-select
      :model-value="kind"
      :items="modeItems"
      :label="props.label"
      density="compact"
      hide-details
      @update:model-value="setKind"
    />

    <ClampedNumberField
      v-if="kind === 'fixed'"
      :model-value="fixedValue"
      class="mt-2"
      label="Значение"
      :min="0"
      :append-digits="false"
      density="compact"
      hide-details
      @update:model-value="setFixedValue"
    />

    <v-row v-else class="mt-2">
      <v-col cols="6">
        <ClampedNumberField
          :model-value="base"
          label="База"
          :min="0"
          :append-digits="false"
          density="compact"
          hide-details
          @update:model-value="setBase"
        />
      </v-col>
      <v-col cols="6">
        <ClampedNumberField
          :model-value="size"
          label="Размер"
          :append-digits="false"
          density="compact"
          hide-details
          @update:model-value="setSize"
        />
      </v-col>
    </v-row>
  </div>
</template>
