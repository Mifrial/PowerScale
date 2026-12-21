import { onUnmounted, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { useTheme } from 'vuetify';
import { THEME_EDITOR_CONFIG } from '@/modules/Core/UI/Constant/Theme/Editor/THEME_EDITOR_CONFIG';
import { THEME_PREVIEW_REF } from '@/modules/Core/UI/Constant/Theme/Registry/THEME_PREVIEW_REF';
import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { debounce } from '@/modules/Core/UI/Utils/debounce';

/**
 * Жизненный цикл предпросмотра черновика: debounce валидной компиляции,
 * регистрация `theme-preview` и полная очистка при закрытии и размонтировании.
 */
export function useThemeDraftPreview(
  isOpen: Ref<boolean>,
  compiled: Ref<CompiledTheme | null>,
  theme: ThemeApplyPort = useTheme(),
): { previewRef: string; hasPreview: Ref<boolean> } {
  const hasPreview = ref(false);
  const apply = debounce((draft: CompiledTheme) => {
    themeManager.applyPreview(theme, draft);
    hasPreview.value = true;
  }, THEME_EDITOR_CONFIG.previewDebounceMs);

  function clear(): void {
    apply.cancel();
    themeManager.clearPreview(theme);
    hasPreview.value = false;
  }

  watch(
    [isOpen, compiled],
    ([open, draft]) => {
      if (!open) {
        clear();

        return;
      }
      if (draft !== null) {
        apply(draft);
      }
    },
    { immediate: true },
  );

  onUnmounted(clear);

  return { previewRef: THEME_PREVIEW_REF, hasPreview };
}
