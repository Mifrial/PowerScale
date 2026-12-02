<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';
import { MAP_SYMBOL_BRUSH, MAP_SYMBOL_COLLECTION } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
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
  /** Выбранный на карте штамп. */
  selected: MapSymbol | null;
  scale: number;
  rotation: number;
  mirror: MapSymbolMirror;
  spacing: number;
}>();

const emit = defineEmits<{
  pick: [item: AssetItem];
  reload: [];
  'set-scale': [value: number];
  'set-rotation': [value: number];
  'set-mirror': [value: MapSymbolMirror];
  'set-spacing': [value: number];
  'update-selected': [fields: Partial<Pick<MapSymbol, 'scale' | 'rotation' | 'mirror'>>];
  remove: [];
  deselect: [];
}>();

const libraryOpen = ref(false);

const selectedTitle = computed(() => {
  const code = props.selected?.assetMeta.code;
  if (typeof code === 'string' && code !== '') return code;

  return 'штамп';
});

const armedTitle = computed(() => {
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

    <v-card v-if="props.selected" variant="outlined" class="mt-2">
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

    <div class="text-caption text-medium-emphasis mt-2">
      Клик по карте ставит штамп, клик по штампу — выбирает. Тяните, чтобы перенести; Alt+клик — поставить поверх;
      Delete — удалить.
    </div>

    <AssetLibraryDialog
      v-model="libraryOpen"
      :collection-module="MAP_SYMBOL_COLLECTION.module"
      :collection-code="MAP_SYMBOL_COLLECTION.code"
      :collection-title="MAP_SYMBOL_COLLECTION.title"
      @select="onLibrarySelect"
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
