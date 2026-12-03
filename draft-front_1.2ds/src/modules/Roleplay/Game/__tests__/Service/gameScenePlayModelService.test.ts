import { describe, expect, it } from 'vitest';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import { gameScenePlayModelService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayModelService';

function route(): SceneNavRoute {
  return {
    points: [
      [0, 0],
      [128, 0],
    ],
    segments: [],
    distance: 128,
    spatialDistance: 128,
    cost: 128,
  };
}

function step(overrides: Partial<SceneMovementPlanStep>): SceneMovementPlanStep {
  return {
    index: 0,
    ruleCode: 'run',
    name: 'Бег',
    kind: 'process-step',
    odCost: 1,
    distanceUnits: 128,
    from: { boardId: 1, x: 0, y: 0, surfaceLevel: 0, facing: 0 },
    to: { boardId: 1, x: 128, y: 0, surfaceLevel: 0, facing: 0 },
    facingAfter: 0,
    cumulativeOd: 1,
    turn: 0,
    boundary: 'none',
    ...overrides,
  };
}

function plan(steps: SceneMovementPlanStep[]): SceneMovementPlan {
  return {
    route: route(),
    pieceId: 7,
    steps,
    totalDistance: 256,
    totalOd: 3,
    turns: 2,
    currentOd: 2,
    odLimit: 3,
  };
}

describe('GameScenePlayModelService.waypoints', () => {
  it('пропускает поворот на месте и нумерует видимые шаги', () => {
    const waypoints = gameScenePlayModelService.waypoints(
      plan([
        step({ index: 0 }),
        step({ index: 1, ruleCode: 'turn', name: 'Поворот', kind: 'action', distanceUnits: 0 }),
        step({
          index: 2,
          distanceUnits: 64,
          cumulativeOd: 2,
          to: { boardId: 1, x: 192, y: 0, surfaceLevel: 0, facing: 0 },
        }),
      ]),
      64,
    );

    expect(waypoints.map((waypoint) => waypoint.index)).toEqual([1, 2]);
    expect(waypoints.map((waypoint) => waypoint.id)).toEqual([0, 2]);
    expect(waypoints.map((waypoint) => waypoint.totalOd)).toEqual([1, 2]);
    expect(waypoints[0].label).toBe('1 · Бег · итого 1 ОД · 2 ипари');
    expect(waypoints[1].label).toBe('2 · Бег · итого 2 ОД · 1 ипари');
    expect(waypoints[0].x).toBe(128);
    expect(waypoints[1].x).toBe(192);
  });

  it('помечает конец хода и следующий ход', () => {
    const waypoints = gameScenePlayModelService.waypoints(
      plan([
        step({ index: 0, boundary: 'turn-end' }),
        step({
          index: 1,
          turn: 1,
          to: { boardId: 1, x: 256, y: 0, surfaceLevel: 0, facing: 0 },
        }),
      ]),
      64,
    );

    expect(waypoints.map((waypoint) => waypoint.state)).toEqual(['turn-end', 'beyond-turn']);
  });

  it('без плана маркеров нет', () => {
    expect(gameScenePlayModelService.waypoints(null, 64)).toEqual([]);
  });
});
