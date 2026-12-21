import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/**
 * CSS-бюджет темы и статистика замеров `change()`.
 * Пороги CSS читаются из того же JSON, что и vitest-тест (`../src/.../THEME_AUDIT_BUDGETS.json`).
 */

export const DEFAULT_BUDGETS_PATH = fileURLToPath(
  new URL('../../src/modules/Core/UI/Constant/Theme/Audit/THEME_AUDIT_BUDGETS.json', import.meta.url),
);

/** Smoke-потолки §5.5 плана шага 9: не проценты от baseline, а абсолюты и относительная защита. */
export const CHANGE_COST_LIMITS = {
  medianMs: 20,
  p95Ms: 40,
  relativeP95Factor: 2,
  firstApplyMedianMs: 50,
};

export function readBudgets(path = DEFAULT_BUDGETS_PATH) {
  const parsed = JSON.parse(readFileSync(path, 'utf8'));
  if (
    typeof parsed.baseAllowance !== 'number' ||
    !Number.isFinite(parsed.baseAllowance) ||
    parsed.baseAllowance < 0 ||
    typeof parsed.marginalPerTheme !== 'number' ||
    !Number.isFinite(parsed.marginalPerTheme) ||
    parsed.marginalPerTheme < 0
  ) {
    throw new Error(`Бюджеты невалидны: ${path}`);
  }

  return { baseAllowance: parsed.baseAllowance, marginalPerTheme: parsed.marginalPerTheme };
}

export function budget(themesCount, budgets = readBudgets()) {
  if (!Number.isInteger(themesCount) || themesCount < 0) {
    throw new Error(`Число тем должно быть неотрицательным целым, получено «${themesCount}»`);
  }

  return budgets.baseAllowance + budgets.marginalPerTheme * themesCount;
}

export function checkCssSize({ cssSize, themesCount, budgets = readBudgets() }) {
  const limit = budget(themesCount, budgets);

  return { ok: cssSize <= limit, limit, excess: Math.max(0, cssSize - limit), themesCount, cssSize };
}

export function median(values) {
  if (values.length === 0) return null;
  const sorted = [...values].sort((left, right) => left - right);
  const middle = Math.floor(sorted.length / 2);

  return sorted.length % 2 === 0 ? (sorted[middle - 1] + sorted[middle]) / 2 : sorted[middle];
}

/** Nearest-rank перцентиль: p95 из 10 значений равен максимуму. */
export function percentile(values, fraction) {
  if (values.length === 0) return null;
  if (!(fraction > 0) || fraction > 1) throw new Error(`Перцентиль вне (0, 1]: ${fraction}`);
  const sorted = [...values].sort((left, right) => left - right);
  const rank = Math.ceil(fraction * sorted.length);

  return sorted[rank - 1];
}

export function summarizeDurations(values) {
  return {
    count: values.length,
    median: median(values),
    p95: percentile(values, 0.95),
    max: values.length === 0 ? null : Math.max(...values),
  };
}

export function checkChangeCost(summary, limits = CHANGE_COST_LIMITS) {
  const problems = [];
  if (summary.median === null || summary.median > limits.medianMs) {
    problems.push(`медиана ${summary.median?.toFixed(1) ?? '—'} мс > ${limits.medianMs} мс`);
  }
  if (summary.p95 === null || summary.p95 > limits.p95Ms) {
    problems.push(`p95 ${summary.p95?.toFixed(1) ?? '—'} мс > ${limits.p95Ms} мс`);
  }

  return { ok: problems.length === 0, problems };
}

export function checkRelativeChangeCost({ p95Base, p95Stress }, limits = CHANGE_COST_LIMITS) {
  if (p95Base === null || p95Stress === null) return { ok: false, ratio: null, problems: ['нет выборки'] };
  const ratio = p95Stress / p95Base;
  const problems =
    ratio > limits.relativeP95Factor ? [`p95(27)/p95(7) = ${ratio.toFixed(2)} > ${limits.relativeP95Factor}`] : [];

  return { ok: problems.length === 0, ratio, problems };
}
