import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
  compositeOver,
  contrastRatio,
  parseCssColor,
  parseHex,
  relativeLuminance,
  roundContrast,
} from './contrast.mjs';
import { classifyContrastEntries, classifyThemeApplied } from './probes.mjs';

describe('WCAG-числа канона (§4.3 theme-system.md)', () => {
  const canons = [
    ['#bd1577', '#fdf2f8', 5.44],
    ['#bd1577', '#f9dcec', 4.66],
    ['#ff7ac8', '#201320', 7.55],
    ['#1565a8', '#f2f8fd', 5.67],
    ['#6f5119', '#f3e8cd', 6.01],
    ['#8ab4ff', '#141a26', 8.34],
  ];
  for (const [foreground, background, expected] of canons) {
    it(`${foreground}/${background} = ${expected}`, () => {
      assert.equal(roundContrast(contrastRatio(foreground, background)), expected);
    });
  }

  it('чёрный/белый = 21 и порядок не важен', () => {
    assert.equal(roundContrast(contrastRatio('#000000', '#ffffff')), 21);
    assert.equal(contrastRatio('#bd1577', '#fdf2f8'), contrastRatio('#fdf2f8', '#bd1577'));
  });

  it('яркость белого 1, чёрного 0', () => {
    assert.equal(relativeLuminance(parseHex('#ffffff')), 1);
    assert.equal(relativeLuminance(parseHex('#000000')), 0);
  });
});

describe('разбор цветов', () => {
  it('hex в трёх и шести знаках', () => {
    assert.deepEqual(parseHex('#fff'), { r: 255, g: 255, b: 255, a: 1 });
    assert.deepEqual(parseHex('#bd1577'), { r: 189, g: 21, b: 119, a: 1 });
  });

  it('rgb и rgba', () => {
    assert.deepEqual(parseCssColor('rgb(189, 21, 119)'), { r: 189, g: 21, b: 119, a: 1 });
    assert.deepEqual(parseCssColor('rgba(11, 15, 23, 0.5)'), { r: 11, g: 15, b: 23, a: 0.5 });
    assert.deepEqual(parseCssColor('  #0b0f17  '), { r: 11, g: 15, b: 23, a: 1 });
  });

  it('мусор отвергается', () => {
    for (const value of ['red', '#12', '#gggggg', 'rgb(1, 2)', 'rgba(1, 2, 3, 2)', 'rgb(a, b, c)', '']) {
      assert.throws(() => parseCssColor(value), undefined, value);
    }
  });
});

describe('композиция и классификация', () => {
  it('полупрозрачный текст накладывается на фон', () => {
    assert.deepEqual(compositeOver({ r: 0, g: 0, b: 0, a: 0.5 }, { r: 255, g: 255, b: 255, a: 1 }), {
      r: 127.5,
      g: 127.5,
      b: 127.5,
      a: 1,
    });
    assert.deepEqual(compositeOver({ r: 1, g: 2, b: 3, a: 1 }, { r: 255, g: 255, b: 255 }), {
      r: 1,
      g: 2,
      b: 3,
      a: 1,
    });
  });

  it('hard ниже 3:1, warning в 3–4.5, emphasis/disabled только в отчёт', () => {
    const entry = (overrides) => ({
      color: 'rgb(0, 0, 0)',
      background: 'rgb(255, 255, 255)',
      fontSize: 16,
      fontWeight: 400,
      classes: '',
      emphasis: false,
      disabled: false,
      sample: '',
      ...overrides,
    });
    const result = classifyContrastEntries([
      entry({ color: 'rgb(255, 255, 255)', background: 'rgb(250, 250, 250)', sample: 'hard' }),
      entry({ color: 'rgb(120, 120, 120)', sample: 'warn' }),
      entry({ color: 'rgb(120, 120, 120)', emphasis: true, sample: 'report' }),
      entry({ color: 'rgb(120, 120, 120)', disabled: true, sample: 'disabled' }),
      entry({ color: 'rgb(0, 0, 0)', fontSize: 24, sample: 'large' }),
      entry({ color: 'rgb(0, 0, 0)', fontSize: 18.66, fontWeight: 700, sample: 'large-bold' }),
    ]);
    assert.equal(result.checked, 6);
    assert.deepEqual(
      result.hard.map((item) => item.sample),
      ['hard'],
    );
    assert.deepEqual(
      result.warnings.map((item) => item.sample),
      ['warn'],
    );
    assert.deepEqual(
      result.report.map((item) => item.sample),
      ['report', 'disabled'],
    );
  });
});

describe('P1 theme-applied', () => {
  const facts = (overrides = {}) => ({
    ref: 'fairy',
    current: 'fairy',
    listed: ['fairy', 'orkhan'],
    appHasThemeClass: true,
    backgroundVar: '253, 242, 248',
    backgroundCss: 'rgb(253, 242, 248)',
    ...overrides,
  });

  it('валидная светлая тема проходит и определяет режим', () => {
    const result = classifyThemeApplied({ requested: 'fairy', facts: facts(), expectedMode: 'light' });
    assert.equal(result.ok, true);
    assert.equal(result.mode, 'light');
    assert.equal(result.modeMatches, true);
  });

  it('тёмный режим определяется по яркости фона', () => {
    const result = classifyThemeApplied({
      requested: 'orkhan',
      facts: facts({ ref: 'orkhan', current: 'orkhan', backgroundCss: 'rgb(11, 15, 23)' }),
      expectedMode: 'dark',
    });
    assert.equal(result.ok, true);
    assert.equal(result.mode, 'dark');
  });

  it('несовпадение ref, класса и режима собирает проблемы', () => {
    const result = classifyThemeApplied({
      requested: 'fairy',
      facts: facts({ current: 'gobus', appHasThemeClass: false, backgroundCss: 'rgb(11, 15, 23)' }),
      expectedMode: 'light',
    });
    assert.equal(result.ok, false);
    assert.equal(result.problems.length, 3);
  });

  it('исчезнувшая тема, пустой --v-theme-background и неразобранный фон', () => {
    const result = classifyThemeApplied({
      requested: 'fairy',
      facts: facts({ listed: [], backgroundVar: '', backgroundCss: 'color-mix(in srgb, red, blue)' }),
    });
    assert.equal(result.ok, false);
    assert.match(result.problems.join('; '), /исчезла/);
    assert.match(result.problems.join('; '), /--v-theme-background пуст/);
    assert.match(result.problems.join('; '), /фон не разобран/);
  });
});
