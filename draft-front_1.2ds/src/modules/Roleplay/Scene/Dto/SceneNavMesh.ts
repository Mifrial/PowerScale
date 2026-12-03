import type { SceneBounds } from '@/modules/Roleplay/Scene/Dto/SceneBounds';
import type { SceneDeckFrame } from '@/modules/Roleplay/Scene/Service/SceneDeck';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRampSlope } from '@/modules/Roleplay/Scene/Dto/SceneRampSlope';
import type { SceneNavSurface } from '@/modules/Roleplay/Scene/Enum/SceneNavSurface';

/** Тип перехода между уровнями. */
export type SceneNavTransitionType = 'walk' | 'climb' | 'drop';

/**
 * Переход между уровнями.
 *
 * `walk` — обычный шаг: перепад в пределах `stepIpari` или постепенный съезд.
 * `climb` — подъём/подтягивание в пределах `climbIpari`. `drop` — безопасный
 * спуск в пределах `dropIpari`. Перепад больше порога звена не создаёт.
 */
export interface SceneNavTransition {
  type: SceneNavTransitionType;
  /** Перепад высот: положительный — вверх. */
  delta: number;
}

/** Сосед треугольника по общему ребру. */
export interface SceneNavLink {
  /** Индекс соседнего треугольника. */
  to: number;
  /** Концы общего ребра; порядок не важен. */
  left: ScenePoint;
  right: ScenePoint;
  /** Длина общего ребра. */
  length: number;
  /** Переход между уровнями; у обычного звена — `null`. */
  transition: SceneNavTransition | null;
}

/** Треугольник навигационной сетки. */
export interface SceneNavTriangle {
  points: [ScenePoint, ScenePoint, ScenePoint];
  /** Скорость поверхности: 100 — норма. */
  speed: number;
  /** Уровень поверхности: 0 — базовый слой, больше — настилы. */
  level: number;
  /** Высота уровня над нулём поля, единицы сцены. */
  elevation: number;
  /** Полоса перил: узкий уровень на `railHeightIpari` выше настила. */
  rail: boolean;
  /** Вид поверхности: земля, мост, съезд, лестница или проходимая крыша. */
  surface: SceneNavSurface;
  centroid: ScenePoint;
  links: SceneNavLink[];
}

/** Область одинаковой скорости, из которой собрана сетка. */
export interface SceneNavRegion {
  speed: number;
  /** Уровень поверхности: 0 — базовый слой, больше — настилы. */
  level: number;
  /** Высота уровня над нулём поля, единицы сцены. */
  elevation: number;
  /** Съезд: высота меняется вдоль длинной стороны; у настила — `null`. */
  slope: SceneRampSlope | null;
  /** Полоса перил: полосы соединяются только по длинным сторонам. */
  rail: boolean;
  /** Вид поверхности: земля, мост, съезд, лестница или проходимая крыша. */
  surface: SceneNavSurface;
  /** Рамка настила для правил порталов; у базы — `null`. */
  frame: SceneDeckFrame | null;
  outer: ScenePoint[];
  holes: ScenePoint[][];
}

/** Навигационная сетка поля. */
export interface SceneNavMesh {
  /** Поле, по которому построена сетка. */
  boardId: number;
  triangles: SceneNavTriangle[];
  regions: SceneNavRegion[];
  /** Радиус, под который построена сетка. */
  agentRadius: number;
  /** Разрешение локации: единицы сцены в ипари. */
  resolution: number;
  /** Максимальная скорость сцены: нужна для эвристики A*. */
  maxSpeed: number;
  bounds: SceneBounds;
}

/** Участок маршрута на одном уровне. */
export interface SceneNavSegment {
  /** Поле, в координатах которого заданы точки участка. */
  boardId: number;
  level: number;
  /** Высота уровня над нулём поля, единицы сцены. */
  elevation: number;
  /**
   * Наклон марша, если участок идёт по лестнице или съезду.
   *
   * Верхняя отметка остаётся в `elevation`, а высота под ногами меняется вдоль
   * `slope`. Планировщику это нужно, чтобы шаг смены уровня не перепрыгнул
   * больше `H/4` между началом и концом действия.
   */
  slope?: SceneRampSlope | null;
  /** Участок проходит под более высокой поверхностью: рисуется приглушённо. */
  covered: boolean;
  /** Переход с предыдущего участка; у первого участка — `null`. */
  transition: SceneNavTransition | null;
  points: ScenePoint[];
}

/** Маршрут по навигационной сетке. */
export interface SceneNavRoute {
  points: ScenePoint[];
  /** Участки по уровням: по настилу, под настилом, по земле. */
  segments: SceneNavSegment[];
  /** Длина полилинии в единицах сцены. */
  distance: number;
  /**
   * Длина пути с учётом высоты: для наклона и подъёма больше горизонтальной.
   * Именно её показывает freeform как расстояние маршрута.
   */
  spatialDistance: number;
  /** Стоимость прохода: длина с поправкой на скорость и переходы. */
  cost: number;
}
