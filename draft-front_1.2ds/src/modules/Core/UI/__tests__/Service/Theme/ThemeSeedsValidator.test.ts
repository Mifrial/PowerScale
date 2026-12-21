import { describe, expect, it } from 'vitest';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import { ThemeSeedsValidator } from '@/modules/Core/UI/Service/Theme/ThemeSeedsValidator';

const validator = new ThemeSeedsValidator();

const MINIMAL: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };

function errorOf(value: unknown): ThemeApiError {
  try {
    validator.validate(value);
  } catch (error) {
    if (error instanceof ThemeApiError) return error;
    throw error;
  }
  throw new Error('ожидалась ThemeApiError');
}

describe('ThemeSeedsValidator', () => {
  it('принимает минимальный seed и возвращает каноническую форму', () => {
    expect(validator.validate(MINIMAL)).toEqual(MINIMAL);
  });

  it('принимает опциональные ключи и hex в верхнем регистре', () => {
    const seeds = {
      schemaVersion: 1,
      mode: 'dark',
      primary: '#FF7AC8',
      surface: '#201320',
      secondary: '#B388FF',
      tint: '#120A11',
    };
    expect(validator.validate(seeds)).toEqual(seeds);
  });

  it.each([
    { name: 'не объект', value: null },
    { name: 'массив', value: [] },
    { name: 'строка', value: 'seed' },
    { name: 'лишний ключ', value: { ...MINIMAL, contrast: 4.5 } },
    { name: 'неизвестный mode', value: { ...MINIMAL, mode: 'system' } },
    { name: 'короткий hex', value: { ...MINIMAL, primary: '#fff' } },
    { name: 'имя цвета', value: { ...MINIMAL, primary: 'red' } },
    { name: 'число вместо цвета', value: { ...MINIMAL, surface: 123 } },
    { name: 'null в опциональном', value: { ...MINIMAL, secondary: null } },
    { name: 'чужая schemaVersion', value: { ...MINIMAL, schemaVersion: 2 } },
    { name: 'schemaVersion строкой', value: { ...MINIMAL, schemaVersion: '1' } },
    { name: 'нет primary', value: { schemaVersion: 1, mode: 'light', surface: '#fdf2f8' } },
    { name: 'нет surface', value: { schemaVersion: 1, mode: 'light', primary: '#bd1577' } },
  ])('отклоняет seed ($name)', ({ value }) => {
    expect(errorOf(value).code).toBe('THEME_INVALID');
  });
});
