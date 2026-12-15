import { describe, expect, it } from 'vitest';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneTurnPlanRequest } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneTurnPlanRequest';
import { GameSceneTurnPlannerService } from '@/modules/Roleplay/Game/Service/GameSceneTurnPlannerService';

function turn(cost = 1, degrees = 180): SceneMovementCapability {
  return {
    key: 'turn',
    ruleCode: 'turn',
    name: 'Поворот',
    kind: 'action',
    odCost: cost,
    directions: [],
    minDistance: { base: 0, size: 0 },
    maxDistance: { base: 0, size: 0 },
    maxStep: { base: 1, size: -2 },
    freeTurnDegrees: 0,
    clearanceShift: 0,
    turnDegrees: degrees,
    requiresPreviousSpeed: false,
    disabled: false,
  };
}

function request(overrides: Partial<SceneTurnPlanRequest> = {}): SceneTurnPlanRequest {
  return {
    pose: { boardId: 1, x: 100, y: 100, surfaceLevel: 0, facing: 0 },
    pieceId: 5,
    capabilities: [turn()],
    actionPoints: { current: 1, limit: 1, refill: true },
    facingAfter: 90,
    ...overrides,
  };
}

const planner = new GameSceneTurnPlannerService();

describe('GameSceneTurnPlannerService', () => {
  it('строит один шаг поворота и оставляет фигуру на месте', () => {
    const result = planner.plan(request());

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(1);
    expect(result.plan?.steps[0].ruleCode).toBe('turn');
    expect(result.plan?.steps[0].distanceUnits).toBe(0);
    expect(result.plan?.steps[0].from.x).toBe(100);
    expect(result.plan?.steps[0].to.x).toBe(100);
    expect(result.plan?.steps[0].facingAfter).toBe(90);
    expect(result.plan?.totalOd).toBe(1);
  });

  it('берёт кратчайший угол: 270° — это поворот на 90°', () => {
    const result = planner.plan(request({ facingAfter: 270 }));

    expect(result.reason).toBeNull();
    expect(result.plan?.steps[0].facingAfter).toBe(270);
    expect(result.plan?.totalOd).toBe(1);
  });

  it('округляет дробный взгляд до целого градуса', () => {
    const result = planner.plan(request({ facingAfter: 89.6 }));

    expect(result.reason).toBeNull();
    expect(result.plan?.steps[0].facingAfter).toBe(90);
  });

  it('не строит поворот, если взгляд уже выбран', () => {
    expect(planner.plan(request({ facingAfter: 0 })).reason).toBe('no_change');
  });

  it('отказывает без карточки поворота', () => {
    expect(planner.plan(request({ capabilities: [] })).reason).toBe('no_turn');
  });

  it('отказывает, если не хватает ОД', () => {
    expect(planner.plan(request({ actionPoints: { current: 0, limit: 1, refill: true } })).reason).toBe(
      'not_enough_od',
    );
  });

  it('выбирает самую дешёвую карточку, которая перекрывает угол', () => {
    const result = planner.plan(request({ capabilities: [turn(2, 180), turn(1, 90), turn(3, 180)], facingAfter: 90 }));

    expect(result.plan?.totalOd).toBe(1);
  });
});
