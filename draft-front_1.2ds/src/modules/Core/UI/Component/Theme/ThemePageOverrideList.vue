<script setup lang="ts">
import { computed } from 'vue';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { PageThemeAssignment } from '@/modules/Core/UI/Dto/Theme/PageThemeAssignment';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';

const props = defineProps<{
  pageThemes: Record<string, string>;
  availableThemes: AppTheme[];
  saving: boolean;
  actionsDisabled: boolean;
}>();

const emit = defineEmits<{
  set: [pageKey: string, themeRef: string];
  clear: [pageKey: string];
}>();

const groups = computed(() => pageThemeRegistry.groupAssignments(props.pageThemes));

function themeTitle(themeRef: string | null): string | null {
  if (!themeRef) {
    return null;
  }

  return props.availableThemes.find((theme) => theme.ref === themeRef)?.title ?? themeRef;
}

/** Пункты select: «по умолчанию страницы» пустой строкой, темы и недоступная ссылка. */
function selectItems(assignment: PageThemeAssignment): { title: string; value: string }[] {
  const items = [
    { title: 'По умолчанию страницы', value: '' },
    ...props.availableThemes.map((theme) => ({ title: theme.title, value: theme.ref })),
  ];
  if (assignment.themeRef && !props.availableThemes.some((theme) => theme.ref === assignment.themeRef)) {
    items.push({ title: `${assignment.themeRef} (недоступна)`, value: assignment.themeRef });
  }

  return items;
}

function onSelect(assignment: PageThemeAssignment, value: unknown): void {
  if (typeof value !== 'string' || value === (assignment.themeRef ?? '')) {
    return;
  }
  if (value === '') {
    emit('clear', assignment.pageKey);

    return;
  }
  emit('set', assignment.pageKey, value);
}
</script>

<template>
  <section class="page-overrides" aria-labelledby="page-overrides-title">
    <h3 id="page-overrides-title" class="page-overrides__title">Темы страниц</h3>
    <p v-if="groups.length === 0" class="text-body-2 text-medium-emphasis mb-0">Нет переопределений по страницам.</p>
    <div v-for="group in groups" :key="group.group" class="page-overrides__group">
      <h4 class="page-overrides__group-title">{{ group.title }}</h4>
      <ul class="page-overrides__list">
        <li v-for="assignment in group.assignments" :key="assignment.pageKey" class="page-overrides__row">
          <div class="page-overrides__info">
            <span class="page-overrides__page">{{ assignment.pageTitle }}</span>
            <span v-if="assignment.builtInThemeRef" class="page-overrides__builtin">
              По умолчанию: {{ themeTitle(assignment.builtInThemeRef) }}
            </span>
          </div>
          <v-select
            class="page-overrides__select"
            :model-value="assignment.themeRef ?? ''"
            :items="selectItems(assignment)"
            item-title="title"
            item-value="value"
            density="compact"
            hide-details
            :aria-label="`Тема страницы ${assignment.pageTitle}`"
            :disabled="actionsDisabled || saving"
            @update:model-value="onSelect(assignment, $event)"
          />
          <v-btn
            type="button"
            size="small"
            variant="text"
            :disabled="actionsDisabled || saving || !assignment.themeRef"
            :aria-label="`Сбросить тему страницы ${assignment.pageTitle}`"
            @click="emit('clear', assignment.pageKey)"
          >
            Сбросить
          </v-btn>
        </li>
      </ul>
    </div>
  </section>
</template>

<style scoped>
.page-overrides {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.page-overrides__title {
  font-size: 1rem;
  font-weight: 600;
}
.page-overrides__group {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.page-overrides__group-title {
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
}
.page-overrides__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.page-overrides__row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px;
  border: 1px solid rgb(var(--v-theme-border));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
}
.page-overrides__info {
  display: flex;
  flex-direction: column;
  min-width: 120px;
  flex: 1;
}
.page-overrides__page {
  font-weight: 600;
}
.page-overrides__builtin {
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.75rem;
}
.page-overrides__select {
  flex: 1 1 200px;
}
</style>
