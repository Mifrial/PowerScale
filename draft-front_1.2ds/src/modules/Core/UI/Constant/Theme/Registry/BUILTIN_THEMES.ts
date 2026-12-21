import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import { CURRENT_SEED_SCHEMA_VERSION } from '@/modules/Core/UI/Constant/Theme/Schema/CURRENT_SEED_SCHEMA_VERSION';

/**
 * Пять встроенных тем канона (`theme-system.md` §4.3) в порядке канона.
 */
export const BUILTIN_THEMES: readonly AppTheme[] = [
  {
    ref: 'fairy',
    title: 'Фейская',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'light',
      primary: '#bd1577',
      surface: '#fdf2f8',
      secondary: '#7b4bb7',
      tint: '#f9dcec',
    },
  },
  {
    ref: 'shasui',
    title: 'Шасуи',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'dark',
      primary: '#ff7ac8',
      surface: '#201320',
      secondary: '#b388ff',
      tint: '#120a11',
    },
  },
  {
    ref: 'ice-kingdom',
    title: 'Ледяное королевство',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'light',
      primary: '#1565a8',
      surface: '#f2f8fd',
      secondary: '#2a6f8f',
      tint: '#dcecf8',
    },
  },
  {
    ref: 'gobus',
    title: 'Гобус',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'light',
      primary: '#6f5119',
      surface: '#f3e8cd',
      secondary: '#4c6029',
      tint: '#e9d9b5',
    },
  },
  {
    ref: 'orkhan',
    title: 'Орхан',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'dark',
      primary: '#8ab4ff',
      surface: '#141a26',
      secondary: '#d9b36a',
      tint: '#0b0f17',
    },
  },
];
