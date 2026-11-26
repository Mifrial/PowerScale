<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import { getBestiaryPackPickerApi, getBestiaryPickerApi } from '@/modules/Roleplay/Bestiary/init';
import { packPickerQuery } from '@/modules/Roleplay/Bestiary/Utils/packPickerInput';
import { pickerQuery, pickerSpawnData } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';
import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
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
  /** Подключённые к игре вариации; пустой список означает режим без паков. */
  variationIds?: number[];
  /** Область подключённых вариаций (все вариации одного пака имеют одну область). */
  packScope?: BestiaryScope;
}>();

const emit = defineEmits<{
  close: [];
  spawned: [result: SpawnBestiaryResult];
  spawnError: [error: { code: string; message: string; details?: unknown }];
}>();

const scopeOptions: { title: string; value: BestiaryScope }[] = [
  { title: 'Мои', value: 'personal' },
  { title: 'Общие', value: 'shared' },
  { title: 'Игровые', value: 'game' },
];

const packMode = computed(() => props.variationIds !== undefined);
const scope = ref<BestiaryScope>(props.packScope ?? 'personal');
const query = ref('');
const tagsText = ref('');
const creatures = ref<BestiaryCreature[]>([]);
const selectedKey = ref<string | null>(null);
const selectedVariationId = ref<number | null>(null);
const count = ref(3);
const namesText = ref('');
const isLoading = ref(false);
const isSpawning = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const pendingLoss = ref<{ code: string; message: string; details?: unknown } | null>(null);
const pendingSpawnData = ref<SpawnBestiaryData | null>(null);
const reportOpen = ref(false);

watch(scope, () => {
  selectedKey.value = null;
  void load();
});

watch(
  () => props.variationIds,
  () => {
    selectedKey.value = null;
    void load();
  },
  { deep: true },
);

onMounted(() => void load());

function keyOf(creature: BestiaryCreature): string {
  return `${creature.id}:${creature.variationId ?? 0}`;
}

async function load(): Promise<void> {
  if (packMode.value && (props.variationIds?.length ?? 0) === 0) {
    creatures.value = [];
    selectedKey.value = null;

    return;
  }

  isLoading.value = true;
  errorMessage.value = '';
  try {
    const page = packMode.value
      ? await getBestiaryPackPickerApi().findForVariations(
          packPickerQuery(scope.value, props.variationIds ?? [], query.value, tagsText.value),
        )
      : await getBestiaryPickerApi().findPage(pickerQuery(scope.value, props.gameId, query.value, tagsText.value));
    creatures.value = page.items;
    if (!creatures.value.some((creature) => keyOf(creature) === selectedKey.value)) {
      const first = creatures.value[0];
      selectedKey.value = first ? keyOf(first) : null;
      selectedVariationId.value = first?.variationId ?? null;
    }
  } catch (error: unknown) {
    errorMessage.value = error instanceof Error ? error.message : 'Не удалось загрузить существ';
  } finally {
    isLoading.value = false;
  }
}

function select(creature: BestiaryCreature): void {
  selectedKey.value = keyOf(creature);
  selectedVariationId.value = creature.variationId ?? null;
}

async function spawn(): Promise<void> {
  if (selectedKey.value === null || isSpawning.value) return;
  const creature = creatures.value.find((item) => keyOf(item) === selectedKey.value);
  if (!creature) return;

  errorMessage.value = '';
  successMessage.value = '';
  const data = pickerSpawnData(
    creature.id,
    count.value,
    namesText.value,
    crypto.randomUUID(),
    selectedVariationId.value ?? undefined,
  );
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
  const message = error instanceof Error ? error.message : 'Не удалось заспавнить существ';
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
      <div class="d-flex align-center ga-2 mb-2">
        <v-select
          v-if="!packMode"
          v-model="scope"
          :items="scopeOptions"
          item-title="title"
          item-value="value"
          label="Область"
          density="compact"
        />
        <v-text-field v-model="query" label="Имя" density="compact" @keyup.enter="load" />
        <v-text-field v-model="tagsText" label="Теги" density="compact" hint="через запятую" />
        <v-btn variant="tonal" :loading="isLoading" @click="load">Найти</v-btn>
      </div>

      <v-alert v-if="errorMessage" type="error" density="compact" class="mb-2">{{ errorMessage }}</v-alert>
      <v-alert v-if="successMessage" type="success" density="compact" class="mb-2">{{ successMessage }}</v-alert>

      <div v-if="packMode && (variationIds?.length ?? 0) === 0" class="text-body-2 text-medium-emphasis pa-3">
        Подключите набор существ в настройках игры, чтобы выбирать существ
      </div>
      <v-list v-else-if="creatures.length > 0" density="compact" lines="two">
        <v-list-item
          v-for="creature in creatures"
          :key="keyOf(creature)"
          :active="keyOf(creature) === selectedKey"
          @click="select(creature)"
        >
          <template #title>
            {{ creature.name }}
            <span class="text-caption text-medium-emphasis"
              >· {{ creature.version.spaceCode }} r{{ creature.version.rulesRevision }}</span
            >
          </template>
          <template #subtitle>
            <v-chip v-for="tag in creature.tags" :key="tag.code" size="x-small" variant="tonal" class="mr-1">
              {{ tag.label }}
            </v-chip>
          </template>
        </v-list-item>
      </v-list>
      <div v-else-if="!isLoading" class="text-body-2 text-medium-emphasis pa-3">Существа не найдены</div>

      <div class="d-flex align-center ga-2 mt-3">
        <v-text-field v-model.number="count" label="Число" type="number" density="compact" style="max-width: 120px" />
        <span class="text-caption text-medium-emphasis">или задайте имена по строкам</span>
      </div>
      <v-textarea v-model="namesText" label="Имена (по одному на строку)" rows="3" density="compact" />
    </v-card-text>
    <v-card-actions>
      <v-spacer />
      <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
      <v-btn color="primary" :disabled="selectedKey === null" :loading="isSpawning" @click="spawn">Заспавнить</v-btn>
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
