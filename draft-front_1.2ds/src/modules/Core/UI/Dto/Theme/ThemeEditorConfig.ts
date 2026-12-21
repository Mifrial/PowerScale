/** Настройки редактора темы: предпросмотр, допуски диагностики и шаг подстройки. */
export interface ThemeEditorConfig {
  previewDebounceMs: number;
  warnMarginText: number;
  warnMarginLargeText: number;
  adjustStep: number;
  adjustMaxSteps: number;
  lightModeMinLightness: number;
  darkModeMaxLightness: number;
}
