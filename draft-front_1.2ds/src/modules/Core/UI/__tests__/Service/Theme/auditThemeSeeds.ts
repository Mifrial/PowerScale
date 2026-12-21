import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/**
 * Двадцать seed-ов для аудита компилятора: минимальные и полные, светлые и тёмные,
 * около-крайние допустимые поверхности (`#fefefe`/`#0f0f0f`), насыщенные primary
 * по разным hue, низкая насыщенность и средний/высокий контраст.
 * Каждый seed обязан компилироваться и держать пороги канона.
 */
export const AUDIT_THEME_SEEDS: readonly ThemeSeeds[] = [
  // 1–2: минимальные (без secondary/tint), светлая и тёмная.
  { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' },
  { schemaVersion: 1, mode: 'dark', primary: '#ff7ac8', surface: '#201320' },
  // 3–4: полные (secondary + tint), светлая и тёмная.
  { schemaVersion: 1, mode: 'light', primary: '#1565a8', surface: '#f2f8fd', secondary: '#2a6f8f', tint: '#dcecf8' },
  { schemaVersion: 1, mode: 'dark', primary: '#8ab4ff', surface: '#141a26', secondary: '#d9b36a', tint: '#0b0f17' },
  // 5–6: около-крайние допустимые поверхности.
  { schemaVersion: 1, mode: 'light', primary: '#7a1f5c', surface: '#fefefe' },
  { schemaVersion: 1, mode: 'dark', primary: '#9fd0ff', surface: '#0f0f0f' },
  // 7–13: насыщенные primary по разным hue.
  { schemaVersion: 1, mode: 'light', primary: '#c62828', surface: '#fdf0f0' },
  { schemaVersion: 1, mode: 'light', primary: '#8a4504', surface: '#fdf6ec' },
  { schemaVersion: 1, mode: 'light', primary: '#2e7d32', surface: '#f0f8f0' },
  { schemaVersion: 1, mode: 'light', primary: '#00695c', surface: '#eef8f6' },
  { schemaVersion: 1, mode: 'light', primary: '#1565c0', surface: '#eef4fb' },
  { schemaVersion: 1, mode: 'light', primary: '#6a1b9a', surface: '#f6eefb' },
  { schemaVersion: 1, mode: 'light', primary: '#ad1457', surface: '#fdf0f6' },
  // 14–15: низкая насыщенность, светлая и тёмная.
  { schemaVersion: 1, mode: 'light', primary: '#6b6b5e', surface: '#f5f4ef' },
  { schemaVersion: 1, mode: 'dark', primary: '#b8b8aa', surface: '#1a1a17' },
  // 16–17: высокий и средний контраст.
  { schemaVersion: 1, mode: 'dark', primary: '#ffffff', surface: '#1a1a2e' },
  { schemaVersion: 1, mode: 'light', primary: '#6d5c45', surface: '#f7f3ec' },
  // 18: насыщенный жёлтый primary в тёмной теме.
  { schemaVersion: 1, mode: 'dark', primary: '#ffd54f', surface: '#1c1a14' },
  // 19: клон тёплой светлой пары (gobus) с secondary.
  { schemaVersion: 1, mode: 'light', primary: '#6f5119', surface: '#f3e8cd', secondary: '#4c6029' },
  // 20: холодная тёмная пара с tint и secondary.
  { schemaVersion: 1, mode: 'dark', primary: '#80cbc4', surface: '#10201f', secondary: '#ff8a65', tint: '#0a1514' },
];
