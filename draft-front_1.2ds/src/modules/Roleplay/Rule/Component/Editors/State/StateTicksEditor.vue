<script setup lang="ts">
import { computed } from 'vue';
import StateTickEffectEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateTickEffectEditor.vue';
import type { StateParameter } from '@/modules/Roleplay/Rule/Dto/State/StateParameter';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import type { ParameterValueKind } from '@/modules/Roleplay/Rule/Enum/Ability/ParameterValueKind';

const props = defineProps<{
  modelValue: StateTickEffect[];
  stateOptions: { title: string; value: string }[];
  checkOptions: { title: string; value: string }[];
  damageTypeOptions: { title: string; value: string }[];
  stateParameters: StateParameter[];
  characteristics: { code: string; name: string }[];
  abilities?: { code: string; name: string }[];
  parameters?: { code: string; label: string; kind: ParameterValueKind }[];
  /** Разрешённые типы: пусто — все. */
  allowedTypes?: string[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: StateTickEffect[]];
}>();

const ticks = computed(() => props.modelValue ?? []);

const allTypeOptions = [
  { title: 'Добавить состояние', value: 'state_add' },
  { title: 'Снять состояние', value: 'state_remove' },
  { title: 'Поднять состояние', value: 'state_raise' },
  { title: 'Шаг значения', value: 'state_value_step' },
  { title: 'Проверка параметра', value: 'parameter_check' },
  { title: 'Проверка состояния', value: 'state_check' },
  { title: 'Периодический урон', value: 'damage_over_time' },
];

const typeOptions = computed(() =>
  props.allowedTypes?.length
    ? allTypeOptions.filter((option) => props.allowedTypes?.includes(option.value))
    : allTypeOptions,
);

function replace(next: StateTickEffect[]): void {
  emit('update:modelValue', next);
}

function patchAt(index: number, tick: StateTickEffect): void {
  replace(ticks.value.map((item, itemIndex) => (itemIndex === index ? tick : item)));
}

function removeTick(index: number): void {
  replace(ticks.value.filter((_, itemIndex) => itemIndex !== index));
}

function move(index: number, delta: number): void {
  const target = index + delta;
  if (target < 0 || target >= ticks.value.length) return;
  const next = [...ticks.value];
  const [item] = next.splice(index, 1);
  if (!item) return;
  next.splice(target, 0, item);
  replace(next);
}

function addTick(type: string): void {
  replace([...ticks.value, createTick(type)]);
}

function createTick(type: string): StateTickEffect {
  if (type === 'state_remove') {
    return { type: 'state_remove', target_state_code: '', amount: { type: 'fixed', value: 1 } };
  }
  if (type === 'state_raise') return { type: 'state_raise', target_state_code: '', every: 1 };
  if (type === 'state_value_step') {
    return { type: 'state_value_step', field: 'value', amount: { type: 'fixed', value: -1 } };
  }
  if (type === 'parameter_check') {
    return {
      type: 'parameter_check',
      check_code: '',
      parameter: '',
      on_success: 'add_rating',
      clamp_max: 'value',
    };
  }
  if (type === 'state_check') {
    return {
      type: 'state_check',
      check_code: '',
      target_state_code: '',
      at_least: 1,
      step: 1,
      difficulty: { kind: 'exponential', base: 2 },
      write: 'failure',
    };
  }
  if (type === 'damage_over_time') return { type: 'damage_over_time', damage: { kind: 'value' } };

  return { type: 'state_add', target_state_code: '', amount: { type: 'fixed', value: 1 } };
}

function tickTitle(tick: StateTickEffect): string {
  if (tick.type === 'state_add') return 'Добавить состояние';
  if (tick.type === 'state_remove') return 'Снять состояние';
  if (tick.type === 'state_raise') return 'Поднять состояние';
  if (tick.type === 'state_value_step') return 'Шаг значения';
  if (tick.type === 'parameter_check') return 'Проверка параметра';
  if (tick.type === 'state_check') return 'Проверка состояния';

  return 'Периодический урон';
}
</script>

<template>
  <div>
    <v-card v-for="(tick, index) in ticks" :key="index" variant="outlined" class="pa-2 mb-2">
      <div class="d-flex align-center ga-1 mb-2">
        <span class="text-body-2 font-weight-medium">{{ tickTitle(tick) }}</span>
        <v-spacer />
        <v-btn icon="mdi-arrow-up" variant="text" size="x-small" :disabled="index === 0" @click="move(index, -1)" />
        <v-btn
          icon="mdi-arrow-down"
          variant="text"
          size="x-small"
          :disabled="index === ticks.length - 1"
          @click="move(index, 1)"
        />
        <v-btn icon="mdi-delete" variant="text" size="x-small" @click="removeTick(index)" />
      </div>
      <StateTickEffectEditor
        :model-value="tick"
        :state-options="stateOptions"
        :check-options="checkOptions"
        :damage-type-options="damageTypeOptions"
        :state-parameters="stateParameters"
        :characteristics="characteristics"
        :abilities="abilities"
        :parameters="parameters"
        @update:model-value="patchAt(index, $event)"
      />
    </v-card>
    <v-menu>
      <template #activator="{ props: menuProps }">
        <v-btn v-bind="menuProps" variant="text" color="primary" size="small" prepend-icon="mdi-plus">
          Добавить тик
        </v-btn>
      </template>
      <v-list density="compact">
        <v-list-item
          v-for="option in typeOptions"
          :key="option.value"
          :title="option.title"
          @click="addTick(option.value)"
        />
      </v-list>
    </v-menu>
  </div>
</template>
