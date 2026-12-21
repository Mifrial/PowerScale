import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/**
 * Шесть встроенных тем канона (`theme-system.md` §4.3) в порядке канона:
 * единый seed-набор для тестов реестра и компилятора.
 */
export const CANON_THEME_FIXTURES: readonly { ref: string; seeds: ThemeSeeds }[] = [
  {
    ref: 'fairy',
    seeds: {
      schemaVersion: 1,
      mode: 'light',
      primary: '#d60069',
      surface: '#fff7fb',
      secondary: '#9a46a0',
      tint: '#fdebf3',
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
      primary: '#1867c0',
      surface: '#f0f5fa',
      secondary: '#2a6f8f',
      tint: '#fbfdff',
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
  {
    ref: 'ordinary',
    seeds: {
      schemaVersion: 1,
      mode: 'light',
      primary: '#1867c0',
      surface: '#fafafa',
      secondary: '#2b6f9c',
      tint: '#fcfcfc',
    },
  },
];
