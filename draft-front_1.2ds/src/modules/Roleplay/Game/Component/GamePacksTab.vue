<script setup lang="ts">
import { ref, watch } from 'vue';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import GameBestiaryPackDialog from '@/modules/Roleplay/Game/Component/GameBestiaryPackDialog.vue';
import GameBestiaryPackCompatibilityDialog from '@/modules/Roleplay/Game/Component/GameBestiaryPackCompatibilityDialog.vue';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';

const props = defineProps<{
  active: boolean;
  gameId: number;
  spaceId: number | null;
  spaceCode: string | null;
  rulesRevision: number | null;
}>();

const items = ref<BestiaryPackAttachment[]>([]);
const loading = ref(false);
const busy = ref(false);
const error = ref<string | null>(null);
const attachDialogOpen = ref(false);
const detachTarget = ref<BestiaryPackAttachment | null>(null);
const reportVariationId = ref<number | null>(null);

watch(
  () => props.active,
  (active) => {
    if (active) void load();
  },
  { immediate: true },
);

async function load(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    items.value = await getGameApi().getBestiaryPacks(props.gameId);
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось загрузить наборы';
  } finally {
    loading.value = false;
  }
}

async function detach(): Promise<void> {
  const target = detachTarget.value;
  if (target === null || busy.value) return;
  busy.value = true;
  error.value = null;
  try {
    await getGameApi().detachBestiaryPack(props.gameId, target.id);
    detachTarget.value = null;
    await load();
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось отключить набор';
  } finally {
    busy.value = false;
  }
}

function variationLabel(item: BestiaryPackAttachment): string {
  return `${item.spaceCode} · ревизия ${item.revision}`;
}

function scopeLabel(item: BestiaryPackAttachment): string {
  return item.packScope === 'shared' ? 'Общие' : 'Мои';
}
</script>

<template>
  <div>
    <Teleport to="#editor-actions" defer>
      <v-btn v-if="active" variant="tonal" size="small" prepend-icon="mdi-puzzle-plus" @click="attachDialogOpen = true">
        Подключить наборы
      </v-btn>
    </Teleport>

    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
    <div v-if="loading" class="d-flex justify-center pa-4">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>
    <template v-else-if="items.length > 0">
      <v-table density="compact">
        <thead>
          <tr>
            <th class="text-left">Набор</th>
            <th class="text-left">Вариация</th>
            <th class="text-left">Область</th>
            <th class="text-left">Состояние</th>
            <th class="action-cell">Действия</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in items" :key="item.id">
            <td>{{ item.packName }}</td>
            <td>{{ variationLabel(item) }}</td>
            <td>{{ scopeLabel(item) }}</td>
            <td>{{ item.active && item.packActive ? 'Активен' : 'Неактивен' }}</td>
            <td class="action-cell">
              <div class="d-flex justify-center ga-1">
                <v-btn variant="text" size="small" @click="reportVariationId = item.id">Совместимость</v-btn>
                <v-btn variant="text" size="small" color="error" @click="detachTarget = item">Отключить</v-btn>
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>
    </template>
    <div v-else class="text-body-2 text-medium-emphasis pa-3">Наборы не подключены</div>

    <v-dialog :model-value="detachTarget !== null" max-width="480" @update:model-value="detachTarget = null">
      <v-card>
        <v-card-title>Отключить набор?</v-card-title>
        <v-card-text>
          Набор «{{ detachTarget?.packName }}» ({{ detachTarget ? variationLabel(detachTarget) : '' }}) больше не будет
          доступен для спавна. Уже созданные NPC и шаблон существа не изменятся.
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="detachTarget = null">Отмена</v-btn>
          <v-btn color="error" :loading="busy" @click="detach">Отключить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <GameBestiaryPackDialog
      :open="attachDialogOpen"
      :game-id="props.gameId"
      :space-id="props.spaceId"
      :space-code="props.spaceCode"
      :rules-revision="props.rulesRevision"
      :attached="items"
      @close="attachDialogOpen = false"
      @attached="load"
    />

    <GameBestiaryPackCompatibilityDialog
      :open="reportVariationId !== null"
      :game-id="props.gameId"
      :variation-id="reportVariationId"
      @close="reportVariationId = null"
    />
  </div>
</template>

<style scoped>
.action-cell {
  border-left: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  padding-left: 12px;
  text-align: center !important;
}
</style>
