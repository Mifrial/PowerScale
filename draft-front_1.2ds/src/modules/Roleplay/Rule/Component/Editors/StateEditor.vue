<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import RuleEditorBase from '@/modules/Roleplay/Rule/Component/Editors/RuleEditorBase.vue';
import StateParametersEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateParametersEditor.vue';
import StateTicksEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateTicksEditor.vue';
import StateEffectsEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateEffectsEditor.vue';
import StateEffectsByCodeEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateEffectsByCodeEditor.vue';
import StateTicksByCodeEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateTicksByCodeEditor.vue';
import { stateSpecService } from '@/modules/Roleplay/Rule/Service/Instance/stateSpecService';
import { ruleReferenceService } from '@/modules/Roleplay/Rule/Service/Instance/ruleReferenceService';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateValueType } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateAggregation } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import {
  MAIM_THRESHOLD_DEFAULTS,
  MAIM_THRESHOLD_KEYS,
  MAIM_THRESHOLD_LABELS,
} from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';
import type { MaimThresholdKey } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';

const props = defineProps<{
  name: string;
  code: string;
  codeDisabled?: boolean;
  description: string;
  keywordIds: number[];
  spec: RuleSpec | null;
  keywordOptions: { title: string; value: number }[];
  keywordCodeOptions?: { title: string; value: string }[];
  spaceId: number;
  rules: Rule[];
}>();

const emit = defineEmits<{
  'update:name': [value: string];
  'update:code': [value: string];
  'update:description': [value: string];
  'update:keywordIds': [value: number[]];
  'update:spec': [value: StateSpec];
}>();

const expandedPanels = ref<string[]>(['general', 'state', 'parameters', 'ticks']);

function normalizeEffects(effects: StateEffect[] | undefined): StateEffect[] {
  return (effects ?? []).map((effect) =>
    effect.type === 'characteristic_modify'
      ? {
          ...effect,
          check_codes: effect.check_codes ?? [],
          check_keywords: effect.check_keywords ?? [],
          damage_type_codes: effect.damage_type_codes ?? [],
          damage_type_groups: effect.damage_type_groups ?? [],
        }
      : effect,
  );
}

function normalizeEffectsByCode(
  effectsByCode: Record<string, StateEffect[]> | undefined,
): Record<string, StateEffect[]> | undefined {
  if (!effectsByCode) return undefined;

  return Object.fromEntries(Object.entries(effectsByCode).map(([code, effects]) => [code, normalizeEffects(effects)]));
}

function stateFromSpec(value: RuleSpec | null): StateSpec {
  if (!value) return stateSpecService.createEmpty();
  const existing = value as StateSpec;

  return {
    value_type: existing.value_type ?? 'flag',
    aggregation: existing.aggregation ?? 'sum',
    icon_code: existing.icon_code ?? null,
    action_codes: existing.action_codes ?? [],
    check_code: existing.check_code ?? null,
    check_difficulty_size: existing.check_difficulty_size ?? null,
    increase_check_code: existing.increase_check_code ?? null,
    damage_remainder: existing.damage_remainder === true,
    damage_exhaustion: existing.damage_exhaustion === true,
    maim: existing.maim === true,
    maim_thresholds: existing.maim_thresholds ?? (existing.maim === true ? { ...MAIM_THRESHOLD_DEFAULTS } : null),
    death: existing.death === true,
    death_check_code: existing.death_check_code ?? null,
    senses_disabled: existing.senses_disabled === true,
    lying: existing.lying === true,
    unstable: existing.unstable === true,
    suppressed_state_codes: existing.suppressed_state_codes ?? [],
    effects: normalizeEffects(existing.effects),
    effects_by_code: normalizeEffectsByCode(existing.effects_by_code),
    value_min: existing.value_min ?? null,
    value_max: existing.value_max ?? null,
    parameters: existing.parameters ?? [],
    ticks: existing.ticks ?? [],
    ticks_by_code: existing.ticks_by_code,
  };
}

const innerSpec = ref<StateSpec>(stateFromSpec(props.spec));

const characteristicOptions = computed(() =>
  props.rules
    .filter((rule) => rule.type === 'characteristic' && rule.spaceId === props.spaceId)
    .map((rule) => ({ title: rule.name, value: rule.code })),
);
const characteristicFormulaOptions = computed(() =>
  characteristicOptions.value.map((item) => ({ code: item.value, name: item.title })),
);
const resourceOptions = computed(() =>
  ruleReferenceService.resourceOptions(props.rules).map((r) => ({ title: r.name, value: r.code })),
);
const valueTypeOptions: { title: string; value: StateValueType }[] = [
  { title: 'Флаг (есть/нет)', value: 'flag' },
  { title: 'Целое число', value: 'number' },
  { title: 'Размерное число', value: 'dimensional' },
];
const aggregationOptions: { title: string; value: StateAggregation }[] = [
  { title: 'Суммируется', value: 'sum' },
  { title: 'Берётся наибольшее', value: 'max' },
  { title: 'Каждая отдельно', value: 'independent' },
  { title: 'Заменяется последним', value: 'set' },
];
const checkOptions = computed(() =>
  props.rules.filter((rule) => rule.type === 'check').map((rule) => ({ title: rule.name, value: rule.code })),
);
const senseOptions = computed(() =>
  props.rules.filter((rule) => rule.type === 'sense').map((rule) => ({ title: rule.name, value: rule.code })),
);
const damageTypeOptions = computed(() =>
  ruleReferenceService.damageTypeOptions(props.rules).map((item) => ({ title: item.name, value: item.code })),
);
const itemOptions = computed(() =>
  ruleReferenceService.itemOptions(props.rules).map((item) => ({ title: item.name, value: item.code })),
);
const stateOptions = computed(() =>
  props.rules
    .filter((rule) => rule.type === 'state' && rule.spaceId === props.spaceId && rule.code !== props.code)
    .map((rule) => ({ title: rule.name, value: rule.code })),
);
const actionRuleOptions = computed(() =>
  props.rules
    .filter((rule) => {
      if (rule.type !== 'ability' || !rule.spec || typeof rule.spec !== 'object' || !('type' in rule.spec)) {
        return false;
      }

      return rule.spec.type === 'action';
    })
    .map((rule) => ({ title: rule.name, value: rule.code })),
);
const specToEmit = computed<StateSpec>(() => ({
  value_type: innerSpec.value.value_type,
  aggregation: innerSpec.value.aggregation,
  icon_code: innerSpec.value.icon_code,
  ...(innerSpec.value.action_codes?.length ? { action_codes: innerSpec.value.action_codes } : {}),
  ...(innerSpec.value.check_code ? { check_code: innerSpec.value.check_code } : {}),
  ...(typeof innerSpec.value.check_difficulty_size === 'number'
    ? { check_difficulty_size: innerSpec.value.check_difficulty_size }
    : {}),
  ...(innerSpec.value.increase_check_code ? { increase_check_code: innerSpec.value.increase_check_code } : {}),
  ...(innerSpec.value.damage_remainder ? { damage_remainder: true } : {}),
  ...(innerSpec.value.damage_exhaustion ? { damage_exhaustion: true } : {}),
  ...(innerSpec.value.maim ? { maim: true } : {}),
  ...(innerSpec.value.maim && innerSpec.value.maim_thresholds
    ? { maim_thresholds: innerSpec.value.maim_thresholds }
    : {}),
  ...(innerSpec.value.maim && innerSpec.value.death_check_code
    ? { death_check_code: innerSpec.value.death_check_code }
    : {}),
  ...(innerSpec.value.death ? { death: true } : {}),
  ...(innerSpec.value.senses_disabled ? { senses_disabled: true } : {}),
  ...(innerSpec.value.lying ? { lying: true } : {}),
  ...(innerSpec.value.unstable ? { unstable: true } : {}),
  ...(innerSpec.value.suppressed_state_codes?.length
    ? { suppressed_state_codes: innerSpec.value.suppressed_state_codes }
    : {}),
  ...(typeof innerSpec.value.value_min === 'number' ? { value_min: innerSpec.value.value_min } : {}),
  ...(typeof innerSpec.value.value_max === 'number' ? { value_max: innerSpec.value.value_max } : {}),
  ...(innerSpec.value.parameters?.length ? { parameters: innerSpec.value.parameters } : {}),
  ...(innerSpec.value.ticks?.length ? { ticks: innerSpec.value.ticks } : {}),
  ...(innerSpec.value.ticks_by_code && Object.keys(innerSpec.value.ticks_by_code).length
    ? { ticks_by_code: innerSpec.value.ticks_by_code }
    : {}),
  ...(innerSpec.value.effects_by_code && Object.keys(innerSpec.value.effects_by_code).length
    ? { effects_by_code: innerSpec.value.effects_by_code }
    : {}),
  effects: innerSpec.value.effects ?? [],
}));

watch(specToEmit, (value) => emit('update:spec', value), { deep: true, immediate: true });

function thresholdValue(key: MaimThresholdKey): number {
  return innerSpec.value.maim_thresholds?.[key] ?? MAIM_THRESHOLD_DEFAULTS[key];
}

function setThreshold(key: MaimThresholdKey, value: unknown): void {
  const parsed = Number(value);
  const next = Number.isFinite(parsed) ? Math.trunc(parsed) : MAIM_THRESHOLD_DEFAULTS[key];
  innerSpec.value.maim_thresholds = {
    ...(innerSpec.value.maim_thresholds ?? MAIM_THRESHOLD_DEFAULTS),
    [key]: next,
  };
}

function setLethalFailure(value: unknown): void {
  const thresholds = { ...(innerSpec.value.maim_thresholds ?? MAIM_THRESHOLD_DEFAULTS) };
  const parsed = Number(value);
  if (value === null || value === '' || !Number.isFinite(parsed)) {
    delete thresholds.lethal_failure;
  } else {
    thresholds.lethal_failure = Math.trunc(parsed);
  }

  innerSpec.value.maim_thresholds = thresholds;
}
</script>

<template>
  <div>
    <v-expansion-panels v-model="expandedPanels" multiple>
      <v-expansion-panel value="general">
        <v-expansion-panel-title>Общее</v-expansion-panel-title>
        <v-expansion-panel-text>
          <RuleEditorBase
            :name="name"
            @update:name="(v) => emit('update:name', v)"
            :code="code"
            @update:code="(v) => emit('update:code', v)"
            :code-disabled="codeDisabled"
            :description="description"
            @update:description="(v) => emit('update:description', v)"
            :keyword-ids="keywordIds"
            @update:keyword-ids="(v) => emit('update:keywordIds', v)"
            :keyword-options="keywordOptions"
          >
            <template #spec></template>
          </RuleEditorBase>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="state">
        <v-expansion-panel-title>Состояние</v-expansion-panel-title>
        <v-expansion-panel-text>
          <v-text-field
            v-model="innerSpec.icon_code"
            label="Иконка (mdi)"
            placeholder="mdi-fire"
            density="compact"
            hide-details
          />

          <v-select
            v-model="innerSpec.value_type"
            :items="valueTypeOptions"
            label="Хранение значения"
            density="compact"
            class="mt-3"
          />

          <v-select
            v-model="innerSpec.aggregation"
            :items="aggregationOptions"
            label="Объединение повторов"
            density="compact"
            class="mt-3"
          />
          <v-switch
            v-model="innerSpec.damage_remainder"
            label="Остаток повреждений"
            color="primary"
            hide-details
            class="mt-2"
          />
          <v-switch
            v-model="innerSpec.damage_exhaustion"
            label="Истощение от повреждений"
            color="primary"
            hide-details
            class="mt-2"
          />
          <v-switch v-model="innerSpec.maim" label="Увечье" color="primary" hide-details class="mt-2" />
          <div v-if="innerSpec.maim" class="d-flex flex-wrap ga-2 align-center mt-2">
            <v-text-field
              v-for="key in MAIM_THRESHOLD_KEYS"
              :key="key"
              :model-value="thresholdValue(key)"
              :label="MAIM_THRESHOLD_LABELS[key]"
              type="number"
              density="compact"
              hide-details
              style="max-width: 190px"
              @update:model-value="setThreshold(key, $event)"
            />
            <v-text-field
              :model-value="innerSpec.maim_thresholds?.lethal_failure ?? null"
              label="провалов до смертельного"
              type="number"
              density="compact"
              hide-details
              clearable
              style="max-width: 190px"
              @update:model-value="setLethalFailure"
            />
          </div>
          <v-switch v-model="innerSpec.death" label="Мёртв" color="primary" hide-details class="mt-2" />
          <v-switch
            v-model="innerSpec.senses_disabled"
            label="Выключает все чувства"
            color="primary"
            hide-details
            class="mt-2"
          />
          <v-switch v-model="innerSpec.lying" label="Лежачее положение" color="primary" hide-details class="mt-2" />
          <v-switch v-model="innerSpec.unstable" label="Неустойчивость" color="primary" hide-details class="mt-2" />
          <div v-if="innerSpec.value_type === 'number'" class="d-flex ga-2 align-center mt-2">
            <v-text-field
              v-model.number="innerSpec.value_min"
              label="Минимум значения"
              type="number"
              density="compact"
              hide-details
              clearable
            />
            <v-text-field
              v-model.number="innerSpec.value_max"
              label="Максимум значения"
              type="number"
              density="compact"
              hide-details
              clearable
            />
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            Повторы правила в списке состояний персонажа: суммируются, берётся наибольшее или действуют отдельно
            (например, каждая Рана со своим значением).
          </div>

          <v-autocomplete
            v-model="innerSpec.check_code"
            class="mt-3"
            :items="checkOptions"
            label="Проверка"
            hint="Проверка, которую бросает процедура этого состояния"
            persistent-hint
            density="compact"
            clearable
          />

          <v-autocomplete
            v-model="innerSpec.increase_check_code"
            class="mt-3"
            :items="checkOptions"
            label="Проверка прироста"
            hint="Бросается при получении и увеличении; сложность — значение состояния после прироста"
            persistent-hint
            density="compact"
            clearable
          />

          <v-autocomplete
            v-if="innerSpec.maim"
            v-model="innerSpec.death_check_code"
            class="mt-3"
            :items="checkOptions"
            label="Проверка смерти"
            hint="Бросается при смертельном увечье и в конце хода; нет поля — смерти нет"
            persistent-hint
            density="compact"
            clearable
          />

          <v-autocomplete
            v-model="innerSpec.suppressed_state_codes"
            class="mt-3"
            :items="stateOptions"
            label="Подавляет состояния"
            hint="Эти состояния снимаются при получении и не набираются, пока это состояние активно"
            persistent-hint
            density="compact"
            multiple
            chips
            closable-chips
            clearable
          />

          <v-autocomplete
            v-model="innerSpec.action_codes"
            class="mt-3"
            :items="actionRuleOptions"
            label="Действия с попапа записи"
            hint="Кнопки открывают диалог действия с этой целью и записью"
            persistent-hint
            density="compact"
            multiple
            chips
            closable-chips
            clearable
          />

          <div class="mt-3">
            <div class="text-body-2 font-weight-medium mb-1">Эффекты</div>
            <StateEffectsEditor
              :model-value="innerSpec.effects ?? []"
              :characteristic-options="characteristicOptions"
              :check-options="checkOptions"
              :damage-type-options="damageTypeOptions"
              :state-options="stateOptions"
              :sense-options="senseOptions"
              :resource-options="resourceOptions"
              :item-options="itemOptions"
              :keyword-code-options="keywordCodeOptions"
              :characteristic-formula-options="characteristicFormulaOptions"
              @update:model-value="(v) => (innerSpec.effects = v)"
            />
          </div>
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="effectsByCode">
        <v-expansion-panel-title>Эффекты по кодам</v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="text-caption text-medium-emphasis mb-2">
            Каталог для параметра типа «Код эффекта»: выбранные коды добавляют свои эффекты к базовым.
          </div>
          <StateEffectsByCodeEditor
            :model-value="innerSpec.effects_by_code ?? {}"
            :characteristic-options="characteristicOptions"
            :check-options="checkOptions"
            :damage-type-options="damageTypeOptions"
            :state-options="stateOptions"
            :sense-options="senseOptions"
            :resource-options="resourceOptions"
            :item-options="itemOptions"
            :keyword-code-options="keywordCodeOptions"
            :characteristic-formula-options="characteristicFormulaOptions"
            @update:model-value="(v) => (innerSpec.effects_by_code = v)"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="parameters">
        <v-expansion-panel-title>Параметры экземпляра</v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="text-caption text-medium-emphasis mb-2">
            Значения строки по схеме: сила яда, вклады раны, срок жизни. <code>duration</code> — срок, снимается шагом
            значения.
          </div>
          <StateParametersEditor
            :model-value="innerSpec.parameters ?? []"
            @update:model-value="($event) => (innerSpec.parameters = $event)"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="ticks">
        <v-expansion-panel-title>Тики</v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="text-caption text-medium-emphasis mb-2">
            Порядок задаёт последовательность внутри состояния. Периодический урон идёт отдельной фазой после остальных
            тиков.
          </div>
          <StateTicksEditor
            :model-value="innerSpec.ticks ?? []"
            :state-options="stateOptions"
            :check-options="checkOptions"
            :damage-type-options="damageTypeOptions"
            :state-parameters="innerSpec.parameters ?? []"
            :characteristics="characteristicFormulaOptions"
            @update:model-value="($event) => (innerSpec.ticks = $event)"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>

      <v-expansion-panel value="ticksByCode">
        <v-expansion-panel-title>Тики по кодам</v-expansion-panel-title>
        <v-expansion-panel-text>
          <div class="text-caption text-medium-emphasis mb-2">
            Тики выбранного кода: срабатывают в конце хода, пока код есть в параметрах строки. Сейчас поддерживается
            только снятие с состояния.
          </div>
          <StateTicksByCodeEditor
            :model-value="innerSpec.ticks_by_code ?? {}"
            :state-options="stateOptions"
            :check-options="checkOptions"
            :damage-type-options="damageTypeOptions"
            :state-parameters="innerSpec.parameters ?? []"
            :characteristics="characteristicFormulaOptions"
            @update:model-value="(v) => (innerSpec.ticks_by_code = v)"
          />
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </div>
</template>
