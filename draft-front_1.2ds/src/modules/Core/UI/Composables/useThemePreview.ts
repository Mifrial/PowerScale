import { computed } from 'vue';
import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';
import { useAppTheme } from '@/modules/Core/UI/Composables/useAppTheme';
import { themeCompiler } from '@/modules/Core/UI/Service/Instance/themeCompiler';

/**
 * Состояние предпросмотра темы для DEV-галереи: активная тема и её полная
 * палитра из 39 токенов (37 цветов плюс focus-ring/shadow-color из variables).
 */
export function useThemePreview() {
  const { activeRef, activeTheme, themes, applyTheme } = useAppTheme();

  const palette = computed<ThemePalette | null>(() => {
    const appTheme = activeTheme.value;
    if (!appTheme) {
      return null;
    }
    const compiled = themeCompiler.compile(appTheme.seeds);

    return {
      ...compiled.colors,
      'focus-ring': compiled.variables['focus-ring-color'],
      'shadow-color': compiled.variables['shadow-color'],
    };
  });

  return { activeRef, activeTheme, themes, applyTheme, palette };
}
