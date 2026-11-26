<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import { bestiaryCompatibilityService } from '@/modules/Roleplay/Game/Service/Instance/bestiaryCompatibilityService';
import GameBestiaryPackCompatibilityDialog from '@/modules/Roleplay/Game/Component/GameBestiaryPackCompatibilityDialog.vue';
import { attachRows, attachSummary } from '@/modules/Roleplay/Game/Utils/gamePackAttachment';
import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';

const props = defineProps<{
  gameId: number;
  open: boolean;
  spaceId: number | null;
  spaceCode: string | null;
  rulesRevision: number | null;
  attached: BestiaryPackAttachment[];
}>();

const emit = defineEmits<{ close: []; attached: [] }>();

const scopeOptions: { title: string; value: BestiaryScope }[] = [
  { title: 'Мои', value: 'personal' },
  { title: 'Общие', value: 'shared' },
];

const scope = ref<BestiaryScope>('shared');
const packs = ref<BestiaryPack[]>([]);
const views = ref<BestiaryPackView[]>([]);
const selectedPackIds = ref<number[]>([]);
const variationByPack = reactive(new Map<number, number>());
const error = ref<string | null>(null);
const busy = ref(false);
const loading = ref(false);
const reportVariationId = ref<number | null>(null);

const existingScope = computed(() => props.attached[0]?.packScope ?? null);
const rows = computed(() => attachRows(packs.value, views.value, props.attached));
const chosenRows = computed(() => rows.value.filter((row) => selectedPackIds.value.includes(row.pack.id)));

const differentLabels = computed(() =>
  chosenRows.value
    .map((row) => {
      const variation = row.variations.find((item) => item.id === variationByPack.get(row.pack.id));
      if (!variation) return null;

      return bestiaryCompatibilityService.labelsDiffer(
        { spaceId: props.spaceId, rulesRevision: props.rulesRevision },
        variation,
      )
        ? `${row.pack.name}: ${variation.spaceCode} · ревизия ${variation.revision}`
        : null;
    })
    .filter((item): item is string => item !== null),
);

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    if (existingScope.value !== null) scope.value = existingScope.value;
    void load();
  },
  { immediate: true },
);

async function load(): Promise<void> {
  loading.value = true;
  error.value = null;
  selectedPackIds.value = [];
  variationByPack.clear();
  try {
    const page = await getBestiaryPackApi().findPackPage({ scope: scope.value, limit: 100 });
    packs.value = page.items;
    const loaded = await Promise.all(page.items.map((pack) => getBestiaryPackApi().getPack(pack.id)));
    views.value = loaded;
    for (const view of loaded) {
      const first = view.variations.find((item) => item.active && item.packActive);
      if (first) variationByPack.set(view.pack.id, first.id);
    }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось загрузить наборы';
  } finally {
    loading.value = false;
  }
}

function variationItems(rowPackId: number): { title: string; value: number }[] {
  const row = rows.value.find((item) => item.pack.id === rowPackId);

  return (row?.variations ?? []).map((variation) => ({
    title: `${variation.spaceCode} · ревизия ${variation.revision}`,
    value: variation.id,
  }));
}

function setVariation(packId: number, variationId: unknown): void {
  if (typeof variationId === 'number') variationByPack.set(packId, variationId);
}

async function attach(): Promise<void> {
  if (chosenRows.value.length === 0 || busy.value) return;
  busy.value = true;
  error.value = null;
  let attached = 0;
  const failures: string[] = [];
  try {
    for (const row of chosenRows.value) {
      const variationId = variationByPack.get(row.pack.id);
      if (variationId === undefined) continue;
      try {
        await getGameApi().attachBestiaryPack(props.gameId, variationId);
        attached++;
      } catch (exception) {
        failures.push(`${row.pack.name}: ${exception instanceof Error ? exception.message : 'ошибка'}`);
      }
    }
    if (attached > 0) emit('attached');
    if (failures.length === 0) {
      emit('close');

      return;
    }
    error.value = attachSummary(attached, failures);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="760" @update:model-value="emit('close')">
    <v-card>
      <v-card-title class="d-flex align-center justify-space-between ga-3">
        <span>Подключить наборы существ</span>
        <v-select
          v-model="scope"
          :items="scopeOptions"
          item-title="title"
          item-value="value"
          label="Область"
          density="compact"
          hide-details="auto"
          :disabled="existingScope !== null"
          class="scope-select"
          @update:model-value="void load()"
        />
      </v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="warning" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
        <div v-if="loading" class="d-flex justify-center pa-4">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>
        <template v-else-if="rows.length > 0">
          <v-table density="compact">
            <thead>
              <tr>
                <th class="text-left">Набор</th>
                <th class="text-left">Вариация</th>
                <th class="text-left">Отчёт</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.pack.id">
                <td>
                  <v-checkbox
                    v-model="selectedPackIds"
                    :value="row.pack.id"
                    :label="row.pack.name"
                    density="compact"
                    hide-details
                  />
                </td>
                <td>
                  <v-select
                    :model-value="variationByPack.get(row.pack.id)"
                    :items="variationItems(row.pack.id)"
                    :disabled="!selectedPackIds.includes(row.pack.id)"
                    density="compact"
                    hide-details="auto"
                    @update:model-value="setVariation(row.pack.id, $event)"
                  />
                </td>
                <td>
                  <v-btn
                    variant="text"
                    size="small"
                    :disabled="variationByPack.get(row.pack.id) === undefined"
                    @click="reportVariationId = variationByPack.get(row.pack.id) ?? null"
                  >
                    Проверить
                  </v-btn>
                </td>
              </tr>
            </tbody>
          </v-table>
          <v-alert v-if="differentLabels.length > 0" type="info" variant="tonal" density="compact" class="mt-3">
            Вариации другой ревизии — подключение возможно, существа будут переведены при спавне:
            {{ differentLabels.join('; ') }}
          </v-alert>
        </template>
        <div v-else class="text-body-2 text-medium-emphasis text-center pa-4">Все доступные наборы уже подключены</div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
        <v-btn color="primary" :loading="busy" :disabled="chosenRows.length === 0" @click="attach">
          Подключить выбранные
        </v-btn>
      </v-card-actions>
    </v-card>

    <GameBestiaryPackCompatibilityDialog
      :open="reportVariationId !== null"
      :game-id="props.gameId"
      :variation-id="reportVariationId"
      @close="reportVariationId = null"
    />
  </v-dialog>
</template>

<style scoped>
.scope-select {
  max-width: 180px;
}
</style>
