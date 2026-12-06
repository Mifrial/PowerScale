<script setup lang="ts">
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import FormulaInput from '@/modules/Roleplay/Rule/Component/FormulaInput.vue';
import ItemModifierDeltaFormulaField from '@/modules/Roleplay/Rule/Component/Editors/ItemModifierDeltaFormulaField.vue';
import { ITEM_MODIFIER_OP_TYPE_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Item/ITEM_MODIFIER_OP_TYPE_OPTIONS';
import { ITEM_MODIFIER_DEFENSE_VALUE_MODES } from '@/modules/Roleplay/Rule/Constant/Item/ITEM_MODIFIER_DEFENSE_VALUE_MODES';
import type { ItemModifierApplies } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierApplies';
import type { ItemModifierOperation } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierOperation';
import type { ItemModifierOp } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierOp';

const props = withDefaults(
  defineProps<{
    modelValue: ItemModifierOperation[];
    keywordOptions: { title: string; value: string }[];
    characteristics?: { code: string; name: string }[];
  }>(),
  { characteristics: () => [] },
);

const emit = defineEmits<{
  'update:modelValue': [value: ItemModifierOperation[]];
}>();

function emptyWhen(): ItemModifierApplies {
  return { keyword_all: [], keyword_any: [], keyword_none: [] };
}

function emptyOp(type: ItemModifierOp['type'] = 'weight'): ItemModifierOperation {
  switch (type) {
    case 'min_strength':
      return { type, delta: 0 };
    case 'action_strength':
      return { type, field: 'damage', delta: 0 };
    case 'resistance':
      return { type, damage_type_code: 'magic-damage', mode: 'max', value: 1 };
    case 'weight':
      return { type: 'weight' };
    case 'durability':
      return { type: 'durability' };
    case 'block':
      return { type: 'block' };
    case 'defense':
      return { type: 'defense' };
    case 'defense_slot':
      return { type: 'defense_slot', value: { type: 'literal', value: { base: 0, size: 0 } } };
    case 'armor_reliability':
      return { type: 'armor_reliability' };
    case 'mana_capacity':
      return { type: 'mana_capacity' };
    case 'max_agility':
      return { type: 'max_agility' };
    case 'strength_penalty':
      return { type: 'strength_penalty' };
    case 'characteristic_modify':
      return { type: 'characteristic_modify', characteristic_code: 'strength' };
    case 'characteristic_limit':
      return { type: 'characteristic_limit', characteristic_code: 'dexterity' };
    case 'keyword':
      return { type: 'keyword', add: [], remove: [] };
    case 'min_action_cost':
      return { type, min: 2 };
    case 'magic_conductor':
      return { type, value: 1 };
    case 'advantage':
      return { type, delta: -1, source_code: 'tool' };
    case 'check_advantage':
      return { type, delta: -1, characteristic_codes: ['attention'] };
    case 'spell_effect':
      return { type, effect: { type: 'resistance_penetration', value: 1 } };
  }
}

function patchSpellEffect(index: number, type: string): void {
  const effect =
    type === 'action_points'
      ? { type: 'action_points' as const, value: 1 }
      : type === 'check_advantage'
        ? { type: 'check_advantage' as const, value: 1 }
        : type === 'state_permanence'
          ? { type: 'state_permanence' as const }
          : { type: 'resistance_penetration' as const, value: 1 };
  patch(index, { effect });
}

function spellEffectValue(op: ItemModifierOperation): number {
  if (op.type !== 'spell_effect' || !('value' in op.effect)) return 0;

  return op.effect.value;
}

function patchSpellEffectValue(index: number, op: ItemModifierOperation, value: number): void {
  if (op.type !== 'spell_effect' || !('value' in op.effect)) return;
  patch(index, { effect: { ...op.effect, value } });
}

function setOps(ops: ItemModifierOperation[]): void {
  emit('update:modelValue', ops);
}

function addOp(): void {
  setOps([...(props.modelValue ?? []), emptyOp()]);
}

function removeOp(index: number): void {
  setOps(props.modelValue.filter((_, i) => i !== index));
}

function changeType(index: number, type: ItemModifierOp['type']): void {
  const current = props.modelValue[index];
  setOps(
    props.modelValue.map((op, i): ItemModifierOperation => {
      if (i !== index) return op;
      const base = emptyOp(type);
      const when = current?.when ?? emptyWhen();

      return typeof current?.source_code === 'string'
        ? { ...base, when, source_code: current.source_code }
        : { ...base, when };
    }),
  );
}

function patch(index: number, partial: Record<string, unknown>): void {
  setOps(props.modelValue.map((op, i) => (i === index ? { ...op, ...partial } : op)));
}

function splitCodes(value: string): string[] {
  return value
    .split(',')
    .map((code) => code.trim())
    .filter((code) => code.length > 0);
}
</script>

<template>
  <div class="ops">
    <div v-for="(op, index) in modelValue" :key="index" class="ops__row">
      <v-select
        :model-value="op.type"
        :items="ITEM_MODIFIER_OP_TYPE_OPTIONS"
        item-title="title"
        item-value="value"
        label="Поле"
        density="compact"
        hide-details
        style="flex: 0 0 180px"
        @update:model-value="(v: ItemModifierOp['type']) => changeType(index, v)"
      />
      <template v-if="op.type === 'weight'">
        <ClampedNumberField
          :model-value="op.factor ?? 0"
          label="Множитель"
          :min="0"
          step="0.05"
          density="compact"
          hide-details
          style="flex: 1 1 120px"
          @update:model-value="(v) => patch(index, { factor: v != null && v !== 0 ? v : undefined })"
        />
        <ClampedNumberField
          :model-value="op.add_kg ?? 0"
          label="+ кг"
          step="0.1"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { add_kg: v != null && v !== 0 ? v : undefined })"
        />
      </template>
      <template v-else-if="op.type === 'min_strength' || op.type === 'action_strength'">
        <ClampedNumberField
          :model-value="'delta' in op ? op.delta : 0"
          label="Пункты"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { delta: v ?? 0 })"
        />
        <v-select
          v-if="op.type === 'action_strength'"
          :model-value="op.field"
          :items="[
            { title: 'Урон', value: 'damage' },
            { title: 'Пробитие', value: 'penetration' },
            { title: 'Сила удара', value: 'strength' },
          ]"
          item-title="title"
          item-value="value"
          label="Формула"
          density="compact"
          hide-details
          style="flex: 0 0 140px"
          @update:model-value="
            (v: string) =>
              patch(index, {
                field: v,
                ...(v === 'strength' ? { characteristic_code: op.characteristic_code ?? 'strength' } : {}),
              })
          "
        />
        <v-text-field
          v-if="op.type === 'action_strength' && op.field === 'strength'"
          :model-value="op.characteristic_code ?? 'strength'"
          label="Характеристика"
          density="compact"
          hide-details
          style="flex: 1 1 140px"
          @update:model-value="(v: string) => patch(index, { characteristic_code: v || 'strength' })"
        />
        <ItemModifierDeltaFormulaField
          v-if="op.type === 'action_strength'"
          :model-value="op.delta_formula ?? null"
          :characteristics="characteristics"
          @update:model-value="(v) => patch(index, { delta_formula: v ?? undefined })"
        />
      </template>
      <template v-else-if="op.type === 'durability' || op.type === 'max_agility' || op.type === 'characteristic_limit'">
        <v-text-field
          v-if="op.type === 'characteristic_limit'"
          :model-value="op.characteristic_code"
          label="Характеристика"
          density="compact"
          hide-details
          style="flex: 1 1 140px"
          @update:model-value="(v: string) => patch(index, { characteristic_code: v })"
        />
        <ClampedNumberField
          :model-value="op.delta ?? 0"
          label="Пункты"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { delta: v != null && v !== 0 ? v : undefined })"
        />
        <ClampedNumberField
          :model-value="op.add_size ?? 0"
          label="Размер"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { add_size: v != null && v !== 0 ? v : undefined })"
        />
        <ItemModifierDeltaFormulaField
          v-if="op.type === 'durability'"
          :model-value="op.delta_formula ?? null"
          :characteristics="characteristics"
          @update:model-value="(v) => patch(index, { delta_formula: v ?? undefined })"
        />
      </template>
      <template v-else-if="op.type === 'block' || op.type === 'defense'">
        <ClampedNumberField
          :model-value="op.factor ?? 0"
          label="Множитель"
          :min="0"
          step="0.05"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { factor: v != null && v !== 0 ? v : undefined })"
        />
        <ClampedNumberField
          :model-value="op.add ?? 0"
          label="База"
          density="compact"
          hide-details
          style="flex: 1 1 80px"
          @update:model-value="(v) => patch(index, { add: v != null && v !== 0 ? v : undefined })"
        />
        <ClampedNumberField
          :model-value="op.add_size ?? 0"
          label="Размер"
          density="compact"
          hide-details
          style="flex: 1 1 80px"
          @update:model-value="(v) => patch(index, { add_size: v != null && v !== 0 ? v : undefined })"
        />
      </template>
      <template v-else-if="op.type === 'defense_slot'">
        <div class="op-formula">
          <label class="op-formula__label">Защита</label>
          <FormulaInput
            :model-value="op.value"
            :characteristics="characteristics"
            :modes="ITEM_MODIFIER_DEFENSE_VALUE_MODES"
            @update:model-value="(v) => patch(index, { value: v ?? { type: 'fixed', value: 0 } })"
          />
        </div>
        <ClampedNumberField
          :model-value="op.durability ?? 0"
          label="Надёжность"
          :min="0"
          density="compact"
          hide-details
          style="flex: 0 0 110px"
          @update:model-value="(v) => patch(index, { durability: v != null && v !== 0 ? v : undefined })"
        />
        <v-checkbox
          :model-value="op.protects_internal ?? false"
          label="Держит внутренний урон"
          density="compact"
          hide-details
          style="flex: 0 0 auto"
          @update:model-value="(v: boolean | null) => patch(index, { protects_internal: Boolean(v) })"
        />
      </template>
      <template v-else-if="op.type === 'characteristic_modify'">
        <v-text-field
          :model-value="op.characteristic_code"
          label="Характеристика"
          density="compact"
          hide-details
          style="flex: 1 1 140px"
          @update:model-value="(v: string) => patch(index, { characteristic_code: v })"
        />
        <ClampedNumberField
          :model-value="op.set ?? 0"
          label="Задать"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { set: v != null && v !== 0 ? v : undefined })"
        />
        <ClampedNumberField
          :model-value="op.add ?? 0"
          label="Слагаемое"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { add: v != null && v !== 0 ? v : undefined })"
        />
      </template>
      <template
        v-else-if="op.type === 'armor_reliability' || op.type === 'strength_penalty' || op.type === 'mana_capacity'"
      >
        <ClampedNumberField
          :model-value="op.set ?? 0"
          label="Задать"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { set: v != null && v !== 0 ? v : undefined })"
        />
        <ClampedNumberField
          :model-value="op.add ?? 0"
          label="Слагаемое"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { add: v != null && v !== 0 ? v : undefined })"
        />
      </template>
      <template v-else-if="op.type === 'resistance'">
        <v-text-field
          :model-value="op.damage_type_code"
          label="Тип урона"
          density="compact"
          hide-details
          style="flex: 1 1 140px"
          @update:model-value="(v: string) => patch(index, { damage_type_code: v })"
        />
        <v-select
          :model-value="op.mode"
          :items="[
            { title: 'add', value: 'add' },
            { title: 'add_size', value: 'add_size' },
            { title: 'max', value: 'max' },
          ]"
          item-title="title"
          item-value="value"
          label="Режим"
          density="compact"
          hide-details
          style="flex: 0 0 140px"
          @update:model-value="(v: string) => patch(index, { mode: v })"
        />
        <ClampedNumberField
          :model-value="op.value"
          label="Значение"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { value: v ?? 0 })"
        />
      </template>
      <template v-else-if="op.type === 'keyword'">
        <v-text-field
          :model-value="(op.add ?? []).join(', ')"
          label="Добавить (коды)"
          density="compact"
          hide-details
          style="flex: 1 1 160px"
          @update:model-value="(v: string) => patch(index, { add: splitCodes(v) })"
        />
        <v-text-field
          :model-value="(op.remove ?? []).join(', ')"
          label="Снять (коды)"
          density="compact"
          hide-details
          style="flex: 1 1 160px"
          @update:model-value="(v: string) => patch(index, { remove: splitCodes(v) })"
        />
      </template>
      <template v-else-if="op.type === 'min_action_cost'">
        <ClampedNumberField
          :model-value="op.min"
          label="Мин. ОД"
          :min="1"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { min: v ?? op.min })"
        />
      </template>
      <template v-else-if="op.type === 'magic_conductor'">
        <ClampedNumberField
          :model-value="op.value"
          label="Величина"
          :min="0"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { value: v ?? 0 })"
        />
      </template>
      <template v-else-if="op.type === 'advantage'">
        <ClampedNumberField
          :model-value="op.delta"
          label="Дельта"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { delta: v ?? 0 })"
        />
        <v-text-field
          :model-value="op.source_code"
          label="Источник"
          density="compact"
          hide-details
          style="flex: 1 1 140px"
          @update:model-value="(v: string) => patch(index, { source_code: v })"
        />
      </template>
      <template v-else-if="op.type === 'check_advantage'">
        <ClampedNumberField
          :model-value="op.delta"
          label="Дельта"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patch(index, { delta: v ?? 0 })"
        />
        <v-text-field
          :model-value="op.characteristic_codes.join(', ')"
          label="Характеристики"
          density="compact"
          hide-details
          style="flex: 1 1 160px"
          @update:model-value="(v: string) => patch(index, { characteristic_codes: splitCodes(v) })"
        />
      </template>
      <template v-else-if="op.type === 'spell_effect'">
        <v-select
          :model-value="op.effect.type"
          :items="[
            { title: 'Пробитие', value: 'resistance_penetration' },
            { title: 'Преимущество', value: 'check_advantage' },
            { title: 'ОД', value: 'action_points' },
            { title: 'Постоянство', value: 'state_permanence' },
          ]"
          item-title="title"
          item-value="value"
          label="Эффект"
          density="compact"
          hide-details
          style="flex: 0 0 160px"
          @update:model-value="(v: string) => patchSpellEffect(index, v)"
        />
        <ClampedNumberField
          v-if="op.effect.type !== 'state_permanence'"
          :model-value="spellEffectValue(op)"
          label="Величина"
          density="compact"
          hide-details
          style="flex: 1 1 100px"
          @update:model-value="(v) => patchSpellEffectValue(index, op, v ?? 0)"
        />
        <v-text-field
          v-if="op.effect.type === 'check_advantage'"
          :model-value="op.effect.source ?? ''"
          label="Источник преимущества"
          density="compact"
          hide-details
          style="flex: 1 1 160px"
          @update:model-value="
            (v: string) =>
              patch(index, {
                effect: { ...op.effect, source: v || undefined },
              })
          "
        />
      </template>
      <v-text-field
        v-if="op.type !== 'advantage' && op.type !== 'spell_effect'"
        :model-value="op.source_code ?? ''"
        label="Источник"
        density="compact"
        hide-details
        style="flex: 1 1 140px"
        @update:model-value="(v: string) => patch(index, { source_code: v || null })"
      />
      <v-select
        :model-value="op.when?.keyword_all ?? []"
        :items="keywordOptions"
        item-title="title"
        item-value="value"
        label="Условие: все"
        multiple
        chips
        density="compact"
        hide-details
        style="flex: 1 1 160px"
        @update:model-value="(v: string[]) => patch(index, { when: { ...(op.when ?? emptyWhen()), keyword_all: v } })"
      />
      <v-select
        :model-value="op.when?.keyword_any ?? []"
        :items="keywordOptions"
        item-title="title"
        item-value="value"
        label="Условие: любой"
        multiple
        chips
        density="compact"
        hide-details
        style="flex: 1 1 160px"
        @update:model-value="(v: string[]) => patch(index, { when: { ...(op.when ?? emptyWhen()), keyword_any: v } })"
      />
      <v-select
        :model-value="op.when?.keyword_none ?? []"
        :items="keywordOptions"
        item-title="title"
        item-value="value"
        label="Условие: ни одного"
        multiple
        chips
        density="compact"
        hide-details
        style="flex: 1 1 160px"
        @update:model-value="(v: string[]) => patch(index, { when: { ...(op.when ?? emptyWhen()), keyword_none: v } })"
      />
      <v-btn icon size="small" color="error" variant="text" @click="removeOp(index)">
        <v-icon>mdi-delete</v-icon>
      </v-btn>
    </div>
    <v-btn variant="text" color="primary" size="small" @click="addOp">
      <v-icon start>mdi-plus</v-icon>
      Операция
    </v-btn>
  </div>
</template>

<style scoped>
.ops__row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin-bottom: 8px;
}

.op-formula {
  display: flex;
  flex: 1 1 360px;
  flex-direction: column;
  gap: 2px;
  min-width: 280px;
}

.op-formula__label {
  font-size: 0.75rem;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
