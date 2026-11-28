<script setup lang="ts">
import { computed } from 'vue';
import type { DefenseLineOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';

const props = defineProps<{
  resistance: DefenseLineOverview;
}>();

/** Надёжность: число или «абсолютная» для слоя без порога. */
const durabilityLabel = computed(() => {
  const durability = props.resistance.durability;

  return durability === null || durability >= Number.MAX_SAFE_INTEGER ? 'абсолютная' : String(durability);
});
</script>

<template>
  <v-sheet class="resistance-tile pa-2 rounded border">
    <div class="d-flex align-center justify-space-between ga-2">
      <div class="d-flex align-center ga-2 resistance-tile__title">
        <v-icon icon="mdi-shield-star-outline" color="primary" />
        <span class="text-body-2 font-weight-medium">
          Сопротивление{{ resistance.damageTypeDative ? ` ${resistance.damageTypeDative}` : '' }}
        </span>
      </div>
      <v-menu attach location="bottom end" :z-index="2200">
        <template #activator="{ props: menuProps }">
          <v-btn
            v-bind="menuProps"
            icon="mdi-information-outline"
            size="x-small"
            variant="text"
            class="resistance-tile__info"
          />
        </template>
        <v-card class="rounded border" elevation="3" style="min-width: 280px; max-width: 380px">
          <v-card-text class="pt-3">
            <div class="text-caption text-medium-emphasis mb-2">Слой сопротивления:</div>
            <div class="text-body-2 resistance-tile__line">
              <span class="font-weight-medium text-primary">{{ resistance.valueLabel }}</span>
              <span>
                сопротивления
                {{ resistance.damageTypeDative ?? resistance.damageTypeLabel ?? '' }}
              </span>
            </div>
            <div v-if="resistance.sourceLabel" class="text-body-2 resistance-tile__line">
              Источник: {{ resistance.sourceLabel }}
            </div>
            <div class="text-body-2 resistance-tile__line">Надёжность: {{ durabilityLabel }}</div>
            <div v-if="resistance.protectsInternal" class="text-body-2 text-medium-emphasis resistance-tile__line">
              Держит внутренний урон
            </div>
          </v-card-text>
        </v-card>
      </v-menu>
    </div>
    <div class="text-body-2 text-medium-emphasis">
      {{ resistance.valueLabel }}
      <span v-if="resistance.sourceLabel">· источник: {{ resistance.sourceLabel }}</span>
      <span>· надёжность: {{ durabilityLabel }}</span>
      <span v-if="resistance.protectsInternal">· держит внутренний урон</span>
    </div>
  </v-sheet>
</template>

<style scoped>
.resistance-tile {
  height: 100%;
}

.resistance-tile__title {
  min-width: 0;
}

.resistance-tile__line {
  line-height: 1.4;
}

.resistance-tile__line + .resistance-tile__line {
  margin-top: 2px;
}
</style>
