import { describe, expect, it } from 'vitest';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { GameSceneMovementCatalogService } from '@/modules/Roleplay/Game/Service/GameSceneMovementCatalogService';

const automatic = { or: { kind: 'automatic' } } as const;

const stopped: CurrentSpeed = {
  horizontal: { stepsPerActionPoint: 0, direction: null },
  vertical: { stepsPerActionPoint: 0, direction: null },
};

function actionRule(
  code: string,
  operations: unknown[],
  options: { cost?: number; requirements?: Requirement[]; zones?: unknown } = {},
): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    createdAt: 0,
    spec: {
      type: 'action',
      zones: options.zones ?? automatic,
      requirements: [{ level: 1, requirements: options.requirements ?? [] }],
      grants: [],
      parent_ability_code: null,
      action_components:
        options.cost === undefined ? [] : [{ type: 'resource', resource_code: 'action-points', amount: options.cost }],
      operations,
    } as Rule['spec'],
  };
}

function processRule(code: string, steps: unknown[], requirements: Requirement[] = []): Rule {
  const first = steps[0] as { code?: string } | undefined;

  return {
    mechanics: [],
    id: null,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    createdAt: 0,
    spec: {
      type: 'process',
      zones: automatic,
      requirements: [{ level: 1, requirements }],
      grants: [],
      parent_ability_code: null,
      process: {
        start_step_code: first?.code ?? 'start',
        steps,
        transition: { mode: 'chain', max_shift: 1, direction: 'forward' },
      },
    } as Rule['spec'],
  };
}

function movement(directions: string[], min: number, max: number, stepHeight?: unknown): unknown {
  return {
    type: 'movement',
    allowedDirections: { horizontal: directions, vertical: [] },
    distance: {
      horizontal: {
        min: { type: 'current_movement_step', multiplier: min },
        max: { type: 'current_movement_step', multiplier: max },
        minInclusive: true,
        maxInclusive: true,
      },
    },
    ...(stepHeight === undefined ? {} : { stepHeight }),
    freeTurn: { maxDegrees: 90, free: true },
  };
}

function step(code: string, operations: unknown[], cost = 1): unknown {
  return {
    code,
    name: code,
    description: '',
    costs: [{ resource_code: 'action-points', amount: cost }],
    interruption: { mode: 'normal' },
    operations,
  };
}

function catalog(
  rules: Rule[],
  options: {
    currentSpeed?: CurrentSpeed;
    resourceCode?: string;
    height?: { base: number; size: number };
  } = {},
): ReturnType<GameSceneMovementCatalogService['collect']> {
  return new GameSceneMovementCatalogService().collect({
    rules,
    actorVersion: null,
    currentSpeed: options.currentSpeed ?? stopped,
    movementStep: { base: 1, size: 0 },
    characteristics: new Map(),
    height: options.height ?? { base: 1, size: 0 },
    resourceCode: options.resourceCode ?? 'action-points',
  });
}

describe('GameSceneMovementCatalogService', () => {
  it('берёт дистанцию, цену и свободный поворот из карточки', () => {
    const result = catalog([actionRule('walk', [movement(['front'], 0, 1)], { cost: 1 })]);
    const capability = result.capabilities[0];

    expect(result.resourceCode).toBe('action-points');
    expect(capability.ruleCode).toBe('walk');
    expect(capability.kind).toBe('action');
    expect(capability.odCost).toBe(1);
    expect(capability.directions).toEqual(['front']);
    expect(capability.minDistance).toEqual({ base: 0, size: 0 });
    expect(capability.maxDistance).toEqual({ base: 1, size: 0 });
    expect(capability.freeTurnDegrees).toBe(90);
    expect(capability.turnDegrees).toBeNull();
  });

  it('переносит сдвиг габарита движения из операции', () => {
    const operation = movement(['front', 'flank', 'rear'], 0, 1) as Record<string, unknown>;
    operation.clearanceShift = -1;
    const result = catalog([actionRule('careful', [operation], { cost: 2 })]);

    expect(result.capabilities[0].clearanceShift).toBe(-1);
  });

  it('берёт предел шага из stepHeight и H/4 без поля', () => {
    const result = catalog(
      [
        actionRule('walk', [movement(['front'], 0, 1)], { cost: 1 }),
        actionRule(
          'careful',
          [
            movement(['front', 'flank', 'rear'], 0, 1, {
              type: 'change_size',
              expression: { type: 'height' },
              size_delta: -1,
            }),
          ],
          { cost: 2 },
        ),
      ],
      { height: { base: 10, size: -3 } },
    );
    const walk = result.capabilities.find((capability) => capability.ruleCode === 'walk');
    const careful = result.capabilities.find((capability) => capability.ruleCode === 'careful');

    expect(walk?.maxStep).toEqual({ base: 10, size: -5 });
    expect(careful?.maxStep).toEqual({ base: 10, size: -4 });
  });

  it('собирает шаги процесса отдельными возможностями', () => {
    const result = catalog([
      processRule('run', [
        step('run-start', [movement(['front'], 1, 2)]),
        step('run-continue', [movement(['front'], 1, 2)]),
      ]),
    ]);

    expect(result.capabilities.map((capability) => capability.key)).toEqual(['run:run-start', 'run:run-continue']);
    expect(result.capabilities[0].kind).toBe('process-step');
    expect(result.capabilities[0].processRuleCode).toBe('run');
    expect(result.capabilities[0].processStepCode).toBe('run-start');
    expect(result.capabilities[0].processStart).toBe(true);
    expect(result.capabilities[0].processRepeatable).toBe(false);
    expect(result.capabilities[1].processStart).toBe(false);
  });

  it('видит повторяемый шаг по self-edge', () => {
    const rule = processRule('run', [step('run', [movement(['front'], 1, 2)])]);
    const spec = rule.spec as { process?: { transition?: unknown } };
    if (spec.process !== undefined) {
      spec.process.transition = { mode: 'custom', edges: [{ from: 'run', to: 'run' }] };
    }

    const [capability] = catalog([rule]).capabilities;

    expect(capability.processStart).toBe(true);
    expect(capability.processRepeatable).toBe(true);
    expect(capability.processStepCode).toBe('run');
  });

  it('оставляет спринт в каталоге, но выключает до разгона', () => {
    const rules = [
      processRule(
        'sprint',
        [step('sprint-start', [movement(['front'], 2, 4)])],
        [
          {
            type: 'current_speed',
            axis: 'horizontal',
            direction: 'front',
            min_steps_per_action_point: 2,
          },
        ],
      ),
    ];

    const idle = catalog(rules).capabilities[0];
    const moving = catalog(rules, {
      currentSpeed: { ...stopped, horizontal: { stepsPerActionPoint: 2, direction: 'front' } },
    }).capabilities[0];

    expect(idle.requiresPreviousSpeed).toBe(true);
    expect(idle.disabled).toBe(true);
    expect(moving.disabled).toBe(false);
  });

  it('исключает вертикаль, реакции без движения и чужие карточки', () => {
    const vertical = {
      type: 'movement',
      allowedDirections: { horizontal: [], vertical: ['up'] },
      distance: { vertical: { min: { type: 'steps', count: 1 }, max: { type: 'steps', count: 1 } } },
    };
    const result = catalog([
      actionRule('jump', [vertical], { cost: 3 }),
      actionRule('dodge', [], { cost: 1, zones: {} }),
      actionRule('turn', [{ type: 'turn', maxDegrees: 180 }], { cost: 1 }),
    ]);

    expect(result.capabilities).toHaveLength(1);
    expect(result.capabilities[0].ruleCode).toBe('turn');
    expect(result.capabilities[0].turnDegrees).toBe(180);
  });

  it('считает цену шага процесса из его costs', () => {
    const result = catalog([
      processRule('careful', [step('careful-step', [movement(['front', 'flank', 'rear'], 0, 1)], 2)]),
    ]);

    expect(result.capabilities[0].odCost).toBe(2);
    expect(result.capabilities[0].directions).toEqual(['front', 'flank', 'rear']);
  });

  it('переводит ОД карточки в единицы пути для навигации', () => {
    const stepHeight = { type: 'change_size', expression: { type: 'height' }, size_delta: -2 };
    const carefulHeight = { type: 'change_size', expression: { type: 'height' }, size_delta: -1 };
    const result = catalog(
      [
        actionRule('walk', [movement(['front'], 0, 1, stepHeight)], { cost: 1 }),
        actionRule('careful', [movement(['front', 'flank', 'rear'], 0, 1, carefulHeight)], { cost: 2 }),
        // Бег стартует с целой ипари: короткий подъём им не пройти.
        processRule('run', [step('run', [movement(['front'], 1, 2, stepHeight)])]),
      ],
      { height: { base: 1, size: 0 } },
    );

    const price = new GameSceneMovementCatalogService().levelCost(result.capabilities, 64);

    expect(price(16)).toBe(64);
    expect(price(32)).toBe(128);
    expect(price(48)).toBe(Number.POSITIVE_INFINITY);
  });
});
