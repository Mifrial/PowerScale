/** Геометрия и палитра штампа города. */
export const MAP_CITY = {
  /** Доля радиуса, которую занимает стена. */
  wallShare: 0.09,
  /** Добавка к доле стены, чтобы города не были одинаковыми. */
  wallShareJitter: 0.03,
  /** Угол ворот: хватает, чтобы маршрут прошёл по сетке. */
  gateAngle: 0.18,
  /** Цвета города: земля, крыши, стены. */
  colors: {
    ground: '#ddcba8',
    groundStroke: '#6b5a45',
    citadelGround: '#cfba92',
    wall: '#7e7363',
    wallStroke: '#4d453b',
    suburb: '#cdbb95',
  },
} as const;
