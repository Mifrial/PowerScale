import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPose } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPose';

/** Вход планировщика поворота на месте. */
export interface SceneTurnPlanRequest {
  pose: SceneMovementPose;
  pieceId: number;
  /** Возможности активного участника: из них выбирается карточка поворота. */
  capabilities: readonly SceneMovementCapability[];
  actionPoints: { current: number; limit: number; refill: boolean };
  /** Желаемый взгляд, градусы. */
  facingAfter: number;
}
