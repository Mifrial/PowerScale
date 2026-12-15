import type { GamePhpRunActionRequest } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionRequest';
import type { GamePhpRunActionResult } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionResult';
import type { GamePhpTurnResult } from '@/modules/Roleplay/Game/Dto/GamePhpTurnResult';
import type { SceneMovementExecuteInput } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementExecuteInput';
import type { SceneMovementExecutionResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementExecutionResult';
import type { SceneMovementOpenProcess } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementOpenProcess';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';

/** Узкий порт API, нужный исполнителю движения. */
export interface SceneMovementApi {
  runAction(body: GamePhpRunActionRequest): Promise<GamePhpRunActionResult>;
  abortProcess(body: {
    gameId: number;
    idempotencyKey: string;
    battleId: number;
    expectedBattleVersion: number;
    expectedSheetVersion: number;
    mode: 'normal' | 'emergency';
  }): Promise<GamePhpTurnResult>;
}

/**
 * Пошаговое исполнение плана проверяемого движения через `game.runAction`.
 *
 * Исполнитель не пересчитывает правила: он шлёт уже проверенные шаги и
 * обновляет версии боя, листа и фигуры из ответов. Повторяемый шаг процесса
 * остаётся открытым между соседними действиями; при смене карточки, остановке
 * и на границе хода процесс закрывается. На границе хода открытый процесс
 * можно сохранить, если следующее действие его продолжает.
 */
export class GameSceneMovementExecutor {
  constructor(private readonly injectedApi: SceneMovementApi | null = null) {}

  async execute(input: SceneMovementExecuteInput): Promise<SceneMovementExecutionResult> {
    const api = this.injectedApi ?? getGameApi();
    const batch = this.batchSteps(input);
    if (batch !== null) {
      return this.executeBatch(input, api, batch.steps, batch.closeProcess);
    }
    let battleVersion = input.battleVersion;
    let sheetVersion = input.sheetVersion;
    let pieceVersion = input.pieceVersion;
    let executed = 0;
    let interrupted = false;
    let open: SceneMovementOpenProcess | null = input.openProcess ?? null;
    let piece: SceneMovementExecutionResult['piece'] = null;

    for (const step of input.plan.steps) {
      if (input.stopAtTurnEnd && step.turn > 0) break;

      if (open !== null && !this.continues(open, step)) {
        ({ battleVersion, sheetVersion } = await this.abort(api, input, battleVersion, sheetVersion));
      }

      const result = await api.runAction(this.request(step, input, battleVersion, sheetVersion, pieceVersion));
      battleVersion = result.version;
      sheetVersion = result.sheetVersion ?? sheetVersion;
      if (result.movement === null || result.movement === undefined) {
        throw new Error('Сервер не вернул результат шага движения');
      }
      pieceVersion = result.movement.piece.version;
      piece = result.movement.piece;

      executed += 1;
      open =
        step.processRuleCode !== undefined
          ? {
              ruleCode: step.processRuleCode,
              stepCode: step.processStepCode ?? '',
              repeatable: step.processRepeatable === true,
            }
          : null;

      if (result.movement.status === 'interrupted') {
        interrupted = true;
        break;
      }
    }

    const remaining = input.plan.steps.length - executed;
    const next = input.plan.steps[executed];
    const keepOpen =
      open !== null &&
      !interrupted &&
      !input.closeProcessOnStop &&
      remaining > 0 &&
      next !== undefined &&
      this.continues(open, next);

    if (open !== null && !keepOpen) {
      ({ battleVersion, sheetVersion } = await this.abort(api, input, battleVersion, sheetVersion));
      open = null;
    }

    return {
      status: interrupted ? 'interrupted' : remaining > 0 ? 'stopped' : 'completed',
      executed,
      remaining,
      battleVersion,
      sheetVersion,
      pieceVersion,
      piece,
      process: keepOpen ? open : null,
    };
  }

  /**
   * Шаги текущего хода, которые уходят одной пачкой.
   *
   * Пачка останавливается на границе хода. Смена процесса и повороты
   * остаются внутри неё: сервер закрывает и открывает процессы сам.
   */
  private batchSteps(
    input: SceneMovementExecuteInput,
  ): { steps: SceneMovementPlanStep[]; closeProcess: boolean } | null {
    const steps = input.plan.steps;
    if (steps.length < 2) return null;
    if (!input.stopAtTurnEnd && steps.some((step) => step.turn > 0)) return null;
    const batch: SceneMovementPlanStep[] = [];
    for (const step of steps) {
      if (step.turn > 0) break;
      batch.push(step);
    }
    if (batch.length < 2) return null;

    const remaining = steps.length - batch.length;

    return { steps: batch, closeProcess: remaining === 0 || input.closeProcessOnStop };
  }

  /** Один запрос на весь текущий ход; процесс закрывает сервер по флагу. */
  private async executeBatch(
    input: SceneMovementExecuteInput,
    api: SceneMovementApi,
    steps: SceneMovementPlanStep[],
    closeProcess: boolean,
  ): Promise<SceneMovementExecutionResult> {
    let battleVersion = input.battleVersion;
    let sheetVersion = input.sheetVersion;
    const pieceVersion = input.pieceVersion;
    const first = steps[0];
    if (first === undefined) throw new Error('План движения пуст');
    const openProcess = input.openProcess ?? null;
    if (openProcess !== null && !this.continues(openProcess, first)) {
      ({ battleVersion, sheetVersion } = await this.abort(api, input, battleVersion, sheetVersion));
    }

    const result = await api.runAction(
      this.batchRequest(steps, input, battleVersion, sheetVersion, pieceVersion, closeProcess),
    );
    const batch = result.movementBatch;
    if (result.movement === null || result.movement === undefined || batch === undefined || batch === null) {
      throw new Error('Сервер не вернул результат пакетного движения');
    }
    if (batch.error !== null) {
      if (!batch.closed) {
        await this.abort(api, input, result.version, result.sheetVersion ?? sheetVersion);
      }
      throw new Error(batch.error.message);
    }

    const executed = batch.applied;
    const remaining = Math.max(0, input.plan.steps.length - executed);
    const interrupted = batch.status === 'interrupted';
    let open = batch.closed ? null : this.processOf(steps[executed - 1]);
    let nextBattleVersion = result.version;
    let nextSheetVersion = result.sheetVersion ?? sheetVersion;
    if (interrupted && open !== null) {
      ({ battleVersion: nextBattleVersion, sheetVersion: nextSheetVersion } = await this.abort(
        api,
        input,
        nextBattleVersion,
        nextSheetVersion,
      ));
      open = null;
    }

    return {
      status: interrupted ? 'interrupted' : remaining > 0 ? 'stopped' : 'completed',
      executed,
      remaining,
      battleVersion: nextBattleVersion,
      sheetVersion: nextSheetVersion,
      pieceVersion: result.movement.piece.version,
      piece: result.movement.piece,
      process: open,
    };
  }

  /** Процесс последнего применённого шага или null. */
  private processOf(step: SceneMovementPlanStep | undefined): SceneMovementOpenProcess | null {
    if (step === undefined || step.processRuleCode === undefined) return null;

    return {
      ruleCode: step.processRuleCode,
      stepCode: step.processStepCode ?? '',
      repeatable: step.processRepeatable === true,
    };
  }

  /** Конверт пачки: у первого шага есть версия фигуры, у остальных — нет. */
  private batchRequest(
    steps: SceneMovementPlanStep[],
    input: SceneMovementExecuteInput,
    battleVersion: number,
    sheetVersion: number,
    pieceVersion: number,
    closeProcess: boolean,
  ): GamePhpRunActionRequest {
    const first = steps[0];
    if (first === undefined) throw new Error('План движения пуст');
    const context: Record<string, unknown> = {
      expectedSheetVersion: sheetVersion,
      followUpTargetKey: null,
      closeProcess,
      movementBatch: steps.map((step, index) => {
        const expected = index === 0 ? { expectedPieceVersion: pieceVersion } : {};

        return {
          code: step.processRuleCode ?? step.ruleCode,
          processRuleCode: step.processRuleCode ?? null,
          processStepCode: step.processStepCode ?? null,
          processRepeatable: step.processRepeatable === true,
          ...(step.distanceUnits > 0
            ? {
                movement: {
                  pieceId: input.plan.pieceId,
                  ...expected,
                  to: {
                    boardId: step.to.boardId,
                    x: Math.round(step.to.x),
                    y: Math.round(step.to.y),
                    surfaceLevel: step.to.surfaceLevel,
                  },
                  ...(step.path === undefined || step.path.length === 0
                    ? {}
                    : {
                        path: step.path.map((point) => ({
                          x: Math.round(point.x),
                          y: Math.round(point.y),
                          surfaceLevel: point.surfaceLevel,
                          facing: Math.round(point.facing),
                        })),
                      }),
                  facingAfter: Math.round(step.facingAfter),
                },
              }
            : {
                turn: {
                  pieceId: input.plan.pieceId,
                  ...expected,
                  facingAfter: Math.round(step.facingAfter),
                },
              }),
        };
      }),
    };

    return {
      gameId: input.gameId,
      battleId: input.battleId,
      idempotencyKey: createRandomId(),
      expectedVersion: battleVersion,
      action: {
        phase: 'declare',
        kind: 'action',
        code: first.processRuleCode ?? first.ruleCode,
        actor: input.actor,
        context,
      },
    };
  }

  /** Следующий шаг продолжает открытый процесс. */
  private continues(open: SceneMovementOpenProcess, step: SceneMovementPlanStep): boolean {
    if (step.processRuleCode === undefined || step.processStepCode === undefined) return false;
    if (!open.repeatable) return false;
    if (step.processRuleCode !== open.ruleCode) return false;

    return step.processStepCode === open.stepCode;
  }

  /** Закрывает открытый процесс и обновляет версии. */
  private async abort(
    api: SceneMovementApi,
    input: SceneMovementExecuteInput,
    battleVersion: number,
    sheetVersion: number,
  ): Promise<{ battleVersion: number; sheetVersion: number }> {
    const aborted = await api.abortProcess({
      gameId: input.gameId,
      idempotencyKey: createRandomId(),
      battleId: input.battleId,
      expectedBattleVersion: battleVersion,
      expectedSheetVersion: sheetVersion,
      mode: 'normal',
    });

    return {
      battleVersion: aborted.version,
      sheetVersion: aborted.sheetVersion ?? sheetVersion,
    };
  }

  /** Конверт одного шага: движение или отдельный поворот. */
  private request(
    step: SceneMovementPlanStep,
    input: SceneMovementExecuteInput,
    battleVersion: number,
    sheetVersion: number,
    pieceVersion: number,
  ): GamePhpRunActionRequest {
    const context: Record<string, unknown> = {
      expectedSheetVersion: sheetVersion,
      followUpTargetKey: null,
    };
    if (step.processRuleCode !== undefined && step.processStepCode !== undefined) {
      context.processRuleCode = step.processRuleCode;
      context.processStepCode = step.processStepCode;
    }
    if (step.distanceUnits > 0) {
      context.movement = {
        pieceId: input.plan.pieceId,
        expectedPieceVersion: pieceVersion,
        to: {
          boardId: step.to.boardId,
          x: Math.round(step.to.x),
          y: Math.round(step.to.y),
          surfaceLevel: step.to.surfaceLevel,
        },
        ...(step.path === undefined || step.path.length === 0
          ? {}
          : {
              path: step.path.map((point) => ({
                x: Math.round(point.x),
                y: Math.round(point.y),
                surfaceLevel: point.surfaceLevel,
                facing: Math.round(point.facing),
              })),
            }),
        facingAfter: Math.round(step.facingAfter),
      };
    } else {
      context.turn = {
        pieceId: input.plan.pieceId,
        expectedPieceVersion: pieceVersion,
        facingAfter: Math.round(step.facingAfter),
      };
    }

    return {
      gameId: input.gameId,
      battleId: input.battleId,
      idempotencyKey: createRandomId(),
      expectedVersion: battleVersion,
      action: {
        phase: 'declare',
        kind: 'action',
        code: step.processRuleCode ?? step.ruleCode,
        actor: input.actor,
        context,
      },
    };
  }
}
