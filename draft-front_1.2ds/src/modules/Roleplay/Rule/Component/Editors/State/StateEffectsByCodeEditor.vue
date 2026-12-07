<script setup lang="ts">
import { ref } from 'vue';
import StateEffectsEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateEffectsEditor.vue';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';

interface EffectsGroup {
  code: string;
  effects: StateEffect[];
}

const props = defineProps<{
  modelValue: Record<string, StateEffect[]>;
  characteristicOptions: { title: string; value: string }[];
  checkOptions: { title: string; value: string }[];
  damageTypeOptions: { title: string; value: string }[];
  stateOptions: { title: string; value: string }[];
  senseOptions: { title: string; value: string }[];
  resourceOptions: { title: string; value: string }[];
  itemOptions: { title: string; value: string }[];
  keywordCodeOptions?: { title: string; value: string }[];
  characteristicFormulaOptions: { code: string; name: string }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: Record<string, StateEffect[]>];
}>();

const groups = ref<EffectsGroup[]>(
  Object.entries(props.modelValue ?? {}).map(([code, effects]) => ({ code, effects: [...effects] })),
);

function commit(): void {
  const catalog: Record<string, StateEffect[]> = {};
  for (const group of groups.value) {
    const code = group.code.trim();
    if (code === '') continue;
    catalog[code] = group.effects;
  }
  emit('update:modelValue', catalog);
}

function addGroup(): void {
  groups.value.push({ code: '', effects: [] });
}

function removeGroup(index: number): void {
  groups.value.splice(index, 1);
  commit();
}

function setCode(index: number, raw: unknown): void {
  const group = groups.value[index];
  if (!group) return;
  group.code = String(raw ?? '');
  commit();
}

function setEffects(index: number, effects: StateEffect[]): void {
  const group = groups.value[index];
  if (!group) return;
  group.effects = effects;
  commit();
}
</script>

<template>
  <div>
    <v-card v-for="(group, index) in groups" :key="index" variant="outlined" class="pa-2 mb-2">
      <div class="d-flex ga-2 align-center">
        <v-text-field
          :model-value="group.code"
          label="Код эффекта"
          density="compact"
          hide-details
          @update:model-value="(v) => setCode(index, v)"
        />
        <v-btn icon="mdi-delete" variant="text" size="small" @click="removeGroup(index)" />
      </div>
      <div class="mt-2">
        <StateEffectsEditor
          :model-value="group.effects"
          :characteristic-options="characteristicOptions"
          :check-options="checkOptions"
          :damage-type-options="damageTypeOptions"
          :state-options="stateOptions"
          :sense-options="senseOptions"
          :resource-options="resourceOptions"
          :item-options="itemOptions"
          :keyword-code-options="keywordCodeOptions"
          :characteristic-formula-options="characteristicFormulaOptions"
          @update:model-value="(v) => setEffects(index, v)"
        />
      </div>
    </v-card>
    <v-btn variant="text" color="primary" size="small" prepend-icon="mdi-plus" @click="addGroup"> Добавить код </v-btn>
  </div>
</template>
