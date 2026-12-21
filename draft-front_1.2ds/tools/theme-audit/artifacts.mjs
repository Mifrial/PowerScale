import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { DEFAULT_OUT_ROOT } from './matrix.mjs';

/**
 * Артефакты прогона вне репозитория: каталог, имена скриншотов, manifest.json,
 * git-baseline.txt и contact sheet index.html.
 */

export function formatRunStamp(date = new Date()) {
  const pad = (value) => String(value).padStart(2, '0');
  const day = [date.getFullYear(), pad(date.getMonth() + 1), pad(date.getDate())].join('-');

  return `${day}T${pad(date.getHours())}-${pad(date.getMinutes())}-${pad(date.getSeconds())}`;
}

export function createRunDirectory(outRoot = DEFAULT_OUT_ROOT, date = new Date(), { exact = false } = {}) {
  if (exact) {
    mkdirSync(outRoot, { recursive: true });

    return outRoot;
  }
  const base = join(outRoot, formatRunStamp(date));
  let candidate = base;
  let suffix = 2;
  while (existsSync(candidate)) {
    candidate = `${base}-${suffix}`;
    suffix += 1;
  }
  mkdirSync(candidate, { recursive: true });

  return candidate;
}

export function sanitizeSegment(value) {
  return String(value)
    .trim()
    .replace(/[^A-Za-z0-9-]+/g, '-')
    .replace(/^-+|-+$/g, '');
}

export function screenshotName({ index, page, theme, viewport, forced = false }) {
  const number = String(index).padStart(2, '0');
  const suffix = forced ? '__forced' : '';

  return `${number}-${sanitizeSegment(page)}__${sanitizeSegment(theme)}__${sanitizeSegment(viewport)}${suffix}.png`;
}

export function writeTextFile(directory, name, text) {
  const path = join(directory, name);
  writeFileSync(path, text);

  return path;
}

export function writeJsonFile(directory, name, data) {
  return writeTextFile(directory, name, `${JSON.stringify(data, null, 2)}\n`);
}

export function writeManifest(directory, manifest) {
  return writeJsonFile(directory, 'manifest.json', manifest);
}

/** Снимок `git status --porcelain` на начало прогона: база для дельты §7.3. */
export function writeGitBaseline(directory, repositoryRoot) {
  const status = execFileSync('git', ['status', '--porcelain'], { cwd: repositoryRoot, encoding: 'utf8' });

  return writeTextFile(directory, 'git-baseline.txt', status);
}

export function readGitSha(repositoryRoot, env = process.env) {
  if (env.GIT_SHA) return env.GIT_SHA;
  try {
    return execFileSync('git', ['rev-parse', '--short', 'HEAD'], { cwd: repositoryRoot, encoding: 'utf8' }).trim();
  } catch {
    return 'unknown';
  }
}

export function readCompilerVersion(repositoryRoot) {
  const path = join(repositoryRoot, 'src/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION.ts');
  const match = readFileSync(path, 'utf8').match(/COMPILER_VERSION\s*=\s*(\d+)/);
  if (!match) throw new Error(`COMPILER_VERSION не найден в ${path}`);

  return Number(match[1]);
}

export function readGitStatus(repositoryRoot) {
  return execFileSync('git', ['status', '--porcelain'], { cwd: repositoryRoot, encoding: 'utf8' });
}

/** Строки `git status --porcelain`, относящиеся к пути (префикс каталога или сам файл). */
export function filterStatusByPath(statusText, pathPrefix) {
  const prefix = String(pathPrefix).replaceAll('\\', '/').replace(/\/+$/, '');

  return statusText
    .split('\n')
    .map((line) => line.trimEnd())
    .filter((line) => line.length > 3)
    .filter((line) => {
      const path = line.slice(3).split(' -> ').at(-1).replace(/^"|"$/g, '');

      return path === prefix || path.startsWith(`${prefix}/`);
    });
}

export function diffStatusEntries(baselineLines, currentLines) {
  const baseline = new Set(baselineLines);
  const current = new Set(currentLines);

  return {
    baselineCount: baseline.size,
    currentCount: current.size,
    added: [...current].filter((line) => !baseline.has(line)),
    removed: [...baseline].filter((line) => !current.has(line)),
  };
}

export function summarizeRuns(runs, { pageProbes = [], stress = null, flash = [], chromeVersion = null } = {}) {
  const skippedRuns = runs.filter((run) => run.skipped);
  const cssByThemes = {};
  for (const run of runs) {
    if (typeof run.cssThemes !== 'number' || typeof run.cssSize !== 'number') continue;
    cssByThemes[run.cssThemes] = Math.max(cssByThemes[run.cssThemes] ?? 0, run.cssSize);
  }
  const runHardFailures = runs.reduce((total, run) => total + (run.hardFailures?.length ?? 0), 0);
  const pageProbeHardFailures = pageProbes.reduce((total, probe) => total + (probe.hardFailures?.length ?? 0), 0);
  const stressHardFailures = stress ? stress.hardFailures.length : 0;
  const flashFailures = flash.filter((item) => !item.ok).length;

  return {
    runs: runs.length,
    skipped: skippedRuns.length,
    skippedReasons: [...new Set(skippedRuns.map((run) => run.skipped))],
    hardFailures: runHardFailures + pageProbeHardFailures + stressHardFailures + flashFailures,
    runHardFailures,
    pageProbeHardFailures,
    stressHardFailures,
    flashFailures,
    warnings: runs.reduce((total, run) => total + (run.warnings?.length ?? 0), 0),
    cssByThemes,
    chromeVersion,
    change: stress
      ? {
          base: { median: stress.change.base.median, p95: stress.change.base.p95 },
          stress: { median: stress.change.stress.median, p95: stress.change.stress.p95 },
          ratio: stress.change.relative.ratio,
        }
      : null,
  };
}

export function buildManifest({ meta, runs, pageProbes = [], flash = [], stress = null, cardTableGit = null }) {
  return {
    ...meta,
    summary: {
      ...summarizeRuns(runs, { pageProbes, stress, flash, chromeVersion: meta.chromeVersion ?? null }),
      cardTableGitClean: cardTableGit ? cardTableGit.added.length === 0 && cardTableGit.removed.length === 0 : null,
    },
    runs,
    pageProbes,
    flash,
    stress,
    cardTableGit,
  };
}

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;');
}

export function renderContactSheet({ runs, title = 'Theme audit' }) {
  const groups = new Map();
  for (const run of runs) {
    if (!run.screenshot) continue;
    if (!groups.has(run.page)) groups.set(run.page, []);
    groups.get(run.page).push(run);
  }
  const sections = [...groups.entries()]
    .map(([page, pageRuns]) => {
      const figures = pageRuns
        .map((run) => {
          const caption = [run.theme, run.viewport, run.state].filter(Boolean).join(' · ');

          return `      <figure><img loading="lazy" src="${escapeHtml(run.screenshot)}" alt="${escapeHtml(caption)}"><figcaption>${escapeHtml(caption)}</figcaption></figure>`;
        })
        .join('\n');

      return `  <section>\n    <h2>${escapeHtml(page)}</h2>\n    <div class="grid">\n${figures}\n    </div>\n  </section>`;
    })
    .join('\n');

  return `<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <title>${escapeHtml(title)}</title>
  <style>
    body { font: 14px/1.4 system-ui, sans-serif; margin: 24px; background: #111; color: #eee; }
    h1, h2 { font-weight: 600; }
    h2 { margin-top: 32px; border-bottom: 1px solid #333; padding-bottom: 4px; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; }
    figure { margin: 0; background: #1b1b1b; border: 1px solid #2c2c2c; border-radius: 6px; overflow: hidden; }
    img { display: block; width: 100%; height: auto; }
    figcaption { padding: 6px 8px; color: #bbb; }
  </style>
</head>
<body>
  <h1>${escapeHtml(title)}</h1>
${sections}
</body>
</html>
`;
}
