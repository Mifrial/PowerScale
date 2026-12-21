import assert from 'node:assert/strict';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import {
  buildManifest,
  createRunDirectory,
  diffStatusEntries,
  filterStatusByPath,
  formatRunStamp,
  readCompilerVersion,
  renderContactSheet,
  sanitizeSegment,
  screenshotName,
  summarizeRuns,
} from './artifacts.mjs';

const FRONTEND_ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

describe('артефакты', () => {
  it('метка каталога прогона', () => {
    assert.equal(formatRunStamp(new Date(2026, 11, 21, 9, 5, 3)), '2026-12-21T09-05-03');
    assert.equal(formatRunStamp(new Date(2026, 0, 2, 23, 59, 0)), '2026-01-02T23-59-00');
  });

  it('--out точный каталог, без timestamp', () => {
    const root = mkdtempSync(join(tmpdir(), 'theme-audit-exact-'));
    try {
      const exact = join(root, 'run');
      assert.equal(createRunDirectory(exact, new Date(), { exact: true }), exact);
      assert.equal(createRunDirectory(exact, new Date(), { exact: true }), exact);
    } finally {
      rmSync(root, { recursive: true, force: true });
    }
  });

  it('имя скриншота: индекс, страница, тема, viewport, forced', () => {
    assert.equal(
      screenshotName({ index: 3, page: 'Home', theme: 'fairy', viewport: 'desktop' }),
      '03-Home__fairy__desktop.png',
    );
    assert.equal(
      screenshotName({ index: 12, page: 'CardTable', theme: 'user-2', viewport: 'mobile', forced: true }),
      '12-CardTable__user-2__mobile__forced.png',
    );
    assert.equal(sanitizeSegment('a b/c'), 'a-b-c');
  });

  it('contact sheet группирует по странице и лениво грузит картинки', () => {
    const html = renderContactSheet({
      runs: [
        { page: 'Home', theme: 'fairy', viewport: 'desktop', screenshot: '01-Home__fairy__desktop.png' },
        { page: 'Home', theme: 'gobus', viewport: 'mobile', screenshot: '02-Home__gobus__mobile.png' },
        { page: 'Notes', theme: 'fairy', viewport: 'desktop', screenshot: null },
      ],
    });
    assert.match(html, /<h2>Home<\/h2>/);
    assert.match(html, /src="01-Home__fairy__desktop.png"/);
    assert.match(html, /loading="lazy"/);
    assert.match(html, /fairy · desktop/);
    assert.doesNotMatch(html, /Notes/);
  });

  it('фильтр git status по пути и дельта к baseline', () => {
    const baseline = [
      ' M draft-front_1.2ds/src/modules/Cards/CardTable/Page/CardTablePage.vue',
      '?? draft-front_1.2ds/src/modules/Cards/Other.vue',
      ' M www/mifrial/composer.json',
    ].join('\n');
    const current = [
      ' M draft-front_1.2ds/src/modules/Cards/CardTable/Page/CardTablePage.vue',
      ' M draft-front_1.2ds/src/modules/Cards/CardTable/Component/New.vue',
    ].join('\n');
    const baselineLines = filterStatusByPath(baseline, 'draft-front_1.2ds/src/modules/Cards/CardTable');
    assert.equal(baselineLines.length, 1);
    const delta = diffStatusEntries(
      baselineLines,
      filterStatusByPath(current, 'draft-front_1.2ds/src/modules/Cards/CardTable'),
    );
    assert.deepEqual(delta.added, [' M draft-front_1.2ds/src/modules/Cards/CardTable/Component/New.vue']);
    assert.deepEqual(delta.removed, []);
    assert.equal(delta.baselineCount, 1);
    assert.equal(delta.currentCount, 2);
  });

  it('сводка прогонов и manifest', () => {
    const runs = [
      {
        page: 'Home',
        theme: 'fairy',
        viewport: 'desktop',
        cssThemes: 7,
        cssSize: 42857,
        hardFailures: ['x'],
        warnings: [],
        skipped: null,
      },
      {
        page: 'Home',
        theme: 'user-2',
        viewport: 'desktop',
        cssThemes: 8,
        cssSize: 47063,
        hardFailures: [],
        warnings: ['w'],
        skipped: 'нет темы',
      },
    ];
    assert.deepEqual(summarizeRuns(runs), {
      runs: 2,
      skipped: 1,
      skippedReasons: ['нет темы'],
      hardFailures: 1,
      runHardFailures: 1,
      pageProbeHardFailures: 0,
      stressHardFailures: 0,
      flashFailures: 0,
      warnings: 1,
      cssByThemes: { 7: 42857, 8: 47063 },
      chromeVersion: null,
      change: null,
    });
    const manifest = buildManifest({
      meta: { gitSha: 'abc123', compilerVersion: 2 },
      runs,
      flash: [
        { scenario: 'valid-dark', ok: true },
        { scenario: 'broken-json', ok: false },
      ],
    });
    assert.equal(manifest.gitSha, 'abc123');
    assert.equal(manifest.summary.runs, 2);
    assert.equal(manifest.summary.hardFailures, 2);
    assert.equal(manifest.summary.flashFailures, 1);
    assert.equal(manifest.runs.length, 2);
    assert.deepEqual(manifest.pageProbes, []);
    assert.equal(manifest.stress, null);
    assert.equal(manifest.cardTableGit, null);
  });

  it('сводка включает pageProbes, stress, change-статистику и версию Chrome', () => {
    const summary = summarizeRuns([], {
      pageProbes: [{ hardFailures: ['a', 'b'] }],
      stress: {
        hardFailures: ['c'],
        change: {
          base: { median: 10, p95: 12 },
          stress: { median: 12, p95: 15 },
          relative: { ratio: 1.25 },
        },
      },
      flash: [{ ok: true }, { ok: false }],
      chromeVersion: 'Chrome/155.0.8059.84',
    });
    assert.equal(summary.hardFailures, 4);
    assert.equal(summary.pageProbeHardFailures, 2);
    assert.equal(summary.stressHardFailures, 1);
    assert.equal(summary.flashFailures, 1);
    assert.deepEqual(summary.change, {
      base: { median: 10, p95: 12 },
      stress: { median: 12, p95: 15 },
      ratio: 1.25,
    });
    assert.equal(summary.chromeVersion, 'Chrome/155.0.8059.84');
  });

  it('читает COMPILER_VERSION из исходника', () => {
    const version = readCompilerVersion(FRONTEND_ROOT);
    assert.ok(Number.isInteger(version) && version >= 1);
  });
});
