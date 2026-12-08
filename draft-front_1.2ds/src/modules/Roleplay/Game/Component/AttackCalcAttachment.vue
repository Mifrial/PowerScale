<script setup lang="ts">
import type { ChatAttachment } from '@/modules/Messages/Chat/Dto/ChatAttachment';
import type { AttackCalcPayload } from '@/modules/Roleplay/Game/Dto/AttackCalcPayload';
import { computed } from 'vue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

const props = defineProps<{
  attachment: ChatAttachment<AttackCalcPayload>;
  index?: number;
  context?: { openEntity?: (key: string) => void };
}>();

const calc = computed(() => props.attachment.payload);
const damageLabel = computed(() => new DimensionalNumber(calc.value.damage).toString());
const stabilityLabel = computed(() =>
  calc.value.stability ? new DimensionalNumber(calc.value.stability).toString() : null,
);
const knockbackLabel = computed(() =>
  calc.value.knockback ? new DimensionalNumber(calc.value.knockback).toString() : null,
);
const injuryLabel = computed(() =>
  calc.value.injury ? new DimensionalNumber(calc.value.injury).toString() : String(calc.value.raw),
);
const dodgeSoakLabel = computed(() => {
  const value = calc.value.dodgeSoak;
  if (typeof value === 'number') return value > 0 ? String(value) : null;
  if (!value) return null;
  const soak = new DimensionalNumber(value);

  return soak.value.base > 0 ? soak.toString() : null;
});
const remainingHpDamageLabel = computed(() => {
  const value = calc.value.remainingHpDamage;
  if (typeof value === 'number') return value > 0 ? String(value) : null;
  if (!value) return null;
  const remainder = new DimensionalNumber(value);

  return remainder.value.base > 0 ? remainder.toString() : null;
});
const distanceLabel = computed(() => {
  const value = calc.value.distance;
  if (!value) return null;

  return new SceneUnits().formatDecimal(value);
});
const falloffLabel = computed(() => {
  const falloff = calc.value.falloff;
  if (!falloff) return null;
  const min = falloff.min ? ` · минимум ${new DimensionalNumber(falloff.min).toString()}` : '';

  return `−${falloff.sizePerExtraIpari} размер за ипари сверх ${falloff.freeIpari}${min}`;
});
</script>

<template>
  <v-menu location="bottom start" :close-on-content-click="false">
    <template #activator="{ props: menuProps }">
      <v-btn
        v-bind="menuProps"
        icon
        variant="text"
        size="x-small"
        title="Подробности расчёта"
        aria-label="Подробности расчёта"
        @click.stop
      >
        <v-icon>mdi-information-outline</v-icon>
      </v-btn>
    </template>
    <v-card class="rounded border" elevation="3" style="width: max-content; min-width: 280px; max-width: 420px">
      <v-card-title class="text-body-1">{{ calc.heading || 'Удар' }}</v-card-title>
      <v-card-text class="pt-0">
        <div class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Повреждения</span>
          <span class="font-weight-medium">{{ injuryLabel }}</span>
        </div>
        <div class="d-flex align-center justify-space-between py-1 text-body-2 ga-3">
          <span class="text-medium-emphasis">Урон</span>
          <span class="font-weight-medium">{{ damageLabel }} {{ calc.damageTypeName }}</span>
        </div>
        <div v-if="distanceLabel !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Дистанция</span>
          <span class="font-weight-medium">{{ distanceLabel }} ипари</span>
        </div>
        <div v-if="falloffLabel !== null" class="d-flex align-center justify-space-between py-1 text-body-2 ga-3">
          <span class="text-medium-emphasis">Falloff</span>
          <span class="font-weight-medium text-right">{{ falloffLabel }}</span>
        </div>
        <div v-if="(calc.penetration ?? 0) > 0" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Пробитие</span>
          <span class="font-weight-medium">{{ calc.penetration }}</span>
        </div>
        <div class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Сопротивление</span>
          <span class="font-weight-medium">
            {{ calc.resistance }}<template v-if="calc.defenseIgnored"> · защита не помогает</template>
          </span>
        </div>
        <div class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Стойкость</span>
          <span class="font-weight-medium">{{
            calc.endurance ? new DimensionalNumber(calc.endurance).toString() : '—'
          }}</span>
        </div>
        <div v-if="(calc.layers ?? []).length" class="pt-1">
          <div v-for="(layer, index) in calc.layers ?? []" :key="index" class="text-caption py-1">
            <span class="text-medium-emphasis">{{ layer.itemName }} · </span>
            <span>{{ layer.kind === 'defense' ? 'защита' : 'сопротивление' }} {{ layer.value }}</span>
            <span class="text-medium-emphasis">
              · надёжность {{ layer.durability === null ? 'абсолютная' : layer.durability }}
            </span>
            <span v-if="layer.ignored && layer.reason === 'sr'"> — игнор</span>
            <span v-else-if="layer.ignored && layer.reason === 'defense_flag'"> — игнор (тип не считает защиту)</span>
            <span v-else-if="layer.ignored && layer.reason === 'source'"> — слабее того же источника</span>
            <span v-else> — учтено</span>
          </div>
        </div>
        <v-divider class="my-2" />
        <div v-if="calc.pushSrLabel != null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">РУ толчка</span>
          <span class="font-weight-medium">{{ calc.pushSrLabel }}</span>
        </div>
        <div class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">{{
            calc.attackSrCaption ?? (calc.pushSrLabel != null ? 'РУ попадания' : 'РУ атаки')
          }}</span>
          <span class="font-weight-medium">{{ calc.attackSrLabel }}</span>
        </div>
        <div v-if="stabilityLabel !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Устойчивость</span>
          <span class="font-weight-medium">{{ stabilityLabel }}</span>
        </div>
        <div v-if="calc.unstable != null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Неустойчивость</span>
          <span class="font-weight-medium">{{ calc.unstable }}</span>
        </div>
        <div v-if="knockbackLabel !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Отброс</span>
          <span class="font-weight-medium">{{ knockbackLabel }} ипари</span>
        </div>
        <div v-if="(calc.durabilityShave ?? 0) > 0" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Срез надёжности</span>
          <span class="font-weight-medium">{{ calc.durabilityShave }}</span>
        </div>
        <div v-if="dodgeSoakLabel !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Смягчение уклона</span>
          <span class="font-weight-medium">{{ dodgeSoakLabel }}</span>
        </div>
        <div v-if="calc.srCap != null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Кап РУ типа</span>
          <span class="font-weight-medium">{{ calc.srCap }}</span>
        </div>
        <div
          v-if="calc.appliedSr != null && calc.appliedSr !== Number(calc.attackSrLabel)"
          class="d-flex align-center justify-space-between py-1 text-body-2"
        >
          <span class="text-medium-emphasis">Множитель РУ (кап)</span>
          <span class="font-weight-medium">{{ calc.appliedSr }}</span>
        </div>
        <div v-if="calc.cuttingWound !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Режущий</span>
          <span class="font-weight-medium">рана силой {{ calc.cuttingWound }}</span>
        </div>
        <div v-if="calc.stun !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Оглушение</span>
          <span class="font-weight-medium">сила {{ calc.stun }}</span>
        </div>
        <div v-if="calc.shock !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Шок</span>
          <span class="font-weight-medium">сила {{ calc.shock }}</span>
        </div>
        <div class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Истощение</span>
          <span class="font-weight-medium">{{ calc.exhaustion }}</span>
        </div>
        <div v-if="remainingHpDamageLabel !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Остаток повреждений</span>
          <span class="font-weight-medium">{{ remainingHpDamageLabel }}</span>
        </div>
        <div v-if="calc.wound !== null" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Рана</span>
          <span class="font-weight-medium">сила {{ calc.wound }}</span>
        </div>
        <div v-if="calc.knockout" class="d-flex align-center justify-space-between py-1 text-body-2">
          <span class="text-medium-emphasis">Потеря сознания</span>
          <span class="font-weight-medium">да</span>
        </div>
      </v-card-text>
    </v-card>
  </v-menu>
</template>
