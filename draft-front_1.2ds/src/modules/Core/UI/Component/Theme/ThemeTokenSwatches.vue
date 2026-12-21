<script setup lang="ts">
import { computed } from 'vue';
import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';
import { SEMANTIC_TOKENS } from '@/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS';

const props = defineProps<{ palette: ThemePalette }>();

const swatches = computed(() => SEMANTIC_TOKENS.map((token) => ({ token, color: props.palette[token] })));
</script>

<template>
  <div class="token-swatches" role="list" aria-label="Семантические токены">
    <div v-for="swatch in swatches" :key="swatch.token" class="token-swatch" role="listitem">
      <span class="token-swatch__chip" :style="{ backgroundColor: swatch.color }" aria-hidden="true" />
      <span class="token-swatch__name">{{ swatch.token }}</span>
      <span class="token-swatch__value">{{ swatch.color }}</span>
    </div>
  </div>
</template>

<style scoped>
.token-swatches {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 8px;
}
.token-swatch {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  padding: 6px 8px;
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
}
.token-swatch__chip {
  flex-shrink: 0;
  width: 24px;
  height: 24px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.token-swatch__name {
  font-family: monospace;
  font-size: 0.75rem;
}
.token-swatch__value {
  margin-left: auto;
  color: rgb(var(--v-theme-on-surface-variant));
  font-family: monospace;
  font-size: 0.7rem;
}
</style>
