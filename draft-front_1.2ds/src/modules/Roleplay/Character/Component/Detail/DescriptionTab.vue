<script setup lang="ts">
import { computed } from 'vue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';

const props = defineProps<{
  version: CharacterVersion;
}>();

/** Рост в сантиметрах: 1 ипари = 1,5 м. */
const heightLabel = computed(() => {
  const height = props.version.height;
  if (!height) return null;

  return `${Math.round(new DimensionalNumber(height).toNumber() * 150)} см`;
});
</script>

<template>
  <div class="description-tab d-flex flex-column ga-4">
    <v-card>
      <v-card-title>Краткое описание</v-card-title>
      <v-card-text class="text-body-1">{{ version.shortDescription ?? '—' }}</v-card-text>
    </v-card>

    <v-card>
      <v-card-title>Полное описание</v-card-title>
      <v-card-text class="text-body-1" style="white-space: pre-line">{{ version.fullDescription ?? '—' }}</v-card-text>
    </v-card>

    <v-card v-if="heightLabel">
      <v-card-title>Рост</v-card-title>
      <v-card-text class="text-body-1">{{ heightLabel }}</v-card-text>
    </v-card>
  </div>
</template>
