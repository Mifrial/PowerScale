<script setup lang="ts">
import { computed, ref } from 'vue';
import { useCharacterDraftStore } from '@/modules/Roleplay/Character/Store/characterDraft';
import { characterAppearanceService } from '@/modules/Roleplay/Character/Service/Instance/characterAppearanceService';
import { CHARACTER_APPEARANCE_PACKS } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PACKS';
import { CHARACTER_APPEARANCE_PALETTE } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PALETTE';
import type { CharacterAppearance } from '@/modules/Roleplay/Character/Dto/CharacterAppearance';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';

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
    /** Записать выбор без сохранения листа; нет — только черновик. */
    saveAppearance?: ((appearance: CharacterAppearance) => Promise<void> | void) | null;
  }>(),
  { saveAppearance: null },
);

const draftStore = useCharacterDraftStore();

const seed = computed(() => characterAppearanceService.seedOfDraftKey(props.draftKey));
const current = computed<CharacterAppearance>(() =>
  characterAppearanceService.resolve(props.build.appearance, seed.value),
);
const isPack = computed(() => current.value.variant === 'pack');
const currentPack = computed(() =>
  isPack.value ? (CHARACTER_APPEARANCE_PACKS.find((pack) => pack.code === current.value.packCode) ?? null) : null,
);
/** Последний цвет манекена: возврат с набора не должен сбрасывать выбор. */
const lastColor = ref<number>(
  current.value.color ?? characterAppearanceService.fallback(seed.value).color ?? CHARACTER_APPEARANCE_PALETTE[0],
);
const saving = ref(false);
const saveError = ref<string | null>(null);

const palette = CHARACTER_APPEARANCE_PALETTE.map((color) => ({ color, css: cssColor(color) }));
const packs = CHARACTER_APPEARANCE_PACKS;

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

    <div class="d-flex flex-wrap ga-6">
      <div class="preview">
        <img v-if="currentPack" :src="currentPack.preview" :alt="currentPack.title" class="preview-image" />
        <svg v-else viewBox="0 0 64 96" class="preview-image" :style="{ color: cssColor(current.color) }">
          <circle cx="32" cy="13" r="11" fill="currentColor" />
          <rect x="27" y="22" width="10" height="8" fill="currentColor" />
          <path
            d="M20 29h24c6 0 10 5 12 12l5 20c1 4-1 7-5 7h-4l3 26H17l3-26h-4c-4 0-6-3-5-7l5-20c2-7 6-12 12-12z"
            fill="currentColor"
          />
          <ellipse cx="24" cy="93" rx="7" ry="3" fill="currentColor" />
          <ellipse cx="40" cy="93" rx="7" ry="3" fill="currentColor" />
        </svg>
        <div class="preview-scale">90 px на карте</div>
      </div>

      <div class="controls">
        <v-btn-toggle :model-value="isPack ? 'pack' : 'mannequin'" mandatory density="comfortable" class="mb-4">
          <v-btn value="mannequin" @click="chooseMannequin()">Манекен</v-btn>
          <v-btn value="pack" :disabled="packs.length === 0" @click="packs[0] && choosePack(packs[0].code)">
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
          <div class="pack-list">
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

.preview-image {
  height: 90px;
  width: auto;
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
