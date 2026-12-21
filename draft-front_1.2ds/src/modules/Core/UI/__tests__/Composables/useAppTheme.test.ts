import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import type { ThemeDefinition } from 'vuetify';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { ThemeStorage } from '@/modules/Core/UI/Service/Theme/ThemeStorage';
import { useAppTheme } from '@/modules/Core/UI/Composables/useAppTheme';

interface ThemePortHarness {
  port: ThemeApplyPort;
  changes: string[];
}

function createThemePort(initialName = 'fairy'): ThemePortHarness {
  const name = ref(initialName);
  const themes = ref<Record<string, ThemeDefinition>>({
    light: { dark: false, colors: { background: '#FAFAFA', surface: '#FFFFFF' } },
    fairy: { dark: false, colors: { background: '#ffd7f4', surface: '#fceef3' } },
  });
  const changes: string[] = [];
  const port: ThemeApplyPort = {
    name,
    themes,
    change: (themeName: string) => {
      changes.push(themeName);
      name.value = themeName;
    },
  };

  return { port, changes };
}

describe('useAppTheme', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  afterEach(() => {
    localStorage.clear();
    vi.restoreAllMocks();
  });

  it('отдаёт activeRef, activeTheme и список тем', () => {
    const { port } = createThemePort('fairy');
    const appTheme = useAppTheme(port);
    expect(appTheme.activeRef.value).toBe('fairy');
    expect(appTheme.activeTheme.value?.title).toBe('Фейская');
    expect(appTheme.themes.value.map((theme) => theme.ref)).toEqual([
      'fairy',
      'shasui',
      'ice-kingdom',
      'gobus',
      'orkhan',
      'ordinary',
    ]);
  });

  it('applyTheme меняет тему и сохраняет выбор', () => {
    const { port, changes } = createThemePort('fairy');
    const appTheme = useAppTheme(port);
    appTheme.applyTheme('gobus');
    expect(changes).toEqual(['gobus']);
    expect(appTheme.activeRef.value).toBe('gobus');
    expect(new ThemeStorage().read('guest')?.activeRef).toBe('gobus');
  });

  it('неизвестный ref нормализуется в fairy', () => {
    const { port, changes } = createThemePort('light');
    const appTheme = useAppTheme(port);
    appTheme.applyTheme('dark');
    expect(changes).toEqual(['fairy']);
    expect(appTheme.activeRef.value).toBe('fairy');
    expect(new ThemeStorage().read('guest')?.activeRef).toBe('fairy');
  });

  it('явный scope пишет выбор в пользовательскую запись, а не в guest', () => {
    const { port } = createThemePort('fairy');
    const appTheme = useAppTheme(port);
    appTheme.applyTheme('gobus', 'user-12');
    const storage = new ThemeStorage();
    expect(storage.read('user-12')?.activeRef).toBe('gobus');
    expect(storage.read('guest')).toBeNull();
    expect(storage.readLastActiveScope()).toBe('user-12');
  });

  it('без scope пишет в текущий last-active, а не всегда в guest', () => {
    new ThemeStorage().writeLastActiveScope('user-12');
    const { port } = createThemePort('fairy');
    const appTheme = useAppTheme(port);
    appTheme.applyTheme('gobus');
    const storage = new ThemeStorage();
    expect(storage.read('user-12')?.activeRef).toBe('gobus');
    expect(storage.read('guest')).toBeNull();
  });

  it('applyForRoute передаёт маршрут и pageState в менеджер', () => {
    const { port } = createThemePort('fairy');
    const appTheme = useAppTheme(port);
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');
    const pageState = { pageThemes: { Home: 'gobus' }, defaultThemeRef: 'shasui' };

    appTheme.applyForRoute('Home', pageState);

    expect(applyForRoute).toHaveBeenCalledWith(port, 'Home', pageState);
  });

  it('applyForRoute без pageState применяет тему из кэша', () => {
    new ThemeStorage().write('guest', {
      compilerVersion: COMPILER_VERSION,
      activeRef: 'fairy',
      background: '#fdf2f8',
      defaultThemeRef: 'gobus',
    });
    const { port, changes } = createThemePort('fairy');
    const appTheme = useAppTheme(port);

    appTheme.applyForRoute('Other');

    expect(changes).toEqual(['gobus']);
  });
});
