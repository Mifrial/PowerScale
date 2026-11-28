<script setup lang="ts">
import { computed } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { BodyItemOverride, BodyPlanAssignment } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';

const props = defineProps<{
  spec: BodyPlanAssignment;
  rules: Rule[];
}>();

const emit = defineEmits<{
  'update:spec': [value: BodyPlanAssignment];
}>();

const INHERIT = '__inherit__';
const NONE = '__none__';

const planOptions = computed(() => [
  { title: 'Наследовать (по умолчанию — Гуманоид)', value: INHERIT },
  { title: 'Отключить шаблон', value: NONE },
  ...props.rules.filter((rule) => rule.type === 'body_plan').map((rule) => ({ title: rule.name, value: rule.code })),
]);

const selectedPlan = computed(() => {
  if (!('body_plan_code' in props.spec)) return INHERIT;

  return props.spec.body_plan_code ?? NONE;
});

const overrides = computed<BodyItemOverride[]>(() => props.spec.body_item_overrides ?? []);
const itemOptions = computed(() =>
  props.rules.filter((rule) => rule.type === 'item').map((rule) => ({ title: rule.name, value: rule.code })),
);

function selectPlan(value: string): void {
  const patch: BodyPlanAssignment = { body_item_overrides: listPatch(overrides.value) };
  if (value !== INHERIT) {
    patch.body_plan_code = value === NONE ? null : value;
  }

  emit('update:spec', patch);
}

function patchOverride(index: number, patch: Partial<BodyItemOverride>): void {
  emitOverrides(overrides.value.map((row, i) => (i === index ? { ...row, ...patch } : row)));
}

function removeOverride(index: number): void {
  emitOverrides(overrides.value.filter((_, i) => i !== index));
}

function addOverride(): void {
  emitOverrides([...overrides.value, { item_code: '', quantity: 1 }]);
}

function emitOverrides(list: BodyItemOverride[]): void {
  const patch: BodyPlanAssignment = { body_item_overrides: listPatch(list) };
  if ('body_plan_code' in props.spec) {
    patch.body_plan_code = props.spec.body_plan_code;
  }

  emit('update:spec', patch);
}

function listPatch(list: BodyItemOverride[]): BodyItemOverride[] | undefined {
  return list.length > 0 ? list.map((row) => ({ ...row })) : undefined;
}
</script>

<template>
  <div>
    <v-autocomplete
      :model-value="selectedPlan"
      :items="planOptions"
      item-title="title"
      item-value="value"
      label="Шаблон тела"
      density="compact"
      hide-details
      class="mb-2"
      @update:model-value="selectPlan($event ?? INHERIT)"
    />
    <div class="text-body-2 text-medium-emphasis mb-3">
      Без выбора действует «Гуманоид»: кожа 1, руки 2, ноги 2. «Отключить» убирает части тела полностью.
    </div>

    <div class="text-subtitle-2 mb-1">Отклонения</div>
    <div class="text-body-2 text-medium-emphasis mb-2">
      0 убирает часть тела, число заменяет количество. Отклонения вида наследуются расой.
    </div>
    <div v-for="(row, index) in overrides" :key="index" class="d-flex ga-2 align-center mb-1">
      <v-autocomplete
        :model-value="row.item_code"
        :items="itemOptions"
        item-title="title"
        item-value="value"
        label="Предмет"
        density="compact"
        hide-details
        class="flex-grow-1"
        @update:model-value="patchOverride(index, { item_code: $event ?? '' })"
      />
      <ClampedNumberField
        :model-value="row.quantity"
        :min="0"
        label="Количество"
        density="compact"
        hide-details
        style="max-width: 140px"
        @update:model-value="patchOverride(index, { quantity: $event ?? row.quantity })"
      />
      <v-btn icon size="small" color="error" variant="text" @click="removeOverride(index)">
        <v-icon>mdi-delete</v-icon>
      </v-btn>
    </div>
    <v-btn variant="text" color="primary" size="small" @click="addOverride">
      <v-icon start>mdi-plus</v-icon>
      Добавить отклонение
    </v-btn>
  </div>
</template>
