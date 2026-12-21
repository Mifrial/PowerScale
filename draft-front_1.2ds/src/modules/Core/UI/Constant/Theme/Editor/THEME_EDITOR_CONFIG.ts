import type { ThemeEditorConfig } from '@/modules/Core/UI/Dto/Theme/ThemeEditorConfig';

/** Стартовые настройки редактора темы; значения уточняются тестами. */
export const THEME_EDITOR_CONFIG: ThemeEditorConfig = {
  previewDebounceMs: 150,
  warnMarginText: 0.5,
  warnMarginLargeText: 0.3,
  adjustStep: 0.05,
  adjustMaxSteps: 12,
  lightModeMinLightness: 0.4,
  darkModeMaxLightness: 0.6,
};
