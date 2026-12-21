import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import type { SemanticToken } from '@/modules/Core/UI/Enum/Theme/SemanticToken';

/**
 * Обязательные контрастные пары палитры (канон `theme-system.md` §4.3):
 * передний план, фон и минимальный порог WCAG. Единый источник для компилятора,
 * advisor-а редактора и тестов.
 */
export const CONTRAST_PAIRS: readonly (readonly [SemanticToken, SemanticToken, number])[] = [
  ['on-primary', 'primary', CONTRAST_THRESHOLDS.text],
  ['on-secondary', 'secondary', CONTRAST_THRESHOLDS.text],
  ['on-error', 'error', CONTRAST_THRESHOLDS.text],
  ['on-warning', 'warning', CONTRAST_THRESHOLDS.text],
  ['on-success', 'success', CONTRAST_THRESHOLDS.text],
  ['on-info', 'info', CONTRAST_THRESHOLDS.text],
  ['on-primary-container', 'primary-container', CONTRAST_THRESHOLDS.text],
  ['on-error-container', 'error-container', CONTRAST_THRESHOLDS.text],
  ['on-warning-container', 'warning-container', CONTRAST_THRESHOLDS.text],
  ['on-success-container', 'success-container', CONTRAST_THRESHOLDS.text],
  ['on-info-container', 'info-container', CONTRAST_THRESHOLDS.text],
  ['on-primary', 'primary-hover', CONTRAST_THRESHOLDS.text],
  ['on-surface', 'surface', CONTRAST_THRESHOLDS.onSurface],
  ['on-surface', 'background', CONTRAST_THRESHOLDS.onSurface],
  ['on-background', 'background', CONTRAST_THRESHOLDS.onSurface],
  ['on-surface', 'surface-raised', CONTRAST_THRESHOLDS.text],
  ['on-surface-variant', 'surface', CONTRAST_THRESHOLDS.text],
  ['on-surface-variant', 'surface-variant', CONTRAST_THRESHOLDS.text],
  ['primary', 'surface', CONTRAST_THRESHOLDS.text],
  ['primary', 'background', CONTRAST_THRESHOLDS.text],
  ['secondary', 'surface', CONTRAST_THRESHOLDS.text],
  ['secondary', 'background', CONTRAST_THRESHOLDS.text],
  ['error', 'surface', CONTRAST_THRESHOLDS.largeText],
  ['warning', 'surface', CONTRAST_THRESHOLDS.largeText],
  ['success', 'surface', CONTRAST_THRESHOLDS.largeText],
  ['info', 'surface', CONTRAST_THRESHOLDS.largeText],
  ['border', 'surface', CONTRAST_THRESHOLDS.border],
  ['border-strong', 'surface', CONTRAST_THRESHOLDS.borderStrong],
  ['focus-ring', 'background', CONTRAST_THRESHOLDS.borderStrong],
  ['on-surface-inverse', 'surface-inverse', CONTRAST_THRESHOLDS.text],
];
