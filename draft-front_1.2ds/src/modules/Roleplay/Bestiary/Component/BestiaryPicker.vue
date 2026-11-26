<script setup lang="ts">
import { defineAsyncComponent, ref, watch } from 'vue';
import BestiaryPackCreatureTree from '@/modules/Roleplay/Bestiary/Component/BestiaryPackCreatureTree.vue';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import type { PackPickerCreature } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';
import { pickerSpawnData } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';

/** Динамический импорт: Bestiary не импортирует Component игры статически. */
const GameBestiaryPackCompatibilityDialog = defineAsyncComponent(
  () => import('@/modules/Roleplay/Game/Component/GameBestiaryPackCompatibilityDialog.vue'),
);

const props = defineProps<{
  gameId: number;
  /** Game передаёт собственный транспорт: Bestiary не импортирует GameApi. */
  spawnCreature: (data: SpawnBestiaryData) => Promise<SpawnBestiaryResult>;
  /** Подключённые к игре вариации; каждая становится папкой верхнего уровня. */
  packs: BestiaryPackPickerSource[];
}>();

const emit = defineEmits<{
  close: [];
  spawned: [result: SpawnBestiaryResult];
  spawnError: [error: { code: string; message: string; details?: unknown }];
}>();

const selected = ref<PackPickerCreature | null>(null);
const count = ref(3);
const namesText = ref('');
const isSpawning = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const pendingLoss = ref<{ code: string; message: string; details?: unknown } | null>(null);
const pendingSpawnData = ref<SpawnBestiaryData | null>(null);
const reportOpen = ref(false);

watch(
  () => props.packs,
  () => {
    selected.value = null;
  },
  { deep: true },
);

async function spawn(): Promise<void> {
  if (selected.value === null || isSpawning.value) return;
  const data = pickerSpawnData(
    selected.value.creatureId,
    count.value,
    namesText.value,
    crypto.randomUUID(),
    selected.value.variationId,
  );
  errorMessage.value = '';
  successMessage.value = '';
  isSpawning.value = true;
  try {
    const result = await props.spawnCreature(data);
    if (result.migration?.changes.length) {
      successMessage.value = 'Существо переведено на ревизию игры: ' + result.migration.changes.join('; ');
    }
    emit('spawned', result);
    if (!successMessage.value) emit('close');
  } catch (error: unknown) {
    handleSpawnError(error, data);
  } finally {
    isSpawning.value = false;
  }
}

function handleSpawnError(error: unknown, data: SpawnBestiaryData): void {
  const code =
    error && typeof error === 'object' && 'code' in error && typeof error.code === 'string' ? error.code : 'INTERNAL';
  const message = error instanceof Error ? error.message : 'Не удалось заспавнить существо';
  const details = error && typeof error === 'object' && 'details' in error ? error.details : undefined;
  if (code === 'GAME_BESTIARY_MIGRATION_CONFLICT') {
    pendingLoss.value = { code, message, details };
    pendingSpawnData.value = data;

    return;
  }
  errorMessage.value = message;
  emit('spawnError', { code, message, details });
}

async function confirmLoss(): Promise<void> {
  if (pendingSpawnData.value === null || isSpawning.value) return;
  const data = { ...pendingSpawnData.value, acknowledgeLoss: true };
  pendingLoss.value = null;
  pendingSpawnData.value = null;
  errorMessage.value = '';
  isSpawning.value = true;
  try {
    const result = await props.spawnCreature(data);
    successMessage.value = 'Существо переведено на ревизию игры без отсутствующих элементов';
    emit('spawned', result);
  } catch (error: unknown) {
    errorMessage.value = error instanceof Error ? error.message : 'Не удалось заспавнить существо';
  } finally {
    isSpawning.value = false;
  }
}

function cancelLoss(): void {
  pendingLoss.value = null;
  pendingSpawnData.value = null;
}
</script>

<template>
  <v-card title="Выбрать существо">
    <v-card-text>
      <v-alert v-if="errorMessage" type="error" density="compact" class="mb-2">{{ errorMessage }}</v-alert>
      <v-alert v-if="successMessage" type="success" density="compact" class="mb-2">{{ successMessage }}</v-alert>

      <div v-if="packs.length === 0" class="text-body-2 text-medium-emphasis text-center pa-4">
        Подключите набор существ в настройках игры, чтобы выбирать существ
      </div>
      <BestiaryPackCreatureTree v-else :sources="packs" :selected="selected" @select="selected = $event" />

      <template v-if="packs.length > 0">
        <div class="d-flex align-center ga-2 mt-3">
          <v-text-field v-model.number="count" label="Число" type="number" density="compact" style="max-width: 120px" />
          <span class="text-caption text-medium-emphasis">или задайте имена по строкам</span>
        </div>
        <v-textarea v-model="namesText" label="Имена (по одному на строку)" rows="3" density="compact" />
      </template>
    </v-card-text>
    <v-card-actions>
      <v-spacer />
      <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
      <v-btn color="primary" :disabled="selected === null" :loading="isSpawning" @click="spawn">Заспавнить</v-btn>
    </v-card-actions>
  </v-card>

  <v-dialog :model-value="pendingLoss !== null" max-width="560" persistent>
    <v-card>
      <v-card-title>Потеря элементов при спавне</v-card-title>
      <v-card-text>
        <v-alert type="warning" variant="tonal" density="compact">
          В целевой ревизии нет некоторых элементов. В созданном экземпляре их не будет; шаблон и уже заспавненные NPC
          не изменятся.
        </v-alert>
        <div v-if="pendingLoss" class="mt-2 text-body-2">{{ pendingLoss.message }}</div>
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="reportOpen = true">Посмотреть отчёт</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="cancelLoss">Отмена</v-btn>
        <v-btn color="primary" :loading="isSpawning" @click="confirmLoss">Заспавнить без этих элементов</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <GameBestiaryPackCompatibilityDialog
    :open="reportOpen"
    :game-id="props.gameId"
    :variation-id="pendingSpawnData?.variationId ?? null"
    mode="spawn"
    @close="reportOpen = false"
  />
</template>
