import type { SceneMovementPlanBoundary } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanBoundary';
import type { SceneMovementPlanPoint } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanPoint';
import type { SceneMovementPose } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPose';

/** Одно действие плана: шаг движения или отдельный поворот. */
export interface SceneMovementPlanStep {
  index: number;
  ruleCode: string;
  name: string;
  kind: 'action' | 'process-step';
  processRuleCode?: string;
  processStepCode?: string;
  /** Шаг открывает процесс или продолжает уже открытый. */
  processStart?: boolean;
  /** Процесс можно продолжать этим же шагом (self-edge). */
  processRepeatable?: boolean;
  /** Стоимость действия в ОД. */
  odCost: number;
  /** Пройденная дистанция в целых единицах сцены; у поворота 0. */
  distanceUnits: number;
  /** Промежуточные точки маршрута, если шаг идёт по дуге или ломаной. */
  path?: SceneMovementPlanPoint[];
  from: SceneMovementPose;
  to: SceneMovementPose;
  facingAfter: number;
  /** Потрачено ОД с начала плана. */
  cumulativeOd: number;
  /** Ноль — текущий ход. */
  turn: number;
  boundary: SceneMovementPlanBoundary;
}
