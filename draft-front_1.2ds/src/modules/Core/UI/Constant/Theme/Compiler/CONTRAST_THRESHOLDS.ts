import type { ContrastThresholds } from '@/modules/Core/UI/Dto/Theme/ContrastThresholds';

export const CONTRAST_THRESHOLDS: ContrastThresholds = {
  text: 4.5,
  largeText: 3,
  // border — мягкая структурная граница (декоративная), не интерактивный контур.
  border: 1.4,
  // border-strong и focus-ring — контуры интерактивных элементов, обязаны держать 3:1.
  borderStrong: 3,
  onSurface: 7,
  scrollbar: 1.5,
};
