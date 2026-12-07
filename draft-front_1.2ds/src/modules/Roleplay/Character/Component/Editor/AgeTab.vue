<script setup lang="ts">
import { computed } from 'vue';
import { useCharacterDraftStore } from '@/modules/Roleplay/Character/Store/characterDraft';
import type { CharacterEditorModel } from '@/modules/Roleplay/Character/Dto/Editor/CharacterEditorModel';

const props = defineProps<{
  model: CharacterEditorModel;
  draftKey: string | null;
}>();

const draftStore = useCharacterDraftStore();
const personality = computed(() => props.model.personality);

/** Безусловные эффекты возраста: уже входят в текущие характеристики. */
const unconditionalAgeEffects = computed(() => personality.value.ageEffects.filter((effect) => effect.scope === null));

/** Условные эффекты возраста: движок их не учитывает, показываются отдельным блоком. */
const scopedAgeEffects = computed(() => personality.value.ageEffects.filter((effect) => effect.scope !== null));

function signed(delta: number): string {
  if (delta > 0) return `+${delta}`;

  return String(delta);
}

function deltaTone(delta: number): string {
  if (delta > 0) return 'text-success';
  if (delta < 0) return 'text-error';

  return '';
}

/** Выбор ступени на шкале возраста: годы = минимум её диапазона (уточняется на этапе «Описание»). */
function pickAge(step: { name: string; min: number; max: number | null }): void {
  draftStore.patchBuild(props.draftKey, { ageYears: step.min });
}

/** Подпись диапазона ступени: «до N» (Младенец) / «от N» (Старый) / «от N до M». */
function rangeLabel(step: { name: string; min: number; max: number | null }): string {
  if (step.min === 0) return `до ${step.max}`;
  if (step.max === null) return `от ${step.min}`;

  return `от ${step.min} до ${step.max}`;
}
</script>

<template>
  <div>
    <div v-if="!model.race.ruleCode" class="text-medium-emphasis pa-4">
      Сначала выберите расу — возраст зависит от вида.
    </div>
    <div v-else-if="!personality.hasAgeRule" class="text-medium-emphasis pa-4">В этой ревизии правил нет возраста.</div>

    <template v-else>
      <v-card variant="flat" class="age-panel pa-4">
        <div class="d-flex align-center justify-space-between ga-2 mb-2 flex-wrap">
          <span class="text-subtitle-2">Возраст</span>
          <span class="text-caption text-medium-emphasis">
            Влияет на ОЛ, предел числа особенностей и характеристики
          </span>
        </div>
        <div v-if="personality.ageScale.length" class="age-scale">
          <button
            v-for="step in personality.ageScale"
            :key="step.name"
            type="button"
            class="age-scale-cell"
            :class="{ active: personality.ageName === step.name }"
            :aria-pressed="personality.ageName === step.name"
            @click="pickAge(step)"
          >
            <span class="age-scale-name">{{ step.name }}</span>
            <span class="age-scale-range">{{ rangeLabel(step) }}</span>
          </button>
        </div>
        <div v-else class="text-body-2 text-medium-emphasis">
          Сначала выберите расу — возрастная шкала зависит от вида.
        </div>
      </v-card>

      <v-card v-if="personality.ageName" variant="flat" class="age-panel age-effects pa-4 mt-3">
        <div class="text-subtitle-2 mb-2">Влияние возраста</div>

        <div class="effect-grid effect-grid--budget">
          <div class="effect-tile effect-tile--budget">
            <span class="effect-tile__label">Очки личности</span>
            <span class="effect-tile__value">{{ personality.ol ?? '—' }}</span>
          </div>
          <div class="effect-tile effect-tile--budget">
            <span class="effect-tile__label">Лимит особенностей</span>
            <span class="effect-tile__value">{{ personality.featureLimit ?? '—' }}</span>
          </div>
        </div>

        <div class="effect-section">
          <div class="effect-section__title">Характеристики</div>
          <div v-if="unconditionalAgeEffects.length" class="effect-grid">
            <div
              v-for="(effect, index) in unconditionalAgeEffects"
              :key="`${effect.characteristicCode}:${index}`"
              class="effect-tile"
            >
              <span class="effect-tile__label">{{ effect.characteristicName }}</span>
              <span class="effect-tile__value" :class="deltaTone(effect.delta)">{{ signed(effect.delta) }}</span>
            </div>
          </div>
          <div v-else class="text-body-2 text-medium-emphasis">Без изменений</div>
        </div>

        <div v-if="scopedAgeEffects.length" class="effect-section">
          <div class="effect-section__title">Не поддерживаются движком — учтите вручную</div>
          <div class="effect-grid">
            <div
              v-for="(effect, index) in scopedAgeEffects"
              :key="`${effect.characteristicCode}:${index}`"
              class="effect-tile effect-tile--scoped"
            >
              <span class="effect-tile__head">
                <span class="effect-tile__label">{{ effect.characteristicName }}</span>
                <span class="effect-tile__value" :class="deltaTone(effect.delta)">{{ signed(effect.delta) }}</span>
              </span>
              <span class="effect-tile__scope">{{ effect.scope }}</span>
            </div>
          </div>
        </div>
      </v-card>

      <div class="text-caption text-medium-emphasis mt-2">
        Ступень возраста задаёт ОЛ и предел числа особенностей — они используются на этапе «Личность». Точное число лет
        уточняется на этапе «Описание».
      </div>
    </template>
  </div>
</template>

<style scoped>
/* Панели этапа: однотонная подложка вместо рамки. */
.age-panel {
  background: rgba(var(--v-theme-surface-variant), 0.22);
}

/* Шкала возраста: ячейки в одну строку с переносом, две строки текста в каждой. */
.age-scale {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.age-scale-cell {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 6px 12px;
  border: none;
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 1px 2px rgba(var(--v-theme-on-surface), 0.08);
  cursor: pointer;
  text-align: left;
  color: inherit;
  transition:
    background-color 0.15s ease,
    box-shadow 0.15s ease;
}

.age-scale-cell:hover {
  background: rgba(var(--v-theme-primary), 0.1);
}

.age-scale-cell.active {
  background: rgba(var(--v-theme-primary), 0.18);
  box-shadow: inset 0 -2px 0 rgb(var(--v-theme-primary));
}

.age-scale-cell:focus-visible {
  outline: 2px solid rgba(var(--v-theme-primary), 0.5);
  outline-offset: 2px;
}

.age-scale-cell.active .age-scale-name {
  font-weight: 600;
}

.age-scale-name {
  font-weight: 500;
  font-size: 13px;
  line-height: 1.3;
}

.age-scale-range {
  font-size: 11px;
  color: rgba(var(--v-theme-on-surface), 0.72);
  line-height: 1.3;
}

/* Блоки эффектов: плитки в духе параметров оружия. */
.effect-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.effect-grid--budget .effect-tile {
  flex: 1 1 180px;
  max-width: 280px;
}

.effect-tile {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 104px;
  padding: 6px 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  background: rgb(var(--v-theme-surface));
}

.effect-tile--budget {
  min-height: 52px;
}

.effect-tile__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
}

.effect-tile__label {
  font-size: 12px;
  color: rgba(var(--v-theme-on-surface), 0.72);
  line-height: 1.2;
}

.effect-tile__value {
  font-size: 18px;
  font-weight: 500;
  line-height: 1.2;
}

.effect-tile--scoped {
  min-width: 220px;
  max-width: 420px;
  background: rgba(var(--v-theme-surface-variant), 0.35);
}

.effect-tile--scoped .effect-tile__value {
  font-size: 14px;
}

.effect-tile__scope {
  font-size: 11px;
  color: rgba(var(--v-theme-on-surface), 0.6);
  line-height: 1.3;
}

.effect-section {
  margin-top: 12px;
}

.effect-section__title {
  margin-bottom: 6px;
  font-size: 11px;
  color: rgba(var(--v-theme-on-surface), 0.6);
}
</style>
