<script setup lang="ts">
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapSymbol, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';
import {
  MAP_SYMBOL_BRUSH,
  MAP_SYMBOL_BRUSH_GROUPS,
  MAP_SYMBOL_COLLECTION,
  mapSymbolBrushOf,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import {
  MAP_SCATTER_LIMITS,
  MAP_SCATTER_PRESETS,
  isMapScatterPreset,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SCATTER';
import MapSymbolControls from '@/modules/Roleplay/Map/Component/Map/MapSymbolControls.vue';

const AssetLibraryDialog = defineAsyncComponent(
  () => import('@/modules/Library/Asset/Component/AssetLibraryDialog.vue'),
);
const FileImage = defineAsyncComponent(() => import('@/modules/Core/File/Component/FileImage.vue'));

const props = defineProps<{
  items: AssetItem[];
  loading: boolean;
  error: string | null;
  /** Вооружённый штамп: что поставит кисть. */
  asset: AssetItem | null;
  /** Вооружённый набор: клик ставит случайный вариант группы. */
  brushGroup: string | null;
  /** Выбранный на карте штамп. */
  selected: MapSymbol | null;
  scale: number;
  rotation: number;
  mirror: MapSymbolMirror;
  spacing: number;
  /** Области, нарисованные в текущем варианте. */
  areas: { value: number; title: string }[];
  /** Пресеты, для которых в библиотеке есть спрайты. */
  scatterOptions: { value: string; title: string }[];
  /** Итог последней рассыпки. */
  scatterResult: string | null;
}>();

const emit = defineEmits<{
  pick: [item: AssetItem];
  'pick-group': [group: string];
  reload: [];
  'set-scale': [value: number];
  'set-rotation': [value: number];
  'set-mirror': [value: MapSymbolMirror];
  'set-spacing': [value: number];
  'update-selected': [fields: Partial<Pick<MapSymbol, 'scale' | 'rotation' | 'mirror'>>];
  remove: [];
  deselect: [];
  scatter: [
    request: {
      areaId: number;
      preset: string;
      density: number;
      scale: number;
      seed: number;
      layers?: { code: string; share: number }[];
    },
  ];
}>();

const libraryOpen = ref(false);
const scatterAreaId = ref<number | null>(null);
const scatterPreset = ref<string | null>(null);
const scatterDensity = ref(10);
const scatterScale = ref(100);
const scatterSeed = ref(0);
/** Свой набор кодов: пресет — быстрый старт, но смесь можно менять. */
const scatterCodes = ref<string[]>([]);

/** Ассеты, которыми вообще можно засеивать: деревья, камни, горы. */
const scatterAssets = computed(() =>
  props.items
    .filter((item) => item.meta?.kind === 'tree' || item.meta?.kind === 'rock' || item.meta?.kind === 'mountain')
    .map((item) => ({ value: String(item.meta?.code ?? ''), title: item.name }))
    .filter((item) => item.value !== ''),
);

/** Кисти-наборы, для которых в библиотеке есть хотя бы один спрайт. */
const brushGroups = computed(() =>
  MAP_SYMBOL_BRUSH_GROUPS.map((entry) => ({
    ...entry,
    count: props.items.filter(
      (item) => mapSymbolBrushOf((item.meta ?? {}) as MapSymbolMeta) === entry.group && item.filePublicId !== null,
    ).length,
  })).filter((entry) => entry.count > 0),
);

function applyScatterDefaults(code: string | null = scatterPreset.value): void {
  if (code === null || !isMapScatterPreset(code)) return;
  const preset = MAP_SCATTER_PRESETS[code];
  scatterDensity.value = preset.density;
  scatterScale.value = preset.scale;
  scatterCodes.value = preset.layers.map((layer) => layer.code);
}

function onScatterPresetChange(value: string | null): void {
  scatterPreset.value = value;
  applyScatterDefaults();
}

function emitScatter(): void {
  if (scatterAreaId.value === null || scatterPreset.value === null) return;
  const preset = isMapScatterPreset(scatterPreset.value) ? MAP_SCATTER_PRESETS[scatterPreset.value] : null;
  const presetList = preset?.layers.map((layer) => layer.code) ?? [];
  const codes = scatterCodes.value.length > 0 ? scatterCodes.value : presetList;
  const sameAsPreset =
    preset !== null && codes.length === presetList.length && codes.every((code) => presetList.includes(code));
  // Пресет сохраняет свои доли; ручная смесь делится поровну.
  const layers =
    codes.length === 0
      ? undefined
      : sameAsPreset
        ? preset.layers
        : codes.map((code) => ({ code, share: 1 / codes.length }));
  emit('scatter', {
    areaId: scatterAreaId.value,
    preset: scatterPreset.value,
    density: scatterDensity.value,
    scale: scatterScale.value,
    seed: scatterSeed.value,
    layers,
  });
}

watch(
  () => props.scatterOptions,
  (options) => {
    if (options.some((option) => option.value === scatterPreset.value)) return;
    scatterPreset.value = options[0]?.value ?? null;
    applyScatterDefaults();
  },
  { immediate: true, deep: true },
);

watch(
  () => props.areas,
  (areas) => {
    if (areas.some((area) => area.value === scatterAreaId.value)) return;
    scatterAreaId.value = areas[0]?.value ?? null;
  },
  { immediate: true, deep: true },
);

const selectedTitle = computed(() => {
  const code = props.selected?.assetMeta.code;
  if (typeof code === 'string' && code !== '') return code;

  return 'штамп';
});

const armedTitle = computed(() => {
  const group = props.brushGroup;
  if (group !== null) {
    const matched = brushGroups.value.find((candidate) => candidate.group === group);
    if (matched !== undefined) return `${matched.title} · вариантов: ${matched.count}`;
  }
  const code = props.asset?.meta?.code;

  return typeof code === 'string' && code !== '' ? code : (props.asset?.name ?? '');
});

function onLibrarySelect(item: AssetItem): void {
  emit('pick', item);
}

/** Превью или оригинал; пустая строка — картинки нет. */
function thumbOf(item: AssetItem): string {
  return item.previewPublicId ?? item.filePublicId ?? '';
}

function setSpacing(value: number | number[]): void {
  emit('set-spacing', Number(Array.isArray(value) ? value[0] : value));
}
</script>

<template>
  <div class="symbol-panel">
    <v-card variant="outlined">
      <v-card-title class="symbol-panel__title text-body-2">
        <span>Штампы</span>
        <v-btn
          icon="mdi-refresh"
          size="x-small"
          variant="text"
          title="Обновить палитру"
          :loading="props.loading"
          @click="emit('reload')"
        />
      </v-card-title>
      <v-card-text class="symbol-panel__body">
        <v-alert v-if="props.error" type="warning" variant="tonal" density="compact" class="mb-2">
          {{ props.error }}
        </v-alert>
        <div v-if="props.items.length === 0 && !props.loading" class="text-caption text-medium-emphasis">
          В библиотеке нет штампов.
        </div>
        <div v-if="brushGroups.length > 0" class="symbol-kinds">
          <v-chip
            v-for="group in brushGroups"
            :key="group.group"
            size="small"
            variant="tonal"
            :color="props.brushGroup === group.group ? 'primary' : undefined"
            @click="emit('pick-group', group.group)"
          >
            {{ group.title }} · {{ group.count }}
          </v-chip>
        </div>
        <div class="symbol-grid">
          <button
            v-for="item in props.items"
            :key="item.id"
            type="button"
            class="symbol-grid__item"
            :class="{ 'symbol-grid__item--active': props.asset?.id === item.id }"
            :title="item.name"
            @click="emit('pick', item)"
          >
            <FileImage
              v-if="thumbOf(item)"
              :public-id="thumbOf(item)"
              :alt="item.name"
              width="100%"
              height="64"
              cover
            />
            <span class="symbol-grid__label">{{ item.name }}</span>
          </button>
        </div>
        <v-btn
          block
          size="small"
          variant="tonal"
          prepend-icon="mdi-image-multiple"
          class="mt-2"
          @click="libraryOpen = true"
        >
          Из библиотеки
        </v-btn>
      </v-card-text>
    </v-card>

    <v-card v-if="props.asset" variant="outlined" class="mt-2">
      <v-card-title class="symbol-panel__title text-body-2">
        <span class="symbol-panel__armed">Кисть: {{ armedTitle }}</span>
      </v-card-title>
      <v-card-text class="symbol-panel__body">
        <MapSymbolControls
          :scale="props.scale"
          :rotation="props.rotation"
          :mirror="props.mirror"
          @set-scale="(value) => emit('set-scale', value)"
          @set-rotation="(value) => emit('set-rotation', value)"
          @set-mirror="(value) => emit('set-mirror', value)"
        />
        <div class="symbol-panel__row mt-2">
          <span class="text-caption">Шаг кисти</span>
          <span class="text-caption text-medium-emphasis">{{ props.spacing }}%</span>
        </div>
        <v-slider
          :model-value="props.spacing"
          :min="MAP_SYMBOL_BRUSH.spacingMin"
          :max="MAP_SYMBOL_BRUSH.spacingMax"
          :step="5"
          density="compact"
          hide-details
          @update:model-value="setSpacing"
        />
      </v-card-text>
    </v-card>

    <v-card
      v-if="props.selected && (props.selected.nodeId === null || props.selected.nodeId === undefined)"
      variant="outlined"
      class="mt-2"
    >
      <v-card-title class="symbol-panel__title text-body-2">
        <span>Выбран: {{ selectedTitle }}</span>
      </v-card-title>
      <v-card-text class="symbol-panel__body">
        <MapSymbolControls
          :scale="props.selected.scale"
          :rotation="props.selected.rotation"
          :mirror="props.selected.mirror"
          @set-scale="(value) => emit('update-selected', { scale: value })"
          @set-rotation="(value) => emit('update-selected', { rotation: value })"
          @set-mirror="(value) => emit('update-selected', { mirror: value })"
        />
        <div class="d-flex ga-2 mt-2">
          <v-btn size="small" color="error" variant="tonal" prepend-icon="mdi-delete" @click="emit('remove')">
            Удалить
          </v-btn>
          <v-btn size="small" variant="text" @click="emit('deselect')">Снять</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mt-2">
      <v-card-title class="symbol-panel__title text-body-2">
        <span>Рассыпка по области</span>
      </v-card-title>
      <v-card-text class="symbol-panel__body">
        <v-select
          v-model="scatterAreaId"
          :items="props.areas"
          item-title="title"
          item-value="value"
          label="Область"
          variant="outlined"
          density="compact"
          hide-details
        />
        <v-select
          :model-value="scatterPreset"
          :items="props.scatterOptions"
          item-title="title"
          item-value="value"
          label="Пресет"
          variant="outlined"
          density="compact"
          hide-details
          class="mt-2"
          @update:model-value="onScatterPresetChange"
        />
        <v-select
          v-model="scatterCodes"
          :items="scatterAssets"
          item-title="title"
          item-value="value"
          label="Деревья / набор"
          variant="outlined"
          density="compact"
          multiple
          chips
          closable-chips
          hide-details
          class="mt-2"
        />
        <p class="text-caption text-medium-emphasis mt-1">
          Пресет — быстрый старт; набор можно менять. Ручная смесь делится поровну.
        </p>
        <v-slider
          v-model.number="scatterDensity"
          :min="MAP_SCATTER_LIMITS.density.min"
          :max="MAP_SCATTER_LIMITS.density.max"
          :step="1"
          density="compact"
          hide-details
          label="Плотность, штампов на 10 000 px²"
          class="mt-2"
        />
        <v-slider
          v-model.number="scatterScale"
          :min="MAP_SCATTER_LIMITS.scale.min"
          :max="MAP_SCATTER_LIMITS.scale.max"
          :step="5"
          density="compact"
          hide-details
          label="Размер, %"
        />
        <v-text-field
          v-model.number="scatterSeed"
          type="number"
          :min="MAP_SCATTER_LIMITS.seed.min"
          :max="MAP_SCATTER_LIMITS.seed.max"
          label="Зерно (0 — по id области)"
          variant="outlined"
          density="compact"
          hide-details
          class="mt-2"
        />
        <v-btn
          block
          size="small"
          color="primary"
          variant="tonal"
          prepend-icon="mdi-scatter-plot"
          class="mt-2"
          :disabled="scatterAreaId === null || scatterPreset === null"
          @click="emitScatter"
        >
          Рассыпать
        </v-btn>
        <p v-if="props.scatterResult" class="text-caption text-success mt-2">{{ props.scatterResult }}</p>
        <p v-else class="text-caption text-medium-emphasis mt-2">
          Штампы ставятся внутри контура области одной операцией; Ctrl+Z отменяет всю рассыпку.
        </p>
      </v-card-text>
    </v-card>

    <div class="text-caption text-medium-emphasis mt-2">
      Клик по карте ставит штамп, клик по штампу — выбирает. Набор вида ставит случайный вариант на каждый клик. Тяните,
      чтобы перенести; Alt+клик — поставить поверх; Delete — удалить.
    </div>

    <AssetLibraryDialog
      v-model="libraryOpen"
      :collection-module="MAP_SYMBOL_COLLECTION.module"
      :collection-code="MAP_SYMBOL_COLLECTION.code"
      :collection-title="MAP_SYMBOL_COLLECTION.title"
      @select="onLibrarySelect"
      @replace="emit('reload')"
    />
  </div>
</template>

<style scoped>
.symbol-panel {
  display: flex;
  flex-direction: column;
}

.symbol-panel__title {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 8px 12px;
}

.symbol-panel__body {
  padding: 8px 12px 12px;
}

.symbol-panel__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.symbol-panel__armed {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.symbol-kinds {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin-bottom: 6px;
}

.symbol-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px;
}

.symbol-grid__item {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  padding: 0;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  background: rgba(var(--v-theme-surface-variant), 0.35);
  cursor: pointer;
  text-align: left;
}

.symbol-grid__item--active {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 1px rgb(var(--v-theme-primary));
}

.symbol-grid__label {
  display: block;
  overflow: hidden;
  padding: 2px 4px;
  font-size: 11px;
  line-height: 1.3;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
