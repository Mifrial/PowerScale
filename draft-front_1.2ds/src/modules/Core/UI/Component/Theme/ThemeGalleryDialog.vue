<script setup lang="ts">
import { computed } from 'vue';
import { useThemePreview } from '@/modules/Core/UI/Composables/useThemePreview';
import ThemeComponentSamples from '@/modules/Core/UI/Component/Theme/ThemeComponentSamples.vue';
import ThemeTokenSwatches from '@/modules/Core/UI/Component/Theme/ThemeTokenSwatches.vue';

defineProps<{ modelValue: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();

const { activeRef, themes, applyTheme, palette } = useThemePreview();

const themeItems = computed(() => themes.value.map((theme) => ({ title: theme.title, value: theme.ref })));

function selectTheme(ref: string | null): void {
  if (ref) {
    applyTheme(ref);
  }
}

function close(): void {
  emit('update:modelValue', false);
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    fullscreen
    aria-labelledby="theme-gallery-title"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card class="theme-gallery">
      <v-toolbar density="comfortable">
        <v-toolbar-title id="theme-gallery-title">Галерея темы</v-toolbar-title>
        <v-btn icon variant="text" aria-label="Закрыть галерею" @click="close">
          <v-icon>mdi-close</v-icon>
        </v-btn>
      </v-toolbar>
      <v-divider />
      <v-card-text class="theme-gallery__content">
        <v-select
          :model-value="activeRef"
          :items="themeItems"
          label="Тема"
          density="comfortable"
          hide-details
          class="theme-gallery__select"
          @update:model-value="selectTheme"
        />
        <section class="theme-gallery__section">
          <h2 class="theme-gallery__title">Семантические токены</h2>
          <ThemeTokenSwatches v-if="palette" :palette="palette" />
        </section>
        <section class="theme-gallery__section">
          <h2 class="theme-gallery__title">Образцы компонентов</h2>
          <ThemeComponentSamples />
        </section>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.theme-gallery__content {
  display: flex;
  flex-direction: column;
  gap: 24px;
}
.theme-gallery__select {
  max-width: 320px;
}
.theme-gallery__section {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.theme-gallery__title {
  font-size: 1.1rem;
  font-weight: 600;
}
</style>
