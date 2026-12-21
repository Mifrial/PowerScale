<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import { useAppTheme } from '@/modules/Core/UI/Composables/useAppTheme';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';
import { themeErrorPresenter } from '@/modules/Core/UI/Service/Instance/themeErrorPresenter';
import { useThemeStore } from '@/modules/Core/UI/Store/theme';

const props = defineProps<{ pageKey?: string }>();

const store = useThemeStore();
const { applyForRoute } = useAppTheme();

const menuOpen = ref(false);
const actionError = ref<string | null>(null);

// После размонтирования pageKey уже не обновится: поздний ответ не должен
// перекрасить покинутый маршрут поверх нового.
let isActive = true;
onUnmounted(() => {
  isActive = false;
});

const pageTitle = computed(() =>
  props.pageKey ? (pageThemeRegistry.find(props.pageKey)?.title ?? props.pageKey) : '',
);
const menuLabel = computed(() => `Тема страницы: ${pageTitle.value}`);
const currentThemeRef = computed(() => (props.pageKey ? (store.pageThemes[props.pageKey] ?? null) : null));

/** Применяет резолв текущего маршрута; props читается заново после каждого await. */
function applyCurrentPage(): void {
  if (isActive && props.pageKey) {
    applyForRoute(props.pageKey, { pageThemes: store.pageThemes, defaultThemeRef: store.defaultThemeRef });
  }
}

async function chooseTheme(themeRef: string): Promise<void> {
  if (!props.pageKey || store.saving) {
    return;
  }
  actionError.value = null;
  try {
    const pending = store.setPageTheme(props.pageKey, themeRef);
    applyCurrentPage();
    await pending;
  } catch (caught) {
    actionError.value = themeErrorPresenter.present(caught);
  } finally {
    applyCurrentPage();
  }
}

async function resetPageTheme(): Promise<void> {
  if (!props.pageKey || store.saving) {
    return;
  }
  actionError.value = null;
  try {
    const pending = store.clearPageTheme(props.pageKey);
    applyCurrentPage();
    await pending;
  } catch (caught) {
    actionError.value = themeErrorPresenter.present(caught);
  } finally {
    applyCurrentPage();
  }
}
</script>

<template>
  <v-menu v-if="pageKey" v-model="menuOpen" :close-on-content-click="false" location="bottom end">
    <template #activator="{ props: activatorProps }">
      <v-btn
        v-bind="activatorProps"
        icon
        variant="text"
        :aria-label="menuLabel"
        aria-haspopup="menu"
        :aria-expanded="menuOpen"
      >
        <v-icon>mdi-palette-outline</v-icon>
      </v-btn>
    </template>
    <v-card class="theme-page-menu" min-width="280">
      <div class="theme-page-menu__head">
        <span class="theme-page-menu__title">{{ pageTitle }}</span>
        <span class="theme-page-menu__hint">Тема страницы</span>
      </div>
      <v-divider />
      <div v-if="!store.isAccountLoaded" class="theme-page-menu__guest" aria-live="polite">
        <template v-if="store.loading">Загружаем темы аккаунта…</template>
        <template v-else>Войдите, чтобы настроить тему страницы</template>
      </div>
      <v-list v-else density="compact" class="py-1">
        <v-list-item
          v-for="theme in store.availableThemes"
          :key="theme.ref"
          :title="theme.title"
          :disabled="store.saving"
          :active="theme.ref === currentThemeRef"
          @click="chooseTheme(theme.ref)"
        >
          <template #prepend>
            <v-icon v-if="theme.ref === currentThemeRef" class="theme-page-menu__check">mdi-check</v-icon>
            <v-icon v-else class="theme-page-menu__dot">mdi-circle-outline</v-icon>
          </template>
          <template v-if="theme.ref === currentThemeRef" #append>
            <span class="theme-page-menu__current">Текущая</span>
          </template>
        </v-list-item>
        <template v-if="currentThemeRef">
          <v-divider class="my-1" />
          <v-list-item title="Сбросить тему страницы" :disabled="store.saving" @click="resetPageTheme" />
        </template>
      </v-list>
      <v-alert v-if="actionError" type="error" role="alert" variant="tonal" density="compact" class="ma-2">
        {{ actionError }}
      </v-alert>
    </v-card>
  </v-menu>
</template>

<style scoped>
.theme-page-menu__head {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 12px 16px;
}
.theme-page-menu__title {
  font-weight: 600;
}
.theme-page-menu__hint {
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.75rem;
}
.theme-page-menu__guest {
  padding: 12px 16px;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.875rem;
}
.theme-page-menu__check {
  color: rgb(var(--v-theme-primary));
}
.theme-page-menu__dot {
  opacity: 0.4;
}
.theme-page-menu__current {
  color: rgb(var(--v-theme-primary));
  font-size: 0.75rem;
}
</style>
