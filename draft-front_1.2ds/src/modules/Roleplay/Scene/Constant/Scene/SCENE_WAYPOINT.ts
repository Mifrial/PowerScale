/** Оформление маркеров шагов маршрута на карте. */
export const SCENE_WAYPOINT = {
  /** Радиус кружка: в нём помещается «2 ОД», а не только номер шага. */
  radiusPx: 14,
  fontSize: 9,
  fill: 0x2563eb,
  turnEndFill: 0xf59e0b,
  beyondTurnFill: 0x64748b,
  textColor: 0xffffff,
  stroke: 0x0f172a,
  strokeWidth: 1.5,
} as const;
