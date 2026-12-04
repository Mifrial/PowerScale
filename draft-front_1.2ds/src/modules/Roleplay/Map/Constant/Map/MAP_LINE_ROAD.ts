/**
 * Оформление дорог: обочина на траву, колеи грунта и булыжник мостовой.
 *
 * Деталь включается от экранной ширины ленты: на общем виде дорога остаётся
 * полосой, на 2–4× появляются поверхность и край. Цвета фактуры нейтральные,
 * поэтому рисунок читается на любой заливке дороги.
 */
export const MAP_LINE_ROAD = {
  /** Ниже этой экранной ширины дороги фактура не рисуется, px. */
  minScreenWidth: 6,
  /** Ширина, на которой фактура выходит на полную силу, px. */
  fullScreenWidth: 18,
  /**
   * Обочина: пыльная земля снаружи кромки, до заливки.
   *
   * Узкая и слабая: это утоптанный край, а не тень от ленты. Узкие тропы
   * обочину не получают, иначе становятся шире, чем есть.
   */
  shoulder: {
    color: '#8a7a5a',
    from: 1.34,
    to: 1,
    alpha: 0.09,
    steps: 5,
    minWorldWidth: 7,
  },
  /** Грунт: светлый гребень, две колеи, пыль и галька. */
  dirt: {
    /** Пыльная подложка: полупрозрачный цвет ленты над травой зеленеет. */
    base: { color: '#d6c094', alpha: 0.38 },
    crown: { color: '#f0e3c6', alpha: 0.06, half: 0.6, steps: 4 },
    /** Пятна земли: ровная заливка без них выглядит наклейкой. */
    mottle: {
      lightColor: '#e2d0a6',
      darkColor: '#5a4728',
      darkShare: 0.45,
      spacing: 7,
      maxCount: 220,
      length: { min: 4, max: 11 },
      width: { min: 2.4, max: 5 },
      alpha: { min: 0.06, max: 0.12 },
      endFade: 0.1,
    },
    rut: { color: '#3b2c18', alpha: 0.22, offset: 0.34, width: 0.2 },
    edge: { color: '#4a3a22', alpha: 0.1, inner: 0.82 },
    grit: {
      darkColor: '#4a3a22',
      lightColor: '#e8d8b2',
      lightShare: 0.45,
      spacing: 2.5,
      maxCount: 1200,
      size: { min: 0.8, max: 1.8 },
      alpha: { min: 0.16, max: 0.3 },
      /** Доля зёрен, прижатых к краям: середина дороги чище. */
      edgeBias: 0.45,
      endFade: 0.08,
    },
    streak: {
      color: '#d8c49a',
      spacing: 20,
      maxCount: 70,
      length: { min: 10, max: 26 },
      width: { min: 1.8, max: 3.2 },
      alpha: { min: 0.07, max: 0.14 },
      endFade: 0.1,
    },
  },
  /** Мостовая: серая подложка, тёмный раствор и светлые камни. */
  paved: {
    base: { color: '#b8b6ac', alpha: 0.5 },
    mortar: { color: '#3f3d36', alpha: 0.14 },
    stone: {
      lightColor: '#ffffff',
      warmColor: '#d8cfbc',
      darkColor: '#6f6d63',
      /** Доли светлых, тёплых и тёмных камней. */
      lightShare: 0.45,
      warmShare: 0.27,
      size: { min: 2.2, max: 3.4 },
      alpha: { min: 0.1, max: 0.2 },
      maxCount: 1800,
      /** Доля камней, прижатых к кромке: там кладка крупнее и темнее. */
      edgeBias: 0.7,
      endFade: 0.08,
    },
  },
} as const;
