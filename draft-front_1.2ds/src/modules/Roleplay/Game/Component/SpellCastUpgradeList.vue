<script setup lang="ts">
import { computed, ref } from 'vue';
import type { SpellCastUpgradeOption } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastUpgradeOption';
import { spellCastUpgradeService } from '@/modules/Roleplay/Game/Service/Instance/spellCastUpgradeService';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';

const props = defineProps<{
  options: SpellCastUpgradeOption[];
  modelValue: string[];
  parameterValues: Record<string, number>;
  /** Строки `sheet.items` с маной для заёма. */
  sources?: { key: string; label: string; mana: number }[];
  /** Выбранный источник заёма по коду улучшения. */
  sourceValues?: Record<string, string>;
  /** Максимум шагов заёма по коду улучшения. */
  maxValues?: Record<string, number>;
  /** Пояснение под улучшением: что даёт и сколько стоит. */
  hints?: Record<string, string>;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: string[]];
  'update:parameterValues': [value: Record<string, number>];
  'update:sourceValues': [value: Record<string, string>];
}>();

const open = ref(false);
const selected = computed(() => spellCastUpgradeService.selectedOf(props.options, props.modelValue));

function isOn(code: string): boolean {
  return props.modelValue.includes(code);
}

function hasEffect(option: SpellCastUpgradeOption, type: string): boolean {
  return option.upgrade.effects.some((effect) => effect.type === type);
}

function hasPerStep(option: SpellCastUpgradeOption): boolean {
  return option.upgrade.effects.some(
    (effect) =>
      effect.type === 'range' ||
      effect.type === 'resource_spend' ||
      (effect.type === 'resistance_penetration' && effect.per_step === true),
  );
}

function toggle(option: SpellCastUpgradeOption, on: boolean | null): void {
  const code = option.ruleCode;
  const next = props.modelValue.filter((item) => item !== code);
  if (on) {
    next.push(code);
    if (hasEffect(option, 'resource_spend') && !sourceValue(code) && (props.sources?.length ?? 0) > 0) {
      emit('update:sourceValues', { ...(props.sourceValues ?? {}), [code]: props.sources?.[0]?.key ?? '' });
    }
  }
  emit('update:modelValue', next);
}

function sourceValue(code: string): string {
  return props.sourceValues?.[code] ?? '';
}

function setSource(code: string, value: string | null): void {
  emit('update:sourceValues', { ...(props.sourceValues ?? {}), [code]: value ?? '' });
}

function parameterValue(code: string): number {
  const value = Math.max(0, Math.floor(props.parameterValues[code] ?? 1));
  const max = props.maxValues?.[code];

  return max === undefined ? value : Math.min(value, max);
}

function setParameterValue(code: string, value: number | null): void {
  const raw = parameterValueFromInput(value);
  const max = props.maxValues?.[code];

  emit('update:parameterValues', {
    ...props.parameterValues,
    [code]: max === undefined ? raw : Math.min(raw, max),
  });
}

function parameterValueFromInput(value: number | null): number {
  return Math.max(0, Math.floor(value ?? 0));
}

function remove(code: string): void {
  emit(
    'update:modelValue',
    props.modelValue.filter((item) => item !== code),
  );
}

function chipLabel(option: SpellCastUpgradeOption): string {
  return spellCastUpgradeService.chipLabel(option, parameterValue(option.ruleCode));
}
</script>

<template>
  <div>
    <div class="d-flex align-start ga-1">
      <div class="spell-cast-upgrade-list__field">
        <slot />
      </div>
      <v-btn
        v-if="options.length"
        icon
        variant="text"
        size="small"
        class="mt-1"
        :title="selected.length ? `Модификаторы каста: ${selected.length}` : 'Модифицировать заклинание'"
        @click="open = true"
      >
        <v-badge :content="selected.length || undefined" :model-value="selected.length > 0" color="primary">
          <v-icon size="22">mdi-plus-box-outline</v-icon>
        </v-badge>
      </v-btn>
    </div>
    <div v-if="selected.length" class="d-flex flex-wrap ga-1 mt-2">
      <v-chip
        v-for="option in selected"
        :key="option.ruleCode"
        size="small"
        closable
        @click:close="remove(option.ruleCode)"
      >
        {{ chipLabel(option) }}
      </v-chip>
    </div>
    <v-dialog v-model="open" max-width="440">
      <v-card>
        <v-card-title class="text-body-1">Модификаторы каста</v-card-title>
        <v-card-text>
          <template v-for="option in options" :key="option.ruleCode">
            <v-checkbox
              :model-value="isOn(option.ruleCode)"
              :label="chipLabel(option)"
              hide-details
              density="compact"
              @update:model-value="toggle(option, $event)"
            />
            <ClampedNumberField
              v-if="hasPerStep(option) && isOn(option.ruleCode)"
              :model-value="parameterValue(option.ruleCode)"
              :label="hasEffect(option, 'range') ? 'Дальность (макс.), ипари' : 'х'"
              :min="hasEffect(option, 'range') ? 1 : 0"
              :max="999"
              density="compact"
              hide-details
              class="mb-2 ms-8"
              @update:model-value="setParameterValue(option.ruleCode, $event)"
            />
            <template v-if="hasEffect(option, 'resource_spend') && isOn(option.ruleCode)">
              <v-select
                :model-value="sourceValue(option.ruleCode)"
                :items="sources ?? []"
                item-title="label"
                item-value="key"
                label="Источник заёма"
                density="compact"
                hide-details
                class="mb-2 ms-8"
                @update:model-value="setSource(option.ruleCode, $event)"
              />
              <ClampedNumberField
                :model-value="parameterValue(option.ruleCode)"
                label="х (заём)"
                :min="0"
                :max="maxValues?.[option.ruleCode] ?? 0"
                density="compact"
                hide-details
                class="mb-2 ms-8"
                @update:model-value="setParameterValue(option.ruleCode, $event)"
              />
            </template>
            <div
              v-if="isOn(option.ruleCode) && hints?.[option.ruleCode]"
              class="text-caption text-medium-emphasis ms-8 mb-2"
            >
              {{ hints[option.ruleCode] }}
            </div>
          </template>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn color="primary" variant="text" @click="open = false">Готово</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.spell-cast-upgrade-list__field {
  flex: 1 1 auto;
  min-width: 0;
}
</style>
