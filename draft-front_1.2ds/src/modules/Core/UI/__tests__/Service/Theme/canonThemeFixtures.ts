import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/**
 * Пять встроенных тем канона (`theme-system.md` §4.3) в порядке канона:
 * единый seed-набор для тестов реестра и компилятора.
 */
export const CANON_THEME_FIXTURES: readonly { ref: string; seeds: ThemeSeeds }[] = [
  {
    ref: 'fairy',
    seeds: {
      schemaVersion: 1,
      mode: 'light',
      primary: '#bd1577',
      surface: '#fdf2f8',
      secondary: '#7b4bb7',
      tint: '#f9dcec',
    },
  },
  {
    ref: 'shasui',
    seeds: {
      schemaVersion: 1,
      mode: 'dark',
      primary: '#ff7ac8',
      surface: '#201320',
      secondary: '#b388ff',
      tint: '#120a11',
    },
  },
  {
    ref: 'ice-kingdom',
    seeds: {
      schemaVersion: 1,
      mode: 'light',
      primary: '#1565a8',
      surface: '#f2f8fd',
      secondary: '#2a6f8f',
      tint: '#dcecf8',
    },
  },
  {
    ref: 'gobus',
    seeds: {
      schemaVersion: 1,
      mode: 'light',
      primary: '#6f5119',
      surface: '#f3e8cd',
      secondary: '#4c6029',
      tint: '#e9d9b5',
    },
  },
  {
    ref: 'orkhan',
    seeds: {
      schemaVersion: 1,
      mode: 'dark',
      primary: '#8ab4ff',
      surface: '#141a26',
      secondary: '#d9b36a',
      tint: '#0b0f17',
    },
  },
];
