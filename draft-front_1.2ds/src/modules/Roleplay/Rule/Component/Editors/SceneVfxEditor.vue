<script setup lang="ts">
import { ref, watch } from 'vue';
import type { SceneVfxSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SceneVfxSpec';
import { SCENE_VFX_EFFECTS } from '@/modules/Roleplay/Rule/Constant/Ability/SCENE_VFX_EFFECTS';
import { SCENE_VFX_TRIGGER_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Ability/SCENE_VFX_TRIGGER_OPTIONS';
import { SCENE_VFX_ANCHOR_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Ability/SCENE_VFX_ANCHOR_OPTIONS';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

/**
 * Визуальные эффекты способности.
 *
 * Редактор знает только справочник эффектов и три поля формы: какой эффект,
 * по какому событию и к какой точке. Размер и задержка — подсказки сцене,
 * а не рендер-скрипт правила.
 */
const props = defineProps<{
  modelValue: SceneVfxSpec[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: SceneVfxSpec[]];
}>();

const rows = ref<SceneVfxSpec[]>(props.modelValue.map((spec) => ({ ...spec })));

/** Число из поля ввода: пустое или нечисловое значение — поля нет. */
function finiteOrUndefined(value: unknown): number | undefined {
  const number = Number(value);

  return Number.isFinite(number) ? number : undefined;
}

function commit(): void {
  emit('update:modelValue', cloneData(rows.value));
}

function addEffect(): void {
  rows.value.push({ effect_id: SCENE_VFX_EFFECTS[0].id, on: 'cast', anchor: 'target' });
  commit();
}

function removeEffect(index: number): void {
  rows.value.splice(index, 1);
  commit();
}

function patchEffect(index: number, value: unknown): void {
  const row = rows.value[index];
  if (!row) return;
  row.effect_id = String(value ?? '');
  commit();
}

function patchTrigger(index: number, value: unknown): void {
  const row = rows.value[index];
  if (!row) return;
  row.on = value === 'hit' ? 'hit' : 'cast';
  commit();
}

function patchAnchor(index: number, value: unknown): void {
  const row = rows.value[index];
  if (!row) return;
  row.anchor = value === 'targets' || value === 'caster' || value === 'area' ? value : 'target';
  commit();
}

function patchScale(index: number, value: unknown): void {
  const row = rows.value[index];
  if (!row) return;
  const scale = finiteOrUndefined(value);
  if (scale === undefined) delete row.scale;
  else row.scale = scale;
  commit();
}

function patchDelay(index: number, value: unknown): void {
  const row = rows.value[index];
  if (!row) return;
  const delay = finiteOrUndefined(value);
  if (delay === undefined) delete row.delay;
  else row.delay = delay;
  commit();
}

watch(
  () => props.modelValue,
  (value) => {
    if (JSON.stringify(value) !== JSON.stringify(rows.value)) {
      rows.value = value.map((spec) => ({ ...spec }));
    }
  },
  { deep: true },
);
</script>

<template>
  <div>
    <div v-if="rows.length === 0" class="text-body-2 text-medium-emphasis mb-2">
      Эффектов сцены нет — способность ничего не рисует на карте.
    </div>
    <div class="text-caption text-medium-emphasis mb-2">
      «Сотворение» играет по цели каста, «Попадание» — по цели удара или каждой новой цели прыжка цепи, «Взрыв
      отклонения» — волной от кастера.
    </div>

    <v-card v-for="(row, index) in rows" :key="index" variant="outlined" class="pa-2 mb-2">
      <div class="d-flex align-center ga-2 mb-2">
        <span class="text-body-2 flex-grow-1">Эффект {{ index + 1 }}</span>
        <v-btn icon="mdi-delete" variant="text" size="small" @click="removeEffect(index)" />
      </div>

      <v-row dense>
        <v-col cols="12" md="6">
          <v-select
            :model-value="row.effect_id"
            :items="SCENE_VFX_EFFECTS"
            item-title="title"
            item-value="id"
            label="Эффект"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="(value) => patchEffect(index, value)"
          />
        </v-col>
        <v-col cols="6" md="3">
          <v-select
            :model-value="row.on"
            :items="SCENE_VFX_TRIGGER_OPTIONS"
            item-title="title"
            item-value="value"
            label="Событие"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="(value) => patchTrigger(index, value)"
          />
        </v-col>
        <v-col cols="6" md="3">
          <v-select
            :model-value="row.anchor"
            :items="SCENE_VFX_ANCHOR_OPTIONS"
            item-title="title"
            item-value="value"
            label="Точка"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="(value) => patchAnchor(index, value)"
          />
        </v-col>
        <v-col cols="6" md="3">
          <v-text-field
            :model-value="row.scale ?? ''"
            label="Размер"
            hint="Множитель; пусто — как у эффекта"
            type="number"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="(value) => patchScale(index, value)"
          />
        </v-col>
        <v-col cols="6" md="3">
          <v-text-field
            :model-value="row.delay ?? ''"
            label="Задержка, с"
            type="number"
            density="compact"
            variant="outlined"
            hide-details
            @update:model-value="(value) => patchDelay(index, value)"
          />
        </v-col>
      </v-row>
    </v-card>

    <v-btn variant="tonal" size="small" prepend-icon="mdi-auto-fix" @click="addEffect">Добавить эффект</v-btn>
  </div>
</template>
