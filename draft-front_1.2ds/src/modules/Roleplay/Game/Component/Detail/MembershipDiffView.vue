<script setup lang="ts">
import { computed } from 'vue';
import type {
  MembershipDiff,
  DiffChange,
  CharacteristicDiffDetail,
  ResourceDiffDetail,
} from '@/modules/Roleplay/Game/Utils/membershipDiff';

const props = withDefaults(
  defineProps<{
    diff: MembershipDiff;
    /** Имена правил (ruleCode → name) из ревизии игры; отсутствующие показываются как ruleCode. */
    names: Record<string, string>;
    /** Подписи «До»/«После» над колонками. */
    showColumnHeaders?: boolean;
    /** Скрыть легенду типов изменений. */
    hideLegend?: boolean;
  }>(),
  { showColumnHeaders: false, hideLegend: false },
);

const KIND_LABEL: Record<DiffChange['kind'], string> = {
  added: 'Добавлено',
  removed: 'Удалено',
  changed: 'Изменено',
  unchanged: 'Без изменений',
};

const KIND_COLOR: Record<DiffChange['kind'], string> = {
  added: 'success',
  removed: 'error',
  changed: 'warning',
  unchanged: 'primary',
};

function resolve(ruleCode: string): string {
  return props.names[ruleCode] ?? `Удалённое правило (id: ${ruleCode})`;
}

/** Label строки: ruleCode → имя; для multiple-навыков (ruleCode|домен) — имя + домен. */
function labelOf(raw: string): string {
  const [ruleCode, domain] = raw.split('|');
  const name = resolve(ruleCode);

  return domain ? `${name} (${domain})` : name;
}

/** Скалярное значение: ссылка на правило (раса) резолвится в имя. */
function scalarValue(key: string, value: string): string {
  if (key === 'race' && value !== '—') return resolve(value);

  return value;
}

function isCharacteristicDetail(detail: unknown): detail is CharacteristicDiffDetail {
  return typeof detail === 'object' && detail !== null && Array.isArray((detail as CharacteristicDiffDetail).modifiers);
}

function isResourceDetail(detail: unknown): detail is ResourceDiffDetail {
  return typeof detail === 'object' && detail !== null && Array.isArray((detail as ResourceDiffDetail).bonuses);
}

function signed(delta: number): string {
  return delta > 0 ? `+${delta}` : String(delta);
}

interface DetailView {
  characteristic: CharacteristicDiffDetail | null;
  resource: ResourceDiffDetail | null;
}

const SIDES = ['before', 'after'] as const;
type Side = (typeof SIDES)[number];

/** Детали одной колонки: и «до», и «после» раскрываются по клику. */
function detailView(change: DiffChange, side: Side): DetailView {
  const detail = side === 'before' ? change.beforeDetail : change.detail;

  return {
    characteristic: isCharacteristicDetail(detail) ? detail : null,
    resource: isResourceDetail(detail) ? detail : null,
  };
}

function hasDetail(change: DiffChange, side: Side): boolean {
  const view = detailView(change, side);

  return view.characteristic !== null || view.resource !== null;
}

function sideValue(change: DiffChange, side: Side): string {
  return side === 'before' ? change.before : change.after;
}

function valueClass(change: DiffChange, side: Side): string {
  if (change.kind === 'unchanged') return 'diff-value';
  if (side === 'before') return 'diff-value diff-value--before';

  return 'diff-value diff-value--after';
}

const sections = computed(() => props.diff.sections);
</script>

<template>
  <div class="d-flex flex-column ga-3">
    <v-alert
      v-if="diff.availability === 'missingActual' || diff.availability === 'missingBoth'"
      type="warning"
      variant="tonal"
      density="compact"
    >
      Актуальная версия персонажа недоступна, поэтому diff нельзя построить.
    </v-alert>

    <div v-if="showColumnHeaders" class="diff-row diff-row--header">
      <span />
      <span class="text-caption text-medium-emphasis">До</span>
      <span class="text-caption text-medium-emphasis">После</span>
    </div>

    <div v-if="diff.scalars.length > 0" class="diff-block">
      <div class="diff-block-title">Основное</div>
      <div v-for="change in diff.scalars" :key="change.key" class="diff-row">
        <span class="diff-field">{{ change.label }}</span>
        <span class="diff-value diff-value--before">{{ scalarValue(change.key, change.before) }}</span>
        <span class="diff-value diff-value--after">{{ scalarValue(change.key, change.after) }}</span>
      </div>
    </div>

    <div v-for="section in sections" :key="section.key" class="diff-block">
      <div class="diff-block-title">
        <span>{{ section.label }}</span>
        <v-chip size="x-small" variant="tonal" class="ml-2">{{ section.changes.length }}</v-chip>
      </div>
      <div v-for="change in section.changes" :key="change.key" class="diff-row">
        <span class="diff-field diff-field--item">{{ labelOf(change.label) }}</span>
        <template v-for="side of SIDES" :key="`${change.key}-${side}`">
          <v-menu v-if="hasDetail(change, side)" location="bottom" :close-on-content-click="false">
            <template #activator="{ props: menuProps }">
              <span v-bind="menuProps" :class="[valueClass(change, side), 'diff-clickable']">
                {{ sideValue(change, side) }}
              </span>
            </template>

            <v-card class="rounded border" elevation="3" style="min-width: 260px; max-width: 420px">
              <v-card-text class="pt-3">
                <!-- Характеристика: итог/база/модификаторы (как в карточке персонажа). -->
                <template v-if="detailView(change, side).characteristic">
                  <div class="d-flex align-center justify-space-between py-1 text-body-2">
                    <span class="text-medium-emphasis">Итог</span>
                    <span class="font-weight-medium">{{ detailView(change, side).characteristic?.value }}</span>
                  </div>
                  <div class="d-flex align-center justify-space-between py-1 text-body-2">
                    <span class="text-medium-emphasis">База</span>
                    <span class="font-weight-medium">{{ detailView(change, side).characteristic?.base }}</span>
                  </div>
                  <template v-if="detailView(change, side).characteristic?.modifiers.length">
                    <div class="text-caption text-medium-emphasis mt-1 mb-1">Модификаторы</div>
                    <div
                      v-for="(modifier, index) in detailView(change, side).characteristic?.modifiers ?? []"
                      :key="index"
                      class="d-flex align-center flex-wrap ga-2 py-1 text-body-2"
                    >
                      <span class="font-weight-medium">{{ signed(modifier.delta) }}</span>
                      <span class="text-medium-emphasis">|</span>
                      <span class="text-body-2">{{ modifier.name }}</span>
                      <span v-if="modifier.scope" class="text-caption text-medium-emphasis"
                        >условно: {{ modifier.scope }}</span
                      >
                    </div>
                  </template>
                </template>

                <!-- Ресурс: значение/лимит/база/бонусы (как в карточке персонажа). -->
                <template v-else-if="detailView(change, side).resource">
                  <div class="d-flex align-center justify-space-between py-1 text-body-2">
                    <span class="text-medium-emphasis">Значение</span>
                    <span class="font-weight-medium">{{ detailView(change, side).resource?.current }}</span>
                  </div>
                  <div class="d-flex align-center justify-space-between py-1 text-body-2">
                    <span class="text-medium-emphasis">Лимит</span>
                    <span class="font-weight-medium">{{ detailView(change, side).resource?.limit }}</span>
                  </div>
                  <div class="d-flex align-center justify-space-between py-1 text-body-2">
                    <span class="text-medium-emphasis">База лимита</span>
                    <span class="font-weight-medium">{{ detailView(change, side).resource?.base }}</span>
                  </div>
                  <template v-if="detailView(change, side).resource?.bonuses.length">
                    <div class="text-caption text-medium-emphasis mt-1 mb-1">Бонусы и штрафы лимита</div>
                    <div
                      v-for="(bonus, index) in detailView(change, side).resource?.bonuses ?? []"
                      :key="index"
                      class="d-flex align-center flex-wrap ga-2 py-1 text-body-2"
                    >
                      <span class="font-weight-medium">{{ signed(bonus.delta) }}</span>
                      <span class="text-medium-emphasis">|</span>
                      <span class="text-body-2">{{ bonus.name }}</span>
                    </div>
                  </template>
                </template>
              </v-card-text>
            </v-card>
          </v-menu>
          <span v-else :class="valueClass(change, side)">{{ sideValue(change, side) }}</span>
        </template>
      </div>
    </div>

    <div v-if="diff.scalars.length === 0 && sections.length === 0" class="text-medium-emphasis text-body-2">
      Изменений не обнаружено.
    </div>

    <div v-if="!hideLegend" class="d-flex flex-wrap ga-1">
      <v-chip
        v-for="kind in ['added', 'removed', 'changed', 'unchanged'] as const"
        :key="kind"
        size="x-small"
        variant="tonal"
      >
        <v-icon :color="KIND_COLOR[kind]" size="x-small" class="mr-1">mdi-circle-medium</v-icon>
        {{ KIND_LABEL[kind] }}
      </v-chip>
    </div>
  </div>
</template>

<style scoped>
.diff-block {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
  overflow: hidden;
}
.diff-block-title {
  display: flex;
  align-items: center;
  padding: 6px 12px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  color: rgb(var(--v-theme-on-surface-variant));
  font-weight: 600;
  font-size: 0.8125rem;
}
.diff-row {
  display: grid;
  grid-template-columns: 180px 1fr 1fr;
  gap: 12px;
  padding: 6px 12px;
  font-size: 0.8125rem;
}
.diff-row:not(:last-child) {
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.diff-row--header {
  padding-bottom: 2px;
  border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}
.diff-field {
  color: rgb(var(--v-theme-on-surface-variant));
}
.diff-field--item {
  font-weight: 600;
}
.diff-value {
  word-break: break-word;
}
.diff-value--before {
  text-decoration: line-through;
  opacity: 0.6;
}
.diff-value--after {
  color: rgb(var(--v-theme-primary));
  font-weight: 600;
}
.characteristic-value {
  cursor: help;
  border-bottom: 1px dashed rgba(var(--v-theme-primary), 0.5);
}
.diff-clickable {
  cursor: pointer;
  border-bottom: 1px dashed rgba(var(--v-theme-primary), 0.5);
}
</style>
