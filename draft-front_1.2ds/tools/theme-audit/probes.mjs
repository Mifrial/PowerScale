import { compositeOver, contrastRatio, parseCssColor, relativeLuminance, roundContrast } from './contrast.mjs';

/**
 * Пробы аудита: в страницу передаются только самодостаточные функции (без импортов),
 * вся математика контраста и классификация остаются в Node и тестируются без браузера.
 */

export function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

// ---------------------------------------------------------------------------
// В странице (передаются в page.evaluate / evaluateOnNewDocument как есть)
// ---------------------------------------------------------------------------

export function installMockSession({ userIdKey, guestKey, mockUser }) {
  try {
    sessionStorage.removeItem(userIdKey);
    sessionStorage.removeItem(guestKey);
    if (mockUser === 'guest') sessionStorage.setItem(guestKey, '1');
    else sessionStorage.setItem(userIdKey, String(mockUser));
  } catch {
    /* хранилище недоступно: preflight сам сообщит о редиректе */
  }
}

export function seedThemeCache({ storageKeys, entry, raw, scope }) {
  try {
    localStorage.clear();
    localStorage.setItem(storageKeys.lastActive, scope);
    localStorage.setItem(`${storageKeys.scopePrefix}${scope}`, raw ?? JSON.stringify(entry));
  } catch {
    /* приватный режим: сценарий вспышки просто не получит кэша */
  }
}

export function readAppState() {
  const app = document.querySelector('.v-application');

  return {
    path: location.pathname,
    hasApp: Boolean(app),
    hasDevApi: Boolean(window.__appTheme),
    theme: window.__appTheme ? window.__appTheme.get() : null,
    listed: window.__appTheme ? window.__appTheme.list() : [],
    appClass: app ? app.className : '',
  };
}

export function applyTheme(ref) {
  window.__appTheme.set(ref);

  return window.__appTheme.get();
}

export function readThemeFacts(ref) {
  const app = document.querySelector('.v-application');
  const rootStyle = getComputedStyle(document.documentElement);
  const appStyle = app ? getComputedStyle(app) : null;

  return {
    ref,
    current: window.__appTheme.get(),
    listed: window.__appTheme.list(),
    appHasThemeClass: app ? app.classList.contains(`v-theme--${ref}`) : false,
    backgroundVar: rootStyle.getPropertyValue('--v-theme-background').trim(),
    backgroundCss: appStyle ? appStyle.backgroundColor : '',
  };
}

export function readCssFacts() {
  const sheet = document.getElementById('vuetify-theme-stylesheet');
  const css = sheet ? (sheet.textContent ?? '') : '';

  return {
    cssSize: css.length,
    themeBlocks: [...css.matchAll(/\.v-theme--[a-z0-9-]+ \{/g)].length,
  };
}

export function readEarlyBackground() {
  return { inline: document.documentElement.style.backgroundColor, readyState: document.readyState };
}

export function collectTextEntries() {
  const entries = [];
  let skipped = 0;
  const SKIPPED_TAGS = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'IFRAME', 'SVG', 'CANVAS']);
  for (const element of document.body.querySelectorAll('*')) {
    if (SKIPPED_TAGS.has(element.tagName)) continue;
    const text = [...element.childNodes]
      .filter((node) => node.nodeType === Node.TEXT_NODE)
      .map((node) => node.textContent.trim())
      .join(' ')
      .trim();
    if (text === '') continue;
    const rect = element.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) {
      skipped += 1;
      continue;
    }
    const style = getComputedStyle(element);
    if (style.visibility === 'hidden' || style.display === 'none') {
      skipped += 1;
      continue;
    }
    if (style.color === 'transparent' || /rgba\([^)]*,\s*0\)$/.test(style.color)) {
      skipped += 1;
      continue;
    }
    const classes = typeof element.className === 'string' ? element.className : '';
    const isEmphasis = /text-medium-emphasis/.test(classes);
    const isDisabled =
      element.matches(':disabled') ||
      Boolean(element.closest('[disabled], .v-btn--disabled, .v-input--disabled, [aria-disabled="true"]'));
    let background = null;
    let complex = false;
    for (let node = element; node; node = node.parentElement) {
      const nodeStyle = getComputedStyle(node);
      if (nodeStyle.backgroundImage !== 'none') {
        complex = true;
        break;
      }
      if (Number(nodeStyle.opacity) < 1) {
        const tolerated = node === element && (isEmphasis || isDisabled);
        if (!tolerated) {
          complex = true;
          break;
        }
      }
      const color = nodeStyle.backgroundColor;
      const match = /^rgba?\(([^)]+)\)$/.exec(color);
      if (!match) continue;
      const parts = match[1].split(',').map((part) => Number(part.trim()));
      const alpha = parts.length > 3 ? parts[3] : 1;
      if (alpha <= 0) continue;
      // Полупрозрачный слой пропускаем: план требует ближайший непрозрачный предок.
      if (alpha < 1) continue;
      background = color;
      break;
    }
    if (complex || background === null) {
      skipped += 1;
      continue;
    }
    const weight = Number(style.fontWeight);
    entries.push({
      color: style.color,
      background,
      fontSize: Number.parseFloat(style.fontSize),
      fontWeight: Number.isFinite(weight) ? weight : style.fontWeight === 'bold' ? 700 : 400,
      classes,
      emphasis: isEmphasis,
      disabled: isDisabled,
      sample: text.slice(0, 60),
    });
  }

  return { entries, skipped };
}

export function collectInteractiveFacts() {
  const elements = document.querySelectorAll(
    'button, [role="button"], a[href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
  );
  const facts = [];
  for (const element of elements) {
    const style = getComputedStyle(element);
    const rect = element.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0 || style.visibility === 'hidden' || style.display === 'none') continue;
    const borderWidth = Number.parseFloat(style.borderTopWidth) || 0;
    facts.push({
      tag: element.tagName.toLowerCase(),
      classes: typeof element.className === 'string' ? element.className : '',
      text: (element.textContent || element.getAttribute('aria-label') || '').trim().slice(0, 40),
      hasBorder: style.borderTopStyle !== 'none' && borderWidth > 0,
      outlineStyle: style.outlineStyle,
    });
  }

  return facts;
}

export function readCardTableColors({ faceSelectors }) {
  const describe = (element) => {
    const style = getComputedStyle(element);

    return {
      tag: element.tagName.toLowerCase(),
      classes: typeof element.className === 'string' ? element.className.slice(0, 120) : '',
      background: style.backgroundColor,
      color: style.color,
      border: style.borderTopColor,
    };
  };
  const root = document.querySelector('.card-table-page');
  if (!root) return { rootExists: false, contentLength: 0, root: null, faces: [] };
  const faces = [];
  for (const selector of faceSelectors) {
    for (const element of root.querySelectorAll(selector)) {
      if (faces.length >= 12) break;
      faces.push({ selector, ...describe(element) });
    }
    if (faces.length >= 12) break;
  }

  return { rootExists: true, contentLength: root.textContent.trim().length, root: describe(root), faces };
}

export function readOverflow() {
  const width = window.innerWidth;
  const offenders = [];
  for (const element of document.body.querySelectorAll('*')) {
    const rect = element.getBoundingClientRect();
    if (rect.width > 0 && rect.right > width + 1) {
      offenders.push({
        tag: element.tagName.toLowerCase(),
        classes: typeof element.className === 'string' ? element.className.slice(0, 120) : '',
        right: Math.round(rect.right),
      });
      if (offenders.length >= 20) break;
    }
  }

  return { scrollWidth: document.documentElement.scrollWidth, innerWidth: width, offenders };
}

export function readFocusState() {
  const element = document.activeElement;
  if (!element || element === document.body) return { tag: 'body', id: '', classes: '', text: '', visible: true };
  const style = getComputedStyle(element);
  const rect = element.getBoundingClientRect();
  const wrapper = element.closest(
    '.v-field, .v-btn, .v-selection-control, .v-input, .v-list-item, .v-tab, .v-chip, .v-slider, .v-switch, .v-checkbox-btn, .v-expansion-panel-title',
  );
  const wrapperRect = wrapper ? wrapper.getBoundingClientRect() : null;
  const hasOwnBox = rect.width > 0 && rect.height > 0;
  const hasWrapperBox = wrapperRect ? wrapperRect.width > 0 && wrapperRect.height > 0 : false;
  const focusVisibleClass =
    '.v-field--focused, .v-btn--focus-visible, .v-input--focused, .v-selection-control--focused, .v-list-item--focus-visible, .v-tab--focus-visible, [class*="focus-visible"]';
  const wrapperFocused = wrapper
    ? wrapper.matches(focusVisibleClass) || element.matches(focusVisibleClass)
    : element.matches(focusVisibleClass);

  return {
    tag: element.tagName.toLowerCase(),
    id: element.id ?? '',
    classes: typeof element.className === 'string' ? element.className.slice(0, 120) : '',
    text: (element.textContent || element.getAttribute('aria-label') || '').trim().slice(0, 40),
    visible:
      style.visibility !== 'hidden' &&
      style.display !== 'none' &&
      (hasOwnBox || hasWrapperBox) &&
      (Number(style.opacity) > 0 || hasWrapperBox),
    indicator: {
      outline: style.outlineStyle !== 'none' && (Number.parseFloat(style.outlineWidth) || 0) > 0,
      shadow: style.boxShadow !== 'none',
      border: style.borderStyle !== 'none' && (Number.parseFloat(style.borderWidth) || 0) > 0,
      wrapperFocused,
    },
    background: style.backgroundColor,
  };
}

export function startThemeChange(ref) {
  const element = document.getElementById('vuetify-theme-stylesheet');
  if (!element) return Promise.resolve({ ok: false, reason: 'no-stylesheet' });

  return new Promise((resolve) => {
    let settled = false;
    let timer = null;
    const finish = (result) => {
      if (settled) return;
      settled = true;
      observer.disconnect();
      if (timer !== null) clearTimeout(timer);
      resolve(result);
    };
    const observer = new MutationObserver(() => finish({ ok: true, duration: performance.now() - started }));
    observer.observe(element, { childList: true, subtree: true, characterData: true });
    const started = performance.now();
    window.__appTheme.set(ref);
    timer = setTimeout(() => finish({ ok: false, reason: 'timeout' }), 2000);
  });
}

export function openByText(text) {
  const candidates = [...document.querySelectorAll('button, [role="button"], a')];
  const target = candidates.find((element) => (element.textContent || '').replace(/\s+/g, ' ').trim().includes(text));
  if (!target) return { opened: false };
  target.click();

  return { opened: true };
}

// ---------------------------------------------------------------------------
// В Node (оркестрация и классификация)
// ---------------------------------------------------------------------------

export async function waitForAppReady(page, { timeoutMs = 30000 } = {}) {
  await page.waitForFunction(() => Boolean(window.__appTheme) && Boolean(document.querySelector('.v-application')), {
    timeout: timeoutMs,
  });
}

export async function waitForStableTheme(page, { intervalMs = 100, attempts = 20 } = {}) {
  let previous = null;
  let equalStreak = 0;
  let current = null;
  for (let attempt = 0; attempt < attempts; attempt += 1) {
    current = await page.evaluate(() => (window.__appTheme ? window.__appTheme.get() : null));
    if (current !== null && current === previous) {
      equalStreak += 1;
      if (equalStreak >= 2) return { stable: true, theme: current };
    } else {
      equalStreak = 0;
    }
    previous = current;
    await sleep(intervalMs);
  }

  return { stable: false, theme: current };
}

/** Ждёт, пока location.pathname перестанет меняться: guard может редиректить после первой отрисовки. */
export async function waitForStablePath(page, { intervalMs = 100, attempts = 10 } = {}) {
  let previous = null;
  for (let attempt = 0; attempt < attempts; attempt += 1) {
    const current = await page.evaluate(() => location.pathname);
    if (current === previous) return current;
    previous = current;
    await sleep(intervalMs);
  }

  return previous;
}

export async function waitForThemeClass(page, ref, { timeoutMs = 10000 } = {}) {
  await page.waitForFunction(
    (themeRef) => {
      const app = document.querySelector('.v-application');

      return Boolean(app) && app.classList.contains(`v-theme--${themeRef}`) && window.__appTheme.get() === themeRef;
    },
    { timeout: timeoutMs },
    ref,
  );
}

export function attachConsoleCollector(page) {
  const entries = [];
  page.on('console', (message) => {
    const text = message.text();
    if (/theme/i.test(text) && /not found/i.test(text)) entries.push({ kind: 'theme-error', text });
    else if (message.type() === 'error') entries.push({ kind: 'error', text });
    else if (message.type() === 'warning') entries.push({ kind: 'warning', text });
  });
  page.on('pageerror', (error) => entries.push({ kind: 'pageerror', text: String(error) }));

  return {
    drain() {
      return entries.splice(0, entries.length);
    },
    hard(drained) {
      return drained.filter(
        (entry) => entry.kind === 'error' || entry.kind === 'pageerror' || entry.kind === 'theme-error',
      );
    },
    warnings(drained) {
      return drained.filter((entry) => entry.kind === 'warning');
    },
  };
}

export function classifyThemeApplied({ requested, facts, expectedMode }) {
  const problems = [];
  if (!facts.listed.includes(requested)) problems.push(`тема «${requested}» исчезла из __appTheme.list()`);
  if (facts.current !== requested) problems.push(`__appTheme.get() = «${facts.current}», ожидалась «${requested}»`);
  if (!facts.appHasThemeClass) problems.push(`у .v-application нет класса v-theme--${requested}`);
  if (facts.backgroundVar === '') problems.push('--v-theme-background пуст');
  let mode = null;
  let modeMatches = null;
  const color = parseCssColorSafe(facts.backgroundCss);
  if (color) {
    mode = relativeLuminance(color) > 0.5 ? 'light' : 'dark';
    if (expectedMode) modeMatches = mode === expectedMode;
  } else {
    problems.push(`фон не разобран: «${facts.backgroundCss}»`);
  }
  if (modeMatches === false) problems.push(`фон соответствует «${mode}», а тема заявлена «${expectedMode}»`);

  return { ok: problems.length === 0, problems, mode, modeMatches };
}

/**
 * Сравнение цветов корня стола и лиц карт до/после темы. Хром стола обязан следовать
 * теме; изменение лиц карт — задолженность стола (отчёт), не hard fail шага.
 */
export function classifyCardTable(before, after) {
  const changedFaces = after.faces.filter(
    (face, index) => JSON.stringify(face) !== JSON.stringify(before.faces[index] ?? null),
  ).length;

  return {
    rootExists: after.rootExists,
    contentLength: after.contentLength,
    rootChanged: JSON.stringify(before.root) !== JSON.stringify(after.root),
    faces: after.faces.length,
    changedFaces,
  };
}

function parseCssColorSafe(value) {
  try {
    return parseCssColor(value);
  } catch {
    return null;
  }
}

/**
 * Классификация собранных из DOM текстовых пар: hard < 3:1 для любого текста,
 * warning 3–4.5 для обычного, medium-emphasis/disabled — только в отчёт.
 */
export function classifyContrastEntries(entries, { textLimit = 4.5 } = {}) {
  const hard = [];
  const warnings = [];
  const report = [];
  let checked = 0;
  for (const entry of entries) {
    const background = parseCssColorSafe(entry.background);
    let foreground = parseCssColorSafe(entry.color);
    if (!background || !foreground) continue;
    if (foreground.a < 1) foreground = compositeOver(foreground, background);
    const ratio = roundContrast(contrastRatio(foreground, background));
    const large = entry.fontSize >= 24 || (entry.fontSize >= 18.66 && entry.fontWeight >= 700);
    const record = { ratio, sample: entry.sample, classes: entry.classes, large, fontSize: entry.fontSize };
    checked += 1;
    if (entry.emphasis || entry.disabled) {
      report.push(record);
      continue;
    }
    if (ratio < 3) hard.push(record);
    else if (ratio < (large ? 3 : textLimit)) warnings.push(record);
  }

  return {
    checked,
    hard: hard.slice(0, 20),
    warnings: warnings.slice(0, 20),
    report: report.slice(0, 20),
    hardCount: hard.length,
    warningCount: warnings.length,
    reportCount: report.length,
  };
}

export async function collectContrast(page) {
  const raw = await page.evaluate(collectTextEntries);

  return { skipped: raw.skipped, ...classifyContrastEntries(raw.entries) };
}

export async function collectForcedColors(page) {
  try {
    await page.emulateMediaFeatures([{ name: 'forced-colors', value: 'active' }]);
  } catch (error) {
    return { supported: false, reason: String(error) };
  }
  try {
    const emulated = await page.evaluate(() => window.matchMedia('(forced-colors: active)').matches);
    if (!emulated) return { supported: false, reason: 'эмуляция проигнорирована: matchMedia(forced-colors) = false' };
    const raw = await page.evaluate(collectTextEntries);
    const interactive = await page.evaluate(collectInteractiveFacts);
    const contrast = classifyContrastEntries(raw.entries, { textLimit: 3 });
    const withoutBorder = interactive.filter((item) => !item.hasBorder);

    return {
      supported: true,
      skipped: raw.skipped,
      contrast: { checked: contrast.checked, hard: contrast.hard, hardCount: contrast.hardCount },
      interactive: interactive.length,
      withoutBorder: withoutBorder.slice(0, 20),
      withoutBorderCount: withoutBorder.length,
    };
  } finally {
    await page.emulateMediaFeatures([]).catch(() => null);
  }
}

export async function runOverflowProbe(page, { viewport }) {
  const facts = await page.evaluate(readOverflow);
  const hard = viewport === 'mobile' && facts.scrollWidth > facts.innerWidth + 1;

  return { ...facts, hard };
}

export async function runFocusProbe(page, { steps = 25 } = {}) {
  const states = [];
  let hiddenFocus = 0;
  const seen = new Map();
  let shortCycle = null;
  for (let index = 0; index < steps; index += 1) {
    await page.keyboard.press('Tab');
    const state = await page.evaluate(readFocusState);
    const identity = `${state.tag}|${state.id}|${state.classes}|${state.text}`;
    if (state.tag !== 'body') {
      if (seen.has(identity) && shortCycle === null) shortCycle = { at: index, firstSeen: seen.get(identity) };
      else if (!seen.has(identity)) seen.set(identity, index);
    }
    if (!state.visible && state.tag !== 'body') hiddenFocus += 1;
    states.push({
      ...state,
      noIndicator:
        state.tag !== 'body' &&
        !state.indicator.outline &&
        !state.indicator.shadow &&
        !state.indicator.border &&
        !state.indicator.wrapperFocused,
    });
  }
  const currentIdentity = `${states.at(-1)?.tag}|${states.at(-1)?.classes}|${states.at(-1)?.text}`;
  await page.keyboard.down('Shift');
  await page.keyboard.press('Tab');
  await page.keyboard.up('Shift');
  const back = await page.evaluate(readFocusState);
  const shiftTabReturns = `${back.tag}|${back.classes}|${back.text}` !== currentIdentity;
  const missingIndicator = states.filter((state) => state.noIndicator).map((state) => state.text || state.tag);
  const hard = hiddenFocus > 0 ? [`фокус на скрытом элементе: ${hiddenFocus}`] : [];
  const warnings = [
    ...(shortCycle ? [`короткий цикл фокуса с шага ${shortCycle.at} (первый раз ${shortCycle.firstSeen})`] : []),
    ...(missingIndicator.length > 0
      ? [`без явного индикатора фокуса: ${missingIndicator.slice(0, 10).join(', ')}`]
      : []),
    ...(shiftTabReturns ? [] : ['Shift+Tab не вернул фокус на другой элемент']),
  ];

  return {
    steps,
    unique: seen.size,
    shortCycle,
    hiddenFocus,
    shiftTabReturns,
    missingIndicatorCount: missingIndicator.length,
    hard,
    warnings,
  };
}

export async function measureThemeChange(page, themeRef, alternateRef, { samples = 10, warmup = 3 } = {}) {
  // Пара warm-up начинается и заканчивается на themeRef: первый sample не ставит уже активную тему.
  for (let index = 0; index < warmup; index += 1) {
    await page.evaluate(startThemeChange, alternateRef);
    await page.evaluate(startThemeChange, themeRef);
  }
  const durations = [];
  const failures = [];
  for (let index = 0; index < samples; index += 1) {
    const away = await page.evaluate(startThemeChange, alternateRef);
    if (!away.ok) failures.push(`alternate: ${away.reason}`);
    const back = await page.evaluate(startThemeChange, themeRef);
    if (back.ok) durations.push(back.duration);
    else failures.push(back.reason);
  }

  return { durations, failures };
}

/** Набор смен по кругу refs: каждая операция возвращает предыдущую тему. */
export async function measureChangeSet(page, refs, { rounds = 2, warmupRounds = 1 } = {}) {
  if (refs.length < 2) return { durations: [], failures: ['нужно минимум две темы'] };
  const runRound = async (record) => {
    const durations = [];
    const failures = [];
    for (let index = 0; index < refs.length; index += 1) {
      const from = refs[index];
      const to = refs[(index + 1) % refs.length];
      const result = await page.evaluate(startThemeChange, to);
      if (!result.ok) failures.push(result.reason);
      const back = await page.evaluate(startThemeChange, from);
      if (record) {
        if (back.ok) durations.push(back.duration);
        else failures.push(back.reason);
      }
    }

    return { durations, failures };
  };
  for (let round = 0; round < warmupRounds; round += 1) await runRound(false);
  const durations = [];
  const failures = [];
  for (let round = 0; round < rounds; round += 1) {
    const result = await runRound(true);
    durations.push(...result.durations);
    failures.push(...result.failures);
  }

  return { durations, failures };
}

export async function measureFirstApplications(page, refs) {
  const durations = [];
  const failures = [];
  for (const ref of refs) {
    const result = await page.evaluate(startThemeChange, ref);
    if (result.ok) durations.push(result.duration);
    else failures.push({ ref, reason: result.reason });
  }

  return { durations, failures };
}
