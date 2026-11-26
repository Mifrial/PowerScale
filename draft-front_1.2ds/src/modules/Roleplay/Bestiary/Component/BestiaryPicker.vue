<script setup lang="ts">
import { defineAsyncComponent, ref, watch } from 'vue';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import BestiaryCreatureSelectSlider from '@/modules/Roleplay/Bestiary/Component/BestiaryCreatureSelectSlider.vue';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import type { PackPickerCreature } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';
import { pickerSpawnData, type PickerInstance } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';

/** Динамический импорт: Bestiary не импортирует Component игры статически. */
const GameBestiaryPackCompatibilityDialog = defineAsyncComponent(
  () => import('@/modules/Roleplay/Game/Component/GameBestiaryPackCompatibilityDialog.vue'),
);

interface InstanceRow extends PickerInstance {
  key: string;
}

const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{
  gameId: number;
  /** Game передаёт собственный транспорт: Bestiary не импортирует GameApi. */
  spawnCreature: (data: SpawnBestiaryData) => Promise<SpawnBestiaryResult>;
  /** Подключённые к игре вариации — корень слайдера выбора. */
  packs: BestiaryPackPickerSource[];
}>();
const emit = defineEmits<{
  spawned: [result: SpawnBestiaryResult];
  spawnError: [error: { code: string; message: string; details?: unknown }];
}>();

const selected = ref<PackPickerCreature | null>(null);
const sliderOpen = ref(false);
const instanceCount = ref<number | null>(1);
const instances = ref<InstanceRow[]>(makeRows(1));
const isCreating = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const pendingLoss = ref<{ code: string; message: string; details?: unknown } | null>(null);
const pendingSpawnData = ref<SpawnBestiaryData | null>(null);
const reportOpen = ref(false);

function makeRows(count: number): InstanceRow[] {
  return Array.from({ length: count }, () => ({ key: createRandomId(), name: '' }));
}

watch(instanceCount, (value) => {
  const target = Math.min(Math.max(Math.trunc(value ?? 1), 1), 50);
  instanceCount.value = target;
  const next = instances.value.slice(0, target);
  while (next.length < target) next.push({ key: createRandomId(), name: '' });
  instances.value = next;
});
watch(
  () => props.packs,
  () => {
    selected.value = null;
  },
  { deep: true },
);

function removeInstance(key: string): void {
  if (instances.value.length <= 1) return;
  instances.value = instances.value.filter((row) => row.key !== key);
  instanceCount.value = instances.value.length;
}

function selectedLabel(): string {
  if (selected.value === null) return '';
  const source = props.packs.find((item) => item.variationId === selected.value?.variationId);

  return source ? `${source.packName} · ${source.spaceCode} r${source.revision}` : '';
}

function onSelected(creature: PackPickerCreature): void {
  selected.value = creature;
  sliderOpen.value = false;
}

async function create(): Promise<void> {
  if (selected.value === null || isCreating.value || instances.value.length === 0) return;
  const data = pickerSpawnData(
    selected.value.creatureId,
    selected.value.variationId,
    instances.value,
    createRandomId(),
  );
  errorMessage.value = '';
  successMessage.value = '';
  isCreating.value = true;
  try {
    const result = await props.spawnCreature(data);
    if (result.migration?.changes.length) {
      successMessage.value = 'Существо переведено на ревизию игры: ' + result.migration.changes.join('; ');
    }
    emit('spawned', result);
    if (!successMessage.value) open.value = false;
  } catch (error: unknown) {
    handleSpawnError(error, data);
  } finally {
    isCreating.value = false;
  }
}

function handleSpawnError(error: unknown, data: SpawnBestiaryData): void {
  const code =
    error && typeof error === 'object' && 'code' in error && typeof error.code === 'string' ? error.code : 'INTERNAL';
  const message = error instanceof Error ? error.message : 'Не удалось создать экземпляры';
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
  if (pendingSpawnData.value === null || isCreating.value) return;
  const data = { ...pendingSpawnData.value, acknowledgeLoss: true };
  pendingLoss.value = null;
  pendingSpawnData.value = null;
  errorMessage.value = '';
  isCreating.value = true;
  try {
    const result = await props.spawnCreature(data);
    successMessage.value = 'Экземпляры созданы без элементов, отсутствующих в ревизии игры';
    emit('spawned', result);
  } catch (error: unknown) {
    errorMessage.value = error instanceof Error ? error.message : 'Не удалось создать экземпляры';
  } finally {
    isCreating.value = false;
  }
}

function cancelLoss(): void {
  pendingLoss.value = null;
  pendingSpawnData.value = null;
}
</script>

<template>
  <v-dialog :model-value="open" max-width="720" @update:model-value="open = $event">
    <v-card title="Добавить из бестиария">
      <v-card-text>
        <div class="text-caption text-medium-emphasis mb-1">Существо</div>
        <v-card variant="outlined" class="picker-choice px-3 py-2" @click="sliderOpen = true">
          <div class="d-flex align-center ga-3">
            <v-icon :icon="selected ? 'mdi-file-outline' : 'mdi-plus'" />
            <div class="flex-grow-1 min-width-0">
              <div v-if="selected" class="text-subtitle-2 text-truncate">{{ selected.name }}</div>
              <div v-else class="text-body-2">Нужно выбрать существо</div>
              <div v-if="selected" class="text-caption text-medium-emphasis">{{ selectedLabel() }}</div>
            </div>
            <span class="text-caption text-medium-emphasis">Выбрать</span>
          </div>
        </v-card>

        <v-divider class="my-4" />

        <div class="d-flex align-center justify-space-between ga-3 mb-2">
          <div class="text-subtitle-2">Экземпляры для материализации</div>
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Количество</span>
            <ClampedNumberField
              v-model="instanceCount"
              :min="1"
              :max="50"
              density="compact"
              hide-details
              min-width="132px"
              style="width: 140px; flex: 0 0 140px"
            />
          </div>
        </div>
        <div v-for="(row, index) in instances" :key="row.key" class="d-flex align-center ga-2 mb-1">
          <span class="text-caption text-medium-emphasis" style="min-width: 22px">{{ index + 1 }}.</span>
          <v-text-field
            v-model="row.name"
            :label="`Имя экземпляра ${index + 1}`"
            density="compact"
            hide-details="auto"
            clearable
          />
          <v-btn
            icon="mdi-delete-outline"
            size="small"
            variant="text"
            title="Удалить экземпляр"
            :disabled="instances.length === 1"
            @click="removeInstance(row.key)"
          />
        </div>

        <v-alert v-if="errorMessage" type="error" density="compact" class="mt-3">{{ errorMessage }}</v-alert>
        <v-alert v-if="successMessage" type="success" density="compact" class="mt-3">{{ successMessage }}</v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" :disabled="selected === null" :loading="isCreating" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <BestiaryCreatureSelectSlider v-model:open="sliderOpen" :sources="packs" :picked="selected" @select="onSelected" />

  <v-dialog :model-value="pendingLoss !== null" max-width="560" persistent>
    <v-card>
      <v-card-title>Потеря элементов при создании</v-card-title>
      <v-card-text>
        <v-alert type="warning" variant="tonal" density="compact">
          В целевой ревизии нет некоторых элементов. В созданных экземплярах их не будет; шаблон и уже существующие NPC
          не изменятся.
        </v-alert>
        <div v-if="pendingLoss" class="mt-2 text-body-2">{{ pendingLoss.message }}</div>
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="reportOpen = true">Посмотреть отчёт</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="cancelLoss">Отмена</v-btn>
        <v-btn color="primary" :loading="isCreating" @click="confirmLoss">Создать без этих элементов</v-btn>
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

<style scoped>
.picker-choice {
  cursor: pointer;
}
</style>
