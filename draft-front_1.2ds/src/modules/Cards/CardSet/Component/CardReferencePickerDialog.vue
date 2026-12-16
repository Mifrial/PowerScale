<script setup lang="ts">
import { ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import CardPreview from '@/modules/Cards/CardSet/Component/CardPreview.vue';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';

const props = withDefaults(
  defineProps<{
    modelValue: boolean;
    ruleset: string;
    manifest: RuleSetManifest;
    excludedIds?: number[];
    title?: string;
  }>(),
  { excludedIds: () => [], title: 'Выбрать карту' },
);

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  picked: [card: CardDefinition];
}>();

const cards = ref<CardDefinition[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const search = ref('');
let requestId = 0;

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const response = await getCardSetsApi().findCards({
      ruleset: props.ruleset,
      q: search.value.trim() === '' ? undefined : search.value.trim(),
      limit: CardDefinitionLimits.maxPageLimit,
      offset: 0,
    });
    if (current !== requestId) return;
    cards.value = response.items;
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить карты';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function isExcluded(card: CardDefinition): boolean {
  return props.excludedIds.includes(card.id);
}

function pick(card: CardDefinition): void {
  emit('picked', card);
  emit('update:modelValue', false);
}

function close(): void {
  emit('update:modelValue', false);
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    search.value = '';
    void load();
  },
);
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="900" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>{{ props.title }}</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <div class="d-flex ga-2">
          <v-text-field v-model="search" label="Поиск" density="compact" hide-details clearable @keyup.enter="load" />
          <v-btn variant="tonal" :loading="loading" @click="load">Найти</v-btn>
        </div>
        <v-alert v-if="error" type="error" density="compact">{{ error }}</v-alert>
        <v-progress-linear v-if="loading" indeterminate />
        <v-row>
          <v-col v-for="card in cards" :key="card.id" cols="12" sm="6" md="4">
            <div class="d-flex flex-column ga-2">
              <CardPreview :definition="card" :manifest="props.manifest" compact />
              <div class="text-caption">{{ card.name }}</div>
              <v-btn size="small" color="primary" variant="tonal" :disabled="isExcluded(card)" @click="pick(card)">
                {{ isExcluded(card) ? 'Уже выбрана' : 'Выбрать' }}
              </v-btn>
            </div>
          </v-col>
        </v-row>
        <div v-if="cards.length === 0 && !loading" class="text-center text-medium-emphasis pa-4">Карт не найдено</div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="close">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
