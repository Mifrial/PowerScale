import { describe, expect, it } from 'vitest';
import type { ProcessSpec } from '@/modules/Roleplay/Rule/Dto/Ability/ProcessSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { processSessionService } from '@/modules/Roleplay/Game/Service/Instance/processSessionService';

const movement: ProcessSpec = {
  start_step_code: 'walk',
  transition: { mode: 'chain', max_shift: 1, direction: 'both' },
  steps: [
    {
      code: 'walk',
      name: 'Ходьба',
      description: '',
      interruption: { mode: 'normal' },
      costs: [{ resource_code: 'action-points', amount: 1 }],
    },
    {
      code: 'run',
      name: 'Бег',
      description: '',
      interruption: { mode: 'normal' },
      costs: [{ resource_code: 'action-points', amount: 2 }],
    },
    {
      code: 'sprint',
      name: 'Спринт',
      description: '',
      interruption: { mode: 'normal' },
      costs: [{ resource_code: 'action-points', amount: 3 }],
    },
  ],
};

describe('ProcessSessionService', () => {
  it('starts on the declared step and resolves chain neighbors including repeat', () => {
    const session = processSessionService.start(1, 'character:1', 'movement', movement);

    expect(session.currentStepCode).toBe('walk');
    expect(session.currentStepStatus).toBe('pending');
    expect(processSessionService.availableSteps(movement, 'walk').map((step) => step.code)).toEqual(['walk', 'run']);
    expect(processSessionService.availableSteps(movement, 'run').map((step) => step.code)).toEqual([
      'walk',
      'run',
      'sprint',
    ]);
  });

  it('supports custom graph and explicit exits', () => {
    const spec: ProcessSpec = {
      ...movement,
      exit_step_codes: ['walk'],
      transition: {
        mode: 'custom',
        edges: [
          { from: 'walk', to: 'run' },
          { from: 'run', to: 'walk' },
          { from: 'run', to: 'run' },
          { from: 'sprint', to: 'run' },
        ],
      },
    };

    expect(processSessionService.availableSteps(spec, 'sprint').map((step) => step.code)).toEqual(['run']);
    expect(processSessionService.canExit(spec, 'walk')).toBe(true);
    expect(processSessionService.canExit(spec, 'run')).toBe(false);
  });

  it('restarts on configured failure or ends the process', () => {
    const session = processSessionService.start(1, 'character:1', 'movement', movement);

    expect(
      processSessionService.resolveStep(session, { ...movement, failure: 'restart_from_first' }, 'run', false)
        ?.currentStepCode,
    ).toBe('walk');
    expect(processSessionService.resolveStep(session, { ...movement, failure: 'end_action' }, 'run', false)).toBeNull();
  });

  it('accepts the initial step once, then follows its outgoing transitions', () => {
    const spec: ProcessSpec = {
      ...movement,
      transition: {
        mode: 'custom',
        edges: [
          { from: 'walk', to: 'run' },
          { from: 'run', to: 'run' },
        ],
      },
    };
    const session = processSessionService.start(1, 'character:1', 'movement', spec);

    const afterStart = processSessionService.resolveStep(session, spec, 'walk', true);
    if (!afterStart) throw new Error('Начальный шаг не был принят');
    expect(afterStart?.currentStepStatus).toBe('completed');
    expect(afterStart?.currentStepCode).toBe('walk');
    expect(() => processSessionService.resolveStep(afterStart, spec, 'walk', true)).toThrow(
      'Выбранный шаг недоступен из текущего шага',
    );
    expect(processSessionService.availableSteps(spec, 'walk').map((step) => step.code)).toEqual(['run']);
  });

  it('различает удар, действие и шаг без исполнения', () => {
    expect(processSessionService.executionOf(movement.steps[0])).toBe('strike');
    expect(
      processSessionService.executionOf({
        ...movement.steps[0],
        execution: { type: 'action', action_code: 'act' },
      }),
    ).toBe('action');
    expect(processSessionService.executionOf({ ...movement.steps[0], operations: [] })).toBe('none');
    expect(
      processSessionService.executionOf({
        ...movement.steps[0],
        operations: [
          {
            type: 'movement',
            allowedDirections: { horizontal: ['front'], vertical: [] },
            distance: {},
          },
        ],
      }),
    ).toBe('none');
  });

  it('берёт execution и actionCode из серверной сессии', () => {
    const session = {
      ...processSessionService.start(1, 'character:1', 'run', movement),
      availableSteps: [
        {
          code: 'walk',
          name: 'Бег',
          description: 'Часть бега.',
          actionPoints: 1,
          execution: 'none' as const,
          actionCode: null,
          strike: null,
        },
      ],
    };

    const steps = processSessionService.visibleSteps(movement, session);

    expect(steps).toHaveLength(1);
    expect(steps[0].execution).toEqual({ type: 'none', action_code: null });
    expect(processSessionService.executionOf(steps[0])).toBe('none');
  });

  it('returns the resource cost of a step', () => {
    expect(processSessionService.stepCost(movement.steps[1], 'action-points')).toBe(2);
    expect(processSessionService.stepCost(movement.steps[1], 'qi')).toBe(0);
  });

  it('считает «1 ход» как полный лимит ОД, но не меньше 1', () => {
    const step = {
      ...movement.steps[0],
      costs: [{ resource_code: 'action-points', amount: { type: 'turn' as const, count: 1 } }],
    };

    expect(processSessionService.stepCost(step, 'action-points', 6)).toBe(6);
    expect(processSessionService.stepCost(step, 'action-points', 0)).toBe(1);
  });

  it('считает помеху обстоятельств за прошлые удары экземпляра', () => {
    const spec: ProcessSpec = { ...movement, repeat_weapon_circumstance: true };
    const started = processSessionService.start(1, 'character:1', 'flurry', spec);
    expect(processSessionService.repeatWeaponModifiers(started, spec, 'id:7:0')).toEqual([]);
    const afterFirst = processSessionService.recordStrikeUses(started, spec, ['id:7:0'], 'character:2');
    expect(afterFirst.lastStrikeTargetKey).toBe('character:2');
    expect(processSessionService.repeatWeaponModifiers(afterFirst, spec, 'id:7:0')).toEqual([
      { source_code: 'circumstances', source_label: 'Обстоятельства', delta: -1 },
    ]);
    expect(processSessionService.repeatWeaponModifiers(afterFirst, spec, 'id:8:0')).toEqual([]);
    const afterSecond = processSessionService.recordStrikeUses(afterFirst, spec, ['id:7:0'], 'character:3');
    expect(processSessionService.repeatWeaponModifiers(afterSecond, spec, 'id:7:0')[0]?.delta).toBe(-2);
    expect(
      processSessionService.repeatWeaponModifiers(afterFirst, { ...spec, repeat_weapon_circumstance: false }, 'id:7:0'),
    ).toEqual([]);
  });

  it('distinguishes normal interruption from an emergency-only step', () => {
    expect(processSessionService.canInterruptNormally(movement, 'walk')).toBe(true);
    const emergency = {
      ...movement,
      steps: [
        {
          ...movement.steps[0],
          interruption: {
            mode: 'emergency' as const,
            effects: [
              {
                type: 'after_action_until_resource_spent_check_modifier' as const,
                resource_code: 'action-points',
                amount: 1,
                check_codes: [],
                delta: -1,
              },
            ],
          },
        },
        ...movement.steps.slice(1),
      ],
    };

    expect(processSessionService.canInterruptNormally(emergency, 'walk')).toBe(false);
    expect(processSessionService.planNormalInterrupt(emergency, 'walk', null).allowed).toBe(false);
  });

  it('planNormalInterrupt отдаёт эффекты завершения и не подменяет отказ', () => {
    const rule = {
      id: null,
      code: 'movement',
      type: 'ability',
      name: 'Движение',
      description: '',
      spaceId: 1,
      createdAt: 1,
      spec: { type: 'process', process: movement },
    } as Rule;
    const allowed = processSessionService.planNormalInterrupt(movement, 'walk', rule);
    expect(allowed.allowed).toBe(true);
    if (allowed.allowed) expect(allowed.completionEffects).toEqual([]);
    expect(processSessionService.planNormalInterrupt(null, 'walk', rule).allowed).toBe(false);
  });

  it('считает пакет шага по счётчикам и берёт серверные числа, когда они есть', () => {
    const combo: ProcessSpec = {
      start_step_code: 'start',
      transition: { mode: 'custom', edges: [{ from: 'start', to: 'finish' }] },
      counters: [{ counter_code: 'combo', initial: 0 }],
      steps: [
        {
          code: 'start',
          name: 'Старт',
          description: '',
          interruption: { mode: 'normal' },
          costs: [{ resource_code: 'action-points', amount: 3 }],
          strike: { advantage: { type: 'fixed', value: -1 } },
        },
        {
          code: 'finish',
          name: 'Финиш',
          description: '',
          interruption: { mode: 'normal' },
          costs: [{ resource_code: 'action-points', amount: 2 }],
          strike: {
            advantage: { type: 'counter', counter_code: 'combo', max_value: 3 },
            extra_successes: { type: 'counter', counter_code: 'combo', divisor: 2, max_value: 3 },
          },
        },
      ],
    };
    const started = processSessionService.start(1, 'character:1', 'combo', combo);
    expect(processSessionService.strikePreview(combo, started, 'start')).toEqual({ advantage: -1, extraSuccesses: 0 });

    const three = { ...started, counters: { combo: 3 } };
    expect(processSessionService.strikePreview(combo, three, 'finish')).toEqual({
      advantage: 3,
      extraSuccesses: 1,
    });

    const server = {
      ...three,
      availableSteps: [
        {
          code: 'finish',
          name: 'Финиш',
          description: '',
          actionPoints: 2,
          execution: 'strike' as const,
          strike: { advantage: 1, extraSuccesses: 0 },
        },
      ],
    };
    expect(processSessionService.strikePreview(combo, server, 'finish')).toEqual({ advantage: 1, extraSuccesses: 0 });
  });
});
