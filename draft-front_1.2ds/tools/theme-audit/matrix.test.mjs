import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import {
  ALL_PAGES,
  BUILTIN_THEME_MODES,
  CARD_TABLE_FACE_SELECTORS,
  CORE_PAGES,
  CORE_STATES,
  DEFAULT_CUSTOM_THEME_REF,
  DEFAULT_THEMES,
  MOCK_SESSION_KEYS,
  THEME_STORAGE_KEYS,
  VIEWPORTS,
  parseMockUserArg,
  parsePagesArg,
  parseThemesArg,
  parseViewportsArg,
  resolveMockUser,
} from './matrix.mjs';
import { classifyNavigation, parseArgs, splitChromeArgs } from './run.mjs';

const FRONTEND_ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

describe('матрица', () => {
  it('ядро: 12 страниц с уникальными именами и путями, CardTable внутри', () => {
    assert.equal(CORE_PAGES.length, 12);
    assert.equal(new Set(CORE_PAGES.map((page) => page.name)).size, 12);
    assert.equal(new Set(CORE_PAGES.map((page) => page.path)).size, 12);
    const cardTable = CORE_PAGES.find((page) => page.name === 'CardTable');
    assert.ok(cardTable);
    assert.equal(cardTable.path, '/cards/tables/1');
    assert.ok(CARD_TABLE_FACE_SELECTORS.length > 0);
    for (const page of CORE_PAGES) assert.match(page.path, /^\//);
  });

  it('расширение не дублирует ядро', () => {
    assert.equal(new Set(ALL_PAGES.map((page) => page.name)).size, ALL_PAGES.length);
    assert.equal(new Set(ALL_PAGES.map((page) => page.path)).size, ALL_PAGES.length);
  });

  it('Login и NotFound открываются гостем, Logs — пользователем 2', () => {
    const byName = (name) => ALL_PAGES.find((page) => page.name === name);
    assert.equal(resolveMockUser(byName('Login'), 1), 'guest');
    assert.equal(resolveMockUser(byName('NotFound'), 1), 'guest');
    assert.equal(resolveMockUser(byName('Logs'), 1), 2);
    assert.equal(resolveMockUser(byName('Home'), 2), 2);
    assert.equal(resolveMockUser(byName('Home'), 1), 1);
  });

  it('шесть тем по умолчанию: пять встроенных канона + тёмная кастомная', () => {
    assert.equal(DEFAULT_THEMES.length, 6);
    assert.deepEqual(DEFAULT_THEMES.slice(0, 5), Object.keys(BUILTIN_THEME_MODES));
    assert.equal(new Set(DEFAULT_THEMES).size, 6);
    assert.ok(DEFAULT_THEMES[5].startsWith('user-'));
  });

  it('два обязательных viewport-а', () => {
    assert.deepEqual(Object.keys(VIEWPORTS).sort(), ['desktop', 'mobile']);
    assert.deepEqual(VIEWPORTS.mobile, { width: 390, height: 844 });
  });

  it('состояния-диалоги ссылаются на страницы матрицы', () => {
    for (const state of CORE_STATES) {
      assert.ok(
        ALL_PAGES.some((page) => page.name === state.page),
        state.page,
      );
      assert.ok(state.buttonText.length > 0);
    }
  });
});

describe('парсеры списков', () => {
  it('--themes: дефолт, список, отказ на дубль и мусор', () => {
    assert.deepEqual(parseThemesArg(undefined), DEFAULT_THEMES);
    assert.deepEqual(parseThemesArg('fairy,orkhan'), ['fairy', 'orkhan']);
    assert.deepEqual(parseThemesArg('fairy, orkhan '), ['fairy', 'orkhan']);
    assert.throws(() => parseThemesArg('fairy,fairy'), /дважды/);
    assert.throws(() => parseThemesArg('Fairy'), /недопустимый ref/);
    assert.throws(() => parseThemesArg(''), /пустой список/);
  });

  it('--pages: core, all, имена, отказ на неизвестную и дубль', () => {
    assert.deepEqual(
      parsePagesArg(undefined).map((page) => page.name),
      CORE_PAGES.map((page) => page.name),
    );
    assert.deepEqual(parsePagesArg('core'), CORE_PAGES);
    assert.deepEqual(parsePagesArg('all'), ALL_PAGES);
    assert.deepEqual(
      parsePagesArg('Home,CardTable').map((page) => page.name),
      ['Home', 'CardTable'],
    );
    assert.throws(() => parsePagesArg('Home,Home'), /дважды/);
    assert.throws(() => parsePagesArg('NoSuchPage'), /неизвестная страница/);
  });

  it('--viewports и --mock-user', () => {
    assert.deepEqual(parseViewportsArg(undefined), ['desktop', 'mobile']);
    assert.deepEqual(parseViewportsArg('all'), ['desktop', 'mobile']);
    assert.deepEqual(parseViewportsArg('mobile'), ['mobile']);
    assert.throws(() => parseViewportsArg('tablet'), /неизвестный viewport/);
    assert.equal(parseMockUserArg(undefined), 1);
    assert.equal(parseMockUserArg('2'), 2);
    assert.equal(parseMockUserArg('guest'), 'guest');
    assert.throws(() => parseMockUserArg('0'), /--mock-user/);
  });
});

describe('внутренние ключи не разъехались с источниками', () => {
  it('ключи mock-сессии совпадают с Core/Auth/Mock/mockAuth.ts', () => {
    const source = readFileSync(join(FRONTEND_ROOT, 'src/modules/Core/Auth/Mock/mockAuth.ts'), 'utf8');
    assert.match(source, new RegExp(`SESSION_KEY = '${MOCK_SESSION_KEYS.userId}'`));
    assert.match(source, new RegExp(`GUEST_KEY = '${MOCK_SESSION_KEYS.guest}'`));
  });

  it('ключи кэша темы совпадают с THEME_STORAGE_KEYS.ts', () => {
    const source = readFileSync(
      join(FRONTEND_ROOT, 'src/modules/Core/UI/Constant/Theme/Storage/THEME_STORAGE_KEYS.ts'),
      'utf8',
    );
    assert.match(source, new RegExp(`scopePrefix: '${THEME_STORAGE_KEYS.scopePrefix}'`));
    assert.match(source, new RegExp(`lastActive: '${THEME_STORAGE_KEYS.lastActive}'`));
  });

  it('DEFAULT_CUSTOM_THEME_REF совпадает с тёмной фикстурой mockThemes.ts', () => {
    const source = readFileSync(join(FRONTEND_ROOT, 'src/modules/Core/UI/Mock/mockThemes.ts'), 'utf8');
    const match = source.match(/MOCK_DARK_THEME_REF = '([^']+)'/);
    assert.ok(match, 'MOCK_DARK_THEME_REF не найден в mockThemes.ts');
    assert.equal(match[1], DEFAULT_CUSTOM_THEME_REF);
  });
});

describe('CLI', () => {
  it('дефолты из окружения, аргументы сильнее', () => {
    const defaults = parseArgs([], {
      THEME_AUDIT_CHROME: '/opt/chrome',
      THEME_AUDIT_CHROME_ARGS: '--no-sandbox --disable-gpu',
      THEME_AUDIT_CARD_TABLE_PATH: '/cards/tables/7',
    });
    assert.equal(defaults.chrome, '/opt/chrome');
    assert.equal(defaults.chromeArgs, '--no-sandbox --disable-gpu');
    assert.equal(defaults.cardTablePath, '/cards/tables/7');
    assert.equal(defaults.settleMs, 300);
    const parsed = parseArgs(
      [
        '--chrome=/usr/bin/other',
        '--themes',
        'fairy',
        '--stress',
        '--settle-ms=50',
        '--pages=core',
        '--card-table-path',
        '/cards/tables/3',
      ],
      {},
    );
    assert.equal(parsed.chrome, '/usr/bin/other');
    assert.equal(parsed.themes, 'fairy');
    assert.equal(parsed.stress, true);
    assert.equal(parsed.settleMs, 50);
    assert.equal(parsed.pages, 'core');
    assert.equal(parsed.cardTablePath, '/cards/tables/3');
  });

  it('-h достижим', () => {
    assert.equal(parseArgs(['-h'], {}).help, true);
    assert.equal(parseArgs(['--help'], {}).help, true);
  });

  it('неизвестный аргумент и аргумент без значения бросают', () => {
    assert.throws(() => parseArgs(['--nope'], {}), /неизвестный аргумент/);
    assert.throws(() => parseArgs(['--themes'], {}), /требует значение/);
    assert.throws(() => parseArgs(['--settle-ms=abc'], {}), /--settle-ms/);
  });

  it('дополнительные аргументы Chrome: строки, кавычки, JSON', () => {
    assert.deepEqual(splitChromeArgs(''), []);
    assert.deepEqual(splitChromeArgs('  '), []);
    assert.deepEqual(splitChromeArgs('--no-sandbox --disable-dev-shm-usage'), [
      '--no-sandbox',
      '--disable-dev-shm-usage',
    ]);
    assert.deepEqual(splitChromeArgs('--foo="bar baz" --qux'), ['--foo=bar baz', '--qux']);
    assert.deepEqual(splitChromeArgs('["--no-sandbox","--window-size=800,600"]'), [
      '--no-sandbox',
      '--window-size=800,600',
    ]);
    assert.throws(() => splitChromeArgs('[1,2]'), /JSON/);
    assert.throws(() => splitChromeArgs('--foo="unterminated'), /кавычка/);
  });
});

describe('preflight навигации', () => {
  it('совпавший путь — ok', () => {
    assert.equal(classifyNavigation({ expectedPath: '/', actualPath: '/' }).kind, 'ok');
    assert.equal(
      classifyNavigation({ expectedPath: '/login', actualPath: '/login', isLoginExpected: true }).kind,
      'ok',
    );
  });

  it('редирект на /login для не-Login страницы — окружение с инструкцией mock', () => {
    const result = classifyNavigation({ expectedPath: '/', actualPath: '/login' });
    assert.equal(result.kind, 'login-redirect');
    assert.match(result.message, /VITE_API_MODE=mock/);
  });

  it('любой другой редирект (права, 404) — hard mismatch', () => {
    const result = classifyNavigation({ expectedPath: '/admin/logs', actualPath: '/404' });
    assert.equal(result.kind, 'mismatch');
    assert.match(result.message, /\/admin\/logs/);
    assert.match(result.message, /\/404/);
  });
});
