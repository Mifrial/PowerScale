import { describe, expect, it } from 'vitest';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import { RESERVED_THEME_REFS } from '@/modules/Core/UI/Constant/Theme/Registry/RESERVED_THEME_REFS';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import { ThemeRegistry } from '@/modules/Core/UI/Service/Theme/ThemeRegistry';
import { CANON_THEME_FIXTURES } from '@/modules/Core/UI/__tests__/Service/Theme/canonThemeFixtures';

function createTheme(ref: string, builtIn = false): AppTheme {
  return {
    ref,
    title: ref,
    builtIn,
    seeds: { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' },
  };
}

describe('ThemeRegistry', () => {
  it('содержит шесть встроенных тем канона, light отсутствует, глобальный дефолт — fairy', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    expect(registry.list().map((theme) => theme.ref)).toEqual(CANON_THEME_FIXTURES.map((fixture) => fixture.ref));
    expect(registry.list()).toHaveLength(6);
    expect(registry.has('fairy')).toBe(true);
    expect(registry.has('light')).toBe(false);
    expect(GLOBAL_DEFAULT_THEME_REF).toBe('fairy');
  });

  it('seed каждой встроенной темы равен канонической фикстуре', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    for (const fixture of CANON_THEME_FIXTURES) {
      expect(registry.get(fixture.ref)?.seeds).toEqual(fixture.seeds);
    }
  });

  it('регистрирует пользовательскую тему user-12', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    registry.register(createTheme('user-12'));
    expect(registry.get('user-12')?.title).toBe('user-12');
    expect(registry.has('user-12')).toBe(true);
  });

  it('дубликат ref — ошибка', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    registry.register(createTheme('user-12'));
    expect(() => registry.register(createTheme('user-12'))).toThrow(/уже зарегистрирована/);
    expect(() => registry.register(createTheme('fairy'))).toThrow(/уже зарегистрирована/);
  });

  it.each(['user:12', 'System', 'USER-12', '', 'user 12'])('отклоняет ref «%s»', (ref) => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    expect(() => registry.register(createTheme(ref))).toThrow(/формату/);
  });

  it.each(RESERVED_THEME_REFS)('резервирует «%s» для не-встроенных тем', (ref) => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    expect(() => registry.register(createTheme(ref))).toThrow(/зарезервирован/);
  });

  it('удаляет пользовательскую и запрещает удаление встроенной', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    registry.register(createTheme('user-12'));
    expect(registry.remove('user-12')).toBe(true);
    expect(registry.has('user-12')).toBe(false);
    expect(registry.remove('fairy')).toBe(false);
    expect(registry.has('fairy')).toBe(true);
  });

  it('list не даёт мутировать внутренний состав', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    const listed = registry.list() as AppTheme[];
    listed.pop();
    expect(registry.list()).toHaveLength(6);
  });

  describe('replaceUserThemes', () => {
    it('заменяет прежние пользовательские темы, встроенные остаются', () => {
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      registry.register(createTheme('user-1'));
      registry.register(createTheme('user-2'));

      registry.replaceUserThemes([createTheme('user-3')]);

      expect(registry.has('user-1')).toBe(false);
      expect(registry.has('user-2')).toBe(false);
      expect(registry.has('user-3')).toBe(true);
      expect(registry.list().filter((theme) => theme.builtIn)).toHaveLength(6);
    });

    it('идемпотентна при повторной замене и принимает пустой список', () => {
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      registry.replaceUserThemes([createTheme('user-3')]);
      registry.replaceUserThemes([createTheme('user-3')]);
      expect(
        registry
          .list()
          .filter((theme) => !theme.builtIn)
          .map((theme) => theme.ref),
      ).toEqual(['user-3']);

      registry.replaceUserThemes([]);
      expect(registry.list().filter((theme) => !theme.builtIn)).toEqual([]);
      expect(registry.has('fairy')).toBe(true);
    });

    it('дубликат в переданном списке — ошибка до изменения состава', () => {
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      registry.register(createTheme('user-1'));
      expect(() => registry.replaceUserThemes([createTheme('user-5'), createTheme('user-5')])).toThrow(/дважды/);
      expect(registry.has('user-1')).toBe(true);
    });

    it('встроенный или зарезервированный ref отклоняется до изменения состава', () => {
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      registry.register(createTheme('user-1'));
      expect(() => registry.replaceUserThemes([createTheme('fairy')])).toThrow();
      expect(() => registry.replaceUserThemes([createTheme('light')])).toThrow();
      expect(() => registry.replaceUserThemes([createTheme('user-6', true)])).toThrow(/встроенная/);
      expect(registry.has('user-1')).toBe(true);
    });
  });
});
