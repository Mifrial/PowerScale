<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import RuleEditorBase from '@/modules/Roleplay/Rule/Component/Editors/RuleEditorBase.vue';
import StateParametersEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateParametersEditor.vue';
import StateTicksEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateTicksEditor.vue';
import StateModifyEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateModifyEditor.vue';
import { stateSpecService } from '@/modules/Roleplay/Rule/Service/Instance/stateSpecService';
import { ruleReferenceService } from '@/modules/Roleplay/Rule/Service/Instance/ruleReferenceService';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateValueType } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateAggregation } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateModify } from '@/modules/Roleplay/Rule/Dto/State/StateModify';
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
    maim_thresholds:
      existing.maim_thresholds ??
      (existing.maim === true ? { ...MAIM_THRESHOLD_DEFAULTS } : null),
    lying: existing.lying === true,
    unstable: existing.unstable === true,
    suppressed_state_codes: existing.suppressed_state_codes ?? [],
    effects: (existing.effects ?? []).map((effect) =>
      effect.type === 'characteristic_modify'
        ? {
            ...effect,
            check_codes: effect.check_codes ?? [],
            check_keywords: effect.check_keywords ?? [],
            damage_type_codes: effect.damage_type_codes ?? [],
            damage_type_groups: effect.damage_type_groups ?? [],
          }
        : effect,
    ),
    value_min: existing.value_min ?? null,
    value_max: existing.value_max ?? null,
    parameters: existing.parameters ?? [],
    ticks: existing.ticks ?? [],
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
const senseStatusOptions: { title: string; value: 'precise' | 'imprecise' | 'vague' | 'absent' }[] = [
  { title: 'Точное', value: 'precise' },
  { title: 'Неточное', value: 'imprecise' },
  { title: 'Смутное', value: 'vague' },
  { title: 'Отсутствует', value: 'absent' },
];
const damageTypeOptions = computed(() =>
  ruleReferenceService.damageTypeOptions(props.rules).map((item) => ({ title: item.name, value: item.code })),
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
  ...(innerSpec.value.lying ? { lying: true } : {}),
  ...(innerSpec.value.unstable ? { unstable: true } : {}),
  ...(innerSpec.value.suppressed_state_codes?.length
    ? { suppressed_state_codes: innerSpec.value.suppressed_state_codes }
    : {}),
  ...(typeof innerSpec.value.value_min === 'number' ? { value_min: innerSpec.value.value_min } : {}),
  ...(typeof innerSpec.value.value_max === 'number' ? { value_max: innerSpec.value.value_max } : {}),
  ...(innerSpec.value.parameters?.length ? { parameters: innerSpec.value.parameters } : {}),
  ...(innerSpec.value.ticks?.length ? { ticks: innerSpec.value.ticks } : {}),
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

function addEffect(): void {
  innerSpec.value.effects = innerSpec.value.effects ?? [];
  innerSpec.value.effects.push({
    type: 'characteristic_modify',
    characteristic_code: '',
    amount: 0,
    check_codes: [],
    check_keywords: [],
    damage_type_codes: [],
    damage_type_groups: [],
  });
}

function addLimitModifyEffect(): void {
  innerSpec.value.effects = innerSpec.value.effects ?? [];
  innerSpec.value.effects.push({ type: 'resource_limit_modify', resource_code: '', amount: 0 });
}

function addLimitSetEffect(): void {
  innerSpec.value.effects = innerSpec.value.effects ?? [];
  innerSpec.value.effects.push({ type: 'resource_limit_set', resource_code: '', value: 0 });
}

function addStateModifyEffect(): void {
  innerSpec.value.effects = innerSpec.value.effects ?? [];
  innerSpec.value.effects.push({
    type: 'state_modify',
    target_state_code: '',
    target: 'value',
    operation: 'add',
    value: { type: 'fixed', value: 0 },
  });
}

function addCheckAdvantageEffect(): void {
  innerSpec.value.effects = innerSpec.value.effects ?? [];
  innerSpec.value.effects.push({ type: 'check_advantage', amount: -1 });
}

function addSenseStatusEffect(): void {
  innerSpec.value.effects = innerSpec.value.effects ?? [];
  innerSpec.value.effects.push({ type: 'sense_status', sense_code: '', status: 'absent' });
}

function removeEffect(index: number): void {
  innerSpec.value.effects?.splice(index, 1);
}

function isModifyEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'characteristic_modify' }> {
  return effect.type === 'characteristic_modify';
}

function isLimitModifyEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'resource_limit_modify' }> {
  return effect.type === 'resource_limit_modify';
}

function isLimitSetEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'resource_limit_set' }> {
  return effect.type === 'resource_limit_set';
}

function isCheckAdvantageEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'check_advantage' }> {
  return effect.type === 'check_advantage';
}

function isSenseStatusEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'sense_status' }> {
  return effect.type === 'sense_status';
}

function isStateModifyEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'state_modify' }> {
  return effect.type === 'state_modify';
}

function modifyOf(effect: StateEffect): StateModify {
  return effect as StateModify;
}

function setModify(effect: StateEffect, value: StateModify): void {
  Object.assign(effect, value);
}

function effectTitle(effect: StateEffect): string {
  if (effect.type === 'characteristic_modify') return 'Модификатор характеристики';
  if (effect.type === 'resource_limit_modify') return 'Модификатор лимита ресурса';
  if (effect.type === 'resource_limit_set') return 'Зафиксировать лимит ресурса';
  if (effect.type === 'check_advantage') return 'Помехи / преимущества на проверки';
  if (effect.type === 'sense_status') return 'Статус чувства';
  if (effect.type === 'state_modify') return 'Модификатор поля состояния';

  return 'Урон со временем';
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
          </div>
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

          <div class="d-flex align-center justify-space-between mt-3 mb-1">
            <div class="text-body-2 font-weight-medium">Эффекты</div>
            <div class="d-flex ga-2 flex-wrap">
              <v-btn size="small" variant="text" prepend-icon="mdi-plus" @click="addEffect">Модификатор</v-btn>
              <v-btn size="small" variant="text" prepend-icon="mdi-gauge" @click="addLimitModifyEffect">Лимит ±</v-btn>
              <v-btn size="small" variant="text" prepend-icon="mdi-lock" @click="addLimitSetEffect">Лимит =</v-btn>
              <v-btn size="small" variant="text" prepend-icon="mdi-dice-d6" @click="addCheckAdvantageEffect">
                Помехи
              </v-btn>
              <v-btn size="small" variant="text" prepend-icon="mdi-eye-off-outline" @click="addSenseStatusEffect">
                Чувство
              </v-btn>
              <v-btn size="small" variant="text" prepend-icon="mdi-tune" @click="addStateModifyEffect">
                Поле состояния
              </v-btn>
            </div>
          </div>

          <v-sheet v-for="(effect, index) in innerSpec.effects" :key="index" class="pa-2 rounded border mb-2">
            <div class="d-flex align-center justify-space-between mb-1">
              <div class="text-body-2 font-weight-medium">{{ effectTitle(effect) }}</div>
              <v-btn icon="mdi-delete-outline" size="x-small" variant="text" @click="removeEffect(index)" />
            </div>

            <template v-if="isModifyEffect(effect)">
              <v-row dense>
                <v-col cols="6">
                  <v-select
                    v-model="effect.characteristic_code"
                    :items="characteristicOptions"
                    label="Характеристика"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="3">
                  <v-text-field
                    v-model.number="effect.amount"
                    label="Значение"
                    type="number"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="3" class="d-flex align-center">
                  <v-switch v-model="effect.per_unit" label="за ед." density="compact" hide-details />
                </v-col>
              </v-row>
              <v-row dense>
                <v-col cols="6">
                  <v-autocomplete
                    v-model="effect.check_codes"
                    :items="checkOptions"
                    label="Проверки (scope)"
                    multiple
                    chips
                    density="compact"
                    hide-details
                    clearable
                  />
                </v-col>
                <v-col cols="6">
                  <v-autocomplete
                    v-model="effect.check_keywords"
                    :items="keywordCodeOptions ?? []"
                    label="Признаки проверки (scope)"
                    multiple
                    chips
                    density="compact"
                    hide-details
                    clearable
                  />
                </v-col>
              </v-row>
              <v-row dense>
                <v-col cols="6">
                  <v-autocomplete
                    v-model="effect.damage_type_codes"
                    :items="damageTypeOptions"
                    label="Типы урона (scope)"
                    multiple
                    chips
                    density="compact"
                    hide-details
                    clearable
                  />
                </v-col>
              </v-row>
              <v-combobox
                v-model="effect.damage_type_groups"
                label="Группы урона (scope)"
                hint="Свободные группы, объявленные в карточках типов, например poison"
                multiple
                chips
                clearable
                density="compact"
                hide-details
                class="mt-2"
              />
              <div class="text-caption text-medium-emphasis mt-1">
                ±3 = ±1 размер (модифицирует Силу через modify). «за ед.» — умножается на текущее значение состояния.
                Scope-модификаторы не входят в плоскую характеристику листа.
              </div>
            </template>

            <template v-else-if="isLimitModifyEffect(effect)">
              <v-row dense>
                <v-col cols="6">
                  <v-select
                    v-model="effect.resource_code"
                    :items="resourceOptions"
                    label="Ресурс"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="3">
                  <v-text-field
                    v-model.number="effect.amount"
                    label="Значение"
                    type="number"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="3" class="d-flex align-center">
                  <v-switch v-model="effect.per_unit" label="за ед." density="compact" hide-details />
                </v-col>
              </v-row>
            </template>

            <template v-else-if="isLimitSetEffect(effect)">
              <v-row dense>
                <v-col cols="6">
                  <v-select
                    v-model="effect.resource_code"
                    :items="resourceOptions"
                    label="Ресурс"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="3">
                  <v-text-field
                    v-model.number="effect.value"
                    label="Лимит"
                    type="number"
                    density="compact"
                    hide-details
                  />
                </v-col>
              </v-row>
            </template>

            <template v-else-if="isCheckAdvantageEffect(effect)">
              <v-row dense>
                <v-col cols="4">
                  <v-text-field
                    v-model.number="effect.amount"
                    label="Дельта"
                    type="number"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="4" class="d-flex align-center">
                  <v-switch v-model="effect.per_unit" label="за ед." density="compact" hide-details />
                </v-col>
                <v-col cols="4" class="d-flex align-center">
                  <v-checkbox v-model="effect.includes_hit" label="попадание" density="compact" hide-details />
                </v-col>
              </v-row>
              <v-row dense class="mt-2">
                <v-col cols="12">
                  <v-select
                    :model-value="effect.characteristic_codes ?? []"
                    :items="characteristicOptions"
                    label="Характеристики"
                    multiple
                    chips
                    closable-chips
                    density="compact"
                    hide-details
                    @update:model-value="(v) => (effect.characteristic_codes = v)"
                  />
                </v-col>
              </v-row>
              <div class="text-caption text-medium-emphasis mt-1">
                Пустой список и без «попадание» — все проверки. Иначе только попадание и выбранные характеристики
                (включая производные min/max).
              </div>
            </template>

            <template v-else-if="isStateModifyEffect(effect)">
              <StateModifyEditor
                :model-value="modifyOf(effect)"
                :state-options="stateOptions"
                :characteristics="characteristicFormulaOptions"
                @update:model-value="setModify(effect, $event)"
              />
            </template>

            <template v-else-if="isSenseStatusEffect(effect)">
              <v-row dense>
                <v-col cols="7">
                  <v-select
                    v-model="effect.sense_code"
                    :items="senseOptions"
                    label="Чувство"
                    density="compact"
                    hide-details
                  />
                </v-col>
                <v-col cols="5">
                  <v-select
                    v-model="effect.status"
                    :items="senseStatusOptions"
                    label="Статус"
                    density="compact"
                    hide-details
                  />
                </v-col>
              </v-row>
              <div class="text-caption text-medium-emphasis mt-1">
                Отсутствующее чувство убирается из активных чувств листа и карточки.
              </div>
            </template>
          </v-sheet>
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
    </v-expansion-panels>
  </div>
</template>
