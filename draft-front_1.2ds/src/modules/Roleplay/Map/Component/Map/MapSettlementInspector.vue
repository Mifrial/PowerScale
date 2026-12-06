<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapSettlementEdit } from '@/modules/Roleplay/Map/Dto/MapSettlementEdit';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { MapSymbol, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';
import { MAP_SYMBOL_MIRROR_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import { mapSettlementService } from '@/modules/Roleplay/Map/init';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';

const props = defineProps<{
  node: MapNode;
  symbol: MapSymbol;
  height: number;
  assets: AssetItem[];
  mapOptions: MapSummary[];
  footprintEditing: boolean;
  submitting: boolean;
}>();

const emit = defineEmits<{
  update: [edit: MapSettlementEdit];
  remove: [];
  deselect: [];
  beginFootprint: [];
  finishFootprint: [];
  cancelFootprint: [];
  clearFootprint: [];
}>();

const open = defineModel<boolean>('open', { default: false });

const form = reactive({
  name: '',
  shortInfo: '',
  publicInfo: '',
  gmInfo: '',
  linkedMapId: null as number | null,
  assetId: null as number | null,
  height: 80,
  rotation: 0,
  mirror: 'none' as MapSymbolMirror,
});

const selectedAsset = computed<AssetItem | null>(() => props.assets.find((asset) => asset.id === form.assetId) ?? null);
const canSubmit = computed(() => form.name.trim() !== '' && selectedAsset.value !== null);
const hasFootprint = computed(() => (props.symbol.footprint ?? []).length >= 3);

const linkOptions = computed<MapLinkTarget[]>(() => {
  const options = props.mapOptions.map((candidate) => ({
    id: candidate.id,
    name: candidate.name,
    isArchived: candidate.isArchived,
  }));
  const current = props.node.linkedMap;
  if (current && !options.some((candidate) => candidate.id === current.id)) options.push(current);

  return options;
});

watch(
  () => props.node,
  () => reset(),
  { immediate: true },
);
watch(
  () => props.symbol,
  () => reset(),
  { immediate: true },
);

function reset(): void {
  form.name = props.node.name;
  form.shortInfo = props.node.shortInfo;
  form.publicInfo = props.node.publicInfo ?? '';
  form.gmInfo = props.node.gmInfo ?? '';
  form.linkedMapId = props.node.linkedMapId;
  form.assetId = props.symbol.assetId;
  form.height = props.height;
  form.rotation = props.symbol.rotation;
  form.mirror = props.symbol.mirror;
}

/** Видимая цель для немедленного показа в панели до сохранения. */
function getSelectedLink(): MapLinkTarget | null {
  const id = form.linkedMapId;
  if (typeof id !== 'number') return null;

  return linkOptions.value.find((candidate) => candidate.id === id) ?? null;
}

function submit(): void {
  const asset = selectedAsset.value;
  if (asset === null) return;
  emit('update', {
    node: {
      name: form.name.trim(),
      shortInfo: form.shortInfo.trim(),
      publicInfo: form.publicInfo.trim(),
      gmInfo: form.gmInfo.trim(),
      linkedMapId: typeof form.linkedMapId === 'number' ? form.linkedMapId : null,
      linkedMap: getSelectedLink(),
      icon: mapSettlementService.iconOf((asset.meta ?? {}) as MapSymbolMeta),
    },
    symbol: {
      assetId: asset.id,
      height: form.height,
      rotation: form.rotation,
      mirror: form.mirror,
      clearFootprint: false,
    },
  });
}
</script>

<template>
  <SlidePanel v-model="open" width="640px" :blocking="false" :close-on-escape="false">
    <div class="settlement-inspector">
      <div class="settlement-inspector__head">
        <v-chip size="small" color="primary" variant="tonal">Поселение</v-chip>
        <span class="text-caption text-medium-emphasis">Место и спрайт — один объект</span>
        <v-spacer />
        <v-btn icon="mdi-close" size="small" variant="text" title="Снять выбор" @click="emit('deselect')" />
      </div>

      <v-row dense>
        <v-col cols="12" sm="8">
          <v-text-field v-model="form.name" label="Имя" variant="outlined" density="compact" hide-details />
        </v-col>
        <v-col cols="12" sm="4">
          <v-text-field
            v-model.number="form.height"
            type="number"
            min="1"
            max="4000"
            label="Высота, px"
            variant="outlined"
            density="compact"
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
        density="compact"
        hide-details
      />

      <v-row dense>
        <v-col cols="12" sm="6">
          <v-text-field
            v-model.number="form.rotation"
            type="number"
            min="0"
            max="359"
            label="Поворот, °"
            variant="outlined"
            density="compact"
            hide-details
          />
        </v-col>
        <v-col cols="12" sm="6">
          <v-btn-toggle
            :model-value="form.mirror"
            density="compact"
            variant="outlined"
            divided
            mandatory
            @update:model-value="(value) => (form.mirror = value as MapSymbolMirror)"
          >
            <v-btn v-for="option in MAP_SYMBOL_MIRROR_OPTIONS" :key="option.value" :value="option.value" size="small">
              {{ option.title }}
            </v-btn>
          </v-btn-toggle>
        </v-col>
      </v-row>

      <v-textarea
        v-model="form.shortInfo"
        label="Короткая информация"
        variant="outlined"
        density="compact"
        rows="2"
        hide-details
      />
      <v-textarea
        v-model="form.publicInfo"
        label="Раскрываемая информация"
        variant="outlined"
        density="compact"
        rows="2"
        hide-details
      />
      <v-textarea
        v-model="form.gmInfo"
        label="Информация ведущего"
        variant="outlined"
        density="compact"
        rows="2"
        hide-details
      />

      <v-autocomplete
        v-model="form.linkedMapId"
        :items="linkOptions"
        item-title="name"
        item-value="id"
        label="Связанная карта"
        variant="outlined"
        density="compact"
        clearable
        hide-details
      />

      <div class="settlement-inspector__actions">
        <template v-if="props.footprintEditing">
          <v-btn size="small" color="success" variant="tonal" prepend-icon="mdi-check" @click="emit('finishFootprint')">
            Готово
          </v-btn>
          <v-btn size="small" variant="text" prepend-icon="mdi-close" @click="emit('cancelFootprint')">Отмена</v-btn>
        </template>
        <template v-else>
          <v-btn size="small" variant="tonal" prepend-icon="mdi-vector-polygon" @click="emit('beginFootprint')">
            {{ hasFootprint ? 'Перерисовать контур' : 'Нарисовать контур' }}
          </v-btn>
          <v-btn
            v-if="hasFootprint"
            size="small"
            color="error"
            variant="text"
            prepend-icon="mdi-delete-outline"
            @click="emit('clearFootprint')"
          >
            Убрать контур
          </v-btn>
        </template>
        <v-spacer />
        <v-btn
          size="small"
          color="error"
          variant="text"
          prepend-icon="mdi-delete"
          :disabled="props.submitting"
          @click="emit('remove')"
        >
          Удалить
        </v-btn>
        <v-btn
          size="small"
          color="primary"
          variant="tonal"
          :loading="props.submitting"
          :disabled="!canSubmit"
          @click="submit"
        >
          Применить
        </v-btn>
      </div>
    </div>
  </SlidePanel>
</template>

<style scoped>
.settlement-inspector {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 16px;
}

.settlement-inspector__head,
.settlement-inspector__actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
</style>
