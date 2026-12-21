<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import ThemeContrastReport from '@/modules/Core/UI/Component/Theme/ThemeContrastReport.vue';
import ThemePreviewSample from '@/modules/Core/UI/Component/Theme/ThemePreviewSample.vue';
import ThemeSeedForm from '@/modules/Core/UI/Component/Theme/ThemeSeedForm.vue';
import ThemeTokenSwatches from '@/modules/Core/UI/Component/Theme/ThemeTokenSwatches.vue';
import { useThemeDraftPreview } from '@/modules/Core/UI/Composables/useThemeDraftPreview';
import { useThemeEditor } from '@/modules/Core/UI/Composables/useThemeEditor';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';

const props = withDefaults(
  defineProps<{
    mode: 'create' | 'edit';
    theme?: UserTheme | null;
    sourceTheme?: AppTheme | null;
    themes?: UserTheme[];
    loading?: boolean;
    error?: string | null;
  }>(),
  { theme: null, sourceTheme: null, themes: () => [], loading: false, error: null },
);

const emit = defineEmits<{ save: [payload: { title: string; seeds: ThemeSeeds }] }>();

const open = defineModel<boolean>({ default: false });

// Прокси модели диалога: Esc и клик вне не закрывают редактор молча,
// а проходят через requestCancel с подтверждением потери изменений.
const dialogOpen = computed({
  get: () => open.value,
  set: (value: boolean) => {
    if (value) {
      open.value = true;

      return;
    }
    requestCancel();
  },
});

const {
  title,
  seeds,
  issues,
  palette,
  compiled,
  derivedSecondary,
  derivedTint,
  maxReached,
  titleError,
  titleWarning,
  duplicateTheme,
  isDirty,
  canSave,
  savePayload,
  adjustment,
  canUndoAdjust,
  setSeeds,
  adjust,
  undoAdjust,
} = useThemeEditor({
  isOpen: open,
  mode: () => props.mode,
  theme: () => props.theme,
  sourceTheme: () => props.sourceTheme,
  themes: () => props.themes,
});

const { previewRef, hasPreview } = useThemeDraftPreview(open, compiled);

const display = useDisplay();
const isMobile = computed(() => display.smAndDown.value);

const titleField = ref<{ focus: () => void } | null>(null);
const confirmingCancel = ref(false);
const isSubmitting = ref(false);
let triggerElement: HTMLElement | null = null;

const dialogTitle = computed(() => (props.mode === 'create' ? 'Новая тема' : 'Редактировать тему'));
const isBusy = computed(() => props.loading || isSubmitting.value);
const limitText = computed(() => `Достигнут лимит в ${THEME_ACCOUNT_LIMITS.maxThemesPerUser} тем.`);
const duplicateText = computed(() =>
  duplicateTheme.value === null ? null : `Такая тема уже есть: «${duplicateTheme.value.title}»`,
);

// Триггер запоминается до открытия: VDialog фокусирует только activatorEl, которого у программного вызова нет.
watch(open, (isOpen) => {
  if (!isOpen) {
    return;
  }
  const active = document.activeElement;
  triggerElement = active instanceof HTMLElement && active !== document.body ? active : null;
  confirmingCancel.value = false;
  isSubmitting.value = false;
});

watch(
  () => props.loading,
  (loading) => {
    if (!loading) {
      isSubmitting.value = false;
    }
  },
);

function focusTitle(): void {
  titleField.value?.focus();
}

function restoreTriggerFocus(): void {
  triggerElement?.focus();
  triggerElement = null;
}

function requestCancel(): void {
  if (isBusy.value) {
    return;
  }
  if (confirmingCancel.value) {
    discardChanges();

    return;
  }
  if (isDirty.value) {
    confirmingCancel.value = true;

    return;
  }
  open.value = false;
}

function discardChanges(): void {
  confirmingCancel.value = false;
  open.value = false;
}

function submit(): void {
  if (isBusy.value || !canSave.value || savePayload.value === null) {
    return;
  }
  isSubmitting.value = true;
  emit('save', savePayload.value);
}
</script>

<template>
  <v-dialog
    v-model="dialogOpen"
    max-width="960"
    scrollable
    :fullscreen="isMobile"
    aria-labelledby="theme-editor-title"
    @after-enter="focusTitle"
    @after-leave="restoreTriggerFocus"
  >
    <v-card class="editor">
      <v-card-title id="theme-editor-title" class="editor__title text-body-1 font-weight-bold">
        {{ dialogTitle }}
      </v-card-title>
      <v-divider />
      <v-card-text class="editor__body">
        <div class="editor__columns">
          <div class="editor__column">
            <v-text-field
              ref="titleField"
              v-model="title"
              label="Название темы"
              density="comfortable"
              :disabled="isBusy"
              :error-messages="titleError === null ? [] : [titleError]"
            />
            <p v-if="titleWarning" class="editor__warning">{{ titleWarning }}</p>

            <v-alert v-if="duplicateText" type="error" role="alert" variant="tonal" density="compact">
              {{ duplicateText }}
            </v-alert>
            <v-alert v-if="maxReached" type="warning" variant="tonal" density="compact">
              {{ limitText }}
            </v-alert>

            <ThemeSeedForm
              :seeds="seeds"
              :derived-secondary="derivedSecondary"
              :derived-tint="derivedTint"
              :disabled="isBusy"
              @update:seeds="setSeeds"
            />
          </div>

          <div class="editor__column">
            <div class="editor__preview" inert aria-hidden="true">
              <v-theme-provider :theme="previewRef" with-background class="editor__preview-surface">
                <ThemePreviewSample />
              </v-theme-provider>
            </div>
            <p v-if="!hasPreview" class="editor__hint">Предпросмотр появится после исправления ошибок.</p>
            <ThemeTokenSwatches v-if="palette" :palette="palette" />
            <ThemeContrastReport :issues="issues" :adjustments="adjustment ?? []" :disabled="isBusy" @adjust="adjust" />
            <v-btn v-if="canUndoAdjust" type="button" size="small" variant="text" @click="undoAdjust"> Вернуть </v-btn>
          </div>
        </div>
      </v-card-text>

      <v-card-text v-if="error" class="pt-0">
        <v-alert type="error" role="alert" variant="tonal">{{ error }}</v-alert>
      </v-card-text>

      <v-divider />
      <v-card-actions class="editor__footer">
        <template v-if="confirmingCancel">
          <span class="editor__confirm">Отменить изменения?</span>
          <v-btn type="button" variant="text" @click="confirmingCancel = false">Продолжить</v-btn>
          <v-btn type="button" color="error" variant="tonal" @click="discardChanges">Отменить изменения</v-btn>
        </template>
        <template v-else>
          <v-spacer />
          <v-btn type="button" variant="text" :disabled="isBusy" @click="requestCancel">Отмена</v-btn>
          <v-btn
            type="button"
            color="primary"
            variant="tonal"
            :loading="loading"
            :disabled="!canSave || isBusy"
            @click="submit"
          >
            Сохранить
          </v-btn>
        </template>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.editor {
  display: flex;
  flex-direction: column;
}
.editor__body {
  flex: 1;
}
.editor__columns {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 16px;
}
.editor__column {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}
.editor__preview {
  padding: 12px;
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
}
.editor__hint {
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 0.8rem;
}
.editor__warning {
  margin: 0;
  color: rgb(var(--v-theme-warning));
  font-size: 0.8rem;
}
.editor__footer {
  gap: 8px;
}
.editor__confirm {
  margin-right: auto;
  font-weight: 600;
}
@media (max-width: 960px) {
  .editor__columns {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
