/** Оформление маркеров шагов маршрута на карте. */
export const SCENE_WAYPOINT = {
  /** Радиус кружка: в нём помещается суммарное число ОД. */
  radiusPx: 14,
  fontSize: 10,
  fill: 0x2563eb,
  turnEndFill: 0xf59e0b,
  beyondTurnFill: 0x64748b,
  textColor: 0xffffff,
  stroke: 0x0f172a,
  strokeWidth: 1.5,
} as const;
