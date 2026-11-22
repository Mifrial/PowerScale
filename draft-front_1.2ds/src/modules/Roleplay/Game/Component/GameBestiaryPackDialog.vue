<script setup lang="ts">
import { defineAsyncComponent, onMounted, ref, watch } from 'vue';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';

const BestiaryPackVariationDialog = defineAsyncComponent(
  () => import('@/modules/Roleplay/Bestiary/Component/BestiaryPackVariationDialog.vue'),
);

const props = defineProps<{ gameId: number; open: boolean }>();
const emit = defineEmits<{ close: []; attached: [] }>();

const view = ref<BestiaryPackView | null>(null);
const packs = ref<BestiaryPack[]>([]);
const selectedPackId = ref<number | null>(null);
const selectedVariationId = ref<number | null>(null);
const error = ref<string | null>(null);
const mismatch = ref<{ spaceId: number; revision: number } | null>(null);
const variationDialogOpen = ref(false);
const busy = ref(false);

watch(
  () => props.open,
  (open) => {
    if (open) {
      void loadPacks();
    }
  },
  { immediate: true },
);

onMounted(() => {
  if (props.open) void loadPacks();
});

async function loadPacks(): Promise<void> {
  error.value = null;
  mismatch.value = null;
  try {
    const [shared, personal] = await Promise.all([
      getBestiaryPackApi().findPackPage({ scope: 'shared', limit: 100 }),
      getBestiaryPackApi().findPackPage({ scope: 'personal', limit: 100 }),
    ]);
    packs.value = [...shared.items, ...personal.items];
    if (selectedPackId.value === null && packs.value.length > 0) {
      await selectPack(packs.value[0].id);
    }
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось загрузить паки';
  }
}

async function selectPack(packId: number): Promise<void> {
  selectedPackId.value = packId;
  view.value = await getBestiaryPackApi().getPack(packId);
  const first = view.value.variations.find((variation) => variation.active && variation.packActive);
  selectedVariationId.value = first?.id ?? null;
}

async function attach(): Promise<void> {
  if (selectedVariationId.value === null) return;
  busy.value = true;
  error.value = null;
  mismatch.value = null;
  try {
    await getGameApi().attachBestiaryPack(props.gameId, selectedVariationId.value);
    emit('attached');
    emit('close');
  } catch (exception) {
    if (exception instanceof GameApiError && exception.code === 'BESTIARY_REVISION_MISMATCH') {
      const details = exception.details as { gameSpaceId?: number; gameRevision?: number } | null;
      mismatch.value = { spaceId: details?.gameSpaceId ?? 3, revision: details?.gameRevision ?? 1 };
      error.value = exception.message;

      return;
    }
    error.value = exception instanceof Error ? exception.message : 'Не удалось подключить пак';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="640" @update:model-value="emit('close')">
    <v-card>
      <v-card-title>Подключить пак бестиария</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="warning" variant="tonal" class="mb-2">{{ error }}</v-alert>
        <v-select
          :model-value="selectedPackId"
          :items="packs.map((pack) => ({ title: pack.name, value: pack.id }))"
          label="Пак"
          @update:model-value="selectPack($event)"
        />
        <v-select
          v-model="selectedVariationId"
          :items="
            (view?.variations ?? [])
              .filter((variation) => variation.active && variation.packActive)
              .map((variation) => ({
                title: `${variation.spaceCode} · ревизия ${variation.revision}`,
                value: variation.id,
              }))
          "
          label="Вариация"
        />
        <v-alert v-if="mismatch" type="info" variant="tonal" class="mt-2">
          Вариация под другую ревизию.
          <v-btn
            v-if="selectedPackId !== null && selectedVariationId !== null"
            variant="text"
            size="small"
            @click="variationDialogOpen = true"
          >
            Создать вариацию под ревизию игры
          </v-btn>
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
        <v-btn color="primary" :loading="busy" :disabled="selectedVariationId === null" @click="attach">
          Подключить
        </v-btn>
      </v-card-actions>
    </v-card>

    <BestiaryPackVariationDialog
      v-if="variationDialogOpen && selectedPackId !== null && mismatch"
      :pack-id="selectedPackId"
      :source-variation-id="selectedVariationId"
      :space-id="mismatch.spaceId"
      :revision="mismatch.revision"
      @close="variationDialogOpen = false"
      @created="
        variationDialogOpen = false;
        void loadPacks();
      "
    />
  </v-dialog>
</template>
