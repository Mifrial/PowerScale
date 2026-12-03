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
  /** Суммарно потрачено ОД к этому шагу включительно: пишется в кружке. */
  totalOd: number;
  /** Подсказка: «3 · Бег · итого 2 ОД · 2 ипари». */
  label: string;
  state: SceneWaypointState;
}
