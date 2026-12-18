<script setup lang="ts">
import { ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { CardPreview } from '@/modules/Cards/CardSet/init';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';

const props = defineProps<{
  modelValue: boolean;
  ruleset: string;
  manifest: RuleSetManifest;
  dark?: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  picked: [definition: CardDefinition];
}>();

const query = ref('');
const cards = ref<CardDefinition[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;
let requestId = 0;

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const page = await getCardSetsApi().findCards({
      ruleset: props.ruleset,
      q: query.value.trim() || undefined,
      limit: 50,
      offset: 0,
    });
    if (current !== requestId) return;
    cards.value = page.items;
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить карты';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function onSearch(value: string): void {
  query.value = value;
  if (timer !== null) clearTimeout(timer);
  timer = setTimeout(() => {
    void load();
  }, 300);
}

watch(
  () => props.modelValue,
  (open) => {
    if (open) void load();
  },
);
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="760" @update:model-value="emit('update:modelValue', $event)">
    <v-card :class="{ 'card-picker-dialog--dark': props.dark }">
      <v-card-title>Выбор карты</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-text-field :model-value="query" label="Поиск" density="compact" @update:model-value="onSearch" />
        <v-alert v-if="error" type="error" density="compact">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
          </template>
        </v-alert>
        <v-progress-linear v-if="loading" indeterminate />
        <div class="card-picker-grid">
          <div v-for="card in cards" :key="card.id" class="card-picker-item" @click="emit('picked', card)">
            <CardPreview :definition="card" :manifest="props.manifest" compact />
          </div>
        </div>
        <div v-if="cards.length === 0 && !loading" class="text-medium-emphasis">Карты не найдены</div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.card-picker-dialog--dark {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

.card-picker-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 8px;
  max-height: 60vh;
  overflow: auto;
}

.card-picker-item {
  cursor: pointer;
}
</style>
