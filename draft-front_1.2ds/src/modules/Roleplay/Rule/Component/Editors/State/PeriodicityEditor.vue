<script setup lang="ts">
import { computed } from 'vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import type { StatePeriodicity, PeriodStep } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';
import { PERIOD_STEPS } from '@/modules/Roleplay/Rule/Constant/State/PERIOD_STEPS';

const props = withDefaults(
  defineProps<{
    modelValue: StatePeriodicity | undefined;
    /** Только шаг «ход»: для применения яда в бою. */
    turnOnly?: boolean;
  }>(),
  { turnOnly: false },
);

const emit = defineEmits<{
  'update:modelValue': [value: StatePeriodicity];
}>();

const literalValue = computed<number>(() =>
  props.modelValue?.kind === 'literal' ? props.modelValue.value : 1,
);

const literalStep = computed<PeriodStep>({
  get: () => (props.modelValue?.kind === 'literal' ? props.modelValue.step : 'turn'),
  set: (v) =>
    emit('update:modelValue', {
      kind: 'literal',
      value: props.modelValue?.kind === 'literal' ? props.modelValue.value : 1,
      step: v,
    }),
});

function setLiteralValue(value: number | null): void {
  const next = value === null ? 1 : Math.max(1, Math.trunc(value));
  emit('update:modelValue', {
    kind: 'literal',
    value: next,
    step: props.turnOnly ? 'turn' : props.modelValue?.kind === 'literal' ? props.modelValue.step : 'turn',
  });
}
</script>

<template>
  <v-row dense>
    <v-col :cols="turnOnly ? 12 : 5">
      <ClampedNumberField
        :model-value="literalValue"
        :label="turnOnly ? 'Интервал' : 'Периодичность'"
        :min="1"
        :append-digits="false"
        :suffix="turnOnly ? 'ходов' : undefined"
        density="compact"
        hide-details
        @update:model-value="setLiteralValue"
      />
    </v-col>
    <v-col v-if="!turnOnly" cols="7">
      <v-select v-model="literalStep" :items="PERIOD_STEPS" label="Шаг" density="compact" hide-details />
    </v-col>
  </v-row>
</template>
