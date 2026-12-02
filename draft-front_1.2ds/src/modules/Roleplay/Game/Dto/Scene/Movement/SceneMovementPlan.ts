import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';

/** План движения по маршруту. */
export interface SceneMovementPlan {
  route: SceneNavRoute;
  /** Фигура, для которой построен план. */
  pieceId: number;
  steps: SceneMovementPlanStep[];
  /** Длина плана в целых единицах сцены. */
  totalDistance: number;
  /** Сумма стоимости действий в ОД. */
  totalOd: number;
  /** Сколько ходов займёт маршрут. */
  turns: number;
  /** Остаток ОД в текущем ходу на момент плана. */
  currentOd: number;
  odLimit: number;
}
