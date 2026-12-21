<script setup lang="ts">
import { computed } from 'vue';
import ThemeColorField from '@/modules/Core/UI/Component/Theme/ThemeColorField.vue';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

const props = withDefaults(
  defineProps<{
    seeds: ThemeSeeds;
    derivedSecondary: string;
    derivedTint: string;
    disabled?: boolean;
  }>(),
  { disabled: false },
);

const emit = defineEmits<{ 'update:seeds': [seeds: ThemeSeeds] }>();

const isSecondaryAuto = computed(() => props.seeds.secondary === undefined);
const isTintAuto = computed(() => props.seeds.tint === undefined);

function setMode(value: unknown): void {
  if (value !== 'light' && value !== 'dark') {
    return;
  }
  emit('update:seeds', { ...props.seeds, mode: value });
}

function setColor(field: 'primary' | 'surface' | 'secondary' | 'tint', value: string | undefined): void {
  const next: ThemeSeeds = { ...props.seeds };
  if (value === undefined) {
    if (field === 'secondary' || field === 'tint') {
      delete next[field];
    }
  } else {
    next[field] = value;
  }
  emit('update:seeds', next);
}
</script>

<template>
  <div class="seed-form">
    <fieldset class="seed-form__mode" :disabled="disabled">
      <legend class="seed-form__legend">Режим</legend>
      <v-radio-group :model-value="seeds.mode" :disabled="disabled" inline hide-details @update:model-value="setMode">
        <v-radio value="light" label="Светлая" />
        <v-radio value="dark" label="Тёмная" />
      </v-radio-group>
    </fieldset>

    <ThemeColorField
      id="seed-surface"
      label="Фон и поверхности"
      hint="панели, диалоги, карточки"
      :model-value="seeds.surface"
      :disabled="disabled"
      @update:model-value="(value) => setColor('surface', value)"
    />
    <ThemeColorField
      id="seed-primary"
      label="Основной цвет"
      :model-value="seeds.primary"
      :disabled="disabled"
      @update:model-value="(value) => setColor('primary', value)"
    />
    <ThemeColorField
      id="seed-secondary"
      label="Дополнительный цвет"
      hint="необязательно"
      :model-value="seeds.secondary"
      :is-auto="isSecondaryAuto"
      :derived-color="derivedSecondary"
      :disabled="disabled"
      @update:model-value="(value) => setColor('secondary', value)"
    />
    <ThemeColorField
      id="seed-tint"
      label="Оттенок фона страницы"
      hint="фон выводится автоматически из поверхности"
      :model-value="seeds.tint"
      :is-auto="isTintAuto"
      :derived-color="derivedTint"
      :disabled="disabled"
      @update:model-value="(value) => setColor('tint', value)"
    />
  </div>
</template>

<style scoped>
.seed-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.seed-form__mode {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 0;
  padding: 0;
  border: none;
}
.seed-form__legend {
  padding: 0;
  font-weight: 600;
}
</style>
