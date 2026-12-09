<script setup lang="ts">
import { computed, watch } from 'vue';
import FormulaInput from '@/modules/Roleplay/Rule/Component/FormulaInput.vue';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import { abilitySpecService } from '@/modules/Roleplay/Rule/Service/Instance/abilitySpecService';
import { useVModelSync } from '@/modules/Core/UI/Composables/useVModelSync';
import { GRANT_TYPES } from '@/modules/Roleplay/Rule/Constant/Ability/GRANT_TYPES';
import { SENSE_STATUS_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Sense/SENSE_STATUS_OPTIONS';
import { LIGHTING_LEVEL_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Lighting/LIGHTING_LEVEL_OPTIONS';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { CharacteristicRef } from '@/modules/Roleplay/Rule/Dto/Ability/CharacteristicRef';
import type { ResourceRef } from '@/modules/Roleplay/Rule/Dto/Ability/ResourceRef';
import type { AbilityRef } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityRef';
import type { KeywordRef } from '@/modules/Roleplay/Rule/Dto/Ability/KeywordRef';
import type { SourceRef } from '@/modules/Roleplay/Rule/Dto/Ability/SourceRef';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { AbilityParameter } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityParameter';
import { SCALAR_FORMULA_MODES } from '@/modules/Roleplay/Rule/Constant/Ability/SCALAR_FORMULA_MODES';
import { STATE_MODIFY_TARGETS } from '@/modules/Roleplay/Rule/Constant/State/STATE_MODIFY_TARGETS';
import { STATE_MODIFY_OPERATIONS } from '@/modules/Roleplay/Rule/Constant/State/STATE_MODIFY_OPERATIONS';
import DecayEditor from '@/modules/Roleplay/Rule/Component/Editors/State/DecayEditor.vue';
import { MAIM_THRESHOLD_KEYS, MAIM_THRESHOLD_LABELS } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';

const props = defineProps<{
  modelValue: Grant;
  characteristics: CharacteristicRef[];
  resources: ResourceRef[];
  abilities: AbilityRef[];
  keywords: KeywordRef[];
  items: { code: string; name: string }[];
  spells: { code: string; name: string }[];
  itemModifiers: { code: string; name: string }[];
  magicPaths: { code: string; name: string }[];
  sources: SourceRef[];
  damageTypes: { code: string; name: string }[];
  senses: { code: string; name: string }[];
  states: { code: string; name: string }[];
  parameters?: AbilityParameter[];
  zones?: { label: string; value: string }[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: Grant];
  remove: [];
}>();

const { inner } = useVModelSync<Grant>({
  modelValue: () => props.modelValue,
  onCommit: (value) => emit('update:modelValue', value),
  clone: true,
});

const selectedResourceIsDimensional = computed(() => {
  const v = inner.value;
  if (v.type !== 'resource') return false;

  return props.resources.find((r) => r.code === v.resource_code)?.isDimensional ?? false;
});

watch(selectedResourceIsDimensional, () => {
  inner.value = abilitySpecService.normalizeGrantLimit(inner.value, props.resources);
});

function updateType(type: string) {
  inner.value = abilitySpecService.createEmptyGrant(type as Grant['type'], props.sources[0]?.code ?? '');
}

function patch(key: string, value: unknown) {
  inner.value = { ...inner.value, [key]: value } as Grant;
}

const discountPercent = computed(() =>
  inner.value.type === 'purchase_discount' ? Math.round(inner.value.fraction * 1000) / 10 : 50,
);

function patchDiscountPercent(value: number | null) {
  if (inner.value.type !== 'purchase_discount') return;
  const percent = Math.min(100, Math.max(0, Number(value ?? 0)));
  patch('fraction', percent / 100);
}

function splitCodes(value: unknown): string[] {
  return String(value ?? '')
    .split(',')
    .map((code) => code.trim())
    .filter(Boolean);
}

function normalizeCodes(value: unknown): string[] {
  const list = Array.isArray(value) ? value : String(value ?? '').split(',');

  return [...new Set(list.map((code) => String(code).trim()).filter(Boolean))];
}

function isDecaySet(grant: Grant): boolean {
  return grant.type === 'state_modify' && grant.target === 'decay' && grant.operation === 'set';
}

const MAIM_THRESHOLD_OPTIONS = MAIM_THRESHOLD_KEYS.map((value) => ({
  title: MAIM_THRESHOLD_LABELS[value],
  value,
}));
</script>

<template>
  <v-card variant="outlined" class="pa-2">
    <div class="d-flex gap-2 align-center mb-1">
      <v-select
        :model-value="inner.type"
        @update:model-value="updateType"
        :items="GRANT_TYPES"
        item-title="label"
        item-value="value"
        label="Дар"
        density="compact"
        hide-details
        style="flex: 1 1 auto"
      />
      <v-btn icon size="small" color="error" variant="text" @click="emit('remove')">
        <v-icon>mdi-delete</v-icon>
      </v-btn>
    </div>

    <div class="d-flex align-center mb-1">
      <v-checkbox
        :model-value="inner.permanent !== false"
        @update:model-value="(v) => patch('permanent', v ? true : false)"
        label="Постоянный"
        density="compact"
        hide-details
      />
      <div class="text-body-2 text-medium-emphasis">
        {{ inner.permanent !== false ? 'Действует на всех уровнях ≥ этого' : 'Только на этом уровне' }}
      </div>
    </div>

    <div class="grant-fields">
      <template v-if="inner.type === 'characteristic'">
        <v-autocomplete
          :model-value="inner.characteristic_code"
          @update:model-value="patch('characteristic_code', $event)"
          :items="characteristics"
          item-title="name"
          item-value="code"
          label="Характеристика"
          density="compact"
          hide-details
          clearable
        />
        <DimensionalNumberInput
          :model-value="inner.value"
          @update:model-value="(v) => patch('value', v)"
          label="Значение"
          :min="3"
          :max="5"
        />
      </template>

      <template v-else-if="inner.type === 'characteristic_parameter'">
        <v-autocomplete
          :model-value="inner.characteristic_code"
          @update:model-value="patch('characteristic_code', $event)"
          :items="characteristics"
          item-title="name"
          item-value="code"
          label="Характеристика"
          density="compact"
          hide-details
          clearable
        />
        <v-text-field
          :model-value="inner.parameter_code"
          @update:model-value="patch('parameter_code', $event)"
          label="Код параметра"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.per_unit"
          @update:model-value="patch('per_unit', $event)"
          label="На единицу параметра"
          :min="0"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'characteristic_modify'">
        <v-autocomplete
          :model-value="inner.characteristic_code"
          @update:model-value="patch('characteristic_code', $event)"
          :items="characteristics"
          item-title="name"
          item-value="code"
          label="Характеристика"
          density="compact"
          hide-details
          clearable
        />
        <FormulaInput
          :model-value="inner.amount"
          @update:model-value="patch('amount', $event)"
          :characteristics="characteristics"
          :abilities="abilities"
          :modes="SCALAR_FORMULA_MODES"
          :parameters="parameters"
        />
        <v-select
          :model-value="inner.source_code || null"
          @update:model-value="patch('source_code', $event)"
          :items="sources"
          item-title="name"
          item-value="code"
          label="Источник модификатора"
          density="compact"
          hide-details
          clearable
        />
        <v-autocomplete
          :model-value="inner.damage_type_codes ?? []"
          @update:model-value="patch('damage_type_codes', $event)"
          :items="damageTypes"
          item-title="name"
          item-value="code"
          label="Типы урона (scope)"
          multiple
          chips
          density="compact"
          hide-details
          clearable
        />
        <v-text-field
          :model-value="(inner.damage_type_groups ?? []).join(', ')"
          @update:model-value="patch('damage_type_groups', splitCodes($event))"
          label="Группы урона (scope)"
          hint="Через запятую, например poison"
          density="compact"
          hide-details
        />
        <v-text-field
          :model-value="(inner.check_codes ?? []).join(', ')"
          @update:model-value="patch('check_codes', splitCodes($event))"
          label="Коды проверок (scope)"
          hint="Пусто — модификатор действует не только в проверках"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'resource'">
        <v-autocomplete
          :model-value="inner.resource_code"
          @update:model-value="patch('resource_code', $event)"
          :items="resources"
          item-title="name"
          item-value="code"
          label="Ресурс"
          density="compact"
          hide-details
          clearable
        />
        <DimensionalNumberInput
          v-if="selectedResourceIsDimensional"
          :model-value="(inner.limit as DimensionalNumberValue | undefined) ?? { base: 0, size: 0 }"
          @update:model-value="(v) => patch('limit', v)"
          label="Лимит"
        />
        <ClampedNumberField
          v-else
          :model-value="typeof inner.limit === 'number' ? inner.limit : (inner.limit?.base ?? 0)"
          @update:model-value="patch('limit', $event)"
          label="Лимит"
          :min="0"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'resource_limit_change'">
        <v-autocomplete
          :model-value="inner.resource_code"
          @update:model-value="patch('resource_code', $event)"
          :items="resources"
          item-title="name"
          item-value="code"
          label="Ресурс"
          density="compact"
          hide-details
          clearable
        />
        <FormulaInput
          :model-value="inner.amount"
          @update:model-value="patch('amount', $event)"
          :characteristics="characteristics"
          :abilities="abilities"
          :modes="SCALAR_FORMULA_MODES"
          :parameters="parameters"
        />
        <v-select
          :model-value="inner.source_code || null"
          @update:model-value="patch('source_code', $event)"
          :items="sources"
          item-title="name"
          item-value="code"
          label="Источник модификатора"
          density="compact"
          hide-details
          clearable
        />
      </template>

      <template v-else-if="inner.type === 'ability'">
        <v-autocomplete
          :model-value="inner.ability_code"
          @update:model-value="patch('ability_code', $event)"
          :items="abilities"
          item-title="name"
          item-value="code"
          label="Способность"
          density="compact"
          hide-details
          clearable
        />
      </template>

      <template v-else-if="inner.type === 'keyword'">
        <v-autocomplete
          :model-value="inner.keyword_code"
          @update:model-value="patch('keyword_code', $event)"
          :items="keywords"
          item-title="name"
          item-value="code"
          label="Признак"
          density="compact"
          hide-details
          clearable
        />
        <v-switch
          :model-value="inner.remove"
          @update:model-value="patch('remove', $event)"
          label="Убрать"
          hide-details
          density="compact"
        />
      </template>

      <template v-else-if="inner.type === 'item'">
        <v-autocomplete
          :model-value="inner.item_code"
          @update:model-value="patch('item_code', $event)"
          :items="items"
          item-title="name"
          item-value="code"
          label="Предмет"
          density="compact"
          hide-details
          clearable
        />
        <ClampedNumberField
          :model-value="inner.quantity ?? 1"
          :min="1"
          @update:model-value="patch('quantity', $event)"
          label="Количество"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'item_modification'">
        <v-autocomplete
          :model-value="inner.item_code"
          @update:model-value="patch('item_code', $event)"
          :items="items"
          item-title="name"
          item-value="code"
          label="Предмет"
          density="compact"
          hide-details
          clearable
        />
        <v-autocomplete
          :model-value="inner.modifier_code"
          @update:model-value="patch('modifier_code', $event)"
          :items="itemModifiers"
          item-title="name"
          item-value="code"
          label="Модификатор предмета"
          density="compact"
          hide-details
          clearable
        />
      </template>

      <template v-else-if="inner.type === 'item_recorded_spell'">
        <v-autocomplete
          :model-value="inner.item_code"
          @update:model-value="patch('item_code', $event)"
          :items="items"
          item-title="name"
          item-value="code"
          label="Предмет-носитель"
          density="compact"
          hide-details
          clearable
        />
        <v-autocomplete
          :model-value="inner.spell_code"
          @update:model-value="patch('spell_code', $event)"
          :items="spells"
          item-title="name"
          item-value="code"
          label="Заклинание"
          density="compact"
          hide-details
          clearable
        />
      </template>

      <template v-else-if="inner.type === 'magic_path'">
        <v-autocomplete
          :model-value="inner.path_code"
          @update:model-value="patch('path_code', $event)"
          :items="magicPaths"
          item-title="name"
          item-value="code"
          label="Путь волшебства"
          density="compact"
          hide-details
          clearable
        />
      </template>

      <template v-else-if="inner.type === 'magic_study'">
        <v-checkbox
          :model-value="inner.paths === 'any'"
          @update:model-value="patch('paths', $event ? 'any' : inner.path_code ? [inner.path_code] : [])"
          label="Любой путь"
          density="compact"
          hide-details
        />
        <v-autocomplete
          v-if="inner.paths !== 'any'"
          :model-value="Array.isArray(inner.paths) ? inner.paths : inner.path_code ? [inner.path_code] : []"
          @update:model-value="patch('paths', $event ?? [])"
          :items="magicPaths"
          item-title="name"
          item-value="code"
          label="Пути изучения"
          density="compact"
          multiple
          chips
          closable-chips
          hide-details
        />
        <ClampedNumberField
          v-if="typeof inner.max_cost === 'number'"
          :model-value="inner.max_cost"
          :min="0"
          @update:model-value="patch('max_cost', $event)"
          label="Максимальная стоимость"
          density="compact"
          hide-details
        />
        <div v-else class="text-caption text-medium-emphasis">Максимальная стоимость определяется характеристикой</div>
        <v-checkbox
          :model-value="inner.max_instances === 1"
          @update:model-value="patch('max_instances', $event ? 1 : undefined)"
          label="Только одно"
          density="compact"
          hide-details
        />
        <v-checkbox
          :model-value="inner.paid_cost === 0"
          @update:model-value="patch('paid_cost', $event ? 0 : undefined)"
          label="Бесплатно"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'skill_study'">
        <v-autocomplete
          :model-value="inner.ability_codes"
          @update:model-value="patch('ability_codes', $event ?? [])"
          :items="abilities"
          item-title="name"
          item-value="code"
          label="Навыки"
          density="compact"
          multiple
          chips
          closable-chips
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.max_level"
          :min="1"
          @update:model-value="patch('max_level', $event)"
          label="Бесплатных уровней"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'resistance'">
        <v-autocomplete
          :model-value="inner.damage_type_code"
          @update:model-value="patch('damage_type_code', $event)"
          :items="damageTypes"
          item-title="name"
          item-value="code"
          label="Тип урона"
          density="compact"
          hide-details
          clearable
        />
        <DimensionalNumberInput
          :model-value="
            inner.value && typeof inner.value === 'object' && 'base' in inner.value ? inner.value : { base: 1, size: 0 }
          "
          @update:model-value="(v) => patch('value', v)"
          label="Сопротивление"
        />
        <v-select
          :model-value="inner.source_code || null"
          @update:model-value="patch('source_code', $event)"
          :items="sources"
          item-title="name"
          item-value="code"
          label="Источник"
          density="compact"
          hide-details
          clearable
        />
        <v-checkbox
          :model-value="inner.protects_internal === true"
          @update:model-value="patch('protects_internal', $event)"
          label="Держит внутренний урон"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'sense_modify'">
        <v-autocomplete
          :model-value="inner.sense_code"
          @update:model-value="patch('sense_code', $event)"
          :items="senses"
          item-title="name"
          item-value="code"
          label="Чувство"
          density="compact"
          hide-details
          clearable
        />
        <FormulaInput
          :model-value="inner.amount"
          @update:model-value="patch('amount', $event)"
          :characteristics="characteristics"
          :abilities="abilities"
          :modes="SCALAR_FORMULA_MODES"
          :parameters="parameters"
        />
        <v-select
          :model-value="inner.status ?? null"
          @update:model-value="patch('status', $event || undefined)"
          :items="SENSE_STATUS_OPTIONS"
          item-title="title"
          item-value="value"
          label="Статус чувства"
          density="compact"
          hide-details
          clearable
        />
        <v-select
          :model-value="inner.treat_as_good_down_to ?? null"
          :items="LIGHTING_LEVEL_OPTIONS"
          item-title="title"
          item-value="value"
          label="Как при хорошем освещении до"
          density="compact"
          hide-details
          clearable
          @update:model-value="patch('treat_as_good_down_to', $event || undefined)"
        />
        <v-select
          :model-value="inner.source_code || null"
          @update:model-value="patch('source_code', $event)"
          :items="sources"
          item-title="name"
          item-value="code"
          label="Источник"
          density="compact"
          hide-details
          clearable
        />
      </template>

      <template v-else-if="inner.type === 'process_distance_multiplier'">
        <v-autocomplete
          :model-value="inner.ability_code"
          @update:model-value="patch('ability_code', $event)"
          :items="abilities"
          item-title="name"
          item-value="code"
          label="Процесс"
          density="compact"
          hide-details
          clearable
        />
        <ClampedNumberField
          :model-value="inner.multiplier"
          @update:model-value="patch('multiplier', $event)"
          label="Множитель"
          :min="1"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'purchase_extension'">
        <v-autocomplete
          :model-value="inner.ability_code"
          @update:model-value="patch('ability_code', $event)"
          :items="abilities"
          item-title="name"
          item-value="code"
          label="Способность"
          density="compact"
          hide-details
          clearable
        />
        <v-text-field
          :model-value="inner.parameter_code"
          @update:model-value="patch('parameter_code', $event)"
          label="Код параметра"
          density="compact"
          hide-details
        />
        <v-select
          v-if="zones?.length"
          :model-value="inner.zone_code || null"
          @update:model-value="patch('zone_code', $event)"
          :items="zones"
          item-title="label"
          item-value="value"
          label="Зона бюджета"
          density="compact"
          hide-details
          clearable
        />
        <v-text-field
          v-else
          :model-value="inner.zone_code"
          @update:model-value="patch('zone_code', $event)"
          label="Код зоны бюджета"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.extra_levels ?? null"
          @update:model-value="patch('extra_levels', $event ?? undefined)"
          label="Дополнительных уровней (пусто — без потолка)"
          :min="1"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.per_unit"
          @update:model-value="patch('per_unit', $event)"
          label="Цена за уровень"
          :min="1"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'state_modify'">
        <v-autocomplete
          :model-value="inner.target_state_code"
          @update:model-value="patch('target_state_code', $event)"
          :items="states"
          item-title="name"
          item-value="code"
          label="Целевое состояние"
          density="compact"
          hide-details
          clearable
        />
        <div class="d-flex ga-2 align-center">
          <v-select
            :model-value="inner.target"
            @update:model-value="patch('target', $event)"
            :items="STATE_MODIFY_TARGETS"
            label="Поле цели"
            density="compact"
            hide-details
          />
          <v-select
            :model-value="inner.operation"
            @update:model-value="patch('operation', $event)"
            :items="STATE_MODIFY_OPERATIONS"
            label="Операция"
            density="compact"
            hide-details
          />
        </div>
        <FormulaInput
          v-if="!isDecaySet(inner)"
          :model-value="inner.value ?? null"
          @update:model-value="patch('value', $event)"
          :characteristics="characteristics"
          :abilities="abilities"
          :modes="SCALAR_FORMULA_MODES"
          :parameters="parameters"
        />
        <DecayEditor v-else :model-value="inner.decay" @update:model-value="patch('decay', $event)" />
        <div class="d-flex ga-2 align-center">
          <v-switch
            :model-value="inner.per_unit === true"
            @update:model-value="patch('per_unit', $event)"
            label="На единицу источника"
            density="compact"
            hide-details
          />
          <v-select
            :model-value="inner.source_code || null"
            @update:model-value="patch('source_code', $event)"
            :items="sources"
            item-title="name"
            item-value="code"
            label="Метка источника"
            density="compact"
            hide-details
            clearable
          />
        </div>
      </template>

      <template v-else-if="inner.type === 'check_advantage' || inner.type === 'check_efficiency'">
        <ClampedNumberField
          :model-value="inner.amount"
          @update:model-value="patch('amount', $event)"
          :label="inner.type === 'check_efficiency' ? 'Эффективность' : 'Преимущества'"
          density="compact"
          hide-details
        />
        <v-text-field
          :model-value="inner.check_codes.join(', ')"
          @update:model-value="
            patch(
              'check_codes',
              String($event ?? '')
                .split(',')
                .map((code) => code.trim())
                .filter(Boolean),
            )
          "
          label="Коды проверок"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'injury_threshold_adjust'">
        <v-select
          :model-value="inner.threshold"
          @update:model-value="patch('threshold', $event)"
          :items="MAIM_THRESHOLD_OPTIONS"
          item-title="title"
          item-value="value"
          label="Порог увечья"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.amount"
          :min="-10"
          :max="10"
          @update:model-value="patch('amount', $event)"
          label="Сдвиг"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'money'">
        <ClampedNumberField
          :model-value="inner.fixed"
          :min="0"
          @update:model-value="patch('fixed', $event)"
          label="Сумма (гз)"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.percent"
          :min="0"
          @update:model-value="patch('percent', $event)"
          label="Процент от лимита денег"
          suffix="%"
          density="compact"
          hide-details
        />
        <v-select
          :model-value="inner.apply"
          @update:model-value="patch('apply', $event)"
          :items="[
            { title: 'Большее из суммы и процента', value: 'max' },
            { title: 'Меньшее из суммы и процента', value: 'min' },
          ]"
          label="Сочетание"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'purchase_discount'">
        <v-combobox
          :model-value="inner.group_codes"
          @update:model-value="patch('group_codes', normalizeCodes($event))"
          label="Группы карточек"
          hint="Коды группирующих правил: hearing, vision, appearance…"
          multiple
          chips
          closable-chips
          density="compact"
          hide-details
        />
        <v-checkbox
          :model-value="inner.positive_only"
          @update:model-value="patch('positive_only', $event === true)"
          label="Только положительные карточки"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="discountPercent"
          @update:model-value="patchDiscountPercent"
          label="Скидка, %"
          :min="0"
          :max="100"
          :allow-decimal="true"
          :append-digits="false"
          step="0.1"
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'lineage_access'">
        <v-combobox
          :model-value="inner.codes"
          @update:model-value="patch('codes', normalizeCodes($event))"
          label="Коды каталога родословной"
          hint="Коды effects_by_code состояния родословной"
          multiple
          chips
          closable-chips
          density="compact"
          hide-details
        />
      </template>

      <template v-else-if="inner.type === 'lineage_modify'">
        <ClampedNumberField
          :model-value="inner.x ?? null"
          :min="1"
          :nullable="true"
          @update:model-value="patch('x', $event ?? undefined)"
          label="Число эффектов (x)"
          hint="Переопределение; не сочетается с x_add"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.x_add ?? null"
          :min="0"
          :nullable="true"
          @update:model-value="patch('x_add', $event ?? undefined)"
          label="Прибавка к числу эффектов (x_add)"
          hint="Суммируется с базой; не сочетается с x"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.n ?? null"
          :min="1"
          :nullable="true"
          @update:model-value="patch('n', $event ?? undefined)"
          label="Длительность (n)"
          hint="Переопределение; не сочетается с n_factor"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.n_factor ?? null"
          :min="1"
          :nullable="true"
          @update:model-value="patch('n_factor', $event ?? undefined)"
          label="Множитель длительности (n_factor)"
          hint="Перемножается; не сочетается с n"
          density="compact"
          hide-details
        />
        <ClampedNumberField
          :model-value="inner.t ?? null"
          :min="0"
          :nullable="true"
          @update:model-value="patch('t', $event ?? undefined)"
          label="Откат (t)"
          density="compact"
          hide-details
        />
        <v-combobox
          :model-value="inner.codes ?? []"
          @update:model-value="patch('codes', normalizeCodes($event))"
          label="Дополнительные коды каталога"
          hint="Коды effects_by_code состояния родословной"
          multiple
          chips
          closable-chips
          density="compact"
          hide-details
        />
      </template>
    </div>
  </v-card>
</template>

<style scoped>
.gap-2 {
  gap: 8px;
}
.grant-fields {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
</style>
