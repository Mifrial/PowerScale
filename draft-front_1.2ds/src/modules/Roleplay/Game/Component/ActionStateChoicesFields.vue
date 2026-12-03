<script setup lang="ts">
import type { ActionStateChoiceGroup } from '@/modules/Roleplay/Game/Service/ActionStateChoicesService';

const props = defineProps<{
  groups: ActionStateChoiceGroup[];
  modelValue: Record<string, Record<string, string[]>>;
  disabled?: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: Record<string, Record<string, string[]>>];
}>();

function selectedCodes(group: ActionStateChoiceGroup): string[] {
  return props.modelValue[group.stateCode]?.[group.parameterCode] ?? [];
}

function isChecked(group: ActionStateChoiceGroup, code: string): boolean {
  return selectedCodes(group).includes(code);
}

function hintOf(group: ActionStateChoiceGroup): string {
  if (group.maxChoices < 1) return 'Нет доступных эффектов';
  if (group.maxChoices === 1) return 'Выберите 1 код';

  return `Выберите от 1 до ${group.maxChoices} кодов`;
}

function isOptionDisabled(group: ActionStateChoiceGroup, code: string): boolean {
  if (props.disabled) return true;
  if (group.maxChoices < 1) return true;
  const chosen = selectedCodes(group);

  return !chosen.includes(code) && chosen.length >= group.maxChoices;
}

function toggle(group: ActionStateChoiceGroup, code: string, checked: boolean): void {
  const chosen = selectedCodes(group);
  const next = checked ? [...chosen, code] : chosen.filter((entry) => entry !== code);
  const limited = next.slice(0, Math.max(0, group.maxChoices));
  emit('update:modelValue', {
    ...props.modelValue,
    [group.stateCode]: {
      ...(props.modelValue[group.stateCode] ?? {}),
      [group.parameterCode]: limited,
    },
  });
}
</script>

<template>
  <div v-if="groups.length" class="action-state-choices">
    <div v-for="group in groups" :key="`${group.stateCode}:${group.parameterCode}`" class="mb-2">
      <div class="text-body-2 font-weight-medium">{{ group.stateName }}</div>
      <div class="text-caption text-medium-emphasis">{{ hintOf(group) }}</div>
      <v-checkbox
        v-for="option in group.options"
        :key="option.code"
        :model-value="isChecked(group, option.code)"
        :label="option.label"
        density="compact"
        hide-details
        :disabled="isOptionDisabled(group, option.code)"
        @update:model-value="(checked) => toggle(group, option.code, checked === true)"
      />
    </div>
  </div>
</template>
