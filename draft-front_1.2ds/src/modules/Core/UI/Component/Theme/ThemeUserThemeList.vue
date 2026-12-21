<script setup lang="ts">
import { computed } from 'vue';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { themeAccountMapper } from '@/modules/Core/UI/Service/Instance/themeAccountMapper';

const props = defineProps<{
  themes: UserTheme[];
  defaultRef: string | null;
  activeRef: string;
  maxReached: boolean;
  saving: boolean;
  actionsDisabled: boolean;
}>();

const emit = defineEmits<{
  select: [ref: string];
  edit: [id: number];
  delete: [id: number];
  create: [];
}>();

const limitText = `Достигнут лимит в ${THEME_ACCOUNT_LIMITS.maxThemesPerUser} тем.`;
const viewThemes = computed(() =>
  props.themes.map((theme) => ({ theme, appTheme: themeAccountMapper.toAppTheme(theme) })),
);

function modeLabel(appTheme: AppTheme): string {
  return appTheme.seeds.mode === 'dark' ? 'тёмная' : 'светлая';
}

function swatches(appTheme: AppTheme): { label: string; color: string }[] {
  const seeds = appTheme.seeds;
  const items = [
    { label: 'Основной цвет', color: seeds.primary },
    { label: 'Поверхность', color: seeds.surface },
  ];
  if (seeds.secondary) {
    items.push({ label: 'Дополнительный цвет', color: seeds.secondary });
  }
  if (seeds.tint) {
    items.push({ label: 'Оттенок', color: seeds.tint });
  }

  return items;
}
</script>

<template>
  <section class="user-themes" aria-labelledby="user-themes-title">
    <div class="user-themes__head">
      <h3 id="user-themes-title" class="user-themes__title">Мои темы</h3>
      <v-btn
        type="button"
        size="small"
        variant="tonal"
        prepend-icon="mdi-plus"
        :disabled="maxReached || saving || actionsDisabled"
        @click="emit('create')"
      >
        Создать тему
      </v-btn>
    </div>
    <p v-if="maxReached" class="text-caption text-medium-emphasis mb-2">{{ limitText }}</p>
    <p v-if="themes.length === 0" class="text-body-2 text-medium-emphasis mb-0">У вас пока нет своих тем.</p>
    <ul v-else class="user-themes__list">
      <li v-for="item in viewThemes" :key="item.theme.id" class="user-themes__item">
        <div class="user-themes__item-head">
          <span class="user-themes__item-title">{{ item.theme.title }}</span>
          <span class="user-themes__item-mode">{{ modeLabel(item.appTheme) }}</span>
          <v-chip v-if="item.theme.ref === defaultRef" size="x-small" color="primary" variant="tonal">
            по умолчанию
          </v-chip>
          <v-chip v-if="item.theme.ref === activeRef" size="x-small" variant="outlined">активна</v-chip>
        </div>
        <div class="user-themes__swatches" aria-hidden="true">
          <span
            v-for="swatch in swatches(item.appTheme)"
            :key="swatch.label"
            class="user-themes__swatch"
            :style="{ backgroundColor: swatch.color }"
            :title="swatch.label"
          />
        </div>
        <div class="user-themes__actions">
          <v-btn
            type="button"
            size="small"
            variant="text"
            :disabled="saving"
            :aria-label="`Применить тему ${item.theme.title}`"
            @click="emit('select', item.theme.ref)"
          >
            Применить
          </v-btn>
          <v-btn
            type="button"
            size="small"
            variant="text"
            :disabled="saving || actionsDisabled"
            :aria-label="`Изменить тему ${item.theme.title}`"
            @click="emit('edit', item.theme.id)"
          >
            Изменить
          </v-btn>
          <v-btn
            type="button"
            size="small"
            variant="text"
            color="error"
            :disabled="saving || actionsDisabled"
            :aria-label="`Удалить тему ${item.theme.title}`"
            @click="emit('delete', item.theme.id)"
          >
            Удалить
          </v-btn>
        </div>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.user-themes {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.user-themes__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.user-themes__title {
  font-size: 1rem;
  font-weight: 600;
}
.user-themes__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.user-themes__item {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-border));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
}
.user-themes__item-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.user-themes__item-title {
  font-weight: 600;
}
.user-themes__item-mode {
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.75rem;
}
.user-themes__swatches {
  display: flex;
  gap: 4px;
}
.user-themes__swatch {
  width: 100%;
  height: 14px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.user-themes__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
</style>
