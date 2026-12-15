import { describe, expect, it } from 'vitest';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneMoveTarget } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMoveTarget';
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

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 7,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: 3,
    rosterId: 3,
    objectTemplateId: null,
    label: 'Эльфотест',
    boardId: 1,
    x: 0,
    y: 0,
    surfaceLevel: 0,
    facing: 0,
    radius: 16,
    clearanceRadius: 8,
    height: null,
    tint: null,
    isPlaced: true,
    isHidden: false,
    controlMode: 'users',
    version: 1,
    canMove: true,
    ...overrides,
  };
}

function target(overrides: Partial<GameSceneMoveTarget> = {}): GameSceneMoveTarget {
  return { boardId: 1, x: 128, y: 64, surfaceLevel: 0, invalid: false, ...overrides };
}

describe('GameScenePlayModelService.actors', () => {
  it('подставляет вторую строку с ОД по видимому статусу', () => {
    const actors = gameScenePlayModelService.actors(
      [piece()],
      new Map(),
      {},
      null,
      null,
      null,
      null,
      null,
      new Map([[7, { text: '3 ОД' }]]),
    );

    expect(actors[0].caption).toEqual({ text: '3 ОД' });
  });

  it('вешает ауру электрозаряда на фигуру с зарядом', () => {
    const actors = gameScenePlayModelService.actors(
      [piece()],
      new Map(),
      {},
      null,
      null,
      null,
      null,
      null,
      new Map(),
      new Map([[7, { id: 'electrocharge', strength: 2 }]]),
    );

    expect(actors[0].aura).toEqual({ id: 'electrocharge', strength: 2 });
  });

  it('не подписывает цель маршрута: у призрака только номер шага', () => {
    const actors = gameScenePlayModelService.actors(
      [piece()],
      new Map(),
      {},
      7,
      piece(),
      target(),
      null,
      null,
      new Map([[7, { text: '3 ОД' }]]),
    );
    const ghost = actors.find((actor) => actor.target === true);

    expect(ghost?.label).toBe('');
    expect(ghost?.caption).toBeUndefined();
  });

  it('рисует призрак точки под курсором отдельным маркером', () => {
    const actors = gameScenePlayModelService.actors(
      [piece()],
      new Map(),
      {},
      7,
      piece(),
      target(),
      null,
      null,
      new Map(),
      new Map(),
      target({ x: 32, y: 32 }),
    );
    const ghosts = actors.filter((actor) => actor.target === true);

    expect(ghosts.map((actor) => actor.id)).toEqual([-1, -2]);
    expect(ghosts[1]?.x).toBe(32);
  });

  it('не дублирует призрак на уже поставленной точке', () => {
    const move = target();
    const actors = gameScenePlayModelService.actors(
      [piece()],
      new Map(),
      {},
      7,
      piece(),
      move,
      null,
      null,
      new Map(),
      new Map(),
      move,
    );

    expect(actors.filter((actor) => actor.target === true)).toHaveLength(1);
  });
});
