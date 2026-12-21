<script setup lang="ts">
import { computed, defineAsyncComponent, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';
import { useAppTheme } from '@/modules/Core/UI/Composables/useAppTheme';
import { themeErrorPresenter } from '@/modules/Core/UI/Service/Instance/themeErrorPresenter';
import { themeRegistry } from '@/modules/Core/UI/Service/Instance/themeRegistry';
import { themeSeedAdvisor } from '@/modules/Core/UI/Service/Instance/themeSeedAdvisor';
import { useThemeStore } from '@/modules/Core/UI/Store/theme';
import ThemeEditorDialog from '@/modules/Core/UI/Component/Theme/ThemeEditorDialog.vue';
import ThemeOptionCard from '@/modules/Core/UI/Component/Theme/ThemeOptionCard.vue';
import ThemePageOverrideList from '@/modules/Core/UI/Component/Theme/ThemePageOverrideList.vue';
import ThemeUserThemeList from '@/modules/Core/UI/Component/Theme/ThemeUserThemeList.vue';

const store = useThemeStore();
const route = useRoute();
const { activeRef, activeTheme, applyTheme, applyForRoute } = useAppTheme();

// Сетка «Тема по умолчанию» помечает только default: активная тема может быть
// переопределением страницы и показывается отдельной подписью.
const selectedRef = computed(() => store.defaultThemeRef);
const sourceTheme = computed(
  () => themeRegistry.get(activeRef.value) ?? themeRegistry.get(GLOBAL_DEFAULT_THEME_REF) ?? null,
);
const currentPageKey = computed(() => (typeof route.name === 'string' ? route.name : undefined));

const galleryOpen = ref(false);
const editorOpen = ref(false);
const editorMode = ref<'create' | 'edit'>('create');
const editorTheme = ref<UserTheme | null>(null);
const editorError = ref<string | null>(null);
const deleteDialogOpen = ref(false);
const deleteTarget = ref<UserTheme | null>(null);
const deleteError = ref<string | null>(null);

// Поздний ответ после размонтирования не должен перекрашивать покинутый маршрут.
let isActive = true;
onUnmounted(() => {
  isActive = false;
});

// Статический guard: в production-ветке динамический импорт не создаётся вовсе.
const ThemeGalleryDialog = import.meta.env.DEV
  ? defineAsyncComponent(() => import('@/modules/Core/UI/Component/Theme/ThemeGalleryDialog.vue'))
  : null;

/**
 * Переприменяет резолв текущего маршрута после изменения участников резолва.
 * После размонтирования маршрут уже не обновится, поэтому поздний ответ пропускается.
 */
function applyCurrentRouteTheme(): void {
  if (!isActive) {
    return;
  }
  applyForRoute(currentPageKey.value, {
    pageThemes: store.pageThemes,
    defaultThemeRef: store.defaultThemeRef,
  });
}

async function selectTheme(themeRef: string): Promise<void> {
  applyTheme(themeRef, store.scope);
  if (!store.isAccountLoaded) {
    return;
  }
  try {
    await store.setDefaultTheme(themeRef);
  } catch {
    // Store уже откатил default и показал текст ошибки.
  } finally {
    applyCurrentRouteTheme();
  }
}

async function resetDefault(): Promise<void> {
  try {
    await store.setDefaultTheme(null);
  } catch {
    // Store уже откатил default и показал текст ошибки.
  } finally {
    applyCurrentRouteTheme();
  }
}

async function retryLoad(): Promise<void> {
  const loaded = await store.retry();
  if (loaded) {
    applyCurrentRouteTheme();
  }
}

async function setPageTheme(pageKey: string, themeRef: string): Promise<void> {
  try {
    await store.setPageTheme(pageKey, themeRef);
  } catch {
    // Store уже откатил назначение и показал текст ошибки.
  } finally {
    applyCurrentRouteTheme();
  }
}

async function clearPageTheme(pageKey: string): Promise<void> {
  try {
    await store.clearPageTheme(pageKey);
  } catch {
    // Store уже откатил назначение и показал текст ошибки.
  } finally {
    applyCurrentRouteTheme();
  }
}

function openCreate(): void {
  editorMode.value = 'create';
  editorTheme.value = null;
  editorError.value = null;
  editorOpen.value = true;
}

function openEdit(themeId: number): void {
  const theme = store.userThemes.find((item) => item.id === themeId) ?? null;
  if (theme === null) {
    return;
  }
  editorMode.value = 'edit';
  editorTheme.value = theme;
  editorError.value = null;
  editorOpen.value = true;
}

/** Сравнение seed в канонической форме: регистр hex и пустые опциональные ключи не считаются изменением. */
function isSameSeeds(left: ThemeSeeds, right: ThemeSeeds): boolean {
  try {
    const first = themeSeedAdvisor.sanitize(left);
    const second = themeSeedAdvisor.sanitize(right);

    return (
      first.schemaVersion === second.schemaVersion &&
      first.mode === second.mode &&
      first.primary === second.primary &&
      first.surface === second.surface &&
      first.secondary === second.secondary &&
      first.tint === second.tint
    );
  } catch {
    return false;
  }
}

function buildPatch(theme: UserTheme, payload: { title: string; seeds: ThemeSeeds }): UserThemePatch {
  const patch: UserThemePatch = {};
  if (payload.title !== theme.title) {
    patch.title = payload.title;
  }
  if (!isSameSeeds(payload.seeds, theme.seeds)) {
    patch.seeds = payload.seeds;
  }

  return patch;
}

async function saveEditor(payload: { title: string; seeds: ThemeSeeds }): Promise<void> {
  editorError.value = null;
  const accountUserId = store.accountUserId;
  try {
    if (editorMode.value === 'create') {
      await store.createTheme(payload.title, payload.seeds);
    } else if (editorTheme.value !== null) {
      const patch = buildPatch(editorTheme.value, payload);
      if (Object.keys(patch).length === 0) {
        editorOpen.value = false;

        return;
      }
      await store.updateTheme(editorTheme.value.id, patch);
    }
    // Поздний ответ после смены аккаунта не должен закрыть редактор нового пользователя.
    if (store.accountUserId !== accountUserId) {
      return;
    }
    editorOpen.value = false;
    applyCurrentRouteTheme();
  } catch (caught) {
    editorError.value = themeErrorPresenter.present(caught);
  }
}

function openDelete(themeId: number): void {
  deleteTarget.value = store.userThemes.find((theme) => theme.id === themeId) ?? null;
  deleteError.value = null;
  deleteDialogOpen.value = true;
}

async function confirmDelete(): Promise<void> {
  const target = deleteTarget.value;
  if (!target) {
    return;
  }
  deleteError.value = null;
  try {
    await store.deleteTheme(target.id);
    deleteDialogOpen.value = false;
    applyCurrentRouteTheme();
  } catch (caught) {
    deleteError.value = themeErrorPresenter.present(caught);
  }
}
</script>

<template>
  <v-card class="theme-section">
    <v-card-item>
      <v-card-title class="text-body-1 font-weight-bold">
        <v-icon start size="small" class="mb-1">mdi-palette-outline</v-icon>
        Тема интерфейса
      </v-card-title>
    </v-card-item>
    <v-divider />
    <v-card-text>
      <div v-if="store.loading && !store.isAccountLoaded" class="theme-section__status" aria-live="polite">
        <v-progress-circular indeterminate size="18" width="2" />
        <span>Загружаем темы аккаунта…</span>
      </div>

      <v-alert v-if="store.error" type="error" role="alert" variant="tonal" class="mb-3">
        {{ store.error }}
        <v-btn
          v-if="!store.isAccountLoaded && store.accountUserId !== null"
          type="button"
          size="small"
          variant="text"
          class="ml-2"
          @click="retryLoad"
        >
          Повторить
        </v-btn>
      </v-alert>

      <div role="group" aria-label="Тема по умолчанию" class="theme-section__list">
        <ThemeOptionCard
          v-for="theme in store.availableThemes"
          :key="theme.ref"
          :theme="theme"
          :selected="theme.ref === selectedRef"
          :disabled="store.saving"
          @select="selectTheme"
        />
      </div>

      <p v-if="activeTheme" class="text-caption text-medium-emphasis mt-2 mb-0">
        Сейчас на странице: {{ activeTheme.title }}
      </p>

      <v-btn
        v-if="store.isAccountLoaded && store.defaultThemeRef !== null"
        type="button"
        variant="text"
        size="small"
        class="mt-2"
        :disabled="store.saving"
        @click="resetDefault"
      >
        Сбросить по умолчанию
      </v-btn>

      <p class="text-caption text-medium-emphasis mt-3 mb-0">
        <template v-if="store.isAccountLoaded">Тема хранится в аккаунте и доступна на других устройствах.</template>
        <template v-else>Войдите, чтобы сохранить тему в аккаунте.</template>
      </p>

      <ThemeUserThemeList
        class="mt-4"
        :themes="store.userThemes"
        :default-ref="store.defaultThemeRef"
        :active-ref="activeRef"
        :max-reached="!store.canCreateTheme"
        :saving="store.saving"
        :actions-disabled="!store.isAccountLoaded"
        @select="selectTheme"
        @edit="openEdit"
        @delete="openDelete"
        @create="openCreate"
      />

      <v-divider class="my-4" />

      <ThemePageOverrideList
        :page-themes="store.pageThemes"
        :available-themes="store.availableThemes"
        :saving="store.saving"
        :actions-disabled="!store.isAccountLoaded"
        @set="setPageTheme"
        @clear="clearPageTheme"
      />

      <template v-if="ThemeGalleryDialog">
        <v-btn
          type="button"
          variant="tonal"
          size="small"
          class="mt-4"
          prepend-icon="mdi-palette"
          @click="galleryOpen = true"
        >
          Галерея темы
        </v-btn>
        <component :is="ThemeGalleryDialog" v-if="galleryOpen" v-model="galleryOpen" />
      </template>
    </v-card-text>
  </v-card>

  <ThemeEditorDialog
    v-model="editorOpen"
    :mode="editorMode"
    :theme="editorTheme"
    :source-theme="sourceTheme"
    :themes="store.userThemes"
    :loading="store.saving"
    :error="editorError"
    @save="saveEditor"
  />

  <v-dialog v-model="deleteDialogOpen" max-width="440">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">Удалить тему?</v-card-title>
      <v-card-text>
        <p class="text-body-2">
          Тема «{{ deleteTarget?.title }}» будет снята со страниц и сброшена как тема по умолчанию.
        </p>
        <v-alert v-if="deleteError" type="error" role="alert" variant="tonal" class="mt-2">
          {{ deleteError }}
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn type="button" variant="text" :disabled="store.saving" @click="deleteDialogOpen = false"> Отмена </v-btn>
        <v-btn
          type="button"
          color="error"
          variant="tonal"
          :loading="store.saving"
          :disabled="store.saving"
          @click="confirmDelete"
        >
          Удалить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.theme-section {
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.theme-section__status {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.theme-section__list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 12px;
}
</style>
