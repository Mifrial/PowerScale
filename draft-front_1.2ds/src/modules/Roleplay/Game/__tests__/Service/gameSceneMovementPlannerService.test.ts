import { describe, expect, it } from 'vitest';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRampSlope } from '@/modules/Roleplay/Scene/Dto/SceneRampSlope';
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
    maxStep: { base: 1, size: -2 },
    freeTurnDegrees: 90,
    clearanceShift: 0,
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

/** Осторожное движение: шаг в любую сторону за два ОД, перешаг до H/2. */
function careful(overrides: Partial<SceneMovementCapability> = {}): SceneMovementCapability {
  return walk({
    key: 'careful',
    ruleCode: 'careful',
    name: 'Осторожное передвижение',
    odCost: 2,
    directions: ['front', 'flank', 'rear'],
    minDistance: { base: 0, size: 0 },
    maxStep: { base: 1, size: -1 },
    ...overrides,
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
    clearanceShift: 0,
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

function levelRoute(
  parts: {
    points: ScenePoint[];
    level: number;
    boardId?: number;
    elevation?: number;
    slope?: SceneRampSlope | null;
    transition?: SceneNavRoute['segments'][number]['transition'];
  }[],
): SceneNavRoute {
  const segments = parts.map((part, index) => ({
    boardId: part.boardId ?? 1,
    level: part.level,
    elevation: part.elevation ?? 0,
    slope: part.slope ?? null,
    covered: false,
    transition: index === 0 ? null : (part.transition ?? { type: 'walk' as const, delta: 0 }),
    points: part.points,
  }));
  const all = segments.flatMap((segment) => segment.points);
  let distance = 0;
  for (let index = 1; index < all.length; index += 1) {
    distance += Math.hypot(all[index][0] - all[index - 1][0], all[index][1] - all[index - 1][1]);
  }

  return {
    points: all,
    segments,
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

interface ReferenceOption {
  min: number;
  max: number;
  odCost: number;
  requiresSpeed: boolean;
}

/** Полный перебор длин на прямой: эталон для проверки отсечения. */
function referencePlan(
  total: number,
  options: ReferenceOption[],
  limit: number,
  startTurnOd: number,
  startCanSprint: boolean,
  refill: boolean,
): { od: number; actions: number } | null {
  interface Node {
    position: number;
    canSprint: boolean;
    turnOd: number;
    od: number;
    actions: number;
  }
  const key = (node: Node): string => `${node.position}|${node.canSprint ? 1 : 0}|${node.turnOd}`;
  const best = new Map<string, { od: number; actions: number }>();
  const queue: Node[] = [{ position: 0, canSprint: startCanSprint, turnOd: startTurnOd, od: 0, actions: 0 }];
  best.set(key(queue[0]), { od: 0, actions: 0 });

  while (queue.length > 0) {
    queue.sort((left, right) => left.od - right.od || left.actions - right.actions);
    const node = queue.shift();
    if (node === undefined) break;
    const known = best.get(key(node));
    if (known === undefined || known.od !== node.od || known.actions !== node.actions) continue;
    if (node.position === total) return { od: node.od, actions: node.actions };

    for (const option of options) {
      if (option.odCost > limit) continue;
      let turnOd = node.turnOd;
      let canSprint = node.canSprint;
      if (turnOd + option.odCost > limit) {
        if (!refill) continue;
        turnOd = 0;
        canSprint = false;
      }
      if (option.requiresSpeed && !canSprint) continue;
      const nextTurnOd = turnOd + option.odCost;
      const nextOd = node.od + option.odCost;
      const nextActions = node.actions + 1;
      const maxAdvance = Math.min(option.max, total - node.position);
      for (let advance = option.min; advance <= maxAdvance; advance += 1) {
        const next: Node = {
          position: node.position + advance,
          canSprint: option.odCost > 0 && Math.floor(advance / option.odCost) >= 2,
          turnOd: nextTurnOd,
          od: nextOd,
          actions: nextActions,
        };
        const nextKey = key(next);
        const previous = best.get(nextKey);
        if (
          previous !== undefined &&
          (previous.od < next.od || (previous.od === next.od && previous.actions <= next.actions))
        ) {
          continue;
        }
        best.set(nextKey, { od: next.od, actions: next.actions });
        queue.push(next);
      }
    }
  }

  return null;
}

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

  it('доворачивает в пределах freeTurn без отдельного действия', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 0],
        ]),
        capabilities: [walk(), turn()],
        desiredFacing: 45,
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps.some((step) => step.ruleCode === 'turn')).toBe(false);
    expect(result.plan?.steps[result.plan.steps.length - 1]?.facingAfter).toBe(45);
    expect(result.plan?.totalOd).toBe(2);
  });

  it('добавляет поворот, если желаемый взгляд вне freeTurn', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 0],
        ]),
        capabilities: [walk(), turn()],
        desiredFacing: 135,
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps.map((step) => step.ruleCode)).toEqual(['walk', 'walk', 'turn']);
    expect(result.plan?.steps[result.plan.steps.length - 1]?.facingAfter).toBe(135);
    expect(result.plan?.totalOd).toBe(3);
  });

  it('поворачивает на 180 градусов отдельной карточкой', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 0],
        ]),
        capabilities: [walk(), turn()],
        desiredFacing: 180,
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps[result.plan.steps.length - 1]?.ruleCode).toBe('turn');
    expect(result.plan?.steps[result.plan.steps.length - 1]?.facingAfter).toBe(180);
  });

  it('не рвёт действие на границе уровня walk', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
          },
          {
            points: [
              [64, 0],
              [128, 0],
            ],
            level: 1,
          },
        ]),
        capabilities: [walk()],
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(2);
    expect(result.plan?.steps.map((step) => [step.from.surfaceLevel, step.to.surfaceLevel])).toEqual([
      [0, 1],
      [1, 1],
    ]);
  });

  it('спускает с марша у нижней кромки без отдельного перепада', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 64],
              [0, 0],
            ],
            level: 1,
            elevation: 128,
            slope: { from: [0, 0], to: [0, 64], low: 0, high: 128 },
          },
          {
            points: [
              [0, 0],
              [0, -64],
            ],
            level: 0,
          },
        ]),
        pose: { boardId: 1, x: 0, y: 64, surfaceLevel: 1, facing: 270 },
        heightUnits: 80,
        actionPoints: { current: 5, limit: 5, refill: true },
        capabilities: [walk()],
      }),
    );

    expect(result.reason).toBeNull();
    const changes = result.plan?.steps.filter((step) => step.from.surfaceLevel === 1 && step.to.surfaceLevel === 0);
    expect(changes).toHaveLength(1);
    // Спуск заканчивается ровно на нижней кромке марша, а не отдельным
    // микродействием в один юнит.
    expect(changes![0].to.y).toBe(0);
    expect(result.plan?.steps).toHaveLength(2);
  });

  it('переносит шаг на парную площадку другого поля без лишней длины', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
          },
          {
            points: [
              [1000, 0],
              [1064, 0],
            ],
            level: 0,
            boardId: 2,
          },
        ]),
        capabilities: [walk()],
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(2);
    expect(result.plan?.steps.map((step) => [step.from.boardId, step.to.boardId])).toEqual([
      [1, 2],
      [2, 2],
    ]);
    expect(result.plan?.steps[0].distanceUnits).toBe(64);
    expect(result.plan?.steps[0].to.x).toBe(1000);
  });

  it('ведёт уровень по новому полю после стыка', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
          },
          {
            points: [
              [1000, 0],
              [1064, 0],
            ],
            level: 1,
            boardId: 2,
          },
        ]),
        capabilities: [walk()],
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps.map((step) => [step.to.boardId, step.to.surfaceLevel])).toEqual([
      [2, 1],
      [2, 1],
    ]);
  });

  it('отказывает на climb-переходе, пока нет действия подъёма', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
          },
          {
            points: [
              [64, 0],
              [128, 0],
            ],
            level: 1,
            transition: { type: 'climb', delta: 32 },
          },
        ]),
      }),
    );

    expect(result.plan).toBeNull();
    expect(result.reason).toBe('transition');
  });

  it('не поднимает на стол ходьбой через последний юнит подъёма', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
            elevation: 0,
          },
          {
            points: [
              [64, 0],
              [128, 0],
            ],
            level: 1,
            elevation: 32,
            transition: { type: 'climb', delta: 32 },
          },
        ]),
        capabilities: [walk(), careful(), run()],
      }),
    );

    expect(result.reason).toBeNull();
    const climbs = result.plan?.steps.filter((step) => step.from.surfaceLevel !== step.to.surfaceLevel) ?? [];
    expect(climbs).toHaveLength(1);
    expect(climbs[0]?.ruleCode).toBe('careful');
  });

  it('считает перепад по высоте, даже если номер уровня не изменился', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 1,
            elevation: 32,
          },
          {
            points: [
              [64, 0],
              [128, 0],
            ],
            level: 1,
            elevation: 0,
            transition: { type: 'drop', delta: -32 },
          },
        ]),
        pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 1, facing: 0 },
        capabilities: [walk(), careful(), run()],
      }),
    );

    expect(result.reason).toBeNull();
    const rules = result.plan?.steps.map((step) => step.ruleCode) ?? [];
    expect(rules).not.toContain('run');
    expect(rules).toContain('careful');
    expect(result.plan?.totalOd).toBe(3);
  });

  it('пропускает звено навмеша, если перепад в пределах H/4', () => {
    const result = planner.plan(
      request({
        heightUnits: 128,
        capabilities: [walk({ maxStep: { base: 1, size: -1 } })],
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
          },
          {
            points: [
              [64, 0],
              [128, 0],
            ],
            level: 1,
            transition: { type: 'climb', delta: 32 },
          },
        ]),
      }),
    );

    expect(result.plan).not.toBeNull();
    expect(result.reason).toBeNull();
  });

  it('не пропускает звено выше H/4 у низкого актора', () => {
    const result = planner.plan(
      request({
        heightUnits: 64,
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 0,
          },
          {
            points: [
              [64, 0],
              [128, 0],
            ],
            level: 1,
            transition: { type: 'walk', delta: 17 },
          },
        ]),
      }),
    );

    expect(result.plan).toBeNull();
    expect(result.reason).toBe('transition');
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

  it('перешагивает полосу H/4…H/2 только осторожным движением', () => {
    const band = levelRoute([
      {
        points: [
          [0, 0],
          [32, 0],
        ],
        level: 0,
        elevation: 0,
      },
      {
        points: [
          [32, 0],
          [64, 0],
        ],
        level: 1,
        elevation: 32,
        transition: { type: 'climb', delta: 32 },
      },
    ]);

    expect(planner.plan(request({ route: band, heightUnits: 64, capabilities: [walk()] })).reason).toBe('transition');

    const result = planner.plan(request({ route: band, heightUnits: 64, capabilities: [walk(), careful()] }));
    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(1);
    expect(result.plan?.steps[0].ruleCode).toBe('careful');
    expect(result.plan?.totalOd).toBe(2);
  });

  it('спускает с полосы H/4…H/2 осторожным движением', () => {
    const band = levelRoute([
      {
        points: [
          [0, 0],
          [32, 0],
        ],
        level: 1,
        elevation: 32,
      },
      {
        points: [
          [32, 0],
          [64, 0],
        ],
        level: 0,
        elevation: 0,
        transition: { type: 'drop', delta: -32 },
      },
    ]);

    expect(
      planner.plan(
        request({
          route: band,
          heightUnits: 64,
          pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 1, facing: 0 },
          capabilities: [walk()],
        }),
      ).reason,
    ).toBe('transition');

    const result = planner.plan(
      request({
        route: band,
        heightUnits: 64,
        pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 1, facing: 0 },
        capabilities: [walk(), careful()],
      }),
    );
    expect(result.reason).toBeNull();
    expect(result.plan?.steps[0].ruleCode).toBe('careful');
    expect(result.plan?.totalOd).toBe(2);
  });

  it('отказывает на перепаде выше H/2 даже осторожным движением', () => {
    const tall = levelRoute([
      {
        points: [
          [0, 0],
          [32, 0],
        ],
        level: 0,
        elevation: 0,
      },
      {
        points: [
          [32, 0],
          [64, 0],
        ],
        level: 1,
        elevation: 48,
        transition: { type: 'climb', delta: 48 },
      },
    ]);

    expect(planner.plan(request({ route: tall, heightUnits: 64, capabilities: [walk(), careful()] })).reason).toBe(
      'transition',
    );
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

  it('отдаёт целые координаты прибытия на дробных точках маршрута', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [64.4, 0.2],
          [128.4, 32.4],
        ]),
        capabilities: [walk({ maxDistance: { base: 4, size: 0 } })],
      }),
    );

    expect(result.reason).toBeNull();
    for (const step of result.plan?.steps ?? []) {
      expect(Number.isInteger(step.to.x)).toBe(true);
      expect(Number.isInteger(step.to.y)).toBe(true);
      for (const point of step.path ?? []) {
        expect(Number.isInteger(point.x)).toBe(true);
        expect(Number.isInteger(point.y)).toBe(true);
      }
    }
    expect(result.plan?.steps[result.plan.steps.length - 1]?.to).toMatchObject({ x: 128, y: 32 });
  });

  it('не оставляет финальный остаток короче минимума карточки', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [300, 0],
        ]),
        capabilities: [run()],
      }),
    );

    const steps = result.plan?.steps ?? [];
    expect(steps).toHaveLength(3);
    expect(steps.reduce((sum, step) => sum + step.distanceUnits, 0)).toBe(300);
    expect(steps.every((step) => step.distanceUnits >= 64 && step.distanceUnits <= 128)).toBe(true);
  });

  it('добивает остаток, который не делится на максимум', () => {
    for (const total of [260, 300, 385]) {
      const result = planner.plan(
        request({
          route: route([
            [0, 0],
            [total, 0],
          ]),
          actionPoints: { current: 4, limit: 4, refill: true },
          capabilities: [sprint({ disabled: true })],
          currentSpeed: fast,
        }),
      );

      const steps = result.plan?.steps ?? [];
      expect(steps.length).toBe(2);
      expect(steps.reduce((sum, step) => sum + step.distanceUnits, 0)).toBe(total);
      expect(steps.every((step) => step.distanceUnits >= 128 && step.distanceUnits <= 256)).toBe(true);
    }
  });

  it('строит длинный маршрут на 16 ОД с изломами быстро', () => {
    const points: ScenePoint[] = [[0, 0]];
    let x = 0;
    let y = 0;
    const headings: [number, number][] = [
      [600, 0],
      [0, 600],
      [-600, 0],
      [0, 600],
      [600, 0],
    ];
    for (const [dx, dy] of headings) {
      x += dx;
      y += dy;
      points.push([x, y]);
    }

    const started = performance.now();
    const result = planner.plan(
      request({
        route: route(points),
        actionPoints: { current: 16, limit: 16, refill: true },
        capabilities: [walk(), run(), sprint()],
      }),
    );
    const elapsed = performance.now() - started;

    expect(result.plan).not.toBeNull();
    expect(result.plan?.totalOd).toBeLessThanOrEqual(16);
    expect(elapsed).toBeLessThan(1000);
  });

  it('перебирает длинный изломанный маршрут без взрыва состояний', () => {
    const points: ScenePoint[] = [[0, 0]];
    let x = 0;
    let y = 0;
    for (let leg = 0; leg < 30; leg += 1) {
      if (leg % 2 === 0) x += 140;
      else y += 140;
      points.push([x, y]);
    }

    const started = performance.now();
    const result = planner.plan(
      request({
        route: route(points),
        actionPoints: { current: 16, limit: 16, refill: true },
        capabilities: [walk(), run(), sprint()],
      }),
    );
    const elapsed = performance.now() - started;

    expect(elapsed).toBeLessThan(1000);
    expect(result.plan).not.toBeNull();
  });

  it('не раздувает свипы на частом зигзаге и кэширует элементарные отрезки', () => {
    const points: ScenePoint[] = [[100, 100]];
    let x = 100;
    let y = 100;
    for (let leg = 0; leg < 120; leg += 1) {
      const angle = leg % 2 === 0 ? 0.35 : -0.35;
      x += 16 * Math.cos(angle);
      y += 16 * Math.sin(angle);
      points.push([Math.round(x), Math.round(y)]);
    }
    let passesCalls = 0;
    const started = performance.now();
    const result = planner.plan(
      request({
        route: route(points),
        pose: { boardId: 1, x: points[0][0], y: points[0][1], surfaceLevel: 0, facing: 0 },
        movementStep: { base: 1, size: -1 },
        actionPoints: { current: 3, limit: 8, refill: true },
        capabilities: [walk(), run(), careful()],
        passes: () => {
          passesCalls += 1;

          return true;
        },
      }),
    );
    const elapsed = performance.now() - started;

    expect(result.plan).not.toBeNull();
    expect(elapsed).toBeLessThan(1500);
    expect(passesCalls).toBeLessThan(12000);
  });

  it('не ищет план, если конечная точка не стоит ни под одну карточку', () => {
    const points: ScenePoint[] = [[0, 0]];
    for (let leg = 1; leg <= 200; leg += 1) points.push([leg * 24, Math.round(Math.sin(leg * 0.4) * 40)]);
    const last = points[points.length - 1];
    let calls = 0;
    const result = planner.plan(
      request({
        route: route(points),
        pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 0, facing: 0 },
        actionPoints: { current: 3, limit: 8, refill: true },
        capabilities: [walk(), run(), careful()],
        standable: (_boardId, point) => {
          calls += 1;

          return point[0] !== last[0] || point[1] !== last[1];
        },
      }),
    );

    expect(result.plan).toBeNull();
    expect(result.reason).toBe('not_enough_od');
    expect(calls).toBeLessThanOrEqual(5);
  });

  it('на прямых маршрутах не теряет минимальную цену', () => {
    let seed = 123456789;
    const random = (): number => {
      seed = (seed * 1103515245 + 12345) % 2147483648;

      return seed / 2147483648;
    };
    const integer = (min: number, max: number): number => min + Math.floor(random() * (max - min + 1));

    for (let attempt = 0; attempt < 300; attempt += 1) {
      const total = integer(2, 120);
      const count = integer(1, 3);
      const capabilities: SceneMovementCapability[] = [];
      const reference: ReferenceOption[] = [];
      for (let index = 0; index < count; index += 1) {
        const min = integer(1, 6);
        const max = min + integer(0, 14);
        const odCost = integer(1, 2);
        const requiresSpeed = index > 0 && random() < 0.4;
        capabilities.push(
          walk({
            key: `cap-${index}`,
            ruleCode: `cap-${index}`,
            minDistance: { base: min, size: 0 },
            maxDistance: { base: max, size: 0 },
            odCost,
            requiresPreviousSpeed: requiresSpeed,
            disabled: requiresSpeed,
          }),
        );
        reference.push({ min, max, odCost, requiresSpeed });
      }
      const limit = integer(1, 6);
      const current = integer(0, limit);
      const speed = random() < 0.5 ? fast : stopped;
      const refill = random() < 0.7;

      const result = planner.plan(
        request({
          route: route([
            [0, 0],
            [total, 0],
          ]),
          resolution: 1,
          actionPoints: { current, limit, refill },
          currentSpeed: speed,
          capabilities,
        }),
      );
      const expected = referencePlan(
        total,
        reference,
        limit,
        limit - current,
        speed.horizontal.direction === 'front' && speed.horizontal.stepsPerActionPoint >= 2,
        refill,
      );

      if (expected === null) {
        expect(result.plan).toBeNull();
        continue;
      }
      const context = JSON.stringify({ total, limit, current, refill, fast: speed === fast, reference });
      expect(result.plan?.totalOd, context).toBe(expected.od);
      expect(result.plan?.steps, context).toHaveLength(expected.actions);
    }
  });

  it('не кончает шаг на кромке мебели со стороны пола', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [64, 0],
            ],
            level: 1,
            elevation: 32,
          },
          {
            points: [
              [64, 0],
              [200, 0],
            ],
            level: 0,
            elevation: 0,
            transition: { type: 'drop', delta: -32 },
          },
        ]),
        pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 1, facing: 0 },
        actionPoints: { current: 8, limit: 8, refill: true },
        capabilities: [careful()],
        standable: (_boardId, point, surfaceLevel) => surfaceLevel !== 0 || point[0] >= 100,
      }),
    );

    expect(result.reason).toBeNull();
    const steps = result.plan?.steps ?? [];
    expect(steps.some((step) => step.to.surfaceLevel === 1 && step.to.x === 64)).toBe(true);
    for (const step of steps) {
      if (step.to.surfaceLevel === 0) expect(step.to.x).toBeGreaterThanOrEqual(100);
    }
  });

  it('перед подъёмом кончает шаг там, где круг не задевает предмет', () => {
    const result = planner.plan(
      request({
        route: levelRoute([
          {
            points: [
              [0, 0],
              [100, 0],
            ],
            level: 0,
            elevation: 0,
          },
          {
            points: [
              [100, 0],
              [160, 0],
            ],
            level: 1,
            elevation: 32,
            transition: { type: 'climb', delta: 32 },
          },
        ]),
        pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 0, facing: 0 },
        actionPoints: { current: 8, limit: 8, refill: true },
        capabilities: [careful()],
        standable: (_boardId, point, surfaceLevel) => surfaceLevel !== 0 || point[0] <= 68,
      }),
    );

    expect(result.reason).toBeNull();
    const steps = result.plan?.steps ?? [];
    expect(steps.some((step) => step.to.surfaceLevel === 0)).toBe(true);
    for (const step of steps) {
      if (step.to.surfaceLevel === 0) expect(step.to.x).toBeLessThanOrEqual(68);
    }
  });

  it('проверяет каждую точку маршрута один раз на план', () => {
    const seen = new Set<string>();
    let duplicates = 0;
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [640, 0],
        ]),
        pose: { boardId: 1, x: 0, y: 0, surfaceLevel: 0, facing: 0 },
        actionPoints: { current: 10, limit: 10, refill: false },
        // Две одинаковые карточки: поиск перебирает одни и те же шаги дважды.
        capabilities: [walk(), walk({ key: 'walk-copy' })],
        standable: (_boardId, point, surfaceLevel) => {
          const key = `${surfaceLevel}:${point[0]}:${point[1]}`;
          if (seen.has(key)) duplicates += 1;
          seen.add(key);

          return true;
        },
      }),
    );

    expect(result.reason).toBeNull();
    expect(duplicates).toBe(0);
  });

  it('не раскладывает маршрут, который проходит сквозь фигуру', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [128, 0],
        ]),
        clear: () => false,
      }),
    );

    expect(result.plan).toBeNull();
    expect(result.reason).toBe('path_blocked');
  });

  it('пропускает маршрут, свободный от фигур', () => {
    const seen: string[] = [];
    const result = planner.plan(
      request({
        clear: (boardId, from, to, surfaceLevel) => {
          seen.push(`${boardId}:${from[0]}:${to[0]}:${surfaceLevel}`);

          return true;
        },
      }),
    );

    expect(result.reason).toBeNull();
    expect(seen).toEqual(['1:0:128:0']);
  });

  it('проходит дугу одним срезом маршрута и не платит отдельный поворот', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [0, 24],
          [24, 48],
          [88, 48],
        ]),
        capabilities: [careful(), walk(), turn()],
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps.map((step) => step.ruleCode)).toEqual(['careful', 'walk']);
    expect(result.plan?.totalOd).toBe(3);
    expect(result.plan?.steps[0].path?.length ?? 0).toBeGreaterThan(0);
    expect(result.plan?.steps[0].distanceUnits).toBeGreaterThan(24);
    expect(result.plan?.steps[0].distanceUnits).toBeLessThanOrEqual(64);
  });

  it('не даёт ходьбе толкнуться вперёд и уйти вбок одним действием', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [32, 0],
          [32, 96],
        ]),
        capabilities: [walk({ maxDistance: { base: 2, size: 0 } })],
      }),
    );

    expect(result.reason).toBeNull();
    // Одним действием нельзя: итоговое смещение вбок. План честно делится на
    // шаг до угла и доворот в конце, затем второй шаг.
    expect(result.plan?.steps).toHaveLength(2);
    expect(result.plan?.steps.map((step) => step.distanceUnits)).toEqual([32, 96]);
    expect(result.plan?.steps[0].facingAfter).toBe(90);
  });

  it('не даёт ходьбе срезать излом сильнее половины freeTurn', () => {
    // Маршрут сначала на восток, потом на юг. Срез с изгибом 90° не влезает
    // в половину freeTurn, поэтому ходьба делит его на два действия и
    // доворачивает взгляд на границе, а не внутри движения.
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [64, 0],
          [64, 64],
        ]),
        capabilities: [walk({ maxDistance: { base: 2, size: 0 } })],
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(2);
    expect(result.plan?.steps.map((step) => step.ruleCode)).toEqual(['walk', 'walk']);
    expect(
      result.plan?.steps.every((step) => (step.path ?? []).every((point) => point.facing === 0 || point.facing === 90)),
    ).toBe(true);
    expect(result.plan?.steps[0].facingAfter).toBe(90);
    expect(result.plan?.steps[1].facingAfter).toBe(90);
  });

  it('пропускает плавную дугу только вперёд в пределах 45° одним действием', () => {
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [60, 0],
          [120, 20],
        ]),
        capabilities: [walk({ maxDistance: { base: 2, size: 0 } })],
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(1);
    expect(result.plan?.steps[0].ruleCode).toBe('walk');
    expect(result.plan?.steps[0].path?.every((point) => point.facing === 0)).toBe(true);
    expect(result.plan?.steps[0].facingAfter).toBe(18);
  });

  it('пускает в узкий проход только карточку с осторожным габаритом', () => {
    const passes = [0, 0] as number[];
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [64, 0],
        ]),
        piece: { id: 1, radius: 32, clearanceRadius: 16, combatKey: 'character:1' },
        capabilities: [walk({ maxDistance: { base: 1, size: 0 } }), careful({ clearanceShift: -1 })],
        passes: (_boardId, _from, _fromLevel, _to, _toLevel, radius) => {
          passes[0] = radius;

          return radius <= 8;
        },
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps).toHaveLength(1);
    expect(result.plan?.steps[0].ruleCode).toBe('careful');
    expect(passes).toContain(8);
  });

  it('проверяет точку остановки по габариту выбранной карточки', () => {
    const radii: (number | undefined)[] = [];
    const result = planner.plan(
      request({
        route: route([
          [0, 0],
          [64, 0],
        ]),
        piece: { id: 1, radius: 32, clearanceRadius: 16, combatKey: 'character:1' },
        capabilities: [walk({ maxDistance: { base: 1, size: 0 } }), careful({ clearanceShift: -1 })],
        standable: (_boardId, _point, _level, radius) => {
          radii.push(radius);

          return radius === 8;
        },
      }),
    );

    expect(result.reason).toBeNull();
    expect(result.plan?.steps[0].ruleCode).toBe('careful');
    expect(radii).toContain(8);
    expect(radii).toContain(16);
  });

  it('строит длинную дугу с разными направлениями без взрыва состояний', () => {
    const points: ScenePoint[] = [[100, 100]];
    let x = 100;
    let y = 100;
    for (let index = 0; index < 85; index += 1) {
      const angle = (index * 7 * Math.PI) / 180;
      x += 24 * Math.cos(angle);
      y += 24 * Math.sin(angle);
      points.push([Math.round(x), Math.round(y)]);
    }
    const started = performance.now();
    const result = planner.plan(
      request({
        route: route(points),
        pose: { boardId: 1, x: points[0]![0], y: points[0]![1], surfaceLevel: 0, facing: 0 },
        actionPoints: { current: 4, limit: 4, refill: true },
        capabilities: [careful(), walk(), run(), turn()],
      }),
    );
    const elapsed = performance.now() - started;

    expect(result.reason).toBeNull();
    expect(elapsed).toBeLessThan(1500);
  });

  it('сжимает дугу из многих изломов навмеша в несколько действий', () => {
    const points: ScenePoint[] = [];
    for (let step = 0; step <= 12; step += 1) {
      const angle = Math.PI - (Math.PI * step) / 12;
      points.push([Math.round(200 + 72 * Math.cos(angle)), Math.round(200 + 72 * Math.sin(angle))]);
    }
    const result = planner.plan(
      request({
        route: route(points),
        pose: { boardId: 1, x: points[0]![0], y: points[0]![1], surfaceLevel: 0, facing: 0 },
        capabilities: [careful(), walk()],
      }),
    );

    expect(result.reason).toBeNull();
    // Полукруг ~226 единиц при шаге 64 — четыре-пять действий, а не
    // двенадцать отрезков навмеша.
    expect(result.plan?.steps.length).toBeLessThanOrEqual(5);
    expect(result.plan?.totalOd).toBeLessThanOrEqual(7);
  });
});
