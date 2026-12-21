import { describe, expect, it } from 'vitest';
import { createVuetify } from 'vuetify';
import THEME_AUDIT_BUDGETS from '@/modules/Core/UI/Constant/Theme/Audit/THEME_AUDIT_BUDGETS.json';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import { RESERVED_THEME_REFS } from '@/modules/Core/UI/Constant/Theme/Registry/RESERVED_THEME_REFS';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import { ThemeManager } from '@/modules/Core/UI/Service/Theme/ThemeManager';
import { ThemeRegistry } from '@/modules/Core/UI/Service/Theme/ThemeRegistry';
import { ThemeResolver } from '@/modules/Core/UI/Service/Theme/ThemeResolver';
import { ThemeStorage } from '@/modules/Core/UI/Service/Theme/ThemeStorage';
import { AUDIT_THEME_SEEDS } from '@/modules/Core/UI/__tests__/Service/Theme/auditThemeSeeds';

const colorMath = new ColorMathService();
const compiler = new ThemeCompiler(colorMath, THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS);
const USER_THEMES: readonly AppTheme[] = AUDIT_THEME_SEEDS.map((seeds, index) => ({
  ref: `user-${100 + index}`,
  title: `Аудит ${index + 1}`,
  builtIn: false,
  seeds,
}));
const BASE_REFS = ['light', 'dark'];

function seedsOf(ref: string): ThemeSeeds {
  const theme = BUILTIN_THEMES.find((item) => item.ref === ref);
  if (!theme) throw new Error(`Нет встроенной темы «${ref}»`);

  return theme.seeds;
}

function createManager(): ThemeManager {
  const manager = new ThemeManager(
    new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS),
    new ThemeStorage(),
    compiler,
    new ThemeResolver(),
  );
  manager.replaceUserThemes(USER_THEMES);

  return manager;
}

function createVuetifyFor(manager: ThemeManager): ReturnType<typeof createVuetify> {
  return createVuetify({
    theme: { defaultTheme: GLOBAL_DEFAULT_THEME_REF, themes: manager.getBuiltInDefinitions() },
  });
}

function cssOf(vuetify: ReturnType<typeof createVuetify>): string {
  return vuetify.theme.styles.value;
}

function blockRefs(css: string): string[] {
  return [...css.matchAll(/\.v-theme--([a-z0-9-]+) \{/g)].map((match) => match[1]);
}

function rootVariables(css: string): string {
  return [...css.matchAll(/:root \{([^}]*)\}/g)].map((match) => match[1]).join('\n');
}

function triplet(hex: string): string {
  const rgb = colorMath.parseHex(hex);

  return `${rgb.r},${rgb.g},${rgb.b}`;
}

function budget(themesCount: number): number {
  return THEME_AUDIT_BUDGETS.baseAllowance + THEME_AUDIT_BUDGETS.marginalPerTheme * themesCount;
}

describe('CSS-бюджет темы', () => {
  it('старт: 8 блоков, один :root, CSS в budget(8)', () => {
    const vuetify = createVuetifyFor(createManager());
    const css = cssOf(vuetify);
    expect(blockRefs(css)).toHaveLength(8);
    expect([...css.matchAll(/:root \{/g)]).toHaveLength(1);
    expect(css.length).toBeLessThanOrEqual(budget(8));
  });

  it('применение кастомной темы: n=9, бюджет и маргинальная стоимость', () => {
    const manager = createManager();
    const vuetify = createVuetifyFor(manager);
    const cssBase = cssOf(vuetify).length;
    manager.applyTheme(vuetify.theme, USER_THEMES[0].ref);
    const css9 = cssOf(vuetify).length;
    expect(blockRefs(cssOf(vuetify))).toHaveLength(9);
    expect(css9).toBeLessThanOrEqual(budget(9));
    expect(css9 - cssBase).toBeLessThanOrEqual(THEME_AUDIT_BUDGETS.marginalPerTheme);
  });

  it('предпросмотр редактора: n=10 проходит budget(10), а не 8-темный порог', () => {
    const manager = createManager();
    const vuetify = createVuetifyFor(manager);
    manager.applyTheme(vuetify.theme, USER_THEMES[0].ref);
    manager.applyPreview(vuetify.theme, compiler.compile(USER_THEMES[0].seeds));
    const css = cssOf(vuetify);
    expect(blockRefs(css)).toHaveLength(10);
    expect(css.length).toBeGreaterThan(budget(8));
    expect(css.length).toBeLessThanOrEqual(budget(10));
  });

  it('стресс: 28 тем в бюджете, по одному блоку на тему, маргинально ≤ 4600', () => {
    const manager = createManager();
    const vuetify = createVuetifyFor(manager);
    const cssBase = cssOf(vuetify).length;
    for (const theme of USER_THEMES) {
      manager.applyTheme(vuetify.theme, theme.ref);
    }
    const css = cssOf(vuetify);
    const refs = blockRefs(css);
    const expectedRefs = [
      ...BASE_REFS,
      ...BUILTIN_THEMES.map((theme) => theme.ref),
      ...USER_THEMES.map((theme) => theme.ref),
    ];
    expect(refs).toHaveLength(28);
    expect(new Set(refs).size).toBe(refs.length);
    for (const ref of expectedRefs) {
      expect(
        refs.filter((item) => item === ref),
        ref,
      ).toHaveLength(1);
    }
    expect(css.length).toBeLessThanOrEqual(budget(28));
    expect((css.length - cssBase) / USER_THEMES.length).toBeLessThanOrEqual(THEME_AUDIT_BUDGETS.marginalPerTheme);
  });

  it('повторное применение той же темы не растит CSS', () => {
    const manager = createManager();
    const vuetify = createVuetifyFor(manager);
    manager.applyTheme(vuetify.theme, 'gobus');
    const once = cssOf(vuetify);
    manager.applyTheme(vuetify.theme, 'gobus');
    expect(cssOf(vuetify)).toBe(once);
  });

  it('тема в реестре, но не применённая, не добавляет блока', () => {
    const vuetify = createVuetifyFor(createManager());
    const refs = blockRefs(cssOf(vuetify));
    expect(refs).toHaveLength(8);
    for (const theme of USER_THEMES) {
      expect(refs).not.toContain(theme.ref);
    }
  });

  it(':root содержит токены только активной темы', () => {
    const manager = createManager();
    const vuetify = createVuetifyFor(manager);
    manager.applyTheme(vuetify.theme, USER_THEMES[0].ref);
    const userPrimary = compiler.compile(USER_THEMES[0].seeds).colors.primary;
    expect(rootVariables(cssOf(vuetify))).toContain(`--v-theme-primary: ${triplet(userPrimary)};`);

    manager.applyTheme(vuetify.theme, 'gobus');
    const root = rootVariables(cssOf(vuetify));
    const active = compiler.compile(seedsOf('gobus'));
    for (const [token, value] of Object.entries(active.colors)) {
      expect(root, token).toContain(`--v-theme-${token}: ${triplet(value)};`);
    }
    expect(root.match(/--v-theme-primary:/g)).toHaveLength(1);
    expect(userPrimary).not.toBe(active.colors.primary);
    expect(root).not.toContain(`--v-theme-primary: ${triplet(userPrimary)};`);
  });
});
