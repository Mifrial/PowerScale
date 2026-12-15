import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPose } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPose';

/** Вход планировщика маршрута проверяемой сцены. */
export interface SceneMovementPlanRequest {
  route: SceneNavRoute;
  pose: SceneMovementPose;
  /** Идентификатор фигуры на сцене. */
  piece: { id: number; radius: number; clearanceRadius?: number; combatKey: string };
  /** Шаг персонажа в ипари. */
  movementStep: DimensionalNumberValue;
  /** Рост персонажа в единицах сцены; без него — разрешение (1 ипари). */
  heightUnits?: number;
  /** Разрешение сцены: единиц сцены в ипари. */
  resolution: number;
  characteristics: ReadonlyMap<string, DimensionalNumberValue>;
  /** Скорость перед первым действием: спринт может быть первым. */
  currentSpeed: CurrentSpeed;
  actionPoints: { current: number; limit: number; refill: boolean };
  capabilities: readonly SceneMovementCapability[];
  /** Ключи возможностей, выключенных снаружи. */
  disabledCapabilities?: string[];
  /** Желаемый взгляд после последнего шага; null — вдоль маршрута. */
  desiredFacing?: number | null;
  /**
   * Может ли фигура стоять в точке на уровне.
   *
   * Без проверки план может закончить шаг на кромке мебели со стороны пола:
   * сервер такую точку отвергает, потому что круг тела ещё пересекает предмет.
   */
  standable?: (boardId: number, point: ScenePoint, surfaceLevel: number, clearanceRadius?: number) => boolean;
  /**
   * Свободен ли отрезок от точки до точки от чужих фигур.
   *
   * Маршрут строится без фигур, поэтому прямая может пройти сквозь соседа.
   * Сквозь фигуру ходить нельзя: такой маршрут не раскладывается на шаги.
   */
  clear?: (boardId: number, from: ScenePoint, to: ScenePoint, surfaceLevel: number) => boolean;
  /**
   * Свободен ли прямой подотрезок для указанного габарита движения.
   *
   * Маршрут строится под самый узкий габарит доступных карточек, поэтому
   * обычная карточка обязана проверить свой, более широкий габарит.
   */
  passes?: (
    boardId: number,
    from: ScenePoint,
    fromLevel: number,
    to: ScenePoint,
    toLevel: number,
    radius: number,
  ) => boolean;
}
