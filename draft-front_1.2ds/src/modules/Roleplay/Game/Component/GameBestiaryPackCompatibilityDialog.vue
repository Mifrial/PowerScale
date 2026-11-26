<script setup lang="ts">
import { ref, watch } from 'vue';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import type { BestiaryPackCompatibility } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibility';
import type { BestiaryPackCompatibilityCreature } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibilityCreature';

const props = defineProps<{
  open: boolean;
  gameId: number;
  variationId: number | null;
  mode?: 'attach' | 'spawn';
}>();

const emit = defineEmits<{ close: [] }>();

const report = ref<BestiaryPackCompatibility | null>(null);
const error = ref<string | null>(null);
const loading = ref(false);

watch(
  () => [props.open, props.variationId],
  ([open, variationId]) => {
    if (open && variationId !== null) void load(variationId as number);
  },
  { immediate: true },
);

async function load(variationId: number): Promise<void> {
  report.value = null;
  error.value = null;
  loading.value = true;
  try {
    report.value = await getGameApi().checkBestiaryPackCompatibility(props.gameId, variationId);
  } catch (exception) {
    error.value =
      exception instanceof GameApiError || exception instanceof Error
        ? exception.message
        : 'Не удалось получить отчёт совместимости';
  } finally {
    loading.value = false;
  }
}

function lines(item: BestiaryPackCompatibilityCreature): string[] {
  return [...item.changes, ...item.problems, ...(item.warning ? [item.warning] : [])];
}
</script>

<template>
  <v-dialog :model-value="open" max-width="760" @update:model-value="emit('close')">
    <v-card>
      <v-card-title>{{ mode === 'spawn' ? 'Изменения при спавне' : 'Совместимость вариации' }}</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
        <div v-if="loading" class="d-flex justify-center pa-4">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>
        <template v-if="report">
          <div class="text-body-2 mb-2">
            Вариация: {{ report.variationSpaceCode }} r{{ report.variationRevision }} · игра:
            {{ report.gameSpaceCode }} r{{ report.gameRevision }} · совпадение правил {{ report.matchPercent }}%
          </div>
          <v-alert v-if="mode === 'spawn'" type="warning" variant="tonal" density="compact" class="mb-3">
            В целевой ревизии нет некоторых элементов. В созданном экземпляре их не будет; шаблон и уже заспавненные NPC
            не изменятся.
          </v-alert>
          <div class="text-subtitle-2">
            Существа: всего {{ report.total }}, изменится {{ report.changed }}, конфликтов {{ report.conflicted }}
          </div>
          <v-list v-if="report.items.length > 0" density="compact" lines="two">
            <v-list-item v-for="item in report.items" :key="item.creatureId">
              <v-list-item-title>{{ item.creatureName }} · {{ item.status }}</v-list-item-title>
              <v-list-item-subtitle>
                <div v-for="(line, index) in lines(item)" :key="index">{{ line }}</div>
              </v-list-item-subtitle>
            </v-list-item>
          </v-list>
          <div v-if="report.truncated" class="text-caption text-medium-emphasis">Показаны первые 50 существ</div>
          <template v-if="report.ruleItems.length > 0">
            <div class="text-subtitle-2 mt-3">Отличия правил</div>
            <v-list density="compact" lines="two">
              <v-list-item v-for="rule in report.ruleItems" :key="rule.code">
                <v-list-item-title>{{ rule.name }} · {{ rule.status }}</v-list-item-title>
                <v-list-item-subtitle>{{ rule.sourceName }} → {{ rule.targetName }}</v-list-item-subtitle>
              </v-list-item>
            </v-list>
          </template>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
