import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';

export const THEME_RATCHET_RULES = ['style-hex', 'raw-rgb', 'theme-key'];

const SCANNED_EXTENSIONS = ['.vue', '.ts', '.css'];
const SKIPPED_DIRECTORIES = ['node_modules', '.git', 'dist'];

// R6: карточный стол ведётся отдельной сессией (канон §11.2/§11.4).
export const EXCLUDED_PATH_PREFIXES = ['src/modules/Cards/CardTable/'];
// R5: тесты исключены из аудита.
export const EXCLUDED_PATH_PATTERNS = [/\/__tests__\//, /\.(test|spec)\.[cm]?[jt]s$/];

export const LEGACY_COLOR_NAMES = ['primaryLight', 'primaryDark', 'outline', 'accent'];
export const MATERIAL_COLOR_NAMES = [
  'red',
  'pink',
  'purple',
  'deep-purple',
  'indigo',
  'blue',
  'light-blue',
  'cyan',
  'teal',
  'green',
  'light-green',
  'lime',
  'yellow',
  'amber',
  'orange',
  'deep-orange',
  'brown',
  'blue-grey',
  'grey',
  'white',
  'black',
];

const SERVICE_THEME_TOKENS = ['focus-ring', 'shadow-color'];
const FORBIDDEN_PROP_VALUES = ['medium-emphasis', 'disabled'];
const IGNORE_PROP_VALUES = ['transparent', 'default'];
const IGNORE_CLASS_NAMES = [
  'transparent',
  'medium-emphasis',
  'disabled',
  'high-emphasis',
  'h1',
  'h2',
  'h3',
  'h4',
  'h5',
  'h6',
  'subtitle-1',
  'subtitle-2',
  'body-1',
  'body-2',
  'caption',
  'overline',
];

const SEMANTIC_TOKENS_PATH = 'src/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS.ts';

const STYLE_BLOCK_PATTERN = /<style\b[^>]*>([\s\S]*?)<\/style>/g;
const STYLE_HEX_PATTERN = /#[0-9a-fA-F]{3,8}\b/g;
const RAW_RGB_PATTERN = /rgba?\((?!\s*var\()/g;
const THEME_VAR_PATTERN = /var\(--v-theme-([a-zA-Z0-9_-]+)/g;
const TEMPLATE_OPEN_PATTERN = /<template\b/;
const TEMPLATE_CLOSE = '</template>';
const STATIC_COLOR_PATTERN = /(?<![:\w-])color=(["'])([\s\S]*?)\1/g;
const BOUND_COLOR_PATTERN = /:color=(["'])([\s\S]*?)\1/g;
const STATIC_CLASS_PATTERN = /(?<![:\w-])class=(["'])([\s\S]*?)\1/g;
const STRING_LITERAL_PATTERN = /(['"])((?:\\.|(?!\1)[\s\S])*)\1/g;
const MATERIAL_VARIATION_PATTERN = /^.+-{1}(lighten|darken)-\d+$/;
const COLOR_CLASS_PATTERN = /^(bg|text|border)-(.+)$/;

/**
 * Сканирует дерево на сырые цвета и сверяет их с allowlist.
 * Чистая функция: никакого вывода в консоль, только результат.
 */
export function scan({ root, allowlist = [] }) {
  const semanticTokens = loadSemanticTokens(root);
  const violations = [];

  for (const path of collectFiles(root)) {
    const text = readFileSync(join(root, path), 'utf8');
    if (path.endsWith('.vue')) {
      violations.push(...scanStyleHex(path, text));
    }
    violations.push(...scanRawRgb(path, text));
    violations.push(...scanThemeKeys(path, text, semanticTokens));
  }

  const allowlistErrors = validateAllowlist(root, allowlist);
  const invalidIndexes = new Set(allowlistErrors.map((error) => error.index));
  const validEntries = allowlist.filter((_entry, index) => !invalidIndexes.has(index));
  const { unauthorized, staleEntries } = applyAllowlist({ violations, allowlist: validEntries });

  return {
    violations: unauthorized,
    staleEntries,
    allowlistErrors,
    summary: {
      byRule: Object.fromEntries(
        THEME_RATCHET_RULES.map((rule) => [rule, unauthorized.filter((violation) => violation.rule === rule).length]),
      ),
      allowlistEntries: allowlist.length,
      staleEntries: staleEntries.length,
    },
  };
}

export function isExcludedPath(path) {
  const normalized = path.replaceAll('\\', '/');

  if (EXCLUDED_PATH_PREFIXES.some((prefix) => normalized.startsWith(prefix))) {
    return true;
  }

  return EXCLUDED_PATH_PATTERNS.some((pattern) => pattern.test(normalized));
}

export function isMaterialVariation(name) {
  return MATERIAL_VARIATION_PATTERN.test(name);
}

export function isKnownThemeKeyName(name) {
  return LEGACY_COLOR_NAMES.includes(name) || MATERIAL_COLOR_NAMES.includes(name);
}

function collectFiles(root) {
  const start = existsSync(join(root, 'src')) ? join(root, 'src') : root;
  const files = [];

  const walk = (directory) => {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
      const fullPath = join(directory, entry.name);
      const relativePath = toPosix(relative(root, fullPath));

      if (entry.isDirectory()) {
        if (SKIPPED_DIRECTORIES.includes(entry.name) || isExcludedPath(`${relativePath}/`)) continue;
        walk(fullPath);
        continue;
      }

      const extension = entry.name.slice(entry.name.lastIndexOf('.'));
      if (SCANNED_EXTENSIONS.includes(extension) && !isExcludedPath(relativePath)) {
        files.push(relativePath);
      }
    }
  };

  walk(start);

  return files.sort();
}

function loadSemanticTokens(root) {
  const path = join(root, SEMANTIC_TOKENS_PATH);
  if (!existsSync(path)) return [];

  const arrayBody = readFileSync(path, 'utf8').match(/=\s*\[([\s\S]*?)\]/)?.[1] ?? '';

  return [...arrayBody.matchAll(/'([^']+)'/g)].map((match) => match[1]);
}

function scanStyleHex(path, text) {
  const violations = [];

  for (const block of text.matchAll(STYLE_BLOCK_PATTERN)) {
    const contentStart = block.index + block[0].indexOf('>') + 1;
    for (const match of block[1].matchAll(STYLE_HEX_PATTERN)) {
      const index = contentStart + match.index;
      violations.push({
        rule: 'style-hex',
        path,
        line: lineAt(text, index),
        fragment: excerptAt(text, index),
      });
    }
  }

  return violations;
}

function scanRawRgb(path, text) {
  return [...text.matchAll(RAW_RGB_PATTERN)].map((match) => ({
    rule: 'raw-rgb',
    path,
    line: lineAt(text, match.index),
    fragment: excerptAt(text, match.index),
  }));
}

function scanThemeKeys(path, text, semanticTokens) {
  const violations = [];
  const allowed = semanticTokens.filter((token) => !SERVICE_THEME_TOKENS.includes(token));

  for (const match of text.matchAll(THEME_VAR_PATTERN)) {
    const key = match[1];
    const status = classifyThemeKey(key, allowed);
    if (status === 'ok') continue;
    violations.push(makeThemeViolation(path, text, match.index, key, status));
  }

  if (!path.endsWith('.vue')) return violations;

  const template = extractTemplate(text);
  if (!template) return violations;

  for (const match of template.text.matchAll(STATIC_COLOR_PATTERN)) {
    const value = match[2].trim();
    if (!value || isRawColorValue(value)) continue;
    const status = classifyPropValue(value, allowed);
    if (status === 'ok' || status === 'ignore') continue;
    violations.push(makeThemeViolation(path, text, template.offset + match.index, value, status));
  }

  for (const match of template.text.matchAll(BOUND_COLOR_PATTERN)) {
    for (const literal of colorLiterals(match[2])) {
      if (isRawColorValue(literal)) continue;
      const status = classifyPropValue(literal, allowed);
      if (status === 'ok' || status === 'ignore' || status === 'unknown') continue;
      violations.push(makeThemeViolation(path, text, template.offset + match.index, literal, status));
    }
  }

  for (const match of template.text.matchAll(STATIC_CLASS_PATTERN)) {
    for (const token of match[2].split(/\s+/).filter(Boolean)) {
      const classMatch = COLOR_CLASS_PATTERN.exec(token);
      if (!classMatch) continue;
      const name = classMatch[2];
      const status = classifyClassName(name, allowed);
      if (status === 'ok' || status === 'ignore' || status === 'unknown') continue;
      violations.push(makeThemeViolation(path, text, template.offset + match.index, name, status));
    }
  }

  return violations;
}

function classifyThemeKey(key, allowed) {
  if (SERVICE_THEME_TOKENS.includes(key)) return 'service';
  if (allowed.includes(key)) return 'ok';
  if (LEGACY_COLOR_NAMES.includes(key) || MATERIAL_COLOR_NAMES.includes(key)) return 'allowlist';

  return 'unknown';
}

function classifyPropValue(value, allowed) {
  if (FORBIDDEN_PROP_VALUES.includes(value)) return 'forbidden';
  if (IGNORE_PROP_VALUES.includes(value)) return 'ignore';
  if (allowed.includes(value)) return 'ok';
  if (LEGACY_COLOR_NAMES.includes(value) || MATERIAL_COLOR_NAMES.includes(value)) return 'allowlist';
  if (isMaterialVariation(value)) return 'variation';

  return 'unknown';
}

function classifyClassName(name, allowed) {
  if (IGNORE_CLASS_NAMES.includes(name)) return 'ignore';
  if (isMaterialVariation(name)) return 'variation';
  if (allowed.includes(name)) return 'ok';
  if (LEGACY_COLOR_NAMES.includes(name) || MATERIAL_COLOR_NAMES.includes(name)) return 'allowlist';

  return 'unknown';
}

function makeThemeViolation(path, text, index, key, status) {
  return {
    rule: 'theme-key',
    path,
    line: lineAt(text, index),
    key,
    status,
    hint:
      status === 'service'
        ? 'служебный токен доставляется как --v-focus-ring-color/--v-shadow-color, а не --v-theme-*'
        : undefined,
    fragment: excerptAt(text, index),
  };
}

/**
 * Литералы динамического выражения только в цветовой позиции:
 * всё выражение и правые части `? :`, `??`, `||`.
 */
function colorLiterals(expression) {
  const literals = [];

  for (const match of expression.matchAll(STRING_LITERAL_PATTERN)) {
    const before = expression.slice(0, match.index).trimEnd();
    const isColorPosition = before === '' || /(\?\?|\|\||\?|:)$/.test(before);
    if (isColorPosition) literals.push(match[2]);
  }

  return literals;
}

function isRawColorValue(value) {
  return value.startsWith('#') || value.includes('(');
}

function extractTemplate(text) {
  const open = text.search(TEMPLATE_OPEN_PATTERN);
  if (open < 0) return null;
  const close = text.lastIndexOf(TEMPLATE_CLOSE);
  if (close < open) return null;

  return { text: text.slice(open, close), offset: open };
}

function applyAllowlist({ violations, allowlist }) {
  const groups = new Map();
  for (const violation of violations) {
    const id = violationId(violation);
    if (!groups.has(id)) groups.set(id, []);
    groups.get(id).push(violation);
  }

  const staleEntries = [];
  const covered = new Map();

  for (const entry of allowlist) {
    const id = entryId(entry);
    const actual = groups.get(id)?.length ?? 0;
    if (actual !== entry.expected) {
      staleEntries.push({ ...entry, actual });
    }
    covered.set(id, Math.min(actual, entry.expected));
  }

  const unauthorized = [];
  for (const [id, group] of groups) {
    const coveredCount = covered.get(id) ?? 0;
    unauthorized.push(...group.slice(coveredCount));
  }

  return { unauthorized, staleEntries };
}

function validateAllowlist(root, allowlist) {
  const errors = [];
  const seen = new Set();

  allowlist.forEach((entry, index) => {
    const reject = (message) => errors.push({ index, message });

    if (!entry || typeof entry !== 'object' || Array.isArray(entry)) {
      reject('запись должна быть объектом');

      return;
    }

    for (const field of ['rule', 'path', 'expected', 'reason', 'owner', 'removeWhen']) {
      if (entry[field] === undefined || entry[field] === null || entry[field] === '') {
        reject(`поле ${field} обязательно и непусто`);
      }
    }

    if (!THEME_RATCHET_RULES.includes(entry.rule)) {
      reject(`неизвестное правило: ${entry.rule}`);
    }

    if (typeof entry.expected !== 'number' || !Number.isInteger(entry.expected) || entry.expected <= 0) {
      reject('expected должен быть положительным целым числом вхождений');
    }

    if (entry.rule === 'theme-key') {
      if (typeof entry.key !== 'string' || entry.key === '') {
        reject('key обязателен для theme-key');
      } else if (!isKnownThemeKeyName(entry.key)) {
        reject(`неизвестный ключ в allowlist: ${entry.key}`);
      }
    } else if (entry.key !== undefined) {
      reject('key допустим только для theme-key');
    }

    const id = entryId(entry);
    if (seen.has(id)) {
      reject('дубль (rule, path, key)');
    }
    seen.add(id);

    if (typeof entry.path === 'string' && entry.path !== '') {
      if (isExcludedPath(entry.path)) {
        reject(`путь исключён из ратчета: ${entry.path}`);
      } else if (!existsSync(join(root, entry.path))) {
        reject(`файл не существует: ${entry.path}`);
      }
    }
  });

  return errors;
}

function entryId(entry) {
  return `${entry.rule}|${entry.path}|${entry.key ?? ''}`;
}

function violationId(violation) {
  return `${violation.rule}|${violation.path}|${violation.key ?? ''}`;
}

function lineAt(text, index) {
  let line = 1;
  for (let i = 0; i < index; i++) {
    if (text.charCodeAt(i) === 10) line++;
  }

  return line;
}

function excerptAt(text, index) {
  const lineStart = text.lastIndexOf('\n', index - 1) + 1;
  const lineEnd = text.indexOf('\n', index);
  const line = text.slice(lineStart, lineEnd < 0 ? undefined : lineEnd).trim();

  return line.length > 160 ? `${line.slice(0, 157)}...` : line;
}

function toPosix(path) {
  return path.replaceAll('\\', '/');
}
