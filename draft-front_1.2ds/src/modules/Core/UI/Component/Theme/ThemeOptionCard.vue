<script setup lang="ts">
import { computed } from 'vue';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';

const props = defineProps<{
  theme: AppTheme;
  selected: boolean;
  disabled?: boolean;
}>();

const emit = defineEmits<{
  select: [ref: string];
}>();

const isDisabled = computed(() => props.disabled === true);
const modeLabel = computed(() => (props.theme.seeds.mode === 'dark' ? 'тёмная' : 'светлая'));
const accessibleName = computed(() => `Тема ${props.theme.title}, ${modeLabel.value}`);
const swatches = computed(() => {
  const seeds = props.theme.seeds;
  const items = [
    { label: 'Основной цвет', color: seeds.primary },
    { label: 'Поверхность', color: seeds.surface },
  ];
  if (seeds.secondary) {
    items.push({ label: 'Дополнительный цвет', color: seeds.secondary });
  }
  if (seeds.tint) {
    items.push({ label: 'Оттенок', color: seeds.tint });
  }

  return items;
});
</script>

<template>
  <button
    type="button"
    class="theme-option"
    :class="{ 'theme-option--selected': selected }"
    :aria-pressed="selected"
    :aria-label="accessibleName"
    :disabled="isDisabled"
    :aria-disabled="isDisabled ? 'true' : undefined"
    @click="!isDisabled && emit('select', theme.ref)"
  >
    <span class="theme-option__head">
      <span class="theme-option__title">{{ theme.title }}</span>
      <span class="theme-option__mode">{{ modeLabel }}</span>
    </span>
    <span class="theme-option__swatches" aria-hidden="true">
      <span
        v-for="swatch in swatches"
        :key="swatch.label"
        class="theme-option__swatch"
        :style="{ backgroundColor: swatch.color }"
        :title="swatch.label"
      />
    </span>
    <span class="theme-option__state">
      <template v-if="selected">
        <v-icon size="16" aria-hidden="true">mdi-check-circle</v-icon>
        Выбрана
      </template>
    </span>
  </button>
</template>

<style scoped>
.theme-option {
  display: flex;
  flex-direction: column;
  gap: 8px;
  width: 100%;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-border));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-on-surface));
  text-align: left;
  cursor: pointer;
}
.theme-option:hover {
  border-color: rgb(var(--v-theme-border-strong));
}
.theme-option:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}
.theme-option:disabled:hover {
  border-color: rgb(var(--v-theme-border));
}
.theme-option--selected {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: inset 0 0 0 1px rgb(var(--v-theme-primary));
}
.theme-option__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
}
.theme-option__title {
  font-weight: 600;
}
.theme-option__mode {
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.75rem;
}
.theme-option__swatches {
  display: flex;
  gap: 4px;
}
.theme-option__swatch {
  width: 100%;
  height: 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.theme-option__state {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 18px;
  color: rgb(var(--v-theme-primary));
  font-size: 0.75rem;
}
</style>
