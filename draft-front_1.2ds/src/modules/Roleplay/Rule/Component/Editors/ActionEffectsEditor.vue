<script setup lang="ts">
import { ref, watch } from 'vue';
import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';
import type { ActionEffectDraft } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffectDraft';
import { actionEffectLabelService } from '@/modules/Roleplay/Rule/Service/Instance/actionEffectLabelService';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const props = defineProps<{
  modelValue: ActionEffect[];
  states: { code: string; name: string }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: ActionEffect[]];
}>();

function mapRows(map: Record<string, string> | undefined): { key: string; value: string }[] {
  return Object.entries(map ?? {}).map(([key, value]) => ({ key, value }));
}

function toDraft(effect: ActionEffect): ActionEffectDraft {
  if (effect.type !== 'apply_state') return { effect, parameterRows: [], choiceRows: [] };

  return {
    effect,
    parameterRows: mapRows(effect.parameter_map),
    choiceRows: mapRows(effect.choices),
  };
}

function mapFromRows(rows: { key: string; value: string }[]): Record<string, string> {
  const map: Record<string, string> = {};
  for (const row of rows) {
    if (row.key.trim() === '' && row.value.trim() === '') continue;
    map[row.key] = row.value;
  }

  return map;
}

function toEffect(draft: ActionEffectDraft): ActionEffect {
  if (draft.effect.type !== 'apply_state') return draft.effect;
  const next = { ...draft.effect };
  const parameters = mapFromRows(draft.parameterRows);
  if (Object.keys(parameters).length > 0) next.parameter_map = parameters;
  else delete next.parameter_map;
  const choices = mapFromRows(draft.choiceRows);
  if (Object.keys(choices).length > 0) next.choices = choices;
  else delete next.choices;

  return next;
}

function toEffects(drafts: ActionEffectDraft[]): ActionEffect[] {
  return drafts.map(toEffect);
}

const drafts = ref<ActionEffectDraft[]>(props.modelValue.map(toDraft));

function commit(): void {
  emit('update:modelValue', cloneData(toEffects(drafts.value)));
}

function effectLabel(draft: ActionEffectDraft): string {
  return actionEffectLabelService.describe(toEffect(draft));
}

function addEffect(): void {
  drafts.value.push(toDraft({ type: 'apply_state', state_code: '' }));
  commit();
}

function removeEffect(index: number): void {
  drafts.value.splice(index, 1);
  commit();
}

function patchStateCode(index: number, value: unknown): void {
  const draft = drafts.value[index];
  if (!draft || draft.effect.type !== 'apply_state') return;
  draft.effect = { ...draft.effect, state_code: String(value ?? '') };
  commit();
}

function rowsOf(draft: ActionEffectDraft, field: 'parameterRows' | 'choiceRows'): { key: string; value: string }[] {
  return draft[field];
}

function addRow(index: number, field: 'parameterRows' | 'choiceRows'): void {
  const draft = drafts.value[index];
  if (!draft) return;
  rowsOf(draft, field).push({ key: '', value: '' });
  commit();
}

function removeRow(index: number, field: 'parameterRows' | 'choiceRows', rowIndex: number): void {
  const draft = drafts.value[index];
  if (!draft) return;
  rowsOf(draft, field).splice(rowIndex, 1);
  commit();
}

function setRow(
  index: number,
  field: 'parameterRows' | 'choiceRows',
  rowIndex: number,
  part: 'key' | 'value',
  value: unknown,
): void {
  const draft = drafts.value[index];
  if (!draft) return;
  const row = rowsOf(draft, field)[rowIndex];
  if (!row) return;
  row[part] = String(value ?? '');
  commit();
}

watch(
  () => props.modelValue,
  (value) => {
    if (JSON.stringify(value) !== JSON.stringify(toEffects(drafts.value))) {
      drafts.value = value.map(toDraft);
    }
  },
  { deep: true },
);
</script>

<template>
  <div>
    <div v-if="drafts.length === 0" class="text-body-2 text-medium-emphasis mb-2">
      Эффектов действия нет — по завершении ничего не применяется.
    </div>
    <v-card v-for="(draft, index) in drafts" :key="index" variant="outlined" class="pa-2 mb-2">
      <div class="d-flex align-center ga-2 mb-2">
        <span class="text-body-2 flex-grow-1">{{ effectLabel(draft) }}</span>
        <v-btn icon="mdi-delete" variant="text" size="small" @click="removeEffect(index)" />
      </div>

      <template v-if="draft.effect.type === 'apply_state'">
        <v-autocomplete
          :model-value="draft.effect.state_code"
          :items="states"
          item-title="name"
          item-value="code"
          label="Состояние"
          density="compact"
          hide-details
          clearable
          class="mb-2"
          @update:model-value="patchStateCode(index, $event)"
        />

        <div class="text-caption text-medium-emphasis mb-1">Параметр состояния → параметр способности</div>
        <div
          v-for="(row, rowIndex) in rowsOf(draft, 'parameterRows')"
          :key="`p-${rowIndex}`"
          class="d-flex ga-2 align-center mb-1"
        >
          <v-text-field
            :model-value="row.key"
            label="Параметр состояния"
            density="compact"
            hide-details
            class="flex-grow-1"
            @update:model-value="setRow(index, 'parameterRows', rowIndex, 'key', $event)"
          />
          <v-text-field
            :model-value="row.value"
            label="Параметр способности"
            density="compact"
            hide-details
            class="flex-grow-1"
            @update:model-value="setRow(index, 'parameterRows', rowIndex, 'value', $event)"
          />
          <v-btn icon="mdi-delete" variant="text" size="small" @click="removeRow(index, 'parameterRows', rowIndex)" />
        </div>
        <v-btn variant="text" size="small" class="mb-2" @click="addRow(index, 'parameterRows')">
          Добавить параметр
        </v-btn>

        <div class="text-caption text-medium-emphasis mb-1">Параметр-список → параметр-потолок</div>
        <div
          v-for="(row, rowIndex) in rowsOf(draft, 'choiceRows')"
          :key="`c-${rowIndex}`"
          class="d-flex ga-2 align-center mb-1"
        >
          <v-text-field
            :model-value="row.key"
            label="Параметр-список"
            density="compact"
            hide-details
            class="flex-grow-1"
            @update:model-value="setRow(index, 'choiceRows', rowIndex, 'key', $event)"
          />
          <v-text-field
            :model-value="row.value"
            label="Параметр-потолок"
            density="compact"
            hide-details
            class="flex-grow-1"
            @update:model-value="setRow(index, 'choiceRows', rowIndex, 'value', $event)"
          />
          <v-btn icon="mdi-delete" variant="text" size="small" @click="removeRow(index, 'choiceRows', rowIndex)" />
        </div>
        <v-btn variant="text" size="small" @click="addRow(index, 'choiceRows')">Добавить выбор</v-btn>
      </template>
      <div v-else class="text-caption text-medium-emphasis">
        Редактируется только эффект apply_state; остальные эффекты пришли из спеки.
      </div>
    </v-card>

    <v-btn variant="text" color="primary" size="small" prepend-icon="mdi-plus" @click="addEffect">
      Добавить apply_state
    </v-btn>
  </div>
</template>
