import { describe, expect, it } from 'vitest';
import { nextTick, ref } from 'vue';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { useThemeEditor } from '@/modules/Core/UI/Composables/useThemeEditor';

const MINIMAL: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };

function builtin(ref: string): AppTheme {
  const theme = BUILTIN_THEMES.find((item) => item.ref === ref);
  if (!theme) {
    throw new Error(`Нет встроенной темы «${ref}»`);
  }

  return theme;
}

function userTheme(id: number, title = `Тема ${id}`, seeds: ThemeSeeds = MINIMAL): UserTheme {
  return { id, ref: `user-${id}`, title, seeds, createdAt: 1, updatedAt: 1 };
}

function userAppTheme(theme: UserTheme): AppTheme {
  return { ref: theme.ref, title: theme.title, builtIn: false, seeds: theme.seeds };
}

function createEditor(
  overrides: Partial<Parameters<typeof useThemeEditor>[0]> = {},
): ReturnType<typeof useThemeEditor> {
  return useThemeEditor({
    isOpen: ref(true),
    mode: 'create',
    theme: null,
    sourceTheme: builtin('fairy'),
    themes: [],
    ...overrides,
  });
}

describe('useThemeEditor', () => {
  it('create сбрасывается к клону источника с пустым названием', () => {
    const editor = createEditor();

    expect(editor.title.value).toBe('');
    expect(editor.seeds.value).toEqual(builtin('fairy').seeds);
    expect(editor.isDirty.value).toBe(false);

    editor.seeds.value.primary = '#123456';
    expect(builtin('fairy').seeds.primary).not.toBe('#123456');
    expect(editor.isDirty.value).toBe(true);
  });

  it('edit берёт название и seed своей темы, а не активной', () => {
    const theme = userTheme(3, 'Моя тема', { ...MINIMAL, secondary: '#4c6029' });
    const editor = createEditor({ mode: 'edit', theme, sourceTheme: builtin('fairy') });

    expect(editor.title.value).toBe('Моя тема');
    expect(editor.seeds.value).toEqual(theme.seeds);
    expect(editor.isDirty.value).toBe(false);
  });

  it('сброс происходит при переходе isOpen в true', async () => {
    const isOpen = ref(false);
    const theme = ref<UserTheme | null>(null);
    const editor = createEditor({ isOpen, theme });
    expect(editor.title.value).toBe('');

    theme.value = userTheme(3, 'Позже');
    isOpen.value = true;
    await nextTick();

    expect(editor.title.value).toBe('Позже');
    expect(editor.seeds.value).toEqual(theme.value.seeds);
  });

  it('create-черновик не считается дублем темы-источника клона', () => {
    const source = userTheme(3, 'Источник', { ...MINIMAL, primary: '#6f5119', surface: '#f3e8cd' });
    const editor = createEditor({ sourceTheme: userAppTheme(source), themes: [source] });

    expect(editor.duplicateTheme.value).toBeNull();
  });

  it('источник клона исключается из дубля seed, но не из проверки названия', () => {
    const source = userTheme(3, 'Источник', { ...MINIMAL, primary: '#6f5119', surface: '#f3e8cd' });
    const editor = createEditor({ sourceTheme: userAppTheme(source), themes: [source] });

    expect(editor.duplicateTheme.value).toBeNull();

    editor.title.value = 'Источник';
    expect(editor.titleError.value).toBe('Тема с таким названием уже есть');
  });

  it('titleError: пусто, длиннее 255 и точный дубль', () => {
    const busy = userTheme(3, 'Занято');
    const editor = createEditor({ themes: [busy] });
    expect(editor.titleError.value).toBe('Введите название темы');

    editor.title.value = 'x'.repeat(256);
    expect(editor.titleError.value).toContain('255');

    editor.title.value = 'Занято';
    expect(editor.titleError.value).toBe('Тема с таким названием уже есть');
  });

  it('titleError не считает дублем саму редактируемую тему', () => {
    const theme = userTheme(3, 'Занято');
    const editor = createEditor({ mode: 'edit', theme, themes: [theme] });

    expect(editor.titleError.value).toBeNull();
  });

  it('titleWarning предупреждает о совпадении без учёта регистра', () => {
    const editor = createEditor({ themes: [userTheme(3, 'Моя тема')] });

    editor.title.value = 'моя ТЕМА';

    expect(editor.titleError.value).toBeNull();
    expect(editor.titleWarning.value).toContain('Моя тема');
  });

  it('duplicateTheme сравнивает канонический seed и исключает редактируемую тему', () => {
    const twin = userTheme(3, 'Дубль', { ...builtin('fairy').seeds, primary: '#BD1577' });
    const create = createEditor({ themes: [twin] });
    expect(create.duplicateTheme.value?.id).toBe(3);

    const edit = createEditor({ mode: 'edit', theme: twin, themes: [twin] });
    expect(edit.duplicateTheme.value).toBeNull();
  });

  it('canSave требует название, отсутствие ошибок, дублей и лимита', () => {
    const editor = createEditor();
    editor.title.value = 'Новая тема';
    expect(editor.canSave.value).toBe(true);

    editor.setSeeds({ schemaVersion: 1, mode: 'light', primary: '#ffffff', surface: '#fdfdfd' });
    expect(editor.errors.value.length).toBeGreaterThan(0);
    expect(editor.canSave.value).toBe(false);
  });

  it('canSave блокируется точным дублем seed', () => {
    const twin = userTheme(3, 'Дубль', builtin('fairy').seeds);
    const editor = createEditor({ themes: [twin] });
    editor.title.value = 'Новая тема';

    expect(editor.canSave.value).toBe(false);
  });

  it('canSave блокируется лимитом 20 тем в create-режиме', () => {
    const themes = Array.from({ length: 20 }, (_, index) => userTheme(index + 1));
    const editor = createEditor({ themes });
    editor.title.value = 'Двадцать первая';

    expect(editor.maxReached.value).toBe(true);
    expect(editor.canSave.value).toBe(false);
  });

  it('adjust применяет подбор, undoAdjust возвращает черновик', () => {
    const editor = createEditor();
    editor.title.value = 'Подстройка';
    editor.setSeeds({ schemaVersion: 1, mode: 'light', primary: '#b0b0b0', surface: '#fafafa' });
    const before = { ...editor.seeds.value };

    editor.adjust();

    expect(editor.adjustment.value).not.toBeNull();
    expect(editor.seeds.value).not.toEqual(before);
    expect(editor.errors.value).toHaveLength(0);
    expect(editor.canUndoAdjust.value).toBe(true);

    editor.undoAdjust();

    expect(editor.seeds.value).toEqual(before);
    expect(editor.adjustment.value).toBeNull();
    expect(editor.canUndoAdjust.value).toBe(false);
  });

  it('неудачная подстройка добавляет adjust-failed и не меняет seed', () => {
    const editor = createEditor();
    editor.setSeeds({ schemaVersion: 1, mode: 'light', primary: '#1565c0', surface: '#767676' });
    const before = { ...editor.seeds.value };

    editor.adjust();

    expect(editor.seeds.value).toEqual(before);
    expect(editor.issues.value.some((issue) => issue.code === 'adjust-failed')).toBe(true);
  });

  it('ручная правка сбрасывает adjust-failed', () => {
    const editor = createEditor();
    editor.setSeeds({ schemaVersion: 1, mode: 'light', primary: '#1565c0', surface: '#767676' });
    editor.adjust();
    expect(editor.issues.value.some((issue) => issue.code === 'adjust-failed')).toBe(true);

    editor.setField('primary', '#1565a8');

    expect(editor.issues.value.some((issue) => issue.code === 'adjust-failed')).toBe(false);
  });

  it('ручная правка сбрасывает список из → в и откат подстройки', () => {
    const editor = createEditor();
    editor.setSeeds({ schemaVersion: 1, mode: 'light', primary: '#b0b0b0', surface: '#fafafa' });
    editor.adjust();
    expect(editor.adjustment.value).not.toBeNull();
    expect(editor.canUndoAdjust.value).toBe(true);

    editor.setMode('dark');

    expect(editor.adjustment.value).toBeNull();
    expect(editor.canUndoAdjust.value).toBe(false);
  });

  it('patch не теряет опциональные поля и не считает регистр изменением', () => {
    const theme = userTheme(3, 'Тема', {
      schemaVersion: 1,
      mode: 'light',
      primary: '#BD1577',
      surface: '#FDF2F8',
      secondary: '#7B4BB7',
      tint: '#F9DCEC',
    });
    const editor = createEditor({ mode: 'edit', theme, themes: [theme] });
    expect(editor.patch.value).toEqual({});

    editor.setField('primary', '#1565a8');
    expect(editor.patch.value.seeds).toEqual({
      schemaVersion: 1,
      mode: 'light',
      primary: '#1565a8',
      surface: '#fdf2f8',
      secondary: '#7b4bb7',
      tint: '#f9dcec',
    });

    editor.title.value = 'Новое имя';
    expect(editor.patch.value.title).toBe('Новое имя');
  });

  it('авто-флаги следуют наличию опционального ключа', () => {
    const sourceTheme: AppTheme = { ...builtin('fairy'), seeds: MINIMAL };
    const editor = createEditor({ sourceTheme });
    expect(editor.isSecondaryAuto.value).toBe(true);
    expect(editor.isTintAuto.value).toBe(true);
    expect(editor.derivedSecondary.value).toMatch(/^#[0-9a-f]{6}$/);
    expect(editor.derivedTint.value).toMatch(/^#[0-9a-f]{6}$/);

    editor.setField('secondary', '#4c6029');
    editor.setField('tint', '#e9d9b5');
    expect(editor.isSecondaryAuto.value).toBe(false);
    expect(editor.isTintAuto.value).toBe(false);

    editor.setField('secondary', undefined);
    editor.setField('tint', undefined);
    expect(editor.isSecondaryAuto.value).toBe(true);
    expect(editor.isTintAuto.value).toBe(true);
    expect('secondary' in editor.seeds.value).toBe(false);
    expect('tint' in editor.seeds.value).toBe(false);
  });

  it('savePayload отдаёт санитизированный seed в нижнем регистре', () => {
    const editor = createEditor();
    editor.title.value = '  Новая  ';
    editor.setSeeds({
      schemaVersion: 1,
      mode: 'light',
      primary: '#BD1577',
      surface: '#FDF2F8',
    });

    expect(editor.savePayload.value).toEqual({
      title: 'Новая',
      seeds: { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' },
    });
  });
});
