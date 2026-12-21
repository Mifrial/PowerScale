<script setup lang="ts">
defineProps<{
  /** Итог плана: дистанция, ОД и число ходов. */
  summary: string | null;
  /** Почему маршрут не удалось разложить на действия. */
  failure: string | null;
  /** Подсказка к маркеру под курсором. */
  hint: string | null;
  /** План готов к запуску. */
  canStart: boolean;
  /** Есть сохранённый остаток прошлого хода. */
  canContinue: boolean;
  busy: boolean;
  /** Подпись кнопки запуска: «В путь» или «Повернуть». */
  startLabel?: string;
}>();

defineEmits<{
  start: [];
  continue: [];
  cancel: [];
}>();
</script>

<template>
  <div v-if="summary !== null || failure !== null || hint !== null || canContinue" class="movement-plan-bar">
    <v-icon size="16" :icon="failure !== null && hint === null ? 'mdi-alert-circle-outline' : 'mdi-map-marker-path'" />
    <span v-if="hint !== null" class="movement-plan-bar__text">{{ hint }}</span>
    <span v-else-if="failure !== null" class="movement-plan-bar__text text-error">{{ failure }}</span>
    <span v-else-if="canContinue" class="movement-plan-bar__text">Остаток маршрута сохранён</span>
    <span v-else class="movement-plan-bar__text">{{ summary }}</span>
    <v-btn v-if="canContinue" size="x-small" variant="flat" color="primary" :loading="busy" @click="$emit('continue')">
      Продолжить
    </v-btn>
    <template v-else-if="failure === null && summary !== null">
      <v-btn
        size="x-small"
        variant="flat"
        color="primary"
        :loading="busy"
        :disabled="!canStart"
        @click="$emit('start')"
      >
        {{ startLabel ?? 'В путь' }}
      </v-btn>
      <v-btn size="x-small" variant="text" :disabled="busy" @click="$emit('cancel')">Отмена</v-btn>
    </template>
  </div>
</template>

<style scoped>
.movement-plan-bar {
  position: absolute;
  left: 50%;
  bottom: 12px;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 6px;
  max-width: min(94%, 640px);
  padding: 4px 8px 4px 12px;
  border-radius: 999px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 2px 10px rgba(var(--v-theme-scrim), 0.18);
  transform: translateX(-50%);
}

.movement-plan-bar__text {
  overflow: hidden;
  font-size: 0.8125rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
