<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';
import type { MapSettlementEdit } from '@/modules/Roleplay/Map/Dto/MapSettlementEdit';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { mapSettlementService } from '@/modules/Roleplay/Map/init';
import { mapSymbolSizeOf } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
  assets: AssetItem[];
  mapOptions: MapSummary[];
  submitting: boolean;
  initialAssetId: number | null;
}>();

const emit = defineEmits<{
  submit: [edit: MapSettlementEdit];
}>();

const form = reactive({
  name: '',
  shortInfo: '',
  linkedMapId: null as number | null,
  assetId: null as number | null,
  height: 80,
});

const selectedAsset = computed<AssetItem | null>(() => props.assets.find((asset) => asset.id === form.assetId) ?? null);
const canSubmit = computed(() => form.name.trim() !== '' && selectedAsset.value !== null);

const linkOptions = computed<MapLinkTarget[]>(() =>
  props.mapOptions.map((candidate) => ({
    id: candidate.id,
    name: candidate.name,
    isArchived: candidate.isArchived,
  })),
);

watch(open, (value) => {
  if (!value) return;
  form.name = '';
  form.shortInfo = '';
  form.linkedMapId = null;
  form.assetId = props.initialAssetId ?? props.assets[0]?.id ?? null;
  form.height = mapSymbolSizeOf((selectedAsset.value?.meta ?? {}) as MapSymbolMeta);
});

watch(
  () => form.assetId,
  () => {
    const asset = selectedAsset.value;
    if (asset !== null) form.height = mapSymbolSizeOf((asset.meta ?? {}) as MapSymbolMeta);
  },
);

/** Видимая цель для немедленного показа в панели до сохранения. */
function getSelectedLink(): MapLinkTarget | null {
  const id = form.linkedMapId;
  if (typeof id !== 'number') return null;

  return linkOptions.value.find((candidate) => candidate.id === id) ?? null;
}

function submit(): void {
  const asset = selectedAsset.value;
  if (asset === null) return;
  const meta = (asset.meta ?? {}) as Record<string, unknown>;
  emit('submit', {
    node: {
      name: form.name.trim(),
      shortInfo: form.shortInfo.trim(),
      publicInfo: '',
      gmInfo: '',
      linkedMapId: typeof form.linkedMapId === 'number' ? form.linkedMapId : null,
      linkedMap: getSelectedLink(),
      icon: mapSettlementService.iconOf(meta),
    },
    symbol: {
      assetId: asset.id,
      height: form.height,
      rotation: 0,
      mirror: 'none',
      clearFootprint: false,
    },
  });
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" :persistent="props.submitting">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">Новое поселение</v-card-title>
      <v-card-text>
        <p class="text-caption text-medium-emphasis">
          Место и спрайт создаются вместе: имя, ссылка и картинка живут в одном объекте.
        </p>
        <v-row dense class="mt-2">
          <v-col cols="12" sm="8">
            <v-text-field v-model="form.name" label="Имя" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field
              v-model.number="form.height"
              type="number"
              min="1"
              max="4000"
              label="Высота, px"
              variant="outlined"
              density="comfortable"
              hide-details
            />
          </v-col>
        </v-row>
        <v-select
          v-model="form.assetId"
          :items="props.assets"
          item-title="name"
          item-value="id"
          label="Спрайт поселения"
          variant="outlined"
          density="comfortable"
          class="mt-2"
        />
        <v-textarea
          v-model="form.shortInfo"
          label="Короткая информация"
          variant="outlined"
          density="comfortable"
          rows="2"
          class="mt-2"
        />
        <v-autocomplete
          v-model="form.linkedMapId"
          :items="linkOptions"
          item-title="name"
          item-value="id"
          label="Связанная карта"
          variant="outlined"
          density="comfortable"
          clearable
          hide-details
          class="mt-2"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="props.submitting" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :loading="props.submitting" :disabled="!canSubmit" @click="submit">
          Создать
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
