import { describe, expect, it } from 'vitest';
import type { ThemeResolutionSources } from '@/modules/Core/UI/Dto/Theme/ThemeResolutionSources';
import { ThemeResolver } from '@/modules/Core/UI/Service/Theme/ThemeResolver';

const resolver = new ThemeResolver();

const FULL_SOURCES: ThemeResolutionSources = {
  userPageThemes: { CardTable: 'ice-kingdom', Home: 'gobus' },
  userDefaultRef: 'shasui',
  builtInPageDefaults: { CardTable: 'orkhan', Dashboard: 'ice-kingdom' },
  globalDefaultRef: 'fairy',
};

describe('ThemeResolver', () => {
  it('уровень 1: явная тема страницы сильнее всех', () => {
    expect(resolver.resolve('CardTable', FULL_SOURCES)).toBe('ice-kingdom');
    expect(resolver.resolve('Home', FULL_SOURCES)).toBe('gobus');
  });

  it('уровень 2: тема пользователя по умолчанию сильнее встроенного дефолта страницы', () => {
    expect(resolver.resolve('Dashboard', FULL_SOURCES)).toBe('shasui');
  });

  it('уровень 3: встроенный дефолт страницы без пользовательского выбора', () => {
    expect(resolver.resolve('CardTable', { ...FULL_SOURCES, userDefaultRef: null, userPageThemes: {} })).toBe('orkhan');
  });

  it('уровень 4: глобальный дефолт для неизвестного маршрута', () => {
    expect(resolver.resolve('Unknown', { ...FULL_SOURCES, userDefaultRef: null })).toBe('fairy');
  });

  it('routeName === undefined пропускает уровни 1 и 3', () => {
    expect(resolver.resolve(undefined, FULL_SOURCES)).toBe('shasui');
    expect(resolver.resolve(undefined, { ...FULL_SOURCES, userDefaultRef: null })).toBe('fairy');
  });

  it('пустые карты дают глобальный дефолт', () => {
    expect(
      resolver.resolve('CardTable', {
        userPageThemes: {},
        userDefaultRef: null,
        builtInPageDefaults: {},
        globalDefaultRef: 'fairy',
      }),
    ).toBe('fairy');
  });

  it('пустые строки не считаются назначением', () => {
    expect(resolver.resolve('Home', { ...FULL_SOURCES, userPageThemes: { Home: '' } })).toBe('shasui');
  });
});
