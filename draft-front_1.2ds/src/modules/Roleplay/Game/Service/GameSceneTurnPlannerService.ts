import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementPlanResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanResult';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import type { SceneTurnPlanRequest } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneTurnPlanRequest';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';

/**
 * План поворота на месте.
 *
 * Маршрута нет: фигура остаётся в той же точке, меняется только взгляд.
 * Карточка поворота берётся из тех же возможностей, что и движение, поэтому
 * цена и предел угла остаются в правилах, а не в этом сервисе.
 */
export class GameSceneTurnPlannerService {
  /** Собирает один шаг поворота или объясняет, почему его нет. */
  plan(request: SceneTurnPlanRequest): SceneMovementPlanResult {
    const desired = this.normalize(request.facingAfter);
    const delta = this.angleDelta(request.pose.facing, desired);
    if (delta === 0) return { plan: null, reason: 'no_change' };

    const option = this.turnOption(request.capabilities, delta);
    if (option === null) return { plan: null, reason: 'no_turn' };
    if (request.actionPoints.current < option.odCost) return { plan: null, reason: 'not_enough_od' };

    const step: SceneMovementPlanStep = {
      index: 0,
      ruleCode: option.ruleCode,
      name: option.name,
      kind: option.kind,
      ...(option.processRuleCode === undefined ? {} : { processRuleCode: option.processRuleCode }),
      ...(option.processStepCode === undefined ? {} : { processStepCode: option.processStepCode }),
      ...(option.processStart === undefined ? {} : { processStart: option.processStart }),
      ...(option.processRepeatable === undefined ? {} : { processRepeatable: option.processRepeatable }),
      odCost: option.odCost,
      distanceUnits: 0,
      from: request.pose,
      to: { ...request.pose, facing: desired },
      facingAfter: desired,
      cumulativeOd: option.odCost,
      turn: 0,
      boundary: 'none',
    };
    const route: SceneNavRoute = { points: [], segments: [], distance: 0, spatialDistance: 0, cost: 0 };
    const plan: SceneMovementPlan = {
      route,
      pieceId: request.pieceId,
      steps: [step],
      totalDistance: 0,
      totalOd: option.odCost,
      turns: 1,
      currentOd: request.actionPoints.current,
      odLimit: request.actionPoints.limit,
    };

    return { plan, reason: null };
  }

  /** Самая дешёвая карточка, которая перекрывает угол. */
  private turnOption(capabilities: readonly SceneMovementCapability[], delta: number): SceneMovementCapability | null {
    let best: SceneMovementCapability | null = null;
    for (const capability of capabilities) {
      if (capability.turnDegrees === null || capability.disabled) continue;
      if (delta > capability.turnDegrees) continue;
      if (best === null || capability.odCost < best.odCost) best = capability;
    }

    return best;
  }

  /** Кратчайшая разница углов 0..180. */
  private angleDelta(from: number, to: number): number {
    let delta = (to - from) % 360;
    if (delta > 180) delta -= 360;
    if (delta < -180) delta += 360;

    return Math.abs(delta);
  }

  /** Угол в диапазоне 0..359; сервер принимает взгляд только целым. */
  private normalize(facing: number): number {
    const normalized = Math.round(facing) % 360;

    return normalized < 0 ? normalized + 360 : normalized;
  }
}
