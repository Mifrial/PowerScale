<script setup lang="ts">
import { ref } from 'vue';
import StateTicksEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateTicksEditor.vue';
import type { StateParameter } from '@/modules/Roleplay/Rule/Dto/State/StateParameter';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import type { ParameterValueKind } from '@/modules/Roleplay/Rule/Enum/Ability/ParameterValueKind';

interface TicksGroup {
  code: string;
  ticks: StateTickEffect[];
}

const props = defineProps<{
  modelValue: Record<string, StateTickEffect[]>;
  stateOptions: { title: string; value: string }[];
  checkOptions: { title: string; value: string }[];
  damageTypeOptions: { title: string; value: string }[];
  stateParameters: StateParameter[];
  characteristics: { code: string; name: string }[];
  abilities?: { code: string; name: string }[];
  parameters?: { code: string; label: string; kind: ParameterValueKind }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: Record<string, StateTickEffect[]>];
}>();

const groups = ref<TicksGroup[]>(
  Object.entries(props.modelValue ?? {}).map(([code, ticks]) => ({ code, ticks: [...ticks] })),
);

function commit(): void {
  const catalog: Record<string, StateTickEffect[]> = {};
  for (const group of groups.value) {
    const code = group.code.trim();
    if (code === '') continue;
    catalog[code] = group.ticks;
  }
  emit('update:modelValue', catalog);
}

function addGroup(): void {
  groups.value.push({ code: '', ticks: [] });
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

function setTicks(index: number, ticks: StateTickEffect[]): void {
  const group = groups.value[index];
  if (!group) return;
  group.ticks = ticks;
  commit();
}
</script>

<template>
  <div>
    <v-card v-for="(group, index) in groups" :key="index" variant="outlined" class="pa-2 mb-2">
      <div class="d-flex ga-2 align-center">
        <v-text-field
          :model-value="group.code"
          label="Код выбора"
          density="compact"
          hide-details
          @update:model-value="(v) => setCode(index, v)"
        />
        <v-btn icon="mdi-delete" variant="text" size="small" @click="removeGroup(index)" />
      </div>
      <div class="mt-2">
        <StateTicksEditor
          :model-value="group.ticks"
          :state-options="stateOptions"
          :check-options="checkOptions"
          :damage-type-options="damageTypeOptions"
          :state-parameters="stateParameters"
          :characteristics="characteristics"
          :abilities="abilities"
          :parameters="parameters"
          :allowed-types="['state_remove']"
          @update:model-value="(v) => setTicks(index, v)"
        />
      </div>
    </v-card>
    <v-btn variant="text" color="primary" size="small" prepend-icon="mdi-plus" @click="addGroup"> Добавить код </v-btn>
  </div>
</template>
