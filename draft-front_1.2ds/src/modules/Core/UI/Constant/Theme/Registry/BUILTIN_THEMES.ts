import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import { CURRENT_SEED_SCHEMA_VERSION } from '@/modules/Core/UI/Constant/Theme/Schema/CURRENT_SEED_SCHEMA_VERSION';

/**
 * Шесть встроенных тем канона (`theme-system.md` §4.3) в порядке канона.
 */
export const BUILTIN_THEMES: readonly AppTheme[] = [
  {
    ref: 'fairy',
    title: 'Фейская',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'light',
      primary: '#d60069',
      surface: '#fff7fb',
      secondary: '#9a46a0',
      tint: '#fdebf3',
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
      primary: '#1867c0',
      surface: '#f0f5fa',
      secondary: '#2a6f8f',
      tint: '#fbfdff',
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
  {
    ref: 'ordinary',
    title: 'Обыденность',
    builtIn: true,
    seeds: {
      schemaVersion: CURRENT_SEED_SCHEMA_VERSION,
      mode: 'light',
      primary: '#1867c0',
      surface: '#fafafa',
      secondary: '#2b6f9c',
      tint: '#fcfcfc',
    },
  },
];
