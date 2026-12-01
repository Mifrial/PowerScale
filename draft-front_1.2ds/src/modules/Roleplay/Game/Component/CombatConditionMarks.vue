<script setup lang="ts">
/** Кружки истощения и увечий: те же метки, что в шкале инициативы. */
const props = defineProps<{
  exhaustion: number | null;
  maim: number | null;
}>();
</script>

<template>
  <span class="combat-condition-marks">
    <span
      v-if="props.exhaustion !== null"
      class="combat-condition-marks__exhaustion"
      :title="`Истощение: ${props.exhaustion}`"
    >
      {{ props.exhaustion }}
    </span>
    <span v-if="props.maim !== null" class="combat-condition-marks__maim" :title="`Увечья: ${props.maim}`">
      {{ props.maim }}
    </span>
  </span>
</template>

<style scoped>
.combat-condition-marks {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.combat-condition-marks__exhaustion {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  padding: 0 4px;
  flex-shrink: 0;
  border: 1px solid rgb(var(--v-theme-warning));
  border-radius: 50%;
  color: rgb(var(--v-theme-warning));
  font-size: 11px;
  font-weight: 600;
}

.combat-condition-marks__maim {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  padding: 0 4px;
  flex-shrink: 0;
  border: 1px solid rgb(var(--v-theme-error));
  border-radius: 50%;
  color: rgb(var(--v-theme-error));
  font-size: 11px;
  font-weight: 600;
}
</style>
