<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapSettlementEdit } from '@/modules/Roleplay/Map/Dto/MapSettlementEdit';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { MapSymbol, MapSymbolContourZone, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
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
  /** Можно ли записать вид в шаблон ассета. */
  canSaveTemplate: boolean;
  /** Идёт запись шаблона. */
  templateSaving: boolean;
  submitting: boolean;
}>();

const emit = defineEmits<{
  update: [edit: MapSettlementEdit];
  remove: [];
  deselect: [];
  'update-selected': [fields: Partial<Pick<MapSymbol, 'trampled'>>];
  beginFootprint: [zone: MapSymbolContourZone];
  fitFootprint: [zone: MapSymbolContourZone];
  finishFootprint: [];
  cancelFootprint: [];
  clearFootprint: [zone: MapSymbolContourZone];
  saveTemplate: [];
  'smooth-footprint': [];
  'corner-footprint': [];
  'reset-footprint': [];
  'remove-footprint-point': [];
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

/** Контуры поселения: силуэт, площадка земли и нарисованная тень. */
const contourZones = computed((): { value: MapSymbolContourZone; label: string; has: boolean; clear: string }[] => [
  { value: 'base', label: 'Силуэт', has: hasFootprint.value, clear: 'Убрать' },
  {
    value: 'trampled',
    label: 'Утоптанная земля',
    has: (props.symbol.trampledFootprint ?? []).length >= 3,
    clear: 'Сбросить',
  },
  {
    value: 'shadow',
    label: 'Тень',
    has: (props.symbol.shadowFootprint ?? []).length >= 3,
    clear: 'Убрать',
  },
]);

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

      <div class="settlement-inspector__trampled">
        <v-switch
          :model-value="props.symbol.trampled === true"
          color="primary"
          density="compact"
          hide-details
          label="Утоптанная земля"
          @update:model-value="(value) => emit('update-selected', { trampled: value === true })"
        />
        <v-btn
          size="small"
          variant="text"
          prepend-icon="mdi-content-save-outline"
          :disabled="!props.canSaveTemplate || props.templateSaving"
          :title="
            props.canSaveTemplate
              ? 'Запомнить силуэт, землю и тень в шаблон ассета'
              : 'Общий ассет: нужны права администратора'
          "
          @click="emit('saveTemplate')"
        >
          В шаблон ассета
        </v-btn>
      </div>

      <div class="settlement-inspector__contours">
        <div v-for="zone in contourZones" :key="zone.value" class="settlement-inspector__contour">
          <span class="text-caption">{{ zone.label }}</span>
          <v-btn
            size="small"
            variant="tonal"
            prepend-icon="mdi-vector-polygon"
            :disabled="props.footprintEditing"
            @click="emit('beginFootprint', zone.value)"
          >
            {{ zone.has ? 'Редактировать' : 'Нарисовать' }}
          </v-btn>
          <v-btn
            size="small"
            variant="text"
            prepend-icon="mdi-auto-fix"
            :disabled="props.footprintEditing"
            @click="emit('fitFootprint', zone.value)"
          >
            По силуэту
          </v-btn>
          <v-btn
            v-if="zone.has"
            size="small"
            color="error"
            variant="text"
            prepend-icon="mdi-delete-outline"
            :disabled="props.footprintEditing"
            @click="emit('clearFootprint', zone.value)"
          >
            {{ zone.clear }}
          </v-btn>
        </div>
      </div>
      <div class="text-caption text-medium-emphasis">
        Контуры едут вместе со штампом. Силуэт запрещает деревья и ловит клик по городу; земля и тень — только рисунок.
        «Сбросить» у земли возвращает ей контур силуэта.
      </div>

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
          <v-btn
            size="small"
            variant="tonal"
            prepend-icon="mdi-auto-fix"
            title="Сгладить: ручки по соседним вершинам"
            @click="emit('smooth-footprint')"
          >
            Сгладить
          </v-btn>
          <v-btn
            size="small"
            variant="tonal"
            prepend-icon="mdi-vector-corner"
            title="Прямые рёбра многоугольника"
            @click="emit('corner-footprint')"
          >
            Углы
          </v-btn>
          <v-btn
            size="small"
            variant="text"
            prepend-icon="mdi-vector-polygon"
            title="Начать с пустого места: вершины ставятся кликами"
            @click="emit('reset-footprint')"
          >
            С нуля
          </v-btn>
          <v-btn
            size="small"
            variant="text"
            prepend-icon="mdi-delete-outline"
            title="Удалить выбранную вершину (Delete)"
            @click="emit('remove-footprint-point')"
          >
            Удалить точку
          </v-btn>
          <span class="text-caption text-medium-emphasis">
            Клик по карте ставит или вставляет вершину в ближайшее ребро. Delete удаляет вершину. Enter или двойной клик
            — готово, Esc — отмена
          </span>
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
.settlement-inspector__actions,
.settlement-inspector__trampled,
.settlement-inspector__contours {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.settlement-inspector__contours {
  flex-direction: column;
  align-items: stretch;
  gap: 6px;
}

.settlement-inspector__trampled {
  justify-content: space-between;
}

.settlement-inspector__contour {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.settlement-inspector__contour > .text-caption {
  min-width: 132px;
}
</style>
