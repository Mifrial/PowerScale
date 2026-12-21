<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapAreaDecor, MapDecorSet } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapAreaEdit } from '@/modules/Roleplay/Map/Dto/MapAreaEdit';
import type { MapSpriteAsset } from '@/modules/Roleplay/Map/Dto/MapSpriteAsset';
import type { MapSeedingShadow } from '@/modules/Roleplay/Map/Enum/MapSeedingShadow';
import type { MapAreaGroup } from '@/modules/Roleplay/Map/Dto/MapAreaGroup';
import type { MapAreaLayer } from '@/modules/Roleplay/Map/Enum/MapAreaLayer';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import { MAP_AREA_PRESETS } from '@/modules/Roleplay/Map/Constant/Map/MAP_AREA_PRESETS';
import { MAP_NODE_ICON_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_NODE_ICON_OPTIONS';
import {
  MAP_DECOR_LIMITS,
  MAP_DECOR_OPTIONS,
  MAP_DECOR_SETS,
  isMapDecorSet,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';
import { MAP_FILL_OPACITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_FILL_OPACITY';
import {
  MAP_SEEDING_DEFAULTS,
  MAP_SEEDING_LIMITS,
  MAP_SEEDING_OPTIONS,
  MAP_SEEDING_PRESETS,
  MAP_SEEDING_SHADOW_OPTIONS,
  isMapSeedingPreset,
  seedingShares,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SEEDING';
import { MAP_AREA_STROKE } from '@/modules/Roleplay/Map/Constant/Map/MAP_AREA_STROKE';
import {
  MAP_AREA_DEFAULT_COLOR,
  MAP_SPEED_DEFAULT,
  speedFromInput,
  speedToInput,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SPEED';
import { clampInt } from '@/modules/Roleplay/Map/Utils/clampInt';
import { autoStrokeColor } from '@/modules/Roleplay/Map/Utils/color';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
  area: MapArea | null;
  node: MapNode | null;
  groups: MapAreaGroup[];
  mapOptions: MapSummary[];
  mapFillOpacity: number;
  submitting: boolean;
  /** Спрайты библиотеки для засева области. */
  spriteAssets: MapSpriteAsset[];
}>();

const emit = defineEmits<{
  submit: [edit: MapAreaEdit];
  remove: [areaId: number];
}>();

const form = reactive({
  layer: 'object' as MapAreaLayer,
  color: MAP_AREA_DEFAULT_COLOR,
  strokeEnabled: true,
  stroke: autoStrokeColor(MAP_AREA_DEFAULT_COLOR, MAP_AREA_STROKE.autoDarken),
  strokeWidth: MAP_AREA_STROKE.defaultWidth as number,
  speed: 0,
  label: '',
  groupId: null as number | null,
  sortOrder: 0,
  fillOpacityOverride: false,
  fillOpacity: Number(MAP_FILL_OPACITY.default),
  decorEnabled: false,
  decorSet: 'grass' as MapDecorSet,
  decorDensity: 0,
  decorScale: 100,
  decorJitter: 90,
  decorSeed: 0,
  seedingEnabled: false,
  seedingPreset: null as string | null,
  seedingCodes: [] as string[],
  /** Доли из сохранённого засева: правка смеси не должна уравнивать их молча. */
  seedingLoadedShares: {} as Record<string, number>,
  seedingDensity: MAP_SEEDING_DEFAULTS.density,
  seedingScaleMin: MAP_SEEDING_DEFAULTS.scaleMin,
  seedingScaleMax: MAP_SEEDING_DEFAULTS.scaleMax,
  seedingClump: MAP_SEEDING_DEFAULTS.clump,
  seedingJitter: MAP_SEEDING_DEFAULTS.jitter,
  seedingSeed: MAP_SEEDING_DEFAULTS.seed,
  seedingShadow: MAP_SEEDING_DEFAULTS.shadow as MapSeedingShadow,
  seedingAvoidLines: MAP_SEEDING_DEFAULTS.avoidLines,
  hasPlace: false,
  placeName: '',
  shortInfo: '',
  publicInfo: '',
  gmInfo: '',
  icon: '',
  linkedMapId: null as number | null,
});

const preset = ref<string | null>(null);

const groupOptions = computed(() => [
  ...props.groups.map((group) => ({ title: group.label || 'Группа', value: group.id })),
]);

const presetOptions = computed(() =>
  MAP_AREA_PRESETS.map((item) => ({
    title: item.title,
    value: item.code,
    subtitle: item.layer === 'object' ? 'объект' : 'поверхность',
  })),
);

const seedingAssetOptions = computed(() =>
  props.spriteAssets
    .filter((asset) => asset.code !== '')
    .map((asset) => ({ value: asset.code, title: asset.name || asset.code })),
);

const seedingCodes = computed(() => new Set(props.spriteAssets.map((asset) => asset.code)));

const seedingPresetOptions = computed(() =>
  MAP_SEEDING_OPTIONS.filter((option) =>
    MAP_SEEDING_PRESETS[option.value].codes.some((code) => seedingCodes.value.has(code)),
  ),
);

const linkOptions = computed<MapLinkTarget[]>(() => {
  const options = props.mapOptions.map((candidate) => ({
    id: candidate.id,
    name: candidate.name,
    isArchived: candidate.isArchived,
  }));
  const current = props.node?.linkedMap;
  if (current && !options.some((candidate) => candidate.id === current.id)) options.push(current);

  return options;
});

/** Видимая цель для немедленного показа в панели до сохранения. */
function getSelectedLink(): MapLinkTarget | null {
  const id = form.linkedMapId;
  if (typeof id !== 'number') return null;
  const found = linkOptions.value.find((candidate) => candidate.id === id);

  return found ?? null;
}

const layerOptions: { title: string; value: MapAreaLayer }[] = [
  { title: 'Объект', value: 'object' },
  { title: 'Поверхность', value: 'surface' },
];

watch(open, (value) => {
  if (!value) return;
  preset.value = null;
  form.layer = props.area?.layer ?? 'object';
  form.color = props.area?.color ?? MAP_AREA_DEFAULT_COLOR;
  form.strokeEnabled = props.area ? (props.area.stroke ?? '') !== '' : true;
  form.stroke = props.area?.stroke || autoStrokeColor(form.color, MAP_AREA_STROKE.autoDarken);
  form.strokeWidth = props.area?.strokeWidth ?? MAP_AREA_STROKE.defaultWidth;
  form.speed = speedToInput(props.area?.speed ?? (form.layer === 'surface' ? MAP_SPEED_DEFAULT : 0));
  form.label = props.area?.label ?? '';
  form.groupId = props.area?.groupId ?? null;
  form.sortOrder = props.area?.sortOrder ?? 0;
  form.fillOpacityOverride = props.area?.decor?.fillOpacity !== undefined;
  form.fillOpacity = props.area?.decor?.fillOpacity ?? props.mapFillOpacity;
  loadDecor(props.area?.decor);
  form.hasPlace = props.node !== null;
  form.placeName = props.node?.name ?? '';
  form.shortInfo = props.node?.shortInfo ?? '';
  form.publicInfo = props.node?.publicInfo ?? '';
  form.gmInfo = props.node?.gmInfo ?? '';
  form.icon = props.node?.icon ?? '';
  form.linkedMapId = props.node?.linkedMapId ?? null;
});

function applyPreset(code: string | null): void {
  preset.value = code;
  const found = MAP_AREA_PRESETS.find((item) => item.code === code);
  if (!found) return;
  form.layer = found.layer;
  form.color = found.color;
  form.strokeEnabled = true;
  form.stroke = autoStrokeColor(found.color, MAP_AREA_STROKE.autoDarken);
  form.speed = speedToInput(found.speed);
  loadDecor(found.decor);
  if (form.label.trim() === '') {
    form.label = found.title;
  }
}

/** Заполняет поля декора: из области или из шаблона; без набора — выключает. */
function loadDecor(decor: MapAreaDecor | undefined): void {
  loadSeeding(decor);
  if (!decor?.set || !isMapDecorSet(decor.set)) {
    form.decorEnabled = false;
    applyDecorDefaults('grass');

    return;
  }

  form.decorEnabled = true;
  form.decorSet = decor.set;
  const info = MAP_DECOR_SETS[decor.set];
  form.decorDensity = decor.density ?? info.density;
  form.decorScale = decor.scale ?? info.scale;
  form.decorJitter = decor.jitter ?? info.jitter;
  form.decorSeed = decor.seed ?? 0;
}

/** Заполняет поля засева; без спрайтов — выключает. */
function loadSeeding(decor: MapAreaDecor | undefined): void {
  const seeding = decor?.seeding;
  if (!seeding || seeding.sprites.length === 0) {
    form.seedingEnabled = false;
    form.seedingPreset = null;
    form.seedingCodes = [];
    form.seedingLoadedShares = {};
    applySeedingDefaults();

    return;
  }

  form.seedingEnabled = true;
  form.seedingCodes = seeding.sprites.map((sprite) => sprite.code);
  form.seedingLoadedShares = Object.fromEntries(seeding.sprites.map((sprite) => [sprite.code, sprite.share]));
  form.seedingDensity = seeding.density;
  form.seedingScaleMin = seeding.scaleMin;
  form.seedingScaleMax = seeding.scaleMax;
  form.seedingClump = seeding.clump;
  form.seedingJitter = seeding.jitter;
  form.seedingSeed = seeding.seed;
  form.seedingShadow = seeding.shadow ?? MAP_SEEDING_DEFAULTS.shadow;
  form.seedingAvoidLines = seeding.avoidLines ?? MAP_SEEDING_DEFAULTS.avoidLines;
  form.seedingPreset = null;
}

function applySeedingDefaults(): void {
  form.seedingDensity = MAP_SEEDING_DEFAULTS.density;
  form.seedingScaleMin = MAP_SEEDING_DEFAULTS.scaleMin;
  form.seedingScaleMax = MAP_SEEDING_DEFAULTS.scaleMax;
  form.seedingClump = MAP_SEEDING_DEFAULTS.clump;
  form.seedingJitter = MAP_SEEDING_DEFAULTS.jitter;
  form.seedingSeed = MAP_SEEDING_DEFAULTS.seed;
  form.seedingShadow = MAP_SEEDING_DEFAULTS.shadow;
  form.seedingAvoidLines = MAP_SEEDING_DEFAULTS.avoidLines;
}

function applySeedingPreset(code: string | null): void {
  form.seedingPreset = code;
  if (!isMapSeedingPreset(code)) return;
  const preset = MAP_SEEDING_PRESETS[code];
  const codes = preset.codes.filter((asset) => seedingCodes.value.has(asset));
  form.seedingCodes = codes;
  form.seedingLoadedShares = Object.fromEntries(seedingShares(codes).map((sprite) => [sprite.code, sprite.share]));
  form.seedingDensity = preset.density;
  form.seedingScaleMin = preset.scaleMin;
  form.seedingScaleMax = preset.scaleMax;
  form.seedingClump = preset.clump;
}

/** Включение засева сразу даёт лес, а не пустую смесь. */
function onSeedingToggle(value: boolean | null): void {
  if (value !== true || form.seedingCodes.length > 0) return;
  const preset = seedingPresetOptions.value[0]?.value;
  if (preset !== undefined) applySeedingPreset(preset);
}

/** Стартовые значения набора: смена набора не должна оставлять чужую плотность. */
function applyDecorDefaults(set: MapDecorSet): void {
  const info = MAP_DECOR_SETS[set];
  form.decorSet = set;
  form.decorDensity = info.density;
  form.decorScale = info.scale;
  form.decorJitter = info.jitter;
}

function onDecorSetChange(value: MapDecorSet | null): void {
  if (value && isMapDecorSet(value)) {
    applyDecorDefaults(value);
  }
}

function submit(): void {
  const decor: MapAreaDecor = {};
  if (form.fillOpacityOverride) {
    decor.fillOpacity = clampInt(form.fillOpacity, MAP_FILL_OPACITY.min, MAP_FILL_OPACITY.max, props.mapFillOpacity);
  }

  if (form.decorEnabled) {
    const info = MAP_DECOR_SETS[form.decorSet];
    decor.set = form.decorSet;
    decor.density = clampInt(
      form.decorDensity,
      MAP_DECOR_LIMITS.density.min,
      MAP_DECOR_LIMITS.density.max,
      info.density,
    );
    decor.scale = clampInt(form.decorScale, MAP_DECOR_LIMITS.scale.min, MAP_DECOR_LIMITS.scale.max, info.scale);
    decor.jitter = clampInt(form.decorJitter, MAP_DECOR_LIMITS.jitter.min, MAP_DECOR_LIMITS.jitter.max, info.jitter);
    decor.seed = clampInt(form.decorSeed, MAP_DECOR_LIMITS.seed.min, MAP_DECOR_LIMITS.seed.max, 0);
  }

  if (form.seedingEnabled) {
    const codes = form.seedingCodes;
    if (codes.length > 0) {
      const scaleMin = clampInt(
        form.seedingScaleMin,
        MAP_SEEDING_LIMITS.scale.min,
        MAP_SEEDING_LIMITS.scale.max,
        MAP_SEEDING_DEFAULTS.scaleMin,
      );
      decor.seeding = {
        sprites: codes.map((code) => ({
          code,
          // Доли сохранённого засева важнее уравнивания: так пресет с
          // акцентом кипариса не превращается в равную смесь после правки.
          share: form.seedingLoadedShares[code] ?? Math.max(1, Math.floor(100 / codes.length)),
        })),
        density: clampInt(
          form.seedingDensity,
          MAP_SEEDING_LIMITS.density.min,
          MAP_SEEDING_LIMITS.density.max,
          MAP_SEEDING_DEFAULTS.density,
        ),
        scaleMin,
        scaleMax: Math.max(
          scaleMin,
          clampInt(
            form.seedingScaleMax,
            MAP_SEEDING_LIMITS.scale.min,
            MAP_SEEDING_LIMITS.scale.max,
            MAP_SEEDING_DEFAULTS.scaleMax,
          ),
        ),
        clump: clampInt(
          form.seedingClump,
          MAP_SEEDING_LIMITS.clump.min,
          MAP_SEEDING_LIMITS.clump.max,
          MAP_SEEDING_DEFAULTS.clump,
        ),
        jitter: clampInt(
          form.seedingJitter,
          MAP_SEEDING_LIMITS.jitter.min,
          MAP_SEEDING_LIMITS.jitter.max,
          MAP_SEEDING_DEFAULTS.jitter,
        ),
        seed: clampInt(
          form.seedingSeed,
          MAP_SEEDING_LIMITS.seed.min,
          MAP_SEEDING_LIMITS.seed.max,
          MAP_SEEDING_DEFAULTS.seed,
        ),
        shadow: form.seedingShadow,
        avoidLines: form.seedingAvoidLines,
      };
    }
  }

  emit('submit', {
    layer: form.layer,
    color: form.color.trim() || MAP_AREA_DEFAULT_COLOR,
    stroke:
      form.layer === 'object' && form.strokeEnabled
        ? /^#[0-9a-fA-F]{6}$/.test(form.stroke.trim())
          ? form.stroke.trim().toLowerCase()
          : autoStrokeColor(form.color.trim() || MAP_AREA_DEFAULT_COLOR, MAP_AREA_STROKE.autoDarken)
        : '',
    strokeWidth: clampInt(
      form.strokeWidth,
      MAP_AREA_STROKE.minWidth,
      MAP_AREA_STROKE.maxWidth,
      MAP_AREA_STROKE.defaultWidth,
    ),
    speed: speedFromInput(Number(form.speed)),
    decor,
    label: form.label.trim(),
    nodeId: props.area?.nodeId ?? null,
    groupId: form.groupId,
    sortOrder: form.sortOrder,
    place: form.hasPlace
      ? {
          name: form.placeName.trim() || form.label.trim() || 'Место',
          shortInfo: form.shortInfo.trim(),
          publicInfo: form.publicInfo.trim(),
          gmInfo: form.gmInfo.trim(),
          icon: form.icon.trim(),
          linkedMapId: typeof form.linkedMapId === 'number' ? form.linkedMapId : null,
          linkedMap: getSelectedLink(),
        }
      : null,
  });
}

function remove(): void {
  if (props.area) emit('remove', props.area.id);
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" :persistent="props.submitting">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">
        {{ props.area ? 'Область карты' : 'Новая область' }}
      </v-card-title>
      <v-card-text>
        <v-select
          :model-value="preset"
          :items="presetOptions"
          item-title="title"
          item-value="value"
          label="Шаблон"
          variant="outlined"
          density="comfortable"
          clearable
          @update:model-value="applyPreset"
        />
        <v-select
          v-model="form.layer"
          :items="layerOptions"
          item-title="title"
          item-value="value"
          label="Слой"
          variant="outlined"
          density="comfortable"
          class="mt-3"
        />
        <div class="d-flex align-center ga-2 mt-3">
          <input v-model="form.color" type="color" class="map-color" aria-label="Цвет области" />
          <v-text-field v-model="form.color" label="Цвет" variant="outlined" density="comfortable" hide-details />
        </div>
        <v-switch
          v-if="form.layer === 'object'"
          v-model="form.strokeEnabled"
          label="Граница"
          color="primary"
          density="compact"
          hide-details
          class="mt-2"
        />
        <template v-if="form.layer === 'object' && form.strokeEnabled">
          <div class="d-flex align-center ga-2 mt-1">
            <input v-model="form.stroke" type="color" class="map-color" aria-label="Цвет границы" />
            <v-text-field
              v-model="form.stroke"
              label="Цвет границы"
              variant="outlined"
              density="comfortable"
              hide-details
            />
          </div>
          <v-slider
            v-model.number="form.strokeWidth"
            :min="MAP_AREA_STROKE.minWidth"
            :max="MAP_AREA_STROKE.maxWidth"
            :step="1"
            thumb-label
            color="primary"
            label="Толщина границы, px"
            density="compact"
            hide-details
            class="mt-1"
          />
        </template>
        <v-text-field
          v-model.number="form.speed"
          type="number"
          min="0"
          max="100"
          step="1"
          label="Скорость (0 — непроходимо)"
          variant="outlined"
          density="comfortable"
          class="mt-3"
        />
        <p class="text-caption text-medium-emphasis mt-1">
          50 — обычная земля, 70 — грунтовая дорога, 100 — каменная; лес 20, брод 10, река 4.
        </p>
        <v-text-field v-model="form.label" label="Подпись" variant="outlined" density="comfortable" class="mt-3" />
        <v-select
          v-model="form.groupId"
          :items="groupOptions"
          item-title="title"
          item-value="value"
          label="Группа"
          variant="outlined"
          density="comfortable"
          clearable
          class="mt-3"
        />

        <v-divider class="my-4" />
        <div class="text-body-2 mb-2">Заливка</div>
        <v-switch
          v-model="form.fillOpacityOverride"
          label="Своя плотность заливки"
          color="primary"
          density="compact"
          hide-details
        />
        <v-slider
          v-if="form.fillOpacityOverride"
          v-model.number="form.fillOpacity"
          :min="MAP_FILL_OPACITY.min"
          :max="MAP_FILL_OPACITY.max"
          :step="1"
          thumb-label
          color="primary"
          label="Плотность, %"
        />
        <p v-else class="text-caption text-medium-emphasis mt-1">
          Наследует плотность карты: {{ props.mapFillOpacity }} %.
        </p>

        <v-divider class="my-4" />
        <div class="text-body-2 mb-2">Декор символами</div>
        <v-switch
          v-model="form.decorEnabled"
          label="Рассыпать символы по области"
          color="primary"
          density="compact"
          hide-details
        />
        <template v-if="form.decorEnabled">
          <v-select
            :model-value="form.decorSet"
            :items="MAP_DECOR_OPTIONS"
            item-title="title"
            item-value="value"
            label="Набор"
            variant="outlined"
            density="comfortable"
            class="mt-3"
            @update:model-value="onDecorSetChange"
          />
          <v-slider
            v-model.number="form.decorDensity"
            :min="MAP_DECOR_LIMITS.density.min"
            :max="MAP_DECOR_LIMITS.density.max"
            :step="1"
            thumb-label
            color="primary"
            label="Плотность, символов на 10 000 px²"
          />
          <v-slider
            v-model.number="form.decorScale"
            :min="MAP_DECOR_LIMITS.scale.min"
            :max="MAP_DECOR_LIMITS.scale.max"
            :step="1"
            thumb-label
            color="primary"
            label="Размер символа, %"
          />
          <v-slider
            v-model.number="form.decorJitter"
            :min="MAP_DECOR_LIMITS.jitter.min"
            :max="MAP_DECOR_LIMITS.jitter.max"
            :step="1"
            thumb-label
            color="primary"
            label="Разброс позиции, %"
          />
          <v-text-field
            v-model.number="form.decorSeed"
            type="number"
            :min="MAP_DECOR_LIMITS.seed.min"
            :max="MAP_DECOR_LIMITS.seed.max"
            label="Зерно раскладки (0 — по id области)"
            variant="outlined"
            density="comfortable"
            hide-details
          />
          <p class="text-caption text-medium-emphasis mt-2">
            Символы детерминированы зерном и могут выходить за контур — так край не выглядит обрезанным. Декор только
            визуальный: маршрут, проходимость и стоимость не меняются.
          </p>
        </template>

        <v-divider class="my-4" />
        <div class="text-body-2 mb-2">Засев спрайтами</div>
        <v-switch
          v-model="form.seedingEnabled"
          label="Засеять область деревьями"
          color="primary"
          density="compact"
          hide-details
          @update:model-value="onSeedingToggle"
        />
        <template v-if="form.seedingEnabled">
          <v-select
            v-model="form.seedingPreset"
            :items="seedingPresetOptions"
            item-title="title"
            item-value="value"
            label="Пресет засева"
            variant="outlined"
            density="comfortable"
            clearable
            class="mt-3"
            @update:model-value="applySeedingPreset"
          />
          <v-select
            v-model="form.seedingCodes"
            :items="seedingAssetOptions"
            item-title="title"
            item-value="value"
            label="Деревья / набор"
            variant="outlined"
            density="comfortable"
            multiple
            chips
            closable-chips
            class="mt-3"
          />
          <v-slider
            v-model.number="form.seedingDensity"
            :min="MAP_SEEDING_LIMITS.density.min"
            :max="MAP_SEEDING_LIMITS.density.max"
            :step="1"
            thumb-label
            color="primary"
            label="Плотность, спрайтов на 10 000 px²"
          />
          <v-row dense>
            <v-col cols="6">
              <v-text-field
                v-model.number="form.seedingScaleMin"
                type="number"
                :min="MAP_SEEDING_LIMITS.scale.min"
                :max="MAP_SEEDING_LIMITS.scale.max"
                label="Размер от, %"
                variant="outlined"
                density="comfortable"
                hide-details
              />
            </v-col>
            <v-col cols="6">
              <v-text-field
                v-model.number="form.seedingScaleMax"
                type="number"
                :min="MAP_SEEDING_LIMITS.scale.min"
                :max="MAP_SEEDING_LIMITS.scale.max"
                label="Размер до, %"
                variant="outlined"
                density="comfortable"
                hide-details
              />
            </v-col>
          </v-row>
          <v-slider
            v-model.number="form.seedingClump"
            :min="MAP_SEEDING_LIMITS.clump.min"
            :max="MAP_SEEDING_LIMITS.clump.max"
            :step="1"
            thumb-label
            color="primary"
            label="Скучкованность, %"
          />
          <v-slider
            v-model.number="form.seedingJitter"
            :min="MAP_SEEDING_LIMITS.jitter.min"
            :max="MAP_SEEDING_LIMITS.jitter.max"
            :step="1"
            thumb-label
            color="primary"
            label="Разброс позиции, %"
          />
          <v-text-field
            v-model.number="form.seedingSeed"
            type="number"
            :min="MAP_SEEDING_LIMITS.seed.min"
            :max="MAP_SEEDING_LIMITS.seed.max"
            label="Зерно засева (0 — по id области)"
            variant="outlined"
            density="comfortable"
            hide-details
          />
          <v-select
            v-model="form.seedingShadow"
            :items="MAP_SEEDING_SHADOW_OPTIONS"
            item-title="title"
            item-value="value"
            label="Тени деревьев"
            variant="outlined"
            density="comfortable"
            class="mt-3"
          />
          <p class="text-caption text-medium-emphasis mt-1">
            «У открытого края» — мягкая тень только на кромке массива; в чаще глубину дают заливка и кроны. «У всех
            деревьев» добавляет контактную тень каждому стволу.
          </p>
          <v-switch
            v-model="form.seedingAvoidLines"
            label="Не сажать деревья на дороги и реки"
            color="primary"
            density="compact"
            hide-details
            class="mt-3"
          />
          <p class="text-caption text-medium-emphasis mt-1">
            Низ ствола остаётся на траве; крона по-прежнему может нависать над водой и дорогой.
          </p>
          <p class="text-caption text-medium-emphasis mt-2">
            Деревья производные: смена плотности, смеси или зерна сразу даёт новый лес, а в сохранении лежат только
            настройки. Отдельные деревья не выбираются — для одиночных есть штампы.
          </p>
        </template>

        <v-divider class="my-4" />
        <v-switch
          v-model="form.hasPlace"
          label="Это место с информацией"
          color="primary"
          density="compact"
          hide-details
        />
        <template v-if="form.hasPlace">
          <v-row dense class="mt-2">
            <v-col cols="12" sm="8">
              <v-text-field v-model="form.placeName" label="Имя места" variant="outlined" density="comfortable" />
            </v-col>
            <v-col cols="12" sm="4">
              <v-combobox
                v-model="form.icon"
                :items="MAP_NODE_ICON_OPTIONS"
                item-title="title"
                item-value="value"
                label="Иконка"
                variant="outlined"
                density="comfortable"
                clearable
                hide-details
              />
            </v-col>
          </v-row>
          <v-textarea
            v-model="form.shortInfo"
            label="Короткая информация"
            variant="outlined"
            density="comfortable"
            rows="2"
            class="mt-2"
          />
          <v-textarea
            v-model="form.publicInfo"
            label="Раскрываемая информация"
            variant="outlined"
            density="comfortable"
            rows="2"
            class="mt-2"
          />
          <v-textarea
            v-model="form.gmInfo"
            label="Информация ведущего"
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
        </template>
      </v-card-text>
      <v-card-actions>
        <v-btn
          v-if="props.area"
          color="error"
          variant="text"
          :disabled="props.submitting"
          prepend-icon="mdi-delete-outline"
          @click="remove"
        >
          Удалить
        </v-btn>
        <v-spacer />
        <v-btn variant="text" :disabled="props.submitting" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :loading="props.submitting" @click="submit">Применить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.map-color {
  width: 48px;
  height: 40px;
  flex: 0 0 48px;
  padding: 0;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.24);
  border-radius: 4px;
  background: transparent;
}
</style>
