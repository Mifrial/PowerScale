<script setup lang="ts">
import FormulaInput from '@/modules/Roleplay/Rule/Component/FormulaInput.vue';
import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';
import { ITEM_MODIFIER_DELTA_FORMULA_MODES } from '@/modules/Roleplay/Rule/Constant/Item/ITEM_MODIFIER_DELTA_FORMULA_MODES';

defineProps<{
  modelValue: Formula | null;
  characteristics: { code: string; name: string }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: Formula | null];
}>();
</script>

<template>
  <div class="delta-formula">
    <label class="delta-formula__label">Δ формула</label>
    <div class="delta-formula__row">
      <FormulaInput
        :model-value="modelValue"
        :characteristics="characteristics"
        :modes="ITEM_MODIFIER_DELTA_FORMULA_MODES"
        @update:model-value="(value) => emit('update:modelValue', value)"
      />
      <v-btn
        v-if="modelValue"
        icon
        size="small"
        variant="text"
        color="error"
        title="Очистить Δ формулу"
        @click="emit('update:modelValue', null)"
      >
        <v-icon>mdi-close</v-icon>
      </v-btn>
    </div>
  </div>
</template>

<style scoped>
.delta-formula {
  display: flex;
  flex: 1 1 320px;
  flex-direction: column;
  gap: 2px;
  min-width: 260px;
}

.delta-formula__label {
  font-size: 0.75rem;
  color: rgb(var(--v-theme-on-surface-variant));
}

.delta-formula__row {
  display: flex;
  gap: 4px;
  align-items: flex-start;
}
</style>
