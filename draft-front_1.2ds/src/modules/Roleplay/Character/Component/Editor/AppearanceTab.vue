<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useCharacterDraftStore } from '@/modules/Roleplay/Character/Store/characterDraft';
import { characterAppearanceService } from '@/modules/Roleplay/Character/Service/Instance/characterAppearanceService';
import { characterBodyService } from '@/modules/Roleplay/Character/Service/CharacterBodyService';
import { CHARACTER_APPEARANCE_PALETTE } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PALETTE';
import { getFileApi } from '@/modules/Core/File/init';
import { useStandeeCatalog } from '@/modules/Roleplay/Standee/init';
import type { CharacterAppearance } from '@/modules/Roleplay/Character/Dto/CharacterAppearance';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';

/** Разрешение превью: 1 единица сцены = 1 px, чтобы рост читался как на карте. */
const PREVIEW_RESOLUTION = 64;

/**
 * Шаг «Отображение»: как персонаж выглядит на карте.
 *
 * Два варианта — манекен-силуэт с цветом и готовый набор кадров. Цвет у набора
 * не хранится: painted-кадр многоцветный. Выбор сразу уходит на сервер
 * отдельным действием, чтобы смена цвета на карте не ждала сохранения листа.
 */
const props = withDefaults(
  defineProps<{
    build: CharacterBuild;
    draftKey: string | null;
    /** Правила ревизии для роста и базы превью. */
    rules?: Rule[];
    /** Записать выбор без сохранения листа; нет — только черновик. */
    saveAppearance?: ((appearance: CharacterAppearance) => Promise<void> | void) | null;
  }>(),
  { saveAppearance: null, rules: () => [] },
);

const draftStore = useCharacterDraftStore();
const catalog = useStandeeCatalog();

const seed = computed(() => characterAppearanceService.seedOfDraftKey(props.draftKey));
const current = computed<CharacterAppearance>(() =>
  characterAppearanceService.resolve(props.build.appearance, seed.value),
);
const isPack = computed(() => current.value.variant === 'pack');
const currentPack = computed<StandeePack | null>(() => {
  const code = current.value.packCode;

  return code === null ? null : (catalog.byCode.get(code) ?? null);
});
const body = computed(() => characterBodyService.resolve(props.build, props.rules));
const heightUnits = computed(() =>
  Math.max(1, Math.round(characterBodyService.toIpari(body.value.height) * PREVIEW_RESOLUTION)),
);
const baseWidth = computed(() =>
  Math.max(1, Math.round(characterBodyService.toIpari(body.value.base.width) * PREVIEW_RESOLUTION)),
);
const baseDepth = computed(() =>
  Math.max(1, Math.round(characterBodyService.toIpari(body.value.base.depth) * PREVIEW_RESOLUTION)),
);
const baseLength = computed(() =>
  body.value.base.length === null || body.value.base.length === undefined
    ? baseDepth.value
    : Math.max(baseWidth.value, Math.round(characterBodyService.toIpari(body.value.base.length) * PREVIEW_RESOLUTION)),
);
const packGeometry = computed(() => currentPack.value?.geometry ?? null);
const packScale = computed(() => {
  const geometry = packGeometry.value;
  if (geometry === null) return 1;
  const front = currentPack.value?.views.front;
  const percent = front?.scale ?? geometry.scale;

  return (heightUnits.value / Math.max(1, geometry.designHeight)) * (percent / 100);
});
const packImageHeight = computed(() => (packGeometry.value?.canvasHeight ?? 0) * packScale.value);
const packFeetPadding = computed(() => {
  const geometry = packGeometry.value;

  return geometry === null ? 0 : (geometry.canvasHeight - geometry.anchorY) * packScale.value;
});
const packOffsetX = computed(() => {
  const geometry = packGeometry.value;
  if (geometry === null) {
    return 0;
  }
  const front = currentPack.value?.views.front;

  return (front?.offsetX ?? geometry.offsetX) * packScale.value;
});
const packOffsetY = computed(() => {
  const geometry = packGeometry.value;
  if (geometry === null) {
    return 0;
  }
  const front = currentPack.value?.views.front;

  return (front?.offsetY ?? geometry.offsetY) * packScale.value;
});
const packPreviewUrl = computed(() => (currentPack.value === null ? '' : previewUrl(currentPack.value)));
const footprintHeight = computed(() => (body.value.base.shape === 'capsule' ? baseLength.value : baseDepth.value));
const footprintRadius = computed(() => (body.value.base.shape === 'capsule' ? '999px' : '50%'));
const bodyLabel = computed(() => `${heightUnits.value} ед. сцены · база ${baseWidth.value}×${baseDepth.value}`);
/** Последний цвет манекена: возврат с набора не должен сбрасывать выбор. */
const lastColor = ref<number>(
  current.value.color ?? characterAppearanceService.fallback(seed.value).color ?? CHARACTER_APPEARANCE_PALETTE[0],
);
const saving = ref(false);
const saveError = ref<string | null>(null);

const palette = CHARACTER_APPEARANCE_PALETTE.map((color) => ({ color, css: cssColor(color) }));
const packs = computed(() =>
  catalog.listed.map((pack) => ({ code: pack.code, title: pack.title, preview: previewUrl(pack) })),
);

onMounted(() => {
  void catalog.ensureLoaded();
});

/** Превью карточки: передний кадр файла, а не производная-обрезка. */
function previewUrl(pack: StandeePack): string {
  const publicId = pack.previewPublicId ?? pack.views.front?.publicId ?? '';

  return publicId === '' ? '' : getFileApi().getViewUrl(publicId);
}

/** Переключатель «Набор спрайтов»: выбранный набор или первый доступный. */
function choosePackMode(): void {
  const pack = currentPack.value ?? catalog.listed[0];
  if (pack !== undefined) {
    choosePack(pack.code);
  }
}

function retryCatalog(): void {
  void catalog.load();
}

/** Выбор применённый к черновику: оба варианта сбрасывают лишнее поле. */
function apply(next: CharacterAppearance): void {
  const normalized = characterAppearanceService.parse(next);
  if (normalized === null || characterAppearanceService.isSame(normalized, current.value)) {
    return;
  }
  if (normalized.color !== null) {
    lastColor.value = normalized.color;
  }
  draftStore.patchBuild(props.draftKey, { appearance: normalized });
  void save(normalized);
}

function chooseMannequin(): void {
  apply({ variant: 'mannequin', color: lastColor.value, packCode: null });
}

function chooseColor(color: number): void {
  apply({ variant: 'mannequin', color, packCode: null });
}

function chooseRandom(): void {
  chooseColor(characterAppearanceService.randomColor());
}

function choosePack(code: string): void {
  apply({ variant: 'pack', color: null, packCode: code });
}

async function save(appearance: CharacterAppearance): Promise<void> {
  if (props.saveAppearance === null) {
    return;
  }
  saving.value = true;
  saveError.value = null;
  try {
    await props.saveAppearance(appearance);
  } catch (error) {
    // Черновик сохраняет выбор: после повтора или сохранения листа он доедет.
    saveError.value = error instanceof Error ? error.message : 'Не удалось сохранить внешность';
  } finally {
    saving.value = false;
  }
}

function retry(): void {
  void save(current.value);
}

function cssColor(color: number | null): string {
  return `#${(color ?? 0xffffff).toString(16).padStart(6, '0')}`;
}
</script>

<template>
  <div class="appearance-tab">
    <p class="text-body-2 text-medium-emphasis mb-4">
      Так фигура выглядит на карте. Манекен красится в выбранный цвет; готовый набор — многоцветный, цвет к нему не
      применяется.
    </p>

    <v-alert v-if="saveError" type="error" variant="tonal" density="compact" class="mb-4">
      <div class="d-flex align-center justify-space-between ga-3">
        <span>{{ saveError }}</span>
        <v-btn variant="text" size="small" :loading="saving" @click="retry()">Повторить</v-btn>
      </div>
    </v-alert>

    <v-alert v-if="catalog.error" type="error" variant="tonal" density="compact" class="mb-4">
      <div class="d-flex align-center justify-space-between ga-3">
        <span>Не удалось загрузить наборы моделек</span>
        <v-btn variant="text" size="small" :loading="catalog.isLoading" @click="retryCatalog()">Повторить</v-btn>
      </div>
    </v-alert>

    <div class="d-flex flex-wrap ga-6">
      <div class="preview">
        <div class="preview-stage">
          <div
            class="preview-base"
            :style="{
              width: `${baseWidth}px`,
              height: `${footprintHeight}px`,
              borderRadius: footprintRadius,
            }"
          />
          <img
            v-if="currentPack"
            :src="packPreviewUrl"
            :alt="currentPack.title"
            class="preview-figure"
            :style="{
              height: `${packImageHeight}px`,
              bottom: `calc(24px - ${packFeetPadding}px - ${packOffsetY}px)`,
              transform: `translateX(calc(-50% + ${packOffsetX}px))`,
            }"
          />
          <svg
            v-else-if="!isPack"
            viewBox="0 0 64 96"
            class="preview-figure"
            :style="{ height: `${heightUnits}px`, bottom: '24px', color: cssColor(current.color) }"
          >
            <circle cx="32" cy="13" r="11" fill="currentColor" />
            <rect x="27" y="22" width="10" height="8" fill="currentColor" />
            <path
              d="M20 29h24c6 0 10 5 12 12l5 20c1 4-1 7-5 7h-4l3 26H17l3-26h-4c-4 0-6-3-5-7l5-20c2-7 6-12 12-12z"
              fill="currentColor"
            />
            <ellipse cx="24" cy="93" rx="7" ry="3" fill="currentColor" />
            <ellipse cx="40" cy="93" rx="7" ry="3" fill="currentColor" />
          </svg>
          <div v-else class="preview-missing">Набор недоступен</div>
          <div class="preview-floor" />
        </div>
        <div class="preview-scale">{{ bodyLabel }}</div>
      </div>

      <div class="controls">
        <v-btn-toggle :model-value="isPack ? 'pack' : 'mannequin'" mandatory density="comfortable" class="mb-4">
          <v-btn value="mannequin" @click="chooseMannequin()">Манекен</v-btn>
          <v-btn value="pack" :disabled="packs.length === 0 && currentPack === null" @click="choosePackMode()">
            Набор спрайтов
          </v-btn>
        </v-btn-toggle>

        <template v-if="!isPack">
          <div class="text-subtitle-2 mb-2">Цвет</div>
          <div class="swatches">
            <button
              v-for="entry in palette"
              :key="entry.color"
              type="button"
              class="swatch"
              :class="{ active: current.color === entry.color }"
              :style="{ background: entry.css }"
              :title="entry.css"
              @click="chooseColor(entry.color)"
            />
            <v-btn size="small" variant="text" class="ml-2" :disabled="saving" @click="chooseRandom()">Случайный</v-btn>
          </div>
        </template>

        <template v-else>
          <div class="text-subtitle-2 mb-2">Набор</div>
          <div v-if="catalog.isLoading && packs.length === 0" class="d-flex align-center ga-2 text-body-2">
            <v-progress-circular indeterminate size="18" />
            <span>Загрузка наборов…</span>
          </div>
          <p v-else-if="packs.length === 0" class="text-body-2 text-medium-emphasis">Активных наборов нет.</p>
          <div v-else class="pack-list">
            <button
              v-for="pack in packs"
              :key="pack.code"
              type="button"
              class="pack"
              :class="{ active: current.packCode === pack.code }"
              @click="choosePack(pack.code)"
            >
              <img :src="pack.preview" :alt="pack.title" class="pack-image" />
              <span class="pack-title">{{ pack.title }}</span>
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<style scoped>
.appearance-tab {
  max-width: 720px;
}

.preview {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 12px 18px;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.04);
}

.preview-stage {
  position: relative;
  width: 260px;
  height: 200px;
  overflow: hidden;
}

.preview-base {
  position: absolute;
  left: 50%;
  bottom: 24px;
  transform: translate(-50%, 50%);
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.35);
  pointer-events: none;
}

.preview-floor {
  position: absolute;
  left: 8%;
  right: 8%;
  bottom: 24px;
  height: 1px;
  background: rgba(255, 255, 255, 0.25);
}

.preview-figure {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
  width: auto;
  pointer-events: none;
}

.preview-missing {
  position: absolute;
  left: 50%;
  bottom: 24px;
  transform: translateX(-50%);
  font-size: 12px;
  opacity: 0.6;
}

.preview-scale {
  font-size: 11px;
  opacity: 0.6;
}

.controls {
  flex: 1 1 320px;
  min-width: 280px;
}

.swatches {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.swatch {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 2px solid transparent;
  outline: 1px solid rgba(255, 255, 255, 0.25);
  cursor: pointer;
}

.swatch.active {
  border-color: #fff;
  outline-color: #fff;
}

.pack-list {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.pack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 8px 12px;
  border-radius: 10px;
  border: 1px solid rgba(255, 255, 255, 0.16);
  background: transparent;
  cursor: pointer;
}

.pack.active {
  border-color: #fff;
  background: rgba(255, 255, 255, 0.06);
}

.pack-image {
  height: 72px;
  width: auto;
}

.pack-title {
  font-size: 13px;
}
</style>
