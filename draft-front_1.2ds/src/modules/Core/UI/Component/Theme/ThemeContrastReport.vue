<script setup lang="ts">
import { computed } from 'vue';
import type { ThemeSeedAdjustment } from '@/modules/Core/UI/Dto/Theme/ThemeSeedAdjustment';
import type { ThemeSeedIssue } from '@/modules/Core/UI/Dto/Theme/ThemeSeedIssue';

const props = withDefaults(
  defineProps<{
    issues: ThemeSeedIssue[];
    adjustments?: ThemeSeedAdjustment[];
    disabled?: boolean;
  }>(),
  { adjustments: () => [], disabled: false },
);

const emit = defineEmits<{ adjust: [] }>();

const errors = computed(() => props.issues.filter((issue) => issue.severity === 'error'));
const warnings = computed(() => props.issues.filter((issue) => issue.severity === 'warning'));
const canAdjust = computed(() => errors.value.length > 0 && !props.disabled);

/**
 * Числа пары текстом для предупреждений: у ошибок message уже содержит пару и числа,
 * повторять их нельзя. Знак сравнения берётся из самих чисел, а не из severity:
 * near-threshold проходит порог (≥), feedback-text как текст не дотягивает (<).
 */
function metrics(issue: ThemeSeedIssue): string | null {
  if (issue.severity !== 'warning') {
    return null;
  }
  if (issue.pair === undefined || issue.actual === undefined || issue.required === undefined) {
    return null;
  }
  const relation = issue.actual >= issue.required ? '≥' : '<';

  return `${issue.pair}: ${issue.actual.toFixed(2)} ${relation} ${issue.required}`;
}
</script>

<template>
  <section class="contrast-report" aria-live="polite" aria-label="Отчёт о контрасте">
    <div v-if="errors.length" class="contrast-report__group" role="alert">
      <h4 class="contrast-report__title">Ошибки контраста</h4>
      <ul class="contrast-report__list">
        <li v-for="(issue, index) in errors" :key="`error-${index}-${issue.code}`" class="contrast-report__item">
          <v-icon size="small" color="error" aria-hidden="true">mdi-alert-circle-outline</v-icon>
          <span>{{ issue.message }}</span>
          <span v-if="metrics(issue)" class="contrast-report__metrics">{{ metrics(issue) }}</span>
        </li>
      </ul>
    </div>

    <div v-if="warnings.length" class="contrast-report__group">
      <h4 class="contrast-report__title">Предупреждения</h4>
      <ul class="contrast-report__list">
        <li v-for="(issue, index) in warnings" :key="`warning-${index}-${issue.code}`" class="contrast-report__item">
          <v-icon size="small" color="warning" aria-hidden="true">mdi-alert-outline</v-icon>
          <span>{{ issue.message }}</span>
          <span v-if="metrics(issue)" class="contrast-report__metrics">{{ metrics(issue) }}</span>
        </li>
      </ul>
    </div>

    <p v-if="!errors.length && !warnings.length" class="contrast-report__ok">Контраст в порядке.</p>

    <div v-if="canAdjust" class="contrast-report__actions">
      <v-btn type="button" size="small" variant="tonal" prepend-icon="mdi-auto-fix" @click="emit('adjust')">
        Подстроить
      </v-btn>
    </div>

    <ul v-if="adjustments.length" class="contrast-report__adjustments" aria-label="Изменения авто-подстройки">
      <li v-for="item in adjustments" :key="item.field">{{ item.field }}: {{ item.from }} → {{ item.to }}</li>
    </ul>
  </section>
</template>

<style scoped>
.contrast-report {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.contrast-report__group {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.contrast-report__title {
  margin: 0;
  font-size: 0.9rem;
  font-weight: 600;
}
.contrast-report__list {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.contrast-report__item {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: 0.8rem;
}
.contrast-report__metrics {
  color: rgb(var(--v-theme-on-surface-variant));
  font-family: monospace;
}
.contrast-report__ok {
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.8rem;
}
.contrast-report__adjustments {
  margin: 0;
  padding-left: 18px;
  font-family: monospace;
  font-size: 0.8rem;
}
</style>
