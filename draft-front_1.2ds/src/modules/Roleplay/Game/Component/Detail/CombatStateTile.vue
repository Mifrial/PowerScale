<script setup lang="ts">
import { defineAsyncComponent, computed, ref, watch } from 'vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import DimensionalNumberInput from '@/modules/Core/UI/Component/Input/DimensionalNumberInput.vue';
import DimensionalNumberField from '@/modules/Core/UI/Component/Input/DimensionalNumberField.vue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterPoisonValue } from '@/modules/Roleplay/Character/Dto/CharacterPoisonValue';
import { stateParametersService } from '@/modules/Roleplay/Character/init';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { CombatStateDetailRow } from '@/modules/Roleplay/Game/Dto/CombatStateDetailRow';
import type { CombatStateLinkedAction } from '@/modules/Roleplay/Game/Dto/CombatStateLinkedAction';
import type { CombatStateEditKind } from '@/modules/Roleplay/Game/Enum/CombatStateEditKind';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';

const PeriodicityEditor = defineAsyncComponent(
  () => import('@/modules/Roleplay/Rule/Component/Editors/State/PeriodicityEditor.vue'),
);

const props = withDefaults(
  defineProps<{
    name: string;
    iconCode?: string | null;
    leftLabel: string;
    valueLabel: string;
    details?: CombatStateDetailRow[];
    /** Подписи выбранных кодов каталога состояния. */
    selections?: string[];
    canEdit?: boolean;
    /** Снятие строки разрешено; эфемерная строка эффекта снимается самим эффектом. */
    removable?: boolean;
    editKind?: CombatStateEditKind;
    current?: number;
    minValue?: number;
    dimensionalValue?: DimensionalNumberValue | null;
    poison?: CharacterPoisonValue | null;
    actionLabel?: string | null;
    poisonItems?: { title: string; value: string }[];
    damageTypeItems?: { title: string; value: string }[];
    poisonTemplate?: (poisonRuleCode: string | null) => CharacterPoisonValue;
    allowPoisonApply?: boolean;
    maim?: CharacterStateValue['maim'] | null;
    woundInternal?: boolean;
    woundHeld?: boolean;
    isMaster?: boolean;
    /** Срок жизни экземпляра, если у состояния есть параметр duration. */
    duration?: number | null;
    /** Срок меняет только ведущий. */
    canEditDuration?: boolean;
    linkedActions?: CombatStateLinkedAction[];
  }>(),
  {
    iconCode: null,
    details: () => [],
    selections: () => [],
    canEdit: false,
    removable: true,
    editKind: 'none',
    current: 0,
    minValue: 0,
    dimensionalValue: null,
    poison: null,
    actionLabel: null,
    poisonItems: () => [],
    damageTypeItems: () => [],
    allowPoisonApply: true,
    maim: null,
    woundInternal: false,
    woundHeld: false,
    isMaster: false,
    duration: null,
    canEditDuration: false,
    linkedActions: () => [],
  },
);

const emit = defineEmits<{
  apply: [next: number];
  applyDimensional: [next: DimensionalNumberValue];
  applyPoison: [next: CharacterPoisonValue];
  applyWound: [next: { value: number; internal: boolean }];
  applyMaim: [next: { value: number; maim: NonNullable<CharacterStateValue['maim']> }];
  applyInternal: [internal: boolean];
  applyDuration: [next: number];
  releaseHold: [];
  remove: [];
  action: [];
  launchAction: [code: string];
}>();

const menuOpen = ref(false);
const tileValueLabel = computed(() => {
  if (props.valueLabel === '•' && props.duration !== null) return `${props.duration} х.`;

  return props.valueLabel === '•' ? '' : props.valueLabel;
});
const draft = ref(0);
const draftDim = ref<DimensionalNumberValue>({ base: 1, size: 0 });
const draftPoisonRuleId = ref('');
const draftDamageType = ref('');
const draftStrength = ref<DimensionalNumberValue>({ base: 1, size: 0 });
const draftPeriodicity = ref<StatePeriodicity | undefined>();
const draftDecay = ref<StateDecay | undefined>();
const draftDelay = ref(0);
const draftDecayValue = computed<DimensionalNumberValue | null>({
  get: () => stateParametersService.decayDimensional(draftDecay.value),
  set: (value) => {
    draftDecay.value = stateParametersService.dimensionalDecay(value);
  },
});
const draftDelayValue = computed<number>({
  get: () => draftDelay.value,
  set: (value) => {
    draftDelay.value = Math.max(0, Math.trunc(value ?? 0));
  },
});
const draftInternal = ref(false);
const draftMaimPermanent = ref(false);
const draftHealTotal = ref(1);
const draftHealUnit = ref<'days' | 'decades' | 'months' | 'years'>('months');
const draftDuration = ref(0);

watch(menuOpen, (open) => {
  if (!open) return;
  draft.value = Math.max(props.minValue, props.current);
  draftDim.value = { ...(props.dimensionalValue ?? { base: 1, size: 0 }) };
  draftPoisonRuleId.value = props.poison?.poisonRuleCode ?? '';
  draftDamageType.value = props.poison?.damage_type_code ?? '';
  draftStrength.value = { ...(props.poison?.strength ?? { base: 1, size: 0 }) };
  draftPeriodicity.value = props.poison?.periodicity;
  draftDecay.value = props.poison?.decay;
  draftDelay.value = props.poison?.delay ?? 0;
  draftInternal.value = props.woundInternal;
  draftMaimPermanent.value = props.maim?.permanent === true;
  draftHealTotal.value = props.maim?.healTotal ?? 1;
  draftHealUnit.value = props.maim?.healUnit ?? 'months';
  draftDuration.value = props.duration ?? 0;
});

function submitNumeric(): void {
  if (draft.value === props.current) {
    menuOpen.value = false;

    return;
  }
  emit('apply', draft.value);
  menuOpen.value = false;
}

function submitDimensional(): void {
  emit('applyDimensional', { ...draftDim.value });
  menuOpen.value = false;
}

function submitPoison(): void {
  emit('applyPoison', {
    poisonRuleCode: draftPoisonRuleId.value || null,
    damage_type_code: draftDamageType.value || undefined,
    strength: { ...draftStrength.value },
    periodicity: draftPeriodicity.value,
    decay: draftDecay.value,
    delay: Math.max(0, draftDelay.value || 0),
  });
  menuOpen.value = false;
}

function onPoisonRuleChange(next: unknown): void {
  const id = typeof next === 'string' ? next : '';
  draftPoisonRuleId.value = id;
  const templated = props.poisonTemplate?.(id || null);
  if (!templated) return;
  draftDamageType.value = templated.damage_type_code ?? '';
  draftStrength.value = { ...(templated.strength ?? { base: 1, size: 0 }) };
  draftPeriodicity.value = templated.periodicity;
  draftDecay.value = templated.decay;
  draftDelay.value = templated.delay ?? 0;
}

function submitDuration(): void {
  emit('applyDuration', Math.max(0, Math.trunc(draftDuration.value)));
  menuOpen.value = false;
}

function submitWound(): void {
  emit('applyWound', { value: draft.value, internal: draftInternal.value });
  menuOpen.value = false;
}

function submitMaim(): void {
  emit('applyMaim', {
    value: draft.value,
    maim: draftMaimPermanent.value
      ? { permanent: true, lethal: props.maim?.lethal, disfiguring: props.maim?.disfiguring }
      : {
          permanent: false,
          healTotal: draftHealTotal.value,
          healUnit: draftHealUnit.value,
          lethal: props.maim?.lethal,
          disfiguring: props.maim?.disfiguring,
        },
  });
  menuOpen.value = false;
}

function onInternal(next: unknown): void {
  const internal = next === true;
  draftInternal.value = internal;
  emit('applyInternal', internal);
}

function submitRelease(): void {
  emit('releaseHold');
  menuOpen.value = false;
}

function submitLinkedAction(code: string): void {
  emit('launchAction', code);
  menuOpen.value = false;
}

function submitAction(): void {
  emit('action');
  menuOpen.value = false;
}

function submitRemove(): void {
  emit('remove');
  menuOpen.value = false;
}
</script>

<template>
  <v-menu v-model="menuOpen" location="right top" attach="body" :close-on-content-click="false" :z-index="4000">
    <template #activator="{ props: menuProps }">
      <div v-bind="menuProps" class="combat-card-state" role="button" tabindex="0">
        <v-icon v-if="iconCode" :icon="iconCode" size="16" class="flex-shrink-0" />
        <span class="combat-card-state__label text-truncate">{{ leftLabel }}</span>
        <span class="combat-card-state__value">{{ tileValueLabel }}</span>
      </div>
    </template>
    <v-card class="rounded border" elevation="8" style="width: max-content; min-width: 280px; max-width: 420px">
      <v-card-title class="text-body-1">{{ name }}</v-card-title>
      <v-card-text class="pt-0">
        <template
          v-if="
            valueLabel !== '•' &&
            !(
              canEdit &&
              (editKind === 'dimensional' || editKind === 'poison' || editKind === 'wound' || editKind === 'maim')
            )
          "
        >
          <div class="d-flex align-center justify-space-between py-1 text-body-2">
            <span class="text-medium-emphasis">Сила</span>
            <span class="font-weight-medium">{{ valueLabel }}</span>
          </div>
        </template>
        <template v-if="canEditDuration && duration !== null">
          <ClampedNumberField
            v-model="draftDuration"
            class="mt-3"
            label="Длительность (ходов)"
            :min="0"
            density="compact"
            hide-details
          />
          <v-btn class="mt-2" color="primary" variant="tonal" size="small" block @click.stop="submitDuration">
            Изменить срок
          </v-btn>
        </template>
        <div
          v-for="row in details"
          :key="row.label"
          class="d-flex align-center justify-space-between py-1 text-body-2 ga-3"
        >
          <span class="text-medium-emphasis">{{ row.label }}</span>
          <span class="font-weight-medium">{{ row.value }}</span>
        </div>
        <div v-if="selections.length" class="d-flex flex-column ga-1 mt-2">
          <v-sheet
            v-for="(label, index) in selections"
            :key="`${name}_selection_${index}`"
            class="combat-card-state__effect pa-2 rounded border text-body-2"
          >
            {{ label }}
          </v-sheet>
        </div>
        <template v-if="canEdit && editKind === 'numeric'">
          <ClampedNumberField
            v-model="draft"
            class="mt-3"
            label="Значение"
            :min="minValue"
            density="compact"
            hide-details
          />
          <v-btn
            class="mt-3"
            color="primary"
            variant="tonal"
            size="small"
            block
            type="button"
            @click.stop="submitNumeric"
          >
            Изменить
          </v-btn>
        </template>
        <template v-else-if="canEdit && editKind === 'dimensional'">
          <DimensionalNumberInput v-model="draftDim" class="mt-3" label="Сила" />
          <v-btn class="mt-3" color="primary" variant="tonal" size="small" block @click="submitDimensional">
            Изменить
          </v-btn>
        </template>
        <template v-else-if="canEdit && editKind === 'wound'">
          <ClampedNumberField v-model="draft" class="mt-3" label="Сила" :min="1" density="compact" hide-details />
          <v-checkbox
            v-if="isMaster"
            v-model="draftInternal"
            class="mt-2"
            label="Внутренняя"
            density="compact"
            hide-details
            @update:model-value="onInternal"
          />
          <v-btn class="mt-3" color="primary" variant="tonal" size="small" block @click="submitWound"> Изменить </v-btn>
          <v-btn
            v-if="woundHeld"
            class="mt-2"
            color="primary"
            variant="tonal"
            size="small"
            block
            @click="submitRelease"
          >
            Отпустить
          </v-btn>
        </template>
        <template v-else-if="canEdit && editKind === 'poison'">
          <v-select
            :model-value="draftPoisonRuleId"
            class="mt-3"
            :items="poisonItems"
            label="Яд"
            density="compact"
            hide-details
            @update:model-value="onPoisonRuleChange"
          />
          <v-select
            v-model="draftDamageType"
            class="mt-3"
            :items="damageTypeItems"
            label="Тип урона"
            density="compact"
            hide-details
          />
          <DimensionalNumberField v-model="draftStrength" class="mt-3" label="Сила" />
          <div class="text-body-2 font-weight-medium mt-3 mb-1">Активность</div>
          <ClampedNumberField
            :model-value="draftDelayValue"
            label="Задержка до начала действия (ходов)"
            :min="0"
            :append-digits="false"
            density="compact"
            hide-details
            @update:model-value="draftDelayValue = $event ?? 0"
          />
          <PeriodicityEditor v-model="draftPeriodicity" class="mt-2" turn-only />
          <div class="text-body-2 font-weight-medium mt-3 mb-1">Выведение за тик</div>
          <DimensionalNumberField
            v-model="draftDecayValue"
            label="Сколько вычитается из силы"
            hint="Вычитается из силы на каждом тике. Когда сила станет не больше нуля, отравление снимается."
          />
          <v-btn
            v-if="allowPoisonApply"
            class="mt-3"
            color="primary"
            variant="tonal"
            size="small"
            block
            @click="submitPoison"
          >
            Изменить
          </v-btn>
        </template>
        <template v-else-if="canEdit && editKind === 'maim'">
          <ClampedNumberField v-model="draft" class="mt-3" label="Сила" :min="1" density="compact" hide-details />
          <v-checkbox v-model="draftMaimPermanent" class="mt-2" label="Постоянное" density="compact" hide-details />
          <template v-if="!draftMaimPermanent">
            <ClampedNumberField
              v-model="draftHealTotal"
              class="mt-2"
              label="Срок"
              :min="1"
              density="compact"
              hide-details
            />
            <v-select
              v-model="draftHealUnit"
              class="mt-2"
              :items="[
                { title: 'дни', value: 'days' },
                { title: 'декады', value: 'decades' },
                { title: 'месяцы', value: 'months' },
                { title: 'годы', value: 'years' },
              ]"
              label="Единица"
              density="compact"
              hide-details
            />
          </template>
          <v-btn class="mt-3" color="primary" variant="tonal" size="small" block @click="submitMaim">Изменить</v-btn>
        </template>
        <v-btn
          v-for="linked in linkedActions"
          :key="linked.code"
          class="mt-2"
          color="primary"
          variant="tonal"
          size="small"
          block
          @click="submitLinkedAction(linked.code)"
        >
          {{ linked.name }}
        </v-btn>
        <v-btn
          v-if="canEdit && actionLabel"
          class="mt-3"
          color="primary"
          variant="tonal"
          size="small"
          block
          @click="submitAction"
        >
          {{ actionLabel }}
        </v-btn>
        <v-btn
          v-if="canEdit && removable"
          class="mt-2"
          color="error"
          variant="tonal"
          size="small"
          block
          @click="submitRemove"
        >
          Убрать
        </v-btn>
      </v-card-text>
    </v-card>
  </v-menu>
</template>

<style scoped>
.combat-card-state {
  display: flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 3px 8px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.14);
  border-radius: 8px;
  cursor: pointer;
  background: rgb(var(--v-theme-surface));
  transition:
    border-color 0.15s ease,
    background-color 0.15s ease;
}
.combat-card-state:hover {
  border-color: rgba(var(--v-theme-primary), 0.5);
  background-color: rgba(var(--v-theme-primary), 0.05);
}
.combat-card-state__label {
  flex: 1;
  font-size: 13px;
  min-width: 0;
}
.combat-card-state__value {
  font-size: 13px;
  font-weight: 500;
  flex-shrink: 0;
}
.combat-card-state__effect {
  background: rgba(var(--v-theme-surface-variant), 0.35);
}
</style>
