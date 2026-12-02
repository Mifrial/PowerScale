import type { SceneWaypointState } from '@/modules/Roleplay/Scene/Enum/SceneWaypointState';

/** Маркер шага маршрута поверх линии движения. */
export interface SceneWaypoint {
  /** Уникальный id; у плана — индекс действия. */
  id: number;
  boardId: number;
  x: number;
  y: number;
  /** Уровень поверхности: 0 — пол, больше — настилы. */
  level: number;
  /** Номер шага по порядку. */
  index: number;
  /** Подсказка: «3 · Бег · 1 ОД · 2 шага». */
  label: string;
  state: SceneWaypointState;
}
