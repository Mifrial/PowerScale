import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { after, describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import { scan } from './scan.mjs';

const checkPath = fileURLToPath(new URL('./check.mjs', import.meta.url));
const semanticTokensPath = fileURLToPath(
  new URL('../../src/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS.ts', import.meta.url),
);
const roots = [];

after(() => {
  for (const root of roots) rmSync(root, { recursive: true, force: true });
});

function createFixture(files) {
  const root = mkdtempSync(join(tmpdir(), 'theme-ratchet-'));
  roots.push(root);

  for (const [path, content] of Object.entries(files)) {
    writeFixtureFile(root, path, content);
  }

  const tokensTarget = join(root, 'src/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS.ts');
  mkdirSync(dirname(tokensTarget), { recursive: true });
  copyFileSync(semanticTokensPath, tokensTarget);

  return root;
}

function writeFixtureFile(root, path, content) {
  const fullPath = join(root, path);
  mkdirSync(dirname(fullPath), { recursive: true });
  writeFileSync(fullPath, content);
}

function violationsOf(result, rule) {
  return result.violations.filter((violation) => violation.rule === rule);
}

function runCheck(root, allowlistSource = 'export const THEME_RATCHET_ALLOWLIST = [];\n') {
  const allowlistPath = join(root, 'allowlist.mjs');
  writeFileSync(allowlistPath, allowlistSource);

  return spawnSync(process.execPath, [checkPath, '--root', root, '--allowlist', allowlistPath], { encoding: 'utf8' });
}

const baseEntry = {
  rule: 'style-hex',
  path: 'src/A.vue',
  expected: 1,
  reason: 'тестовая причина',
  owner: 'Core/UI',
  removeWhen: 'тест',
};

describe('style-hex', () => {
  it('ловит hex внутри <style> SFC', () => {
    const root = createFixture({
      'src/Chrome.vue': `<template><div style="color: #123456" /></template>
<style scoped>
.a { color: #ff0000; background: #abc; }
</style>`,
    });

    const result = scan({ root });

    assert.equal(violationsOf(result, 'style-hex').length, 2);
  });

  it('не ловит hex в <template> и <script>', () => {
    const root = createFixture({
      'src/Chrome.vue': `<script setup lang="ts">
const color = '#ff0000';
</script>

<template><div style="color: #123456" /></template>
`,
    });

    assert.equal(violationsOf(scan({ root }), 'style-hex').length, 0);
  });

  it('исключает CardTable по префиксу пути', () => {
    const root = createFixture({
      'src/modules/Cards/CardTable/Component/Table.vue': '<style>.a { color: #ff0000; }</style>',
    });

    assert.equal(violationsOf(scan({ root }), 'style-hex').length, 0);
  });

  it('исключает тесты', () => {
    const root = createFixture({
      'src/__tests__/Fixture.vue': '<style>.a { color: #ff0000; }</style>',
    });

    assert.equal(violationsOf(scan({ root }), 'style-hex').length, 0);
  });
});

describe('raw-rgb', () => {
  it('ловит литералы rgb/rgba без var(), но не rgb(var(...))', () => {
    const root = createFixture({
      'src/colors.ts': `export const a = 'rgb(1,2,3)';
export const b = 'rgb(var(--v-theme-primary))';
export const c = 'rgba(0,0,0,0.5) var(--x)';
`,
    });

    const violations = violationsOf(scan({ root }), 'raw-rgb');

    assert.equal(violations.length, 2);
    assert.deepEqual(
      violations.map((violation) => violation.line),
      [1, 3],
    );
  });
});

describe('theme-key', () => {
  it('разрешает канон, игнорирует служебные классы и требует allowlist для legacy/Material', () => {
    const root = createFixture({
      'src/Keys.vue': `<template>
  <div class="bg-surface mdi-note-text-outline text-medium-emphasis text-h5 bg-transparent border-radius" />
  <v-icon color="primary" />
  <v-icon color="grey" />
  <v-icon color="medium-emphasis" />
  <v-icon color="disabled" />
  <div class="bg-error-lighten-5" />
  <div class="bg-accent" />
</template>

<style>
.a { color: var(--v-theme-primary); }
.b { color: var(--v-theme-outline); }
.c { color: var(--v-theme-focus-ring); }
</style>`,
    });

    const keys = violationsOf(scan({ root }), 'theme-key')
      .map((violation) => violation.key)
      .sort();

    assert.deepEqual(keys, [
      'accent',
      'disabled',
      'error-lighten-5',
      'focus-ring',
      'grey',
      'medium-emphasis',
      'outline',
    ]);
  });

  it('в :color ловит только литералы в цветовой позиции', () => {
    const expressions = [
      `cond ? 'success' : 'grey'`,
      `row.visibility === 'all' ? 'success' : 'warning'`,
      `record.active ? 'success' : 'default'`,
      `kind === 'removed' ? 'error' : kind === 'added' ? 'success' : 'warning'`,
      `visibility === 'public' ? 'success' : undefined`,
    ];
    const root = createFixture({
      'src/Expressions.vue': `<template>
${expressions.map((expression) => `  <v-chip :color="${expression}" />`).join('\n')}
</template>`,
    });

    const keys = violationsOf(scan({ root }), 'theme-key').map((violation) => violation.key);

    assert.deepEqual(keys, ['grey']);
  });

  it('shadow-color отклоняется с подсказкой о служебной переменной', () => {
    const root = createFixture({
      'src/Shadow.vue': '<style>.a { box-shadow: 0 1px 2px var(--v-theme-shadow-color); }</style>',
    });

    const violations = violationsOf(scan({ root }), 'theme-key');

    assert.equal(violations.length, 1);
    assert.equal(violations[0].key, 'shadow-color');
    assert.match(violations[0].hint, /--v-shadow-color/);
  });

  it('неизвестный статический color отклоняется', () => {
    const root = createFixture({
      'src/Unknown.vue': '<template><v-icon color="brandy" /></template>',
    });

    const violations = violationsOf(scan({ root }), 'theme-key');

    assert.equal(violations.length, 1);
    assert.equal(violations[0].key, 'brandy');
    assert.equal(violations[0].status, 'unknown');
  });
});

describe('allowlist', () => {
  it('точное совпадение проходит', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const result = scan({ root, allowlist: [baseEntry] });

    assert.equal(result.violations.length, 0);
    assert.equal(result.staleEntries.length, 0);
    assert.equal(result.allowlistErrors.length, 0);
  });

  it('отвергает пустой reason', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const result = scan({ root, allowlist: [{ ...baseEntry, reason: '' }] });

    assert.equal(result.allowlistErrors.length, 1);
  });

  it('отвергает дубль (rule, path, key)', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const result = scan({ root, allowlist: [baseEntry, { ...baseEntry }] });

    assert.equal(result.allowlistErrors.length, 1);
  });

  it('отвергает несуществующий путь', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const result = scan({ root, allowlist: [{ ...baseEntry, path: 'src/Nope.vue' }] });

    assert.equal(result.allowlistErrors.length, 1);
  });

  it('отвергает key у style-hex', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const result = scan({ root, allowlist: [{ ...baseEntry, key: 'white' }] });

    assert.equal(result.allowlistErrors.length, 1);
  });

  it('отвергает путь CardTable или теста', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const cardTable = scan({
      root,
      allowlist: [{ ...baseEntry, path: 'src/modules/Cards/CardTable/Component/Table.vue' }],
    });
    const test = scan({ root, allowlist: [{ ...baseEntry, path: 'src/__tests__/Fixture.vue' }] });

    assert.equal(cardTable.allowlistErrors.length, 1);
    assert.equal(test.allowlistErrors.length, 1);
  });

  it('отвергает неизвестный ключ theme-key, включая запрещённые и Material-вариации', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });

    for (const key of ['chartreuse', 'medium-emphasis', 'disabled', 'error-lighten-5']) {
      const result = scan({ root, allowlist: [{ ...baseEntry, rule: 'theme-key', key }] });

      assert.equal(result.allowlistErrors.length, 1, key);
    }
  });

  it('expected больше факта, меньше факта и ноль дают ошибку', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; } .b { color: #00ff00; }</style>' });
    const more = scan({ root, allowlist: [{ ...baseEntry, expected: 3 }] });
    const less = scan({ root, allowlist: [{ ...baseEntry, expected: 1 }] });
    const zero = scan({ root, allowlist: [{ ...baseEntry, expected: 0 }] });

    assert.equal(more.staleEntries.length, 1);
    assert.equal(more.staleEntries[0].actual, 2);
    assert.equal(less.staleEntries.length, 1);
    assert.equal(less.violations.length, 1);
    assert.equal(zero.allowlistErrors.length, 1);
  });

  it('запись при фактическом нуле считается устаревшей', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: rgb(var(--v-theme-primary)); }</style>' });
    const result = scan({
      root,
      allowlist: [{ ...baseEntry, rule: 'theme-key', key: 'white' }],
    });

    assert.equal(result.staleEntries.length, 1);
    assert.equal(result.staleEntries[0].actual, 0);
  });

  it('theme-key сопоставляется по паре path+key: чужой ключ в том же файле не покрывается', () => {
    const root = createFixture({ 'src/Chip.vue': '<template><v-chip color="grey" /></template>' });
    const result = scan({
      root,
      allowlist: [{ ...baseEntry, rule: 'theme-key', path: 'src/Chip.vue', key: 'white' }],
    });

    assert.equal(result.staleEntries.length, 1);
    assert.equal(result.staleEntries[0].key, 'white');
    assert.equal(result.violations.length, 1);
    assert.equal(result.violations[0].key, 'grey');
  });
});

describe('exit codes', () => {
  it('чистая фикстура → 0', () => {
    const root = createFixture({
      'src/Ok.vue': '<style>.a { color: rgb(var(--v-theme-primary)); }</style>',
    });

    assert.equal(runCheck(root).status, 0);
  });

  it('нарушение → 1', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });

    assert.equal(runCheck(root).status, 1);
  });

  it('устаревшая запись → 1', () => {
    const root = createFixture({ 'src/A.vue': '<style>.a { color: #ff0000; }</style>' });
    const allowlistSource = `export const THEME_RATCHET_ALLOWLIST = [
  {
    rule: 'style-hex',
    path: 'src/A.vue',
    expected: 2,
    reason: 'тест',
    owner: 'Core/UI',
    removeWhen: 'тест',
  },
];
`;

    assert.equal(runCheck(root, allowlistSource).status, 1);
  });
});

describe('baseline', () => {
  it('allowlist покрывает все текущие нарушения дерева', async () => {
    const root = fileURLToPath(new URL('../..', import.meta.url));
    const { THEME_RATCHET_ALLOWLIST } = await import('./allowlist.mjs');
    const result = scan({ root, allowlist: THEME_RATCHET_ALLOWLIST });

    assert.deepEqual(result.violations, []);
    assert.deepEqual(result.staleEntries, []);
    assert.deepEqual(result.allowlistErrors, []);
  });
});
