import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
  budget,
  checkChangeCost,
  checkCssSize,
  checkRelativeChangeCost,
  median,
  percentile,
  readBudgets,
  summarizeDurations,
} from './budget.mjs';

describe('CSS-бюджет', () => {
  const budgets = readBudgets();

  it('читает пороги из общего JSON', () => {
    assert.deepEqual(budgets, { baseAllowance: 15000, marginalPerTheme: 4600 });
  });

  it('budget(n) = 15 000 + 4 600 × n', () => {
    assert.equal(budget(7, budgets), 47200);
    assert.equal(budget(8, budgets), 51800);
    assert.equal(budget(9, budgets), 56400);
    assert.equal(budget(27, budgets), 139200);
    assert.throws(() => budget(-1, budgets), /неотрицательным/);
  });

  it('ровно на границе проходит, на байт больше — падает', () => {
    assert.equal(checkCssSize({ cssSize: 47200, themesCount: 7, budgets }).ok, true);
    const failed = checkCssSize({ cssSize: 47201, themesCount: 7, budgets });
    assert.equal(failed.ok, false);
    assert.equal(failed.excess, 1);
    assert.equal(failed.limit, 47200);
  });
});

describe('статистика change()', () => {
  it('медиана чётной и нечётной выборки', () => {
    assert.equal(median([3, 1, 2]), 2);
    assert.equal(median([4, 1, 3, 2]), 2.5);
    assert.equal(median([]), null);
  });

  it('p95 nearest-rank', () => {
    assert.equal(
      percentile(
        [...Array(10).keys()].map((value) => value + 1),
        0.95,
      ),
      10,
    );
    assert.equal(
      percentile(
        [...Array(20).keys()].map((value) => value + 1),
        0.95,
      ),
      19,
    );
    assert.equal(percentile([], 0.95), null);
    assert.throws(() => percentile([1], 0));
  });

  it('summarizeDurations', () => {
    assert.deepEqual(summarizeDurations([10, 20, 30]), { count: 3, median: 20, p95: 30, max: 30 });
    assert.deepEqual(summarizeDurations([]), { count: 0, median: null, p95: null, max: null });
  });

  it('checkChangeCost: пороги медианы и p95', () => {
    assert.equal(checkChangeCost({ median: 20, p95: 40 }).ok, true);
    assert.equal(checkChangeCost({ median: 20.1, p95: 40 }).ok, false);
    assert.equal(checkChangeCost({ median: 20, p95: 40.1 }).ok, false);
    assert.equal(checkChangeCost({ median: null, p95: null }).ok, false);
  });

  it('checkRelativeChangeCost: p95(27) ≤ 2 × p95(7)', () => {
    assert.equal(checkRelativeChangeCost({ p95Base: 10, p95Stress: 20 }).ok, true);
    const failed = checkRelativeChangeCost({ p95Base: 10, p95Stress: 25 });
    assert.equal(failed.ok, false);
    assert.equal(failed.ratio, 2.5);
    assert.equal(checkRelativeChangeCost({ p95Base: null, p95Stress: 10 }).ok, false);
  });
});
