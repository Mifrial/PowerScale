<script setup lang="ts">
import { computed } from 'vue';
import type { MapSymbol, MapSymbolContourZone } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { MAP_SYMBOL_MIRROR_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';

const TITLES: Record<string, string> = {
  'settle.city-01': 'Город',
  'settle.town-01': 'Городок',
  'settle.village-01': 'Село',
  'settle.fortress-01': 'Крепость',
  'settle.fort-01': 'Форт',
  'tree.cypress-01': 'Кипарис',
  'tree.olive-01': 'Олива',
};

const props = defineProps<{
  symbol: MapSymbol;
  /** Высота штампа в мире, px. */
  height: number;
  /** Идёт рисование контура. */
  footprintEditing: boolean;
  /** Какая зона редактируется: основание, передний план, земля или тень. */
  footprintZone: MapSymbolContourZone;
  /** Можно ли записать контур в шаблон ассета. */
  canSaveTemplate: boolean;
  /** Идёт запись шаблона. */
  templateSaving: boolean;
}>();

const open = defineModel<boolean>('open', { default: false });

const title = computed(() => {
  const code = String(props.symbol.assetMeta.code ?? '');

  return TITLES[code] ?? (code === '' ? 'Штамп' : code);
});

/** У горы контур — это основание: зона у подошвы, где деревья не растут. */
const isMountain = computed(() => props.symbol.assetMeta.kind === 'mountain');

const baseContour = computed(() => (props.symbol.footprint ?? []).length > 0);
const frontContour = computed(() => (props.symbol.front ?? []).length > 0);

/** Строки контуров горы: основание и передний план. */
const mountainZones = computed(() => [
  { value: 'base' as MapSymbolContourZone, label: 'Основание', has: baseContour.value },
  { value: 'front' as MapSymbolContourZone, label: 'Передний план', has: frontContour.value },
]);

const contourTitle = computed(() => (baseContour.value ? 'Перерисовать контур' : 'Нарисовать контур'));

/** Подсказка кнопки шаблона: у общего ассета прав может не хватить. */
const saveTemplateTitle = computed(() =>
  props.canSaveTemplate ? 'Запомнить контур в шаблон ассета' : 'Общий ассет: нужны права администратора',
);

const contourHint = computed(() => {
  const base =
    'Клик по карте ставит или вставляет вершину в ближайшее ребро, перетаскивание двигает. Delete удаляет вершину, Alt освобождает вторую ручку. Enter или двойной клик — готово, Esc — отмена';
  if (props.footprintZone === 'front') return `Зона, где деревья рисуются поверх горы. ${base}`;
  if (isMountain.value) return `Зона у подножия, где деревья не растут. ${base}`;

  return base;
});

const emit = defineEmits<{
  'set-height': [value: number];
  'update-selected': [fields: Partial<Pick<MapSymbol, 'scale' | 'rotation' | 'mirror'>>];
  remove: [];
  deselect: [];
  'begin-footprint': [zone: MapSymbolContourZone];
  'fit-footprint': [zone: MapSymbolContourZone];
  'finish-footprint': [];
  'cancel-footprint': [];
  'clear-footprint': [zone: MapSymbolContourZone];
  'save-template': [zone: MapSymbolContourZone];
  'smooth-footprint': [];
  'corner-footprint': [];
  'reset-footprint': [];
  'remove-footprint-point': [];
}>();

function onHeight(value: string | number): void {
  const height = Number(value);
  if (Number.isFinite(height) && height > 0) emit('set-height', height);
}

function setMirror(value: unknown): void {
  if (value === 'none' || value === 'x' || value === 'y') emit('update-selected', { mirror: value });
}
</script>

<template>
  <SlidePanel v-model="open" width="440px" :blocking="false" :close-on-escape="false">
    <div class="symbol-inspector">
      <div class="symbol-inspector__head">
        <v-chip size="small" color="primary" variant="tonal">{{ title }}</v-chip>
        <span class="text-caption text-medium-emphasis">Выбранный объект</span>
        <v-spacer />
        <v-btn size="x-small" variant="text" icon="mdi-close" title="Снять выбор" @click="emit('deselect')" />
      </div>

      <div class="symbol-inspector__size">
        <v-text-field
          :model-value="props.height"
          type="number"
          min="1"
          max="4000"
          step="1"
          label="Размер, px"
          variant="outlined"
          density="compact"
          hide-details
          suffix="px"
          @update:model-value="onHeight"
        />
        <v-text-field
          :model-value="props.symbol.rotation"
          type="number"
          min="0"
          max="359"
          step="1"
          label="Поворот, °"
          variant="outlined"
          density="compact"
          hide-details
          @update:model-value="(value) => emit('update-selected', { rotation: Number(value) })"
        />
      </div>

      <div class="symbol-inspector__mirror">
        <span class="text-caption">Зеркало</span>
        <v-btn-toggle
          :model-value="props.symbol.mirror"
          density="compact"
          variant="outlined"
          divided
          mandatory
          @update:model-value="setMirror"
        >
          <v-btn
            v-for="option in MAP_SYMBOL_MIRROR_OPTIONS"
            :key="option.value"
            :value="option.value"
            size="small"
            :title="option.title"
          >
            {{ option.title }}
          </v-btn>
        </v-btn-toggle>
      </div>

      <div class="symbol-inspector__actions">
        <template v-if="props.footprintEditing">
          <v-btn
            size="small"
            color="success"
            variant="tonal"
            prepend-icon="mdi-check"
            @click="emit('finish-footprint')"
          >
            Готово
          </v-btn>
          <v-btn size="small" variant="text" prepend-icon="mdi-close" @click="emit('cancel-footprint')">Отмена</v-btn>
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
          <span class="text-caption text-medium-emphasis">{{ contourHint }}</span>
        </template>
        <template v-else>
          <template v-if="isMountain">
            <div v-for="zone in mountainZones" :key="zone.value" class="symbol-inspector__contour">
              <span class="text-caption">{{ zone.label }}</span>
              <v-btn
                size="small"
                variant="tonal"
                prepend-icon="mdi-vector-polygon"
                @click="emit('begin-footprint', zone.value)"
              >
                {{ zone.has ? 'Редактировать' : 'Нарисовать' }}
              </v-btn>
              <v-btn
                v-if="zone.has"
                size="small"
                color="error"
                variant="text"
                prepend-icon="mdi-delete-outline"
                @click="emit('clear-footprint', zone.value)"
              >
                Убрать
              </v-btn>
              <v-btn
                v-if="zone.has"
                size="small"
                variant="text"
                icon="mdi-content-save-outline"
                :disabled="!props.canSaveTemplate || props.templateSaving"
                :title="saveTemplateTitle"
                aria-label="Запомнить контур в шаблон ассета"
                @click="emit('save-template', zone.value)"
              />
            </div>
          </template>
          <template v-else>
            <v-btn
              size="small"
              variant="tonal"
              prepend-icon="mdi-vector-polygon"
              @click="emit('begin-footprint', 'base')"
            >
              {{ contourTitle }}
            </v-btn>
            <v-btn
              v-if="!isMountain"
              size="small"
              variant="text"
              prepend-icon="mdi-auto-fix"
              @click="emit('fit-footprint', 'base')"
            >
              По силуэту
            </v-btn>
            <v-btn
              v-if="baseContour"
              size="small"
              color="error"
              variant="text"
              prepend-icon="mdi-delete-outline"
              @click="emit('clear-footprint', 'base')"
            >
              Убрать контур
            </v-btn>
            <v-btn
              v-if="baseContour"
              size="small"
              variant="text"
              icon="mdi-content-save-outline"
              :disabled="!props.canSaveTemplate || props.templateSaving"
              :title="saveTemplateTitle"
              aria-label="Запомнить контур в шаблон ассета"
              @click="emit('save-template', 'base')"
            />
          </template>
        </template>
        <v-spacer />
        <v-btn size="small" color="error" variant="tonal" prepend-icon="mdi-delete" @click="emit('remove')">
          Удалить
        </v-btn>
      </div>
    </div>
  </SlidePanel>
</template>

<style scoped>
.symbol-inspector {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 16px;
}

.symbol-inspector__head,
.symbol-inspector__size,
.symbol-inspector__mirror,
.symbol-inspector__actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.symbol-inspector__size > * {
  max-width: 220px;
}

.symbol-inspector__actions {
  flex-wrap: wrap;
}

.symbol-inspector__contour {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
}
</style>
