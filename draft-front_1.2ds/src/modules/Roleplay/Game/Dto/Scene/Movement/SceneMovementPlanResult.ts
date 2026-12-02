import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementPlanFailure } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanFailure';

/** Итог планировщика: план или причина отказа. */
export type SceneMovementPlanResult =
  { plan: SceneMovementPlan; reason: null } | { plan: null; reason: SceneMovementPlanFailure };
