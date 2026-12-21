#!/usr/bin/env node
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { fileURLToPath, pathToFileURL } from 'node:url';
import puppeteer from 'puppeteer-core';
import {
  BUILTIN_THEME_MODES,
  CARD_TABLE_FACE_SELECTORS,
  CORE_STATES,
  DEFAULT_BASE_URL,
  DEFAULT_CARD_TABLE_PATH,
  DEFAULT_CHROME,
  DEFAULT_OUT_ROOT,
  DEFAULT_SETTLE_MS,
  MOCK_SESSION_KEYS,
  STRESS_CYCLE_REFS,
  STRESS_THEME_SEEDS,
  THEME_STORAGE_KEYS,
  VIEWPORTS,
  parseMockUserArg,
  parsePagesArg,
  parseThemesArg,
  parseViewportsArg,
  resolveMockUser,
} from './matrix.mjs';
import {
  CHANGE_COST_LIMITS,
  checkChangeCost,
  checkCssSize,
  checkRelativeChangeCost,
  percentile,
  readBudgets,
  summarizeDurations,
} from './budget.mjs';
import {
  buildManifest,
  createRunDirectory,
  diffStatusEntries,
  filterStatusByPath,
  readCompilerVersion,
  readGitSha,
  readGitStatus,
  renderContactSheet,
  screenshotName,
  writeGitBaseline,
  writeJsonFile,
  writeManifest,
  writeTextFile,
} from './artifacts.mjs';
import {
  applyTheme,
  attachConsoleCollector,
  classifyCardTable,
  classifyThemeApplied,
  collectContrast,
  collectForcedColors,
  installMockSession,
  measureChangeSet,
  measureFirstApplications,
  measureThemeChange,
  openByText,
  readAppState,
  readCardTableColors,
  readCssFacts,
  readEarlyBackground,
  readThemeFacts,
  runFocusProbe,
  runOverflowProbe,
  seedThemeCache,
  sleep,
  waitForAppReady,
  waitForStablePath,
  waitForStableTheme,
  waitForThemeClass,
} from './probes.mjs';

const TOOL_ROOT = dirname(fileURLToPath(import.meta.url));
const FRONTEND_ROOT = resolve(TOOL_ROOT, '../..');
const CUSTOM_THEME_WAIT_MS = 3000;
const NAVIGATION_TIMEOUT_MS = 60000;

class EnvironmentError extends Error {}

function tokenizeChromeArgs(input) {
  const tokens = [];
  let current = '';
  let quote = null;
  let hasToken = false;
  for (let index = 0; index < input.length; index += 1) {
    const char = input[index];
    if (quote) {
      if (char === quote) {
        quote = null;
      } else if (char === '\\' && quote === '"' && index + 1 < input.length) {
        current += input[(index += 1)];
      } else {
        current += char;
      }
      continue;
    }
    if (char === '"' || char === "'") {
      quote = char;
      hasToken = true;
    } else if (/\s/.test(char)) {
      if (hasToken) {
        tokens.push(current);
        current = '';
        hasToken = false;
      }
    } else if (char === '\\' && index + 1 < input.length) {
      current += input[(index += 1)];
      hasToken = true;
    } else {
      current += char;
      hasToken = true;
    }
  }
  if (quote) throw new Error('аргументы Chrome: незакрытая кавычка');
  if (hasToken) tokens.push(current);

  return tokens;
}

/** Строка аргументов Chrome: обычная shell-строка с кавычками или JSON-массив строк. */
export function splitChromeArgs(value) {
  const trimmed = String(value ?? '').trim();
  if (trimmed === '') return [];
  if (trimmed.startsWith('[')) {
    const parsed = JSON.parse(trimmed);
    if (!Array.isArray(parsed) || parsed.some((item) => typeof item !== 'string')) {
      throw new Error('аргументы Chrome: JSON должен быть массивом строк');
    }

    return parsed;
  }

  return tokenizeChromeArgs(trimmed);
}

export function parseArgs(argv, env = process.env) {
  const options = {
    baseUrl: env.THEME_AUDIT_BASE_URL || DEFAULT_BASE_URL,
    chrome: env.THEME_AUDIT_CHROME || DEFAULT_CHROME,
    chromeArgs: env.THEME_AUDIT_CHROME_ARGS ?? '',
    cardTablePath: env.THEME_AUDIT_CARD_TABLE_PATH || DEFAULT_CARD_TABLE_PATH,
    themes: null,
    pages: null,
    viewports: null,
    out: null,
    mockUser: 1,
    cookieFile: null,
    headed: false,
    stress: false,
    states: false,
    skipScreenshots: false,
    settleMs: DEFAULT_SETTLE_MS,
    help: false,
  };
  for (let index = 0; index < argv.length; index += 1) {
    const raw = argv[index];
    if (raw === '-h') {
      options.help = true;
      continue;
    }
    if (!raw.startsWith('--')) throw new Error(`неизвестный аргумент: ${raw}`);
    const separator = raw.indexOf('=');
    const flag = separator < 0 ? raw : raw.slice(0, separator);
    const inline = separator < 0 ? undefined : raw.slice(separator + 1);
    const take = () => {
      if (inline !== undefined) return inline;
      const next = argv[index + 1];
      if (next === undefined) throw new Error(`${flag} требует значение`);
      index += 1;

      return next;
    };
    switch (flag) {
      case '--base-url':
        options.baseUrl = take();
        break;
      case '--chrome':
        options.chrome = take();
        break;
      case '--chrome-args':
        options.chromeArgs = take();
        break;
      case '--themes':
        options.themes = take();
        break;
      case '--pages':
        options.pages = take();
        break;
      case '--viewports':
        options.viewports = take();
        break;
      case '--out':
        options.out = take();
        break;
      case '--mock-user':
        options.mockUser = take();
        break;
      case '--cookie-file':
        options.cookieFile = take();
        break;
      case '--card-table-path':
        options.cardTablePath = take();
        break;
      case '--settle-ms':
        options.settleMs = Number(take());
        break;
      case '--headed':
        options.headed = true;
        break;
      case '--stress':
        options.stress = true;
        break;
      case '--states':
        options.states = true;
        break;
      case '--skip-screenshots':
        options.skipScreenshots = true;
        break;
      case '--help':
      case '-h':
        options.help = true;
        break;
      default:
        throw new Error(`неизвестный аргумент: ${flag}`);
    }
  }
  if (!Number.isFinite(options.settleMs) || options.settleMs < 0) {
    throw new Error('--settle-ms: ожидается неотрицательное число');
  }

  return options;
}

function write(line) {
  process.stdout.write(`${line}\n`);
}

function writeError(line) {
  process.stderr.write(`${line}\n`);
}

function printHelp() {
  write(
    [
      'theme-audit: матричный визуальный аудит тем PowerScale в Chrome через puppeteer-core.',
      '',
      'Использование: node tools/theme-audit/run.mjs [опции]',
      '  --base-url <url>      адрес dev-сервера (по умолчанию ' + DEFAULT_BASE_URL + ')',
      '  --chrome <path>       путь к Chrome (env THEME_AUDIT_CHROME, по умолчанию ' + DEFAULT_CHROME + ')',
      '  --chrome-args <args>  дополнительные аргументы Chrome как есть (env THEME_AUDIT_CHROME_ARGS)',
      '  --themes <refs>       список через запятую (по умолчанию 5 встроенных + user-2)',
      '  --pages core|all|...  набор страниц или имена через запятую',
      '  --viewports <list>    desktop,mobile (по умолчанию оба)',
      '  --out <dir>           точный каталог артефактов; без него ' + DEFAULT_OUT_ROOT + '/<timestamp>',
      '  --mock-user 1|2|guest дефолт контекста для страниц без явного mockUser',
      '  --cookie-file <file>  JSON CookieParam[] для real-режима',
      '  --card-table-path <path> путь стола (env THEME_AUDIT_CARD_TABLE_PATH, по умолчанию ' +
        DEFAULT_CARD_TABLE_PATH +
        ')',
      '  --headed              показать окно Chrome: ручной логин один раз, cookies переносятся в прогоны',
      '  --states              прогонять состояния-диалоги профиля',
      '  --stress              стресс 20 тем: CSS, first-apply и p95(27) против p95(7)',
      '  --skip-screenshots    без PNG (быстрее, manifest сохраняется)',
      '  --settle-ms <ms>      тихий период после стабильной темы (по умолчанию ' + DEFAULT_SETTLE_MS + ')',
      '  --help, -h            эта справка',
      '',
      'Инструмент не запускает dev-сервер. В mock-режиме сервер должен быть уже запущен с VITE_API_MODE=mock.',
      'Коды выхода: 0 — нет hard failures; 1 — есть; 2 — окружение (сервер, Chrome, mock-сессия).',
    ].join('\n'),
  );
}

async function assertServerReachable(baseUrl) {
  try {
    const response = await fetch(baseUrl, { signal: AbortSignal.timeout(5000) });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
  } catch (error) {
    throw new EnvironmentError(
      `dev-сервер недоступен: ${baseUrl} (${error.message}). Запустите его: cd draft-front_1.2ds && npm run dev`,
    );
  }
}

function gitRoot(start) {
  try {
    return execFileSync('git', ['rev-parse', '--show-toplevel'], { cwd: start, encoding: 'utf8' }).trim();
  } catch {
    return start;
  }
}

async function launchBrowser(options) {
  try {
    return await puppeteer.launch({
      executablePath: options.chrome,
      headless: !options.headed,
      args: splitChromeArgs(options.chromeArgs),
    });
  } catch (error) {
    throw new EnvironmentError(
      `Chrome не запускается (${options.chrome}): ${error.message}. Проверьте THEME_AUDIT_CHROME и THEME_AUDIT_CHROME_ARGS.`,
    );
  }
}

async function preparePage(browserContext, page, { mockUser, cookies = [] }) {
  await page.evaluateOnNewDocument(installMockSession, {
    userIdKey: MOCK_SESSION_KEYS.userId,
    guestKey: MOCK_SESSION_KEYS.guest,
    mockUser,
  });
  if (cookies.length > 0) await browserContext.setCookie(...cookies);
}

function readCookieFile(path) {
  const cookies = JSON.parse(readFileSync(path, 'utf8'));
  if (!Array.isArray(cookies)) throw new EnvironmentError('--cookie-file: ожидается JSON-массив CookieParam[]');

  return cookies;
}

async function waitForEnter({ timeoutMs }) {
  if (!process.stdin.isTTY) {
    write(`stdin не TTY: ждём ручной логин ${Math.round(timeoutMs / 1000)} с...`);
    await sleep(timeoutMs);

    return;
  }
  await new Promise((resolvePromise) => {
    const readline = createInterface({ input: process.stdin, output: process.stdout });
    readline.question('', () => {
      readline.close();
      resolvePromise();
    });
  });
}

/**
 * Headed-логин один раз: пользователь входит в общем контексте, cookies копируются
 * в каждый page-контекст. Без этого incognito-контексты не видят чужой логин.
 */
async function acquireHeadedSession(browser, options) {
  const context = await browser.createBrowserContext();
  const page = await context.newPage();
  try {
    await page.goto(options.baseUrl, { waitUntil: 'domcontentloaded', timeout: NAVIGATION_TIMEOUT_MS });
    write('headed: войдите в аккаунт в окне Chrome, затем нажмите Enter в терминале (ждём до 2 минут).');
    await waitForEnter({ timeoutMs: 120000 });

    return await context.cookies();
  } finally {
    await context.close();
  }
}

/**
 * Классификация фактического пути после загрузки: совпало, редирект на /login
 * (окружение: mock-сессия не подхватилась) или другая страница (hard fail).
 */
export function classifyNavigation({ expectedPath, actualPath, isLoginExpected = false }) {
  if (actualPath === expectedPath) return { kind: 'ok', message: null };
  if (actualPath === '/login' && !isLoginExpected) {
    return {
      kind: 'login-redirect',
      message:
        `preflight: приложение ушло на /login вместо ${expectedPath}. Это real-режим без сессии: ` +
        'перезапустите dev-сервер с VITE_API_MODE=mock или передайте --cookie-file/--headed.',
    };
  }

  return { kind: 'mismatch', message: `страница не та: ожидалась ${expectedPath}, открылась ${actualPath}` };
}

function baseRun(pageEntry, mockUser, viewport, themeRef) {
  return {
    page: pageEntry.name,
    path: pageEntry.path,
    mockUser,
    theme: themeRef,
    mode: BUILTIN_THEME_MODES[themeRef] ?? null,
    viewport,
    state: null,
    resolvedTheme: null,
    compilerVersion: null,
    gitSha: null,
    cssSize: null,
    cssThemes: null,
    cssBudget: null,
    changeMs: null,
    consoleErrors: [],
    contrast: null,
    focus: null,
    forcedColors: null,
    overflow: null,
    screenshot: null,
    hardFailures: [],
    warnings: [],
    skipped: null,
  };
}

async function auditPage(browser, pageEntry, context) {
  const { options, themes, viewports, defaultMockUser, meta } = context;
  const mockUser = resolveMockUser(pageEntry, defaultMockUser);
  const browserContext = await browser.createBrowserContext();
  const page = await browserContext.newPage();
  const consoleCollector = attachConsoleCollector(page);
  try {
    await page.setViewport(VIEWPORTS.desktop);
    await preparePage(browserContext, page, { mockUser, cookies: context.sessionCookies });
    const url = new URL(pageEntry.path, options.baseUrl).href;
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: NAVIGATION_TIMEOUT_MS });
    await waitForAppReady(page);
    const stable = await waitForStableTheme(page);
    // Путь проверяется после стабилизации темы и пути: guard с checkAuth успевает сделать redirect.
    await waitForStablePath(page);
    const state = await page.evaluate(readAppState);
    if (pageEntry.name === 'Login' && state.path !== '/login') {
      context.runs.push({
        ...baseRun(pageEntry, mockUser, 'desktop', null),
        skipped: `Login уже аутентифицирован: редирект на ${state.path}`,
      });

      return;
    }
    const navigation = classifyNavigation({
      expectedPath: pageEntry.path,
      actualPath: state.path,
      isLoginExpected: pageEntry.name === 'Login',
    });
    if (navigation.kind === 'login-redirect') {
      if (options.cookieFile || options.headed) {
        throw new EnvironmentError(`${navigation.message} Cookie/headed-сессия не подхватилась.`);
      }
      context.pageProbes.push({
        page: pageEntry.name,
        viewport: null,
        warnings: [`${pageEntry.name}: редирект на /login без cookie/headed; страница пропущена`],
        hardFailures: [],
      });

      return;
    }
    if (navigation.kind === 'mismatch') throw new Error(navigation.message);
    if (!stable.stable) {
      context.pageProbes.push({
        page: pageEntry.name,
        viewport: null,
        warnings: [`тема не стабилизировалась: последняя «${stable.theme}»`],
        hardFailures: [],
      });
    }
    let cardTableBaseline = null;
    if (pageEntry.name === 'CardTable') {
      const tableProbe = {
        page: pageEntry.name,
        viewport: null,
        initialTheme: state.theme,
        warnings: [],
        hardFailures: [],
      };
      if (state.theme !== 'orkhan') {
        tableProbe.hardFailures.push(
          `CardTable: стартовая тема «${state.theme}», ожидался встроенный дефолт orkhan (переопределения?)`,
        );
        context.pageProbes.push(tableProbe);

        return;
      }
      cardTableBaseline = await page.evaluate(readCardTableColors, { faceSelectors: CARD_TABLE_FACE_SELECTORS });
      tableProbe.rootExists = cardTableBaseline.rootExists;
      tableProbe.contentLength = cardTableBaseline.contentLength;
      tableProbe.faces = cardTableBaseline.faces.length;
      if (!cardTableBaseline.rootExists || cardTableBaseline.contentLength === 0) {
        tableProbe.hardFailures.push('CardTable: нет .card-table-page или его содержимое пусто');
        context.pageProbes.push(tableProbe);

        return;
      }
      context.pageProbes.push(tableProbe);
    }
    for (const customRef of themes.filter((ref) => !(ref in BUILTIN_THEME_MODES))) {
      await page
        .waitForFunction((ref) => window.__appTheme.list().includes(ref), { timeout: CUSTOM_THEME_WAIT_MS }, customRef)
        .catch(() => null);
    }
    for (const viewport of viewports) {
      await auditViewport(page, pageEntry, context, {
        mockUser,
        viewport,
        consoleCollector,
        meta,
        cardTableBaseline,
      });
    }
  } finally {
    await browserContext.close();
  }
}

async function auditViewport(
  page,
  pageEntry,
  context,
  { mockUser, viewport, consoleCollector, meta, cardTableBaseline },
) {
  const { options, themes, budgets } = context;
  await page.setViewport(VIEWPORTS[viewport]);
  await sleep(options.settleMs);
  const available = await page.evaluate(() => window.__appTheme.list());
  const firstTheme = themes.find((ref) => available.includes(ref));
  if (!firstTheme) {
    for (const themeRef of themes) {
      const run = baseRun(pageEntry, mockUser, viewport, themeRef);
      if (themeRef in BUILTIN_THEME_MODES) {
        run.hardFailures.push(`встроенная тема «${themeRef}» отсутствует в __appTheme.list()`);
      } else {
        run.skipped = `кастомная тема «${themeRef}» недоступна в контексте mockUser=${mockUser}`;
      }
      context.runs.push(run);
    }

    return;
  }
  await page.evaluate(applyTheme, firstTheme);
  await waitForThemeClass(page, firstTheme);
  await sleep(options.settleMs);

  const overflow = await runOverflowProbe(page, { viewport });
  const focus = await runFocusProbe(page);
  await page.evaluate(() => {
    if (document.activeElement instanceof HTMLElement) document.activeElement.blur();
    window.scrollTo(0, 0);
  });
  const forcedColors = await collectForcedColors(page);
  const pageErrors = consoleCollector.drain();
  context.pageProbes.push({
    page: pageEntry.name,
    viewport,
    overflow,
    focus,
    forcedColors,
    consoleErrors: consoleCollector.hard(pageErrors).map((entry) => `${entry.kind}: ${entry.text}`),
    warnings: [...focus.warnings, ...consoleCollector.warnings(pageErrors).map((entry) => entry.text)],
    hardFailures: [
      ...focus.hard,
      ...(overflow.hard ? [`горизонтальный overflow: ${overflow.scrollWidth} > ${overflow.innerWidth}`] : []),
      ...(forcedColors.supported && forcedColors.contrast.hardCount > 0
        ? [`forced-colors: контраст ниже 3:1 у ${forcedColors.contrast.hardCount} элементов`]
        : []),
      ...consoleCollector.hard(pageErrors).map((entry) => `${entry.kind}: ${entry.text}`),
    ],
  });

  let lastTheme = firstTheme;
  for (const themeRef of themes) {
    const run = baseRun(pageEntry, mockUser, viewport, themeRef);
    run.compilerVersion = meta.compilerVersion;
    run.gitSha = meta.gitSha;
    if (!available.includes(themeRef)) {
      if (themeRef in BUILTIN_THEME_MODES) {
        run.hardFailures.push(`встроенная тема «${themeRef}» отсутствует в __appTheme.list()`);
      } else {
        run.skipped = `кастомная тема «${themeRef}» недоступна в контексте mockUser=${mockUser}`;
      }
      context.runs.push(run);
      continue;
    }
    await page.evaluate(applyTheme, themeRef);
    await waitForThemeClass(page, themeRef);
    await sleep(options.settleMs);
    lastTheme = themeRef;
    const facts = await page.evaluate(readThemeFacts, themeRef);
    const applied = classifyThemeApplied({
      requested: themeRef,
      facts,
      expectedMode: BUILTIN_THEME_MODES[themeRef],
    });
    run.resolvedTheme = facts.current;
    run.mode = applied.mode ?? run.mode;
    if (cardTableBaseline) {
      const cardCurrent = await page.evaluate(readCardTableColors, { faceSelectors: CARD_TABLE_FACE_SELECTORS });
      run.cardTable = classifyCardTable(cardTableBaseline, cardCurrent);
      if (!run.cardTable.rootExists) run.hardFailures.push('CardTable: .card-table-page исчез после применения темы');
      if (run.cardTable.changedFaces > 0) {
        run.warnings.push(
          `CardTable: лица карт изменились с темой (${run.cardTable.changedFaces}) — задолженность стола`,
        );
      }
    }
    const contrast = await collectContrast(page);
    run.contrast = contrast;
    const css = await page.evaluate(readCssFacts);
    const cssCheck = checkCssSize({ cssSize: css.cssSize, themesCount: css.themeBlocks, budgets });
    run.cssSize = css.cssSize;
    run.cssThemes = css.themeBlocks;
    run.cssBudget = cssCheck.limit;

    const alternateRef = themes.find((ref) => ref !== themeRef && available.includes(ref));
    const change = alternateRef
      ? await measureThemeChange(page, themeRef, alternateRef)
      : { durations: [], failures: ['нет второй доступной темы для замера change()'] };
    const changeSummary = summarizeDurations(change.durations);
    const changeCheck = change.durations.length > 0 ? checkChangeCost(changeSummary) : { ok: true, problems: [] };
    run.changeMs = changeSummary;

    const drained = consoleCollector.drain();
    const consoleErrors = consoleCollector.hard(drained);
    run.consoleErrors = consoleErrors.map((entry) => `${entry.kind}: ${entry.text}`);
    if (!options.skipScreenshots) {
      run.screenshot = screenshotName({
        index: context.screenshotIndex + 1,
        page: pageEntry.name,
        theme: themeRef,
        viewport,
      });
      context.screenshotIndex += 1;
      await page.screenshot({ path: join(context.runDir, run.screenshot) });
    }
    run.hardFailures.push(
      ...applied.problems,
      ...(cssCheck.ok ? [] : [`CSS ${css.cssSize} > budget(${css.themeBlocks}) = ${cssCheck.limit}`]),
      ...changeCheck.problems,
      ...contrast.hard.map((item) => `контраст ${item.ratio}: «${item.sample}» (${item.classes})`),
      ...run.consoleErrors,
    );
    run.warnings.push(
      ...(contrast.warnings.length > 0 ? [`контраст в серой зоне: ${contrast.warningCount}`] : []),
      ...change.failures.map((failure) => `change(): ${failure}`),
      ...consoleCollector.warnings(drained).map((entry) => entry.text),
    );
    context.runs.push(run);
  }

  if (options.states) {
    await auditStates(page, pageEntry, context, { mockUser, viewport, lastTheme });
  }
}

async function auditStates(page, pageEntry, context, { mockUser, viewport, lastTheme }) {
  const { options } = context;
  for (const stateEntry of CORE_STATES.filter((item) => item.page === pageEntry.name)) {
    const run = baseRun(pageEntry, mockUser, viewport, lastTheme);
    run.state = stateEntry.state;
    const opened = await page.evaluate(openByText, stateEntry.buttonText);
    if (!opened.opened) {
      run.skipped = `кнопка «${stateEntry.buttonText}» недоступна`;
      context.runs.push(run);
      continue;
    }
    await sleep(500);
    const visible = await page.evaluate(() =>
      Boolean(document.querySelector('.v-overlay--active .v-overlay__content, .v-dialog--active')),
    );
    if (!visible) {
      run.skipped = 'диалог не открылся';
      context.runs.push(run);
      continue;
    }
    const contrast = await collectContrast(page);
    run.contrast = contrast;
    run.hardFailures.push(...contrast.hard.map((item) => `контраст ${item.ratio}: «${item.sample}» (${item.classes})`));
    if (!options.skipScreenshots) {
      run.screenshot = screenshotName({
        index: context.screenshotIndex + 1,
        page: pageEntry.name,
        theme: `${lastTheme}__${stateEntry.state}`,
        viewport,
      });
      context.screenshotIndex += 1;
      await page.screenshot({ path: join(context.runDir, run.screenshot) });
    }
    context.runs.push(run);
    await page.keyboard.press('Escape');
    await sleep(300);
  }
}

function buildFlashScenarios(compilerVersion) {
  const dark = { compilerVersion, activeRef: 'orkhan', background: '#0b0f17' };
  const light = { compilerVersion, activeRef: 'fairy', background: '#fdf2f8' };

  return [
    { id: 'valid-dark', entry: dark, expectedInline: 'rgb(11, 15, 23)' },
    { id: 'valid-light', entry: light, expectedInline: 'rgb(253, 242, 248)' },
    {
      id: 'stale-compiler-version',
      entry: { ...dark, compilerVersion: compilerVersion + 1 },
      expectedInline: '',
      expectMountedTheme: 'fairy',
    },
    { id: 'broken-json', raw: '{broken', expectedInline: '' },
    { id: 'invalid-background', entry: { ...dark, background: 'oops' }, expectedInline: '' },
  ];
}

async function runFlashChecks(browser, { options, compilerVersion, runDir }) {
  const results = [];
  for (const scenario of buildFlashScenarios(compilerVersion)) {
    const browserContext = await browser.createBrowserContext();
    const page = await browserContext.newPage();
    try {
      const errors = [];
      page.on('pageerror', (error) => errors.push(String(error)));
      page.on('console', (message) => {
        // Сетевой шум (favicon 404) не относится к старту темы; исключения и логи приложения остаются.
        if (message.type() === 'error' && !message.text().startsWith('Failed to load resource:')) {
          errors.push(message.text());
        }
      });
      await page.setViewport(VIEWPORTS.desktop);
      await page.evaluateOnNewDocument(seedThemeCache, {
        storageKeys: THEME_STORAGE_KEYS,
        entry: scenario.entry ?? null,
        raw: scenario.raw ?? null,
        scope: 'guest',
      });
      await page.goto(new URL('/login', options.baseUrl).href, {
        waitUntil: 'domcontentloaded',
        timeout: NAVIGATION_TIMEOUT_MS,
      });
      const early = await page.evaluate(readEarlyBackground);
      let mountedTheme = null;
      if (scenario.expectMountedTheme) {
        await waitForAppReady(page);
        const stable = await waitForStableTheme(page);
        mountedTheme = stable.theme;
      }
      const ok =
        early.inline === scenario.expectedInline &&
        (scenario.expectMountedTheme === undefined || mountedTheme === scenario.expectMountedTheme) &&
        errors.length === 0;
      let screenshot = null;
      if (!options.skipScreenshots) {
        screenshot = screenshotName({
          index: results.length + 1,
          page: 'Flash',
          theme: scenario.id,
          viewport: 'desktop',
        });
        await page.screenshot({ path: join(runDir, screenshot) });
      }
      results.push({
        scenario: scenario.id,
        expectedInline: scenario.expectedInline,
        actualInline: early.inline,
        expectedMountedTheme: scenario.expectMountedTheme ?? null,
        mountedTheme,
        errors,
        ok,
        screenshot,
      });
    } finally {
      await browserContext.close();
    }
  }

  return results;
}

function buildStressThemes() {
  return Array.from({ length: 20 }, (_unused, index) => ({
    ref: `user-${101 + index}`,
    title: `Стресс ${index + 1}`,
    seeds: structuredClone(STRESS_THEME_SEEDS[index % STRESS_THEME_SEEDS.length]),
  }));
}

async function runStress(browser, { options, budgets, compilerVersion }) {
  const browserContext = await browser.createBrowserContext();
  const page = await browserContext.newPage();
  try {
    await page.setViewport(VIEWPORTS.desktop);
    const themes = buildStressThemes();
    await page.evaluateOnNewDocument(seedThemeCache, {
      storageKeys: THEME_STORAGE_KEYS,
      raw: null,
      scope: 'guest',
      entry: {
        compilerVersion,
        activeRef: 'fairy',
        background: '#fdf2f8',
        themes: themes.map(({ ref, title, seeds }) => ({ ref, title, seeds })),
      },
    });
    await page.evaluateOnNewDocument(installMockSession, {
      userIdKey: MOCK_SESSION_KEYS.userId,
      guestKey: MOCK_SESSION_KEYS.guest,
      mockUser: 'guest',
    });
    await page.goto(new URL('/login', options.baseUrl).href, {
      waitUntil: 'domcontentloaded',
      timeout: NAVIGATION_TIMEOUT_MS,
    });
    await waitForAppReady(page);
    await waitForStableTheme(page);
    await sleep(options.settleMs);
    const before = await page.evaluate(readCssFacts);
    const baseChange = await measureChangeSet(page, STRESS_CYCLE_REFS);
    const p95Base = percentile(baseChange.durations, 0.95);
    const firstApplications = await measureFirstApplications(
      page,
      themes.map((theme) => theme.ref),
    );
    const after = await page.evaluate(readCssFacts);
    const stressChange = await measureChangeSet(page, STRESS_CYCLE_REFS);
    const p95Stress = percentile(stressChange.durations, 0.95);
    const budget7 = checkCssSize({ cssSize: before.cssSize, themesCount: before.themeBlocks, budgets });
    const budget27 = checkCssSize({ cssSize: after.cssSize, themesCount: after.themeBlocks, budgets });
    const changeCheck = checkChangeCost(summarizeDurations(stressChange.durations));
    const relative = checkRelativeChangeCost({ p95Base, p95Stress });
    const firstApply = summarizeDurations(firstApplications.durations);
    const firstApplyOk = firstApply.median === null || firstApply.median <= CHANGE_COST_LIMITS.firstApplyMedianMs;
    const hardFailures = [
      ...(before.themeBlocks === 7 ? [] : [`до применения ${before.themeBlocks} блоков, ожидалось 7`]),
      ...(after.themeBlocks === 27 ? [] : [`после применения ${after.themeBlocks} блоков, ожидалось 27`]),
      ...(budget7.ok ? [] : [`CSS ${before.cssSize} > budget(7) = ${budget7.limit}`]),
      ...(budget27.ok ? [] : [`CSS ${after.cssSize} > budget(27) = ${budget27.limit}`]),
      ...changeCheck.problems.map((problem) => `change(): ${problem}`),
      ...relative.problems,
      ...(firstApplyOk
        ? []
        : [`first-apply медиана ${firstApply.median?.toFixed(1)} мс > ${CHANGE_COST_LIMITS.firstApplyMedianMs}`]),
      ...baseChange.failures.map((failure) => `change() база: ${failure}`),
      ...stressChange.failures.map((failure) => `change() стресс: ${failure}`),
      ...firstApplications.failures.map((failure) => `first-apply ${failure.ref}: ${failure.reason}`),
    ];

    return {
      themes: themes.map((theme) => theme.ref),
      css: {
        before: { ...before, budget: budget7 },
        after: { ...after, budget: budget27 },
      },
      change: {
        base: { ...summarizeDurations(baseChange.durations), p95: p95Base },
        stress: { ...summarizeDurations(stressChange.durations), p95: p95Stress },
        relative,
        check: changeCheck,
      },
      firstApply: { ...firstApply, ok: firstApplyOk },
      hardFailures,
    };
  } finally {
    await browserContext.close();
  }
}

function printSummary(manifest) {
  const { summary } = manifest;
  const ms = (value) => (typeof value === 'number' ? `${value.toFixed(1)} мс` : '—');
  write(`theme-audit: ${manifest.runDirectory}`);
  write(`chrome: ${summary.chromeVersion ?? 'unknown'}`);
  write(
    `прогонов: ${summary.runs}, skipped: ${summary.skipped}, hard failures: ${summary.hardFailures} ` +
      `(прогоны ${summary.runHardFailures}, pageProbes ${summary.pageProbeHardFailures}, stress ${summary.stressHardFailures}, вспышка ${summary.flashFailures}), warnings: ${summary.warnings}`,
  );
  const css = Object.entries(summary.cssByThemes)
    .map(([count, size]) => `n=${count}: ${size}`)
    .join(', ');
  if (css) write(`CSS: ${css}`);
  if (summary.change) {
    write(
      `change(): n=7 медиана ${ms(summary.change.base.median)}, p95 ${ms(summary.change.base.p95)}; ` +
        `n=27 медиана ${ms(summary.change.stress.median)}, p95 ${ms(summary.change.stress.p95)}; ` +
        `отношение ${summary.change.ratio?.toFixed(2) ?? '—'}`,
    );
  }
  if (manifest.cardTableGit) {
    const { added, removed, baselineCount, currentCount } = manifest.cardTableGit;
    if (added.length > 0 || removed.length > 0) {
      write(
        `CardTable git-дельта к baseline: +${added.length} / -${removed.length} (${baselineCount} → ${currentCount})`,
      );
    }
  }
  for (const flash of manifest.flash) {
    write(
      `вспышка ${flash.scenario}: ${flash.ok ? 'ok' : `FAIL (ожидалось «${flash.expectedInline}», получено «${flash.actualInline}»)`}`,
    );
  }
}

async function run() {
  const options = parseArgs(process.argv.slice(2));
  if (options.help) {
    printHelp();

    return 0;
  }
  const pages = parsePagesArg(options.pages).map((page) =>
    page.name === 'CardTable' ? { ...page, path: options.cardTablePath } : page,
  );
  const themes = parseThemesArg(options.themes);
  const viewports = parseViewportsArg(options.viewports);
  const defaultMockUser = parseMockUserArg(options.mockUser);
  const budgets = readBudgets();
  if (!options.cookieFile && !options.headed) {
    write('внимание: без --cookie-file/--headed real-режим аудируется только по публичным страницам.');
  }
  if (!existsSync(options.chrome)) {
    writeError(`Chrome не найден: ${options.chrome}. Задайте THEME_AUDIT_CHROME или --chrome.`);

    return 2;
  }
  try {
    await assertServerReachable(options.baseUrl);
  } catch (error) {
    writeError(error.message);

    return 2;
  }
  const runDir = createRunDirectory(options.out ?? DEFAULT_OUT_ROOT, new Date(), { exact: Boolean(options.out) });
  const repositoryRoot = gitRoot(FRONTEND_ROOT);
  writeGitBaseline(runDir, repositoryRoot);
  const meta = {
    generatedAt: new Date().toISOString(),
    runDirectory: runDir,
    baseUrl: options.baseUrl,
    mode: 'auto (mock определяется по сессии)',
    chrome: options.chrome,
    chromeArgs: splitChromeArgs(options.chromeArgs),
    compilerVersion: readCompilerVersion(FRONTEND_ROOT),
    gitSha: readGitSha(repositoryRoot),
    pages: pages.map((page) => page.name),
    themes,
    viewports,
    settleMs: options.settleMs,
    stress: options.stress,
    states: options.states,
  };
  let browser;
  try {
    browser = await launchBrowser(options);
  } catch (error) {
    writeError(error.message);

    return 2;
  }
  meta.chromeVersion = await browser.version();
  let sessionCookies = [];
  try {
    if (options.cookieFile) sessionCookies = readCookieFile(options.cookieFile);
    if (options.headed) sessionCookies = await acquireHeadedSession(browser, options);
  } catch (error) {
    writeError(error.message);
    await browser.close();

    return 2;
  }
  const context = {
    options,
    themes,
    viewports,
    budgets,
    defaultMockUser,
    meta,
    runDir,
    sessionCookies,
    runs: [],
    pageProbes: [],
    screenshotIndex: 0,
  };
  let flash;
  let stress;
  try {
    for (const pageEntry of pages) {
      try {
        await auditPage(browser, pageEntry, context);
      } catch (error) {
        if (error instanceof EnvironmentError) throw error;
        context.runs.push({
          page: pageEntry.name,
          path: pageEntry.path,
          mockUser: resolveMockUser(pageEntry, defaultMockUser),
          theme: null,
          viewport: null,
          state: null,
          hardFailures: [error.message ?? String(error)],
          warnings: [],
          skipped: null,
        });
      }
    }
    flash = await runFlashChecks(browser, { options, compilerVersion: meta.compilerVersion, runDir });
    if (options.stress) stress = await runStress(browser, { options, budgets, compilerVersion: meta.compilerVersion });
  } catch (error) {
    if (error instanceof EnvironmentError) {
      writeError(`theme-audit: ${error.message}`);
      writeJsonFile(runDir, 'manifest.json', {
        preflightError: error.message,
        meta,
        runs: context.runs,
      });

      return 2;
    }
    throw error;
  } finally {
    await browser.close();
  }
  const cardTablePrefix = relative(repositoryRoot, join(FRONTEND_ROOT, 'src/modules/Cards/CardTable')).replaceAll(
    '\\',
    '/',
  );
  const cardTableGit = diffStatusEntries(
    filterStatusByPath(readFileSync(join(runDir, 'git-baseline.txt'), 'utf8'), cardTablePrefix),
    filterStatusByPath(readGitStatus(repositoryRoot), cardTablePrefix),
  );
  const manifest = buildManifest({
    meta,
    runs: context.runs,
    pageProbes: context.pageProbes,
    flash,
    stress,
    cardTableGit,
  });
  writeManifest(runDir, manifest);
  writeTextFile(
    runDir,
    'index.html',
    renderContactSheet({ runs: context.runs, title: `Theme audit ${meta.generatedAt}` }),
  );
  printSummary(manifest);
  const hasFailures = manifest.summary.hardFailures > 0;

  return hasFailures ? 1 : 0;
}

const isDirectRun = process.argv[1] !== undefined && import.meta.url === pathToFileURL(resolve(process.argv[1])).href;

if (isDirectRun) {
  run()
    .then((code) => {
      process.exitCode = code;
    })
    .catch((error) => {
      writeError(`theme-audit: ${error.message}`);
      process.exitCode = 2;
    });
}
