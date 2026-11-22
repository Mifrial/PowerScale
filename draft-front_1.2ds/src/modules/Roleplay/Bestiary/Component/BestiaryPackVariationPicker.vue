<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';

const BestiaryVariationCreateDialog = defineAsyncComponent(
  () => import('@/modules/Roleplay/Bestiary/Component/BestiaryVariationCreateDialog.vue'),
);

const props = defineProps<{
  packId: number;
  variations: BestiaryPackVariation[];
  canWrite: boolean;
  packActive?: boolean;
  createOpen: boolean;
}>();
const emit = defineEmits<{
  created: [variationId: number];
  'update:createOpen': [value: boolean];
}>();

const createOpen = computed({
  get: () => props.createOpen,
  set: (value: boolean) => emit('update:createOpen', value),
});

function onCreated(variationId: number): void {
  createOpen.value = false;
  emit('created', variationId);
}
</script>

<template>
  <v-card>
    <v-card-title>Вариации</v-card-title>
    <v-card-text>
      <v-alert v-if="packActive === false" type="warning" variant="tonal" class="mb-3"> Пак деактивирован </v-alert>
      <v-list>
        <v-list-item
          v-for="variation in variations"
          :key="variation.id"
          :title="`${variation.spaceName || variation.spaceCode} · ревизия ${variation.revision}`"
          :subtitle="variation.active ? 'Активна' : 'Деактивирована'"
        >
          <template #append>
            <v-btn
              v-if="canWrite"
              :icon="variation.active ? 'mdi-eye-off' : 'mdi-eye'"
              size="small"
              variant="text"
              @click="getBestiaryPackApi().setVariationActive(variation.id, !variation.active)"
            />
          </template>
        </v-list-item>
        <v-list-item v-if="variations.length === 0" title="Вариаций пока нет" />
      </v-list>
    </v-card-text>
    <BestiaryVariationCreateDialog
      v-if="createOpen"
      :pack-id="packId"
      :variations="variations"
      @close="createOpen = false"
      @created="onCreated"
    />
  </v-card>
</template>
