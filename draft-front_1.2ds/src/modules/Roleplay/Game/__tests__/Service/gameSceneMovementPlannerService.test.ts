import { describe, expect, it } from 'vitest';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPlanRequest } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanRequest';
import { GameSceneMovementPlannerService } from '@/modules/Roleplay/Game/Service/GameSceneMovementPlannerService';

const stopped: CurrentSpeed = {
  horizontal: { stepsPerActionPoint: 0, direction: null },
  vertical: { stepsPerActionPoint: 0, direction: null },
};

const fast: CurrentSpeed = {
  horizontal: { stepsPerActionPoint: 2, direction: 'front' },
  vertical: { stepsPerActionPoint: 0, direction: null },
};

/** Движение на один шаг вперёд. */
function walk(overrides: Partial<SceneMovementCapability> = {}): SceneMovementCapability {
  return {
    key: 'walk',
    ruleCode: 'walk',
    name: 'Ходьба',
    kind: 'action',
    odCost: 1,
    directions: ['front'],
    minDistance: { base: 0, size: 0 },
    maxDistance: { base: 1, size: 0 },
    freeTurnDegrees: 90,
    turnDegrees: null,
    requiresPreviousSpeed: false,
    disabled: false,
    ...overrides,
  };
}

/** Бег: до двух шагов за действие, повторяемый шаг процесса. */
function run(overrides: Partial<SceneMovementCapability> = {}): SceneMovementCapability {
  return walk({
    key: 'run:run',
    ruleCode: 'run',
    name: 'Бег',
    kind: 'process-step',
    processRuleCode: 'run',
    processStepCode: 'run',
    processStart: true,
    processRepeatable: true,
    minDistance: { base: 1, size: 0 },
    maxDistance: { base: 2, size: 0 },
    ...overrides,
  });
}

/** Старый continuation-шаг: планировщик не должен его брать. */
function runContinue(): SceneMovementCapability {
  return run({
    key: 'run:run-continue',
    processStepCode: 'run-continue',
    processStart: false,
    processRepeatable: false,
  });
}

/** Спринт: от двух до четырёх шагов, только после разгона. */
function sprint(overrides: Partial<SceneMovementCapability> = {}): SceneMovementCapability {
  return walk({
    key: 'sprint:sprint',
    ruleCode: 'sprint',
    name: 'Спринт',
    kind: 'process-step',
    processRuleCode: 'sprint',
    processStepCode: 'sprint',
    processStart: true,
    processRepeatable: true,
    minDistance: { base: 2, size: 0 },
    maxDistance: { base: 4, size: 0 },
    requiresPreviousSpeed: true,
    disabled: true,
    ...overrides,
  });
}

/** Осторожное движение: шаг в любую сторону за два ОД. */
function careful(): SceneMovementCapability {
  return walk({
    key: 'careful',
    ruleCode: 'careful',
    name: 'Осторожное передвижение',
    odCost: 2,
    directions: ['front', 'flank', 'rear'],
    minDistance: { base: 0, size: 0 },
  });
}

/** Поворот на месте. */
function turn(): SceneMovementCapability {
  return walk({
    key: 'turn',
    ruleCode: 'turn',
    name: 'Поворот',
    directions: [],
    minDistance: { base: 0, size: 0 },
    maxDistance: { base: 0, size: 0 },
    freeTurnDegrees: 0,
    turnDegrees: 180,
  });
}

function route(
  points: ScenePoint[],
  transition: SceneNavRoute['segments'][number]['transition'] = null,
): SceneNavRoute {
  const distance = points
    .slice(1)
    .reduce((sum, point, index) => sum + Math.hypot(point[0] - points[index][0], point[1] - points[index][1]), 0);

  return {
    points,
    segments: [
      {
        boardId: 1,
        level: 0,
        elevation: 0,
        covered: false,
        transition,
        points,
      },
    ],
    distance,
    spatialDistance: distance,
    cost: distance,
  };
}

function request(overrides: Partial<SceneMovementPlanRequest> = {}): SceneMovementPlanRequest {
  return {
    route: route([
      [0, 0],
      [128, 0],
    ]),
    pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 0, facing: 0 },
    piece: { id: 1, radius: 32, combatKey: 'character:1' },
    movementStep: { base: 1, size: 0 },
    resolution: 64,
    characteristics: new Map(),
    currentSpeed: stopped,
    actionPoints: { current: 3, limit: 3, refill: true },
    capabilities: [walk()],
    ...overrides,
  };
}

const planner = new GameSceneMovementPlannerService();

describe('GameSceneMovementPlannerService', () => {
  it('делит прямую на действия по вилке карточки', () => {
    const result = planner.plan(request());

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(2);
    expect(result.plan?.steps.map((step) => step.distanceUnits)).toEqual([64, 64]);
    expect(result.plan?.steps.map((step) => step.cumulativeOd)).toEqual([1, 2]);
    expect(result.plan?.totalDistance).toBe(128);
    expect(result.plan?.totalOd).toBe(2);
    expect(result.plan?.turns).toBe(1);
  });

  it('ставит отдельный поворот перед движением вбок', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [0, 128],
        ]),
        capabilities: [walk(), turn()],
      }),
    );

    expect(result.plan?.steps.map((step) => step.ruleCode)).toEqual(['turn', 'walk', 'walk']);
    expect(result.plan?.steps[0].distanceUnits).toBe(0);
    expect(result.plan?.steps[0].facingAfter).toBe(90);
    expect(result.plan?.steps[1].from.facing).toBe(90);
    expect(result.plan?.totalOd).toBe(3);
  });

  it('не платит за поворот в пределах freeTurn', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 0],
          [128, 128],
        ]),
        capabilities: [walk(), turn()],
      }),
    );

    expect(result.plan?.steps).toHaveLength(4);
    expect(result.plan?.steps.some((step) => step.ruleCode === 'turn')).toBe(false);
    expect(result.plan?.steps[2].facingAfter).toBe(90);
  });

  it('переходит с бега на спринт после двух шагов', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 0],
          [384, 0],
        ]),
        capabilities: [walk(), run(), sprint()],
      }),
    );

    expect(result.plan?.steps.map((step) => step.ruleCode)).toEqual(['run', 'sprint']);
    expect(result.plan?.steps[1].distanceUnits).toBe(256);
  });

  it('склеивает коллинеарные пробы навигации и берёт действия по максимуму', () => {
    const points = Array.from({ length: 14 }, (_, index): ScenePoint => [index * 32, 0]);
    const result = planner.plan(
      request({
        route: route(points),
        capabilities: [walk(), run()],
      }),
    );

    expect(result.plan?.totalDistance).toBe(416);
    expect(result.plan?.steps.map((step) => step.distanceUnits)).toEqual([128, 128, 128, 32]);
    expect(result.plan?.totalOd).toBe(4);
    expect(result.plan?.steps.every((step) => Number.isInteger(step.distanceUnits))).toBe(true);
  });

  it('переходит на спринт внутри длинного прямого участка', () => {
    const points = Array.from({ length: 14 }, (_, index): ScenePoint => [index * 32, 0]);
    const result = planner.plan(
      request({
        route: route(points),
        capabilities: [walk(), run(), sprint()],
      }),
    );

    expect(result.plan?.steps.map((step) => [step.ruleCode, step.distanceUnits])).toEqual([
      ['run', 128],
      ['sprint', 256],
      ['walk', 32],
    ]);
    expect(result.plan?.steps[0].processStart).toBe(true);
    expect(result.plan?.steps[0].processRepeatable).toBe(true);
    expect(result.plan?.steps[1].processStepCode).toBe('sprint');
    expect(result.plan?.totalDistance).toBe(416);
    expect(result.plan?.totalOd).toBe(3);
  });

  it('не берёт continuation-шаг старой ревизии', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [256, 0],
        ]),
        capabilities: [walk(), run(), runContinue()],
      }),
    );

    expect(result.plan?.steps.every((step) => step.processStepCode !== 'run-continue')).toBe(true);
    expect(result.plan?.totalOd).toBe(2);
  });

  it('разрешает спринт первым, если скорость уже есть', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [384, 0],
        ]),
        currentSpeed: fast,
        capabilities: [walk(), run(), sprint()],
      }),
    );

    expect(result.plan?.steps[0].ruleCode).toBe('sprint');
    expect(result.plan?.totalOd).toBe(2);
  });

  it('сбрасывает скорость на границе хода', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [384, 0],
        ]),
        actionPoints: { current: 1, limit: 1, refill: true },
        capabilities: [walk(), run(), sprint()],
      }),
    );

    expect(result.plan?.totalOd).toBe(3);
    expect(result.plan?.steps.map((step) => step.turn)).toEqual([0, 1, 2]);
    expect(result.plan?.steps.filter((step) => step.turn > 0).every((step) => step.ruleCode !== 'sprint')).toBe(true);
  });

  it('отказывает, когда текущий ход пуст и новых ходов нет', () => {
    const result = planner.plan(request({ actionPoints: { current: 0, limit: 3, refill: false } }));

    expect(result.reason).toBe('not_enough_od');
  });

  it('строит план следующего хода с нуля ОД', () => {
    const result = planner.plan(request({ actionPoints: { current: 0, limit: 3, refill: true } }));

    expect(result.reason).toBeNull();
    expect(result.plan?.steps.map((step) => step.turn)).toEqual([1, 1]);
    expect(result.plan?.turns).toBe(2);
  });

  it('раскладывает маршрут на два хода и помечает границу', () => {
    const result = planner.plan(
      request({
        actionPoints: { current: 1, limit: 1, refill: true },
      }),
    );

    expect(result.plan?.turns).toBe(2);
    expect(result.plan?.steps.map((step) => step.turn)).toEqual([0, 1]);
    expect(result.plan?.steps[0].boundary).toBe('turn-end');
    expect(result.plan?.steps[1].boundary).toBe('none');
  });

  it('отказывает на переходе между уровнями', () => {
    const result = planner.plan(
      request({
        route: route(
          [
            [0, 0],
            [128, 0],
          ],
          { type: 'climb', delta: 64 },
        ),
      }),
    );

    expect(result.reason).toBe('transition');
  });

  it('отказывает без карточки поворота и без движения вбок', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [0, 128],
        ]),
        capabilities: [walk()],
      }),
    );

    expect(result.reason).toBe('no_turn');
  });

  it('обходится осторожным движением вместо поворота', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [0, 64],
        ]),
        capabilities: [walk(), careful()],
      }),
    );

    expect(result.plan?.steps).toHaveLength(1);
    expect(result.plan?.steps[0].ruleCode).toBe('careful');
    expect(result.plan?.steps[0].facingAfter).toBe(90);
    expect(result.plan?.totalOd).toBe(2);
  });

  it('идёт назад осторожным движением, не разворачиваясь', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [-64, 0],
        ]),
        capabilities: [walk(), careful()],
      }),
    );

    expect(result.plan?.steps).toHaveLength(1);
    expect(result.plan?.steps[0].ruleCode).toBe('careful');
    expect(result.plan?.steps[0].facingAfter).toBe(0);
    expect(result.plan?.totalOd).toBe(2);
  });

  it('отказывает без карточки движения назад', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [-64, 0],
        ]),
        capabilities: [walk()],
      }),
    );

    expect(result.reason).toBe('no_turn');
  });

  it('отказывает, когда каталог пуст', () => {
    const result = planner.plan(request({ capabilities: [] }));

    expect(result.reason).toBe('no_movement');
  });

  it('считает длинный маршрут без перебора лишних состояний', () => {
    const points = Array.from({ length: 129 }, (_, index): ScenePoint => [index * 32, 0]);
    const started = performance.now();
    const result = planner.plan(
      request({
        route: route(points),
        actionPoints: { current: 5, limit: 5, refill: true },
        capabilities: [walk(), run(), sprint()],
      }),
    );

    expect(result.plan?.totalDistance).toBe(4096);
    expect(performance.now() - started).toBeLessThan(5000);
  });

  it('держит фактические дистанции округлённых точек', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 128],
        ]),
        capabilities: [walk(), run()],
      }),
    );

    for (const step of result.plan?.steps ?? []) {
      const actual = Math.round(Math.hypot(step.to.x - step.from.x, step.to.y - step.from.y));
      expect(actual).toBe(step.distanceUnits);
    }
  });
});
