import { describe, expect, it, vi } from 'vitest';
import type { GamePhpRunActionResult } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionResult';
import type { GamePhpTurnResult } from '@/modules/Roleplay/Game/Dto/GamePhpTurnResult';
import type { GameMovementResolution } from '@/modules/Roleplay/Game/Dto/GameMovementResolution';
import type { SceneMovementExecuteInput } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementExecuteInput';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import {
  GameSceneMovementExecutor,
  type SceneMovementApi,
} from '@/modules/Roleplay/Game/Service/GameSceneMovementExecutor';

function movement(version: number, status: 'completed' | 'interrupted' = 'completed'): GameMovementResolution {
  return {
    status,
    traversedDistance: { base: 1, size: 0 },
    piece: {
      id: 7,
      version,
      label: 'Фигура',
      boardId: 1,
      x: version,
      y: 0,
      surfaceLevel: 0,
      facing: 0,
      isPlaced: true,
    },
    currentSpeed: { direction: 'front', stepsPerActionPoint: 2 },
    availableActionPoints: 1,
  };
}

function step(overrides: Partial<SceneMovementPlanStep> = {}): SceneMovementPlanStep {
  return {
    index: 0,
    ruleCode: 'run',
    name: 'Бег',
    kind: 'process-step',
    processRuleCode: 'run',
    processStepCode: 'run',
    processStart: true,
    processRepeatable: true,
    odCost: 1,
    distanceUnits: 64,
    from: { boardId: 1, x: 0, y: 0, surfaceLevel: 0, facing: 0 },
    to: { boardId: 1, x: 64, y: 0, surfaceLevel: 0, facing: 0 },
    facingAfter: 0,
    cumulativeOd: 1,
    turn: 0,
    boundary: 'none',
    ...overrides,
  };
}

function plan(steps: SceneMovementPlanStep[]): SceneMovementPlan {
  return {
    route: {
      points: [
        [0, 0],
        [256, 0],
      ],
      segments: [],
      distance: 256,
      spatialDistance: 256,
      cost: 256,
    },
    pieceId: 7,
    steps,
    totalDistance: steps.reduce((sum, item) => sum + item.distanceUnits, 0),
    totalOd: steps.reduce((sum, item) => sum + item.odCost, 0),
    turns: Math.max(...steps.map((item) => item.turn)) + 1,
    currentOd: 2,
    odLimit: 3,
  };
}

function input(overrides: Partial<SceneMovementExecuteInput> = {}): SceneMovementExecuteInput {
  return {
    gameId: 1,
    battleId: 2,
    battleVersion: 10,
    sheetVersion: 20,
    actor: { type: 'character', id: 3 },
    pieceVersion: 30,
    plan: plan([step()]),
    stopAtTurnEnd: false,
    closeProcessOnStop: false,
    ...overrides,
  };
}

function fakeApi(): {
  api: SceneMovementApi;
  calls: string[];
  runAction: ReturnType<typeof vi.fn>;
  abortProcess: ReturnType<typeof vi.fn>;
} {
  const calls: string[] = [];
  let version = 10;
  let pieceVersion = 30;

  const runAction = vi.fn(async (body: Parameters<SceneMovementApi['runAction']>[0]) => {
    const kind = body.action.context.processRuleCode === undefined ? 'turn' : 'movement';
    calls.push(`run:${body.action.code}:${String(body.action.context.processStepCode ?? kind)}`);
    version += 1;
    pieceVersion += 1;
    const result = {
      kind: 'action',
      phase: 'declare',
      battleId: 2,
      version,
      sheetVersion: 20,
      movement: movement(pieceVersion),
    } as unknown as GamePhpRunActionResult;

    return result;
  });

  const abortProcess = vi.fn(async () => {
    calls.push('abort');
    version += 1;

    return { version, sheetVersion: 20 } as GamePhpTurnResult;
  });

  return { api: { runAction, abortProcess }, calls, runAction, abortProcess };
}

describe('GameSceneMovementExecutor', () => {
  it('продолжает повторяемый шаг и закрывает процесс перед сменой карточки', async () => {
    const { api, calls, abortProcess } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const steps = [
      step({ index: 0 }),
      step({ index: 1, cumulativeOd: 2 }),
      step({
        index: 2,
        ruleCode: 'walk',
        name: 'Ходьба',
        kind: 'action',
        processRuleCode: undefined,
        processStepCode: undefined,
        processStart: undefined,
        processRepeatable: undefined,
        cumulativeOd: 3,
        turn: 1,
      }),
    ];

    const result = await executor.execute(input({ plan: plan(steps), stopAtTurnEnd: false }));

    expect(result.status).toBe('completed');
    expect(result.process).toBeNull();
    expect(result.piece?.version).toBe(result.pieceVersion);
    expect(calls).toEqual(['run:run:run', 'run:run:run', 'abort', 'run:walk:turn']);
    expect(abortProcess).toHaveBeenCalledTimes(1);
  });

  it('закрывает бег перед спринтом и после последнего шага', async () => {
    const { api, calls, abortProcess } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const steps = [
      step({ index: 0 }),
      step({
        index: 1,
        ruleCode: 'sprint',
        name: 'Спринт',
        processRuleCode: 'sprint',
        processStepCode: 'sprint',
        cumulativeOd: 2,
        turn: 1,
      }),
    ];

    await executor.execute(input({ plan: plan(steps), stopAtTurnEnd: false }));

    expect(calls).toEqual(['run:run:run', 'abort', 'run:sprint:sprint', 'abort']);
    expect(abortProcess).toHaveBeenCalledTimes(2);
  });

  it('оставляет повторяемый процесс открытым на границе хода', async () => {
    const { api, calls, abortProcess } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const steps = [step({ index: 0, turn: 0 }), step({ index: 1, turn: 1, cumulativeOd: 2 })];

    const result = await executor.execute(input({ plan: plan(steps), stopAtTurnEnd: true, closeProcessOnStop: false }));

    expect(result.status).toBe('stopped');
    expect(result.remaining).toBe(1);
    expect(result.process).toEqual({ ruleCode: 'run', stepCode: 'run', repeatable: true });
    expect(calls).toEqual(['run:run:run']);
    expect(abortProcess).not.toHaveBeenCalled();

    calls.length = 0;
    const continued = await executor.execute(
      input({
        plan: plan([step({ index: 0, turn: 0, cumulativeOd: 1 })]),
        openProcess: result.process,
      }),
    );

    expect(continued.status).toBe('completed');
    expect(calls).toEqual(['run:run:run', 'abort']);
  });

  it('закрывает процесс на границе хода по команде остановки', async () => {
    const { api, calls } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const steps = [step({ index: 0, turn: 0 }), step({ index: 1, turn: 1, cumulativeOd: 2 })];

    const result = await executor.execute(input({ plan: plan(steps), stopAtTurnEnd: true, closeProcessOnStop: true }));

    expect(result.process).toBeNull();
    expect(calls).toEqual(['run:run:run', 'abort']);
  });

  it('закрывает неповторяемый процесс перед следующим шагом', async () => {
    const { api, calls } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const steps = [
      step({ index: 0, processRepeatable: false }),
      step({ index: 1, processRepeatable: false, cumulativeOd: 2, turn: 1 }),
    ];

    await executor.execute(input({ plan: plan(steps), stopAtTurnEnd: false }));

    expect(calls).toEqual(['run:run:run', 'abort', 'run:run:run', 'abort']);
  });

  it('отправляет текущий ход одной пачкой и закрывает процесс', async () => {
    const calls: string[] = [];
    const runAction = vi.fn(async (_body: Parameters<SceneMovementApi['runAction']>[0]) => {
      calls.push('batch');

      return {
        kind: 'action',
        phase: 'declare',
        battleId: 2,
        version: 13,
        sheetVersion: 23,
        movement: movement(33),
        movementBatch: { applied: 3, total: 3, status: 'completed', error: null, closed: true },
      } as unknown as GamePhpRunActionResult;
    });
    const abortProcess = vi.fn(async () => {
      calls.push('abort');

      return { version: 14, sheetVersion: 23 } as GamePhpTurnResult;
    });
    const executor = new GameSceneMovementExecutor({ runAction, abortProcess });
    const steps = [step({ index: 0 }), step({ index: 1, cumulativeOd: 2 }), step({ index: 2, cumulativeOd: 3 })];

    const result = await executor.execute(input({ plan: plan(steps) }));

    expect(calls).toEqual(['batch']);
    expect(result.status).toBe('completed');
    expect(result.executed).toBe(3);
    expect(result.remaining).toBe(0);
    expect(result.piece?.version).toBe(33);
    expect(runAction).toHaveBeenCalledTimes(1);
    const body = runAction.mock.calls[0]?.[0];
    expect(body?.action.context.closeProcess).toBe(true);
    const batch = (body?.action.context.movementBatch ?? []) as Record<string, unknown>[];
    expect(batch).toHaveLength(3);
    expect(batch[0]?.code).toBe('run');
    expect((batch[0]?.movement as Record<string, unknown> | undefined)?.expectedPieceVersion).toBe(30);
    expect(batch[1]?.movement).not.toHaveProperty('expectedPieceVersion');
  });

  it('отправляет взгляд поворота целым числом', async () => {
    const { api, runAction } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const turnStep = step({
      ruleCode: 'turn',
      name: 'Поворот',
      kind: 'action',
      processRuleCode: undefined,
      processStepCode: undefined,
      processStart: undefined,
      processRepeatable: undefined,
      distanceUnits: 0,
      facingAfter: 89.6,
    });

    await executor.execute(input({ plan: plan([turnStep]) }));

    const body = runAction.mock.calls[0]?.[0];
    expect(body?.action.context.turn).toMatchObject({ facingAfter: 90 });
  });

  it('отправляет координаты прибытия в пачке целыми числами', async () => {
    const runAction = vi.fn(async (_body: Parameters<SceneMovementApi['runAction']>[0]) => ({
      kind: 'action',
      phase: 'declare',
      battleId: 2,
      version: 13,
      sheetVersion: 23,
      movement: movement(33),
      movementBatch: { applied: 2, total: 2, status: 'completed', error: null, closed: true },
    }));
    const abortProcess = vi.fn();
    const executor = new GameSceneMovementExecutor({
      runAction: runAction as unknown as SceneMovementApi['runAction'],
      abortProcess,
    });
    const steps = [
      step({ index: 0, to: { boardId: 1, x: 64.4, y: 0.6, surfaceLevel: 0, facing: 0 } }),
      step({
        index: 1,
        cumulativeOd: 2,
        to: { boardId: 1, x: 128.2, y: 32.4, surfaceLevel: 0, facing: 0 },
      }),
    ];

    await executor.execute(input({ plan: plan(steps) }));

    const body = runAction.mock.calls[0]?.[0];
    const batch = (body?.action.context.movementBatch ?? []) as Record<string, unknown>[];
    expect((batch[0]?.movement as { to: unknown }).to).toMatchObject({ x: 64, y: 1 });
    expect((batch[1]?.movement as { to: unknown }).to).toMatchObject({ x: 128, y: 32 });
  });

  it('упаковывает поворот и смену процесса в одну пачку', async () => {
    const calls: string[] = [];
    const runAction = vi.fn(async (_body: Parameters<SceneMovementApi['runAction']>[0]) => {
      calls.push('batch');

      return {
        kind: 'action',
        phase: 'declare',
        battleId: 2,
        version: 14,
        sheetVersion: 24,
        movement: movement(33),
        movementBatch: { applied: 3, total: 3, status: 'completed', error: null, closed: true },
      } as unknown as GamePhpRunActionResult;
    });
    const abortProcess = vi.fn();
    const executor = new GameSceneMovementExecutor({
      runAction: runAction as unknown as SceneMovementApi['runAction'],
      abortProcess,
    });
    const steps = [
      step({
        index: 0,
        ruleCode: 'turn',
        name: 'Поворот',
        kind: 'action',
        processRuleCode: undefined,
        processStepCode: undefined,
        processStart: undefined,
        processRepeatable: undefined,
        distanceUnits: 0,
        odCost: 1,
      }),
      step({ index: 1, cumulativeOd: 2 }),
      step({
        index: 2,
        ruleCode: 'walk',
        name: 'Ходьба',
        kind: 'action',
        processRuleCode: undefined,
        processStepCode: undefined,
        processStart: undefined,
        processRepeatable: undefined,
        cumulativeOd: 3,
      }),
    ];

    const result = await executor.execute(input({ plan: plan(steps) }));

    expect(calls).toEqual(['batch']);
    expect(result.status).toBe('completed');
    expect(result.executed).toBe(3);
    const body = runAction.mock.calls[0]?.[0];
    const batch = (body?.action.context.movementBatch ?? []) as Record<string, unknown>[];
    expect(batch[0]?.code).toBe('turn');
    expect(batch[0]?.turn).toBeDefined();
    expect(batch[0]?.movement).toBeUndefined();
    expect(batch[1]?.code).toBe('run');
    expect(batch[1]?.movement).toBeDefined();
    expect(batch[2]?.code).toBe('walk');
    expect(batch[1]?.processRepeatable).toBe(true);
    expect(batch[2]?.processRuleCode).toBeNull();
    expect(abortProcess).not.toHaveBeenCalled();
  });

  it('оставляет процесс открытым на границе хода', async () => {
    const runAction = vi.fn(async (_body: Parameters<SceneMovementApi['runAction']>[0]) => ({
      kind: 'action',
      phase: 'declare',
      battleId: 2,
      version: 13,
      sheetVersion: 23,
      movement: movement(32),
      movementBatch: { applied: 2, total: 2, status: 'completed', error: null, closed: false },
    }));
    const abortProcess = vi.fn();
    const executor = new GameSceneMovementExecutor({
      runAction: runAction as unknown as SceneMovementApi['runAction'],
      abortProcess,
    });
    const steps = [
      step({ index: 0 }),
      step({ index: 1, cumulativeOd: 2 }),
      step({ index: 2, turn: 1, cumulativeOd: 3 }),
    ];

    const result = await executor.execute(input({ plan: plan(steps), stopAtTurnEnd: true, closeProcessOnStop: false }));

    expect(result.status).toBe('stopped');
    expect(result.executed).toBe(2);
    expect(result.remaining).toBe(1);
    expect(result.process).toEqual({ ruleCode: 'run', stepCode: 'run', repeatable: true });
    expect(abortProcess).not.toHaveBeenCalled();
    expect(runAction.mock.calls[0]?.[0].action.context.closeProcess).toBe(false);
  });

  it('останавливает пачку на прерванном шаге', async () => {
    const calls: string[] = [];
    const runAction = vi.fn(async (_body: Parameters<SceneMovementApi['runAction']>[0]) => {
      calls.push('batch');

      return {
        kind: 'action',
        phase: 'declare',
        battleId: 2,
        version: 13,
        sheetVersion: 23,
        movement: movement(32, 'interrupted'),
        movementBatch: { applied: 2, total: 3, status: 'interrupted', error: null, closed: false },
      } as unknown as GamePhpRunActionResult;
    });
    const abortProcess = vi.fn(async () => {
      calls.push('abort');

      return { version: 14, sheetVersion: 23 } as GamePhpTurnResult;
    });
    const executor = new GameSceneMovementExecutor({ runAction, abortProcess });
    const steps = [step({ index: 0 }), step({ index: 1, cumulativeOd: 2 }), step({ index: 2, cumulativeOd: 3 })];

    const result = await executor.execute(input({ plan: plan(steps) }));

    expect(calls).toEqual(['batch', 'abort']);
    expect(result.status).toBe('interrupted');
    expect(result.executed).toBe(2);
    expect(result.remaining).toBe(1);
  });

  it('отдаёт ошибку заблокированного шага пачки', async () => {
    const runAction = vi.fn(async () => ({
      kind: 'action',
      phase: 'declare',
      battleId: 2,
      version: 13,
      sheetVersion: 23,
      movement: movement(32),
      movementBatch: {
        applied: 2,
        total: 3,
        status: 'blocked',
        error: { code: 'GAME_INVALID', message: 'Game movement path is blocked' },
        closed: true,
      },
    }));
    const abortProcess = vi.fn();
    const executor = new GameSceneMovementExecutor({
      runAction: runAction as unknown as SceneMovementApi['runAction'],
      abortProcess,
    });
    const steps = [step({ index: 0 }), step({ index: 1, cumulativeOd: 2 }), step({ index: 2, cumulativeOd: 3 })];

    await expect(executor.execute(input({ plan: plan(steps) }))).rejects.toThrow('Game movement path is blocked');
    expect(abortProcess).not.toHaveBeenCalled();
  });

  it('закрывает процесс при прерывании', async () => {
    const { api, calls } = fakeApi();
    api.runAction = vi.fn(async () => {
      calls.push('run');

      return {
        kind: 'action',
        phase: 'declare',
        battleId: 2,
        version: 11,
        sheetVersion: 20,
        movement: movement(31, 'interrupted'),
      } as unknown as GamePhpRunActionResult;
    });
    const executor = new GameSceneMovementExecutor(api);

    const result = await executor.execute(input());

    expect(result.status).toBe('interrupted');
    expect(result.process).toBeNull();
    expect(calls).toEqual(['run', 'abort']);
  });

  it('передаёт промежуточные точки среза маршрута', async () => {
    const { api, runAction } = fakeApi();
    const executor = new GameSceneMovementExecutor(api);
    const path = [{ x: 10, y: 20, surfaceLevel: 0, facing: 45 }];

    await executor.execute(input({ plan: plan([step({ index: 0, path, facingAfter: 90 })]) }));

    const body = runAction.mock.calls[0]?.[0];
    expect(body?.action.context.movement).toMatchObject({ path, facingAfter: 90 });
  });
});
