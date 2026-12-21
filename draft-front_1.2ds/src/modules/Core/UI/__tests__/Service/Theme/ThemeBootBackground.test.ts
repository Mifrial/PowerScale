import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { THEME_STORAGE_KEYS } from '@/modules/Core/UI/Constant/Theme/Storage/THEME_STORAGE_KEYS';

const PROJECT_ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../../../../../../..');
const INDEX_HTML = readFileSync(resolve(PROJECT_ROOT, 'index.html'), 'utf8');
const INLINE_SCRIPT = /<script>\s*([\s\S]*?)<\/script>/.exec(INDEX_HTML)?.[1] ?? '';
const GUEST_KEY = `${THEME_STORAGE_KEYS.scopePrefix}guest`;
const USER_KEY = `${THEME_STORAGE_KEYS.scopePrefix}user-12`;

const PLACEHOLDERS = {
  lastActiveKey: '__THEME_LAST_ACTIVE_KEY__',
  scopePrefix: '__THEME_SCOPE_PREFIX__',
  compilerVersion: '__THEME_COMPILER_VERSION__',
} as const;

/** Повторяет подстановку Vite-плагина: значения берутся из тех же TS-констант. */
function renderBootScript(): string {
  if (!INLINE_SCRIPT) throw new Error('index.html: не найден inline-скрипт раннего фона');

  const values: [string, string][] = [
    [PLACEHOLDERS.lastActiveKey, THEME_STORAGE_KEYS.lastActive],
    [PLACEHOLDERS.scopePrefix, THEME_STORAGE_KEYS.scopePrefix],
    [PLACEHOLDERS.compilerVersion, String(COMPILER_VERSION)],
  ];

  return values.reduce((script, [placeholder, value]) => script.split(placeholder).join(value), INLINE_SCRIPT);
}

function runBootScript(): void {
  new Function(renderBootScript())();
}

function writeEntry(key: string, background: string, compilerVersion: number = COMPILER_VERSION): void {
  localStorage.setItem(key, JSON.stringify({ compilerVersion, activeRef: 'gobus', background }));
}

function rootBackground(): string {
  return document.documentElement.style.backgroundColor;
}

describe('ранний фон темы в index.html', () => {
  beforeEach(() => {
    localStorage.clear();
    document.documentElement.removeAttribute('style');
  });

  afterEach(() => {
    localStorage.clear();
    document.documentElement.removeAttribute('style');
  });

  it('красит корень фоном записи последнего активного пользователя', () => {
    localStorage.setItem(THEME_STORAGE_KEYS.lastActive, 'user-12');
    writeEntry(USER_KEY, '#0b0f17');
    writeEntry(GUEST_KEY, '#fdf2f8');

    runBootScript();

    expect(rootBackground()).toBe('rgb(11, 15, 23)');
  });

  it('при мусоре в last-active берёт гостевую запись', () => {
    localStorage.setItem(THEME_STORAGE_KEYS.lastActive, 'user:12');
    writeEntry(GUEST_KEY, '#fdf2f8');

    runBootScript();

    expect(rootBackground()).toBe('rgb(253, 242, 248)');
  });

  it('не применяет фон при чужой версии компилятора', () => {
    writeEntry(GUEST_KEY, '#0b0f17', COMPILER_VERSION + 1);

    runBootScript();

    expect(rootBackground()).toBe('');
  });

  it('не применяет невалидный background', () => {
    writeEntry(GUEST_KEY, '#fff');

    runBootScript();

    expect(rootBackground()).toBe('');
  });

  it('не падает на битом JSON', () => {
    localStorage.setItem(GUEST_KEY, '{oops');

    expect(() => runBootScript()).not.toThrow();
    expect(rootBackground()).toBe('');
  });

  it('не применяет чужую область, если last-active указывает на пустую запись', () => {
    localStorage.setItem(THEME_STORAGE_KEYS.lastActive, 'user-99');
    writeEntry(GUEST_KEY, '#fdf2f8');

    runBootScript();

    expect(rootBackground()).toBe('');
  });

  it('разбирает только ключ записи, background и версию', () => {
    expect(INLINE_SCRIPT).not.toBe('');
    expect(INLINE_SCRIPT).not.toContain('activeRef');
    expect(INLINE_SCRIPT).not.toContain('seeds');
    expect(INLINE_SCRIPT).not.toContain('themes');
  });

  it('не дублирует значения хранилища в index.html', () => {
    expect(INDEX_HTML).not.toContain(THEME_STORAGE_KEYS.lastActive);
    expect(INDEX_HTML).not.toContain(THEME_STORAGE_KEYS.scopePrefix);
    expect(new Set(INDEX_HTML.match(/__THEME_[A-Z_]+__/g))).toEqual(new Set(Object.values(PLACEHOLDERS)));
  });
});
