<script setup lang="ts">
import { computed } from 'vue';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import StateModifyEditor from '@/modules/Roleplay/Rule/Component/Editors/State/StateModifyEditor.vue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateModify } from '@/modules/Roleplay/Rule/Dto/State/StateModify';

const props = defineProps<{
  modelValue: StateEffect[];
  characteristicOptions: { title: string; value: string }[];
  checkOptions: { title: string; value: string }[];
  damageTypeOptions: { title: string; value: string }[];
  stateOptions: { title: string; value: string }[];
  senseOptions: { title: string; value: string }[];
  resourceOptions: { title: string; value: string }[];
  itemOptions: { title: string; value: string }[];
  keywordCodeOptions?: { title: string; value: string }[];
  characteristicFormulaOptions: { code: string; name: string }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: StateEffect[]];
}>();

const senseStatusOptions: { title: string; value: 'precise' | 'imprecise' | 'vague' | 'absent' }[] = [
  { title: 'Точное', value: 'precise' },
  { title: 'Неточное', value: 'imprecise' },
  { title: 'Смутное', value: 'vague' },
  { title: 'Отсутствует', value: 'absent' },
];

const rows = computed(() => props.modelValue ?? []);

function replace(next: StateEffect[]): void {
  emit('update:modelValue', next);
}

function setEffect(index: number, effect: StateEffect): void {
  replace(rows.value.map((item, itemIndex) => (itemIndex === index ? effect : item)));
}

function patchAt(index: number, effect: StateEffect, patch: Record<string, unknown>): void {
  setEffect(index, { ...effect, ...patch } as StateEffect);
}

function removeEffect(index: number): void {
  replace(rows.value.filter((_, itemIndex) => itemIndex !== index));
}

function setModify(index: number, effect: StateEffect, value: StateModify): void {
  setEffect(index, { ...effect, ...value } as StateEffect);
}

function dimensionalValue(value: DimensionalNumberValue | null | undefined): DimensionalNumberValue {
  return value ?? { base: 0, size: 0 };
}

function parseDurability(raw: unknown): number | null {
  if (raw === '' || raw === null || raw === undefined) return null;
  const value = Math.trunc(Number(raw));

  return Number.isFinite(value) && value >= 0 ? value : null;
}

function addEffect(effect: StateEffect): void {
  replace([...rows.value, effect]);
}

function addCharacteristicModify(): void {
  addEffect({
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
  addEffect({ type: 'resource_limit_modify', resource_code: '', amount: 0 });
}

function addLimitSetEffect(): void {
  addEffect({ type: 'resource_limit_set', resource_code: '', value: 0 });
}

function addStateModifyEffect(): void {
  addEffect({
    type: 'state_modify',
    target_state_code: '',
    target: 'value',
    operation: 'add',
    value: { type: 'fixed', value: 0 },
  });
}

function addCheckAdvantageEffect(): void {
  addEffect({ type: 'check_advantage', amount: -1 });
}

function addSenseStatusEffect(): void {
  addEffect({ type: 'sense_status', sense_code: '', status: 'absent' });
}

function addResistanceEffect(): void {
  addEffect({
    type: 'resistance',
    damage_type_code: '',
    value: { base: 0, size: 0 },
    source_code: 'lineage',
    protects_internal: false,
    per_unit: false,
  });
}

function addDefenseEffect(): void {
  addEffect({
    type: 'defense',
    value: { base: 0, size: 0 },
    durability: null,
    source_code: 'lineage',
    protects_internal: false,
    per_unit: false,
  });
}

function addDefenseSlotEffect(): void {
  addEffect({
    type: 'defense_slot',
    target_item_code: '',
    value: { base: 0, size: 0 },
    durability: 10,
    source_code: '',
    protects_internal: false,
    per_unit: false,
  });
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

function isResistanceEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'resistance' }> {
  return effect.type === 'resistance';
}

function isDefenseEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'defense' }> {
  return effect.type === 'defense';
}

function isDefenseSlotEffect(effect: StateEffect): effect is Extract<StateEffect, { type: 'defense_slot' }> {
  return effect.type === 'defense_slot';
}

function effectTitle(effect: StateEffect): string {
  if (effect.type === 'characteristic_modify') return 'Модификатор характеристики';
  if (effect.type === 'resource_limit_modify') return 'Модификатор лимита ресурса';
  if (effect.type === 'resource_limit_set') return 'Зафиксировать лимит ресурса';
  if (effect.type === 'check_advantage') return 'Помехи / преимущества на проверки';
  if (effect.type === 'sense_status') return 'Статус чувства';
  if (effect.type === 'state_modify') return 'Модификатор поля состояния';
  if (effect.type === 'resistance') return 'Сопротивление урону';
  if (effect.type === 'defense') return 'Слой защиты';
  if (effect.type === 'defense_slot') return 'Слот защиты предмета';

  return 'Урон со временем';
}
</script>

<template>
  <div>
    <div class="d-flex ga-2 flex-wrap mb-2">
      <v-btn size="small" variant="text" prepend-icon="mdi-plus" @click="addCharacteristicModify">Модификатор</v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-gauge" @click="addLimitModifyEffect">Лимит ±</v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-lock" @click="addLimitSetEffect">Лимит =</v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-dice-d6" @click="addCheckAdvantageEffect">Помехи</v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-eye-off-outline" @click="addSenseStatusEffect">
        Чувство
      </v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-tune" @click="addStateModifyEffect">Поле состояния</v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-shield-outline" @click="addResistanceEffect">
        Сопротивление
      </v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-shield" @click="addDefenseEffect">Слой защиты</v-btn>
      <v-btn size="small" variant="text" prepend-icon="mdi-shield-plus" @click="addDefenseSlotEffect">
        Слот защиты предмета
      </v-btn>
    </div>

    <v-sheet v-for="(effect, index) in rows" :key="index" class="pa-2 rounded border mb-2">
      <div class="d-flex align-center justify-space-between mb-1">
        <div class="text-body-2 font-weight-medium">{{ effectTitle(effect) }}</div>
        <v-btn icon="mdi-delete-outline" size="x-small" variant="text" @click="removeEffect(index)" />
      </div>

      <template v-if="isModifyEffect(effect)">
        <v-row dense>
          <v-col cols="6">
            <v-select
              :model-value="effect.characteristic_code"
              :items="characteristicOptions"
              label="Характеристика"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { characteristic_code: String(v ?? '') })"
            />
          </v-col>
          <v-col cols="3">
            <v-text-field
              :model-value="effect.amount"
              label="Значение"
              type="number"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { amount: Number(v) })"
            />
          </v-col>
          <v-col cols="3" class="d-flex align-center">
            <v-switch
              :model-value="effect.per_unit === true"
              label="за ед."
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { per_unit: v === true })"
            />
          </v-col>
        </v-row>
        <v-row dense>
          <v-col cols="6">
            <v-autocomplete
              :model-value="effect.check_codes"
              :items="checkOptions"
              label="Проверки (scope)"
              multiple
              chips
              density="compact"
              hide-details
              clearable
              @update:model-value="(v) => patchAt(index, effect, { check_codes: v ?? [] })"
            />
          </v-col>
          <v-col cols="6">
            <v-autocomplete
              :model-value="effect.check_keywords"
              :items="keywordCodeOptions ?? []"
              label="Признаки проверки (scope)"
              multiple
              chips
              density="compact"
              hide-details
              clearable
              @update:model-value="(v) => patchAt(index, effect, { check_keywords: v ?? [] })"
            />
          </v-col>
        </v-row>
        <v-row dense>
          <v-col cols="6">
            <v-autocomplete
              :model-value="effect.damage_type_codes"
              :items="damageTypeOptions"
              label="Типы урона (scope)"
              multiple
              chips
              density="compact"
              hide-details
              clearable
              @update:model-value="(v) => patchAt(index, effect, { damage_type_codes: v ?? [] })"
            />
          </v-col>
        </v-row>
        <v-combobox
          :model-value="effect.damage_type_groups"
          label="Группы урона (scope)"
          hint="Свободные группы, объявленные в карточках типов, например poison"
          multiple
          chips
          clearable
          density="compact"
          hide-details
          class="mt-2"
          @update:model-value="(v) => patchAt(index, effect, { damage_type_groups: v ?? [] })"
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
              :model-value="effect.resource_code"
              :items="resourceOptions"
              label="Ресурс"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { resource_code: String(v ?? '') })"
            />
          </v-col>
          <v-col cols="3">
            <v-text-field
              :model-value="effect.amount"
              label="Значение"
              type="number"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { amount: Number(v) })"
            />
          </v-col>
          <v-col cols="3" class="d-flex align-center">
            <v-switch
              :model-value="effect.per_unit === true"
              label="за ед."
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { per_unit: v === true })"
            />
          </v-col>
        </v-row>
      </template>

      <template v-else-if="isLimitSetEffect(effect)">
        <v-row dense>
          <v-col cols="6">
            <v-select
              :model-value="effect.resource_code"
              :items="resourceOptions"
              label="Ресурс"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { resource_code: String(v ?? '') })"
            />
          </v-col>
          <v-col cols="3">
            <v-text-field
              :model-value="effect.value"
              label="Лимит"
              type="number"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { value: Number(v) })"
            />
          </v-col>
        </v-row>
      </template>

      <template v-else-if="isCheckAdvantageEffect(effect)">
        <v-row dense>
          <v-col cols="4">
            <v-text-field
              :model-value="effect.amount"
              label="Дельта"
              type="number"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { amount: Number(v) })"
            />
          </v-col>
          <v-col cols="4" class="d-flex align-center">
            <v-switch
              :model-value="effect.per_unit === true"
              label="за ед."
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { per_unit: v === true })"
            />
          </v-col>
          <v-col cols="4" class="d-flex align-center">
            <v-checkbox
              :model-value="effect.includes_hit === true"
              label="попадание"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { includes_hit: v === true })"
            />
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
              @update:model-value="(v) => patchAt(index, effect, { characteristic_codes: v ?? [] })"
            />
          </v-col>
        </v-row>
        <div class="text-caption text-medium-emphasis mt-1">
          Пустой список и без «попадание» — все проверки. Иначе только попадание и выбранные характеристики (включая
          производные min/max).
        </div>
      </template>

      <template v-else-if="isStateModifyEffect(effect)">
        <StateModifyEditor
          :model-value="effect"
          :state-options="stateOptions"
          :characteristics="characteristicFormulaOptions"
          @update:model-value="(v) => setModify(index, effect, v)"
        />
      </template>

      <template v-else-if="isSenseStatusEffect(effect)">
        <v-row dense>
          <v-col cols="7">
            <v-select
              :model-value="effect.sense_code"
              :items="senseOptions"
              label="Чувство"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { sense_code: String(v ?? '') })"
            />
          </v-col>
          <v-col cols="5">
            <v-select
              :model-value="effect.status ?? 'absent'"
              :items="senseStatusOptions"
              label="Статус"
              density="compact"
              hide-details
              @update:model-value="(v) => patchAt(index, effect, { status: v })"
            />
          </v-col>
        </v-row>
        <div class="text-caption text-medium-emphasis mt-1">
          Отсутствующее чувство убирается из активных чувств листа и карточки.
        </div>
      </template>

      <template v-else-if="isResistanceEffect(effect)">
        <v-select
          :model-value="effect.damage_type_code"
          :items="damageTypeOptions"
          label="Тип урона"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { damage_type_code: String(v ?? '') })"
        />
        <DimensionalNumberInput
          class="mt-2"
          :model-value="dimensionalValue(effect.value)"
          label="Сопротивление"
          @update:model-value="(v) => patchAt(index, effect, { value: dimensionalValue(v) })"
        />
        <v-text-field
          class="mt-2"
          :model-value="effect.source_code"
          label="Источник"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { source_code: String(v ?? '') })"
        />
        <div class="d-flex ga-2 align-center flex-wrap mt-2">
          <v-switch
            :model-value="effect.protects_internal === true"
            label="Держит внутренний урон"
            density="compact"
            hide-details
            @update:model-value="(v) => patchAt(index, effect, { protects_internal: v === true })"
          />
          <v-switch
            :model-value="effect.per_unit === true"
            label="За единицу"
            density="compact"
            hide-details
            @update:model-value="(v) => patchAt(index, effect, { per_unit: v === true })"
          />
        </div>
        <div class="text-caption text-medium-emphasis mt-1">
          Источник задаёт метку бафа: в его пределах применяется сильнейший бонус.
        </div>
      </template>

      <template v-else-if="isDefenseEffect(effect)">
        <DimensionalNumberInput
          :model-value="dimensionalValue(effect.value)"
          label="Защита"
          @update:model-value="(v) => patchAt(index, effect, { value: dimensionalValue(v) })"
        />
        <v-text-field
          class="mt-2"
          :model-value="effect.durability ?? ''"
          label="Надёжность (пусто — без износа)"
          type="number"
          min="0"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { durability: parseDurability(v) })"
        />
        <v-text-field
          class="mt-2"
          :model-value="effect.source_code"
          label="Источник"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { source_code: String(v ?? '') })"
        />
        <div class="d-flex ga-2 align-center flex-wrap mt-2">
          <v-switch
            :model-value="effect.protects_internal === true"
            label="Держит внутренний урон"
            density="compact"
            hide-details
            @update:model-value="(v) => patchAt(index, effect, { protects_internal: v === true })"
          />
          <v-switch
            :model-value="effect.per_unit === true"
            label="За единицу"
            density="compact"
            hide-details
            @update:model-value="(v) => patchAt(index, effect, { per_unit: v === true })"
          />
        </div>
        <div class="text-caption text-medium-emphasis mt-1">
          Пустая надёжность — слой не изнашивается. Источник задаёт метку слоя.
        </div>
      </template>

      <template v-else-if="isDefenseSlotEffect(effect)">
        <v-select
          :model-value="effect.target_item_code"
          :items="itemOptions"
          label="Предмет"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { target_item_code: String(v ?? '') })"
        />
        <DimensionalNumberInput
          class="mt-2"
          :model-value="dimensionalValue(effect.value)"
          label="Защита"
          @update:model-value="(v) => patchAt(index, effect, { value: dimensionalValue(v) })"
        />
        <v-text-field
          class="mt-2"
          :model-value="effect.durability ?? ''"
          label="Надёжность (пусто — без износа)"
          type="number"
          min="0"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { durability: parseDurability(v) })"
        />
        <v-text-field
          class="mt-2"
          :model-value="effect.source_code"
          label="Источник"
          density="compact"
          hide-details
          @update:model-value="(v) => patchAt(index, effect, { source_code: String(v ?? '') })"
        />
        <div class="d-flex ga-2 align-center flex-wrap mt-2">
          <v-switch
            :model-value="effect.protects_internal === true"
            label="Держит внутренний урон"
            density="compact"
            hide-details
            @update:model-value="(v) => patchAt(index, effect, { protects_internal: v === true })"
          />
          <v-switch
            :model-value="effect.per_unit === true"
            label="За единицу"
            density="compact"
            hide-details
            @update:model-value="(v) => patchAt(index, effect, { per_unit: v === true })"
          />
        </div>
        <div class="text-caption text-medium-emphasis mt-1">
          Слот добавляется к броне выбранного предмета и не заменяет его собственные слоты.
        </div>
      </template>

      <template v-else>
        <div class="text-caption text-medium-emphasis">Урон со временем задаётся в тиках состояния.</div>
      </template>
    </v-sheet>
  </div>
</template>
