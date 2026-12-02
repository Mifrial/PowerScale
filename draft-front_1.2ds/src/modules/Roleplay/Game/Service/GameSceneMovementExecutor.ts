import type { GamePhpRunActionRequest } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionRequest';
import type { SceneMovementExecuteInput } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementExecuteInput';
import type { SceneMovementExecutionResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementExecutionResult';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { createRandomId } from '@/modules/Core/Engine/Utils/createRandomId';

/**
 * Пошаговое исполнение плана проверяемого движения через `game.runAction`.
 *
 * Исполнитель не пересчитывает правила: он шлёт уже проверенные шаги и
 * обновляет версии боя, листа и фигуры из ответов. На границе хода
 * останавливается; закрывать ли процесс движения — решает вызывающий.
 */
export class GameSceneMovementExecutor {
  async execute(input: SceneMovementExecuteInput): Promise<SceneMovementExecutionResult> {
    const api = getGameApi();
    let battleVersion = input.battleVersion;
    let sheetVersion = input.sheetVersion;
    let pieceVersion = input.pieceVersion;
    let executed = 0;
    let last: SceneMovementPlanStep | null = null;
    let interrupted = false;

    for (const step of input.plan.steps) {
      if (input.stopAtTurnEnd && step.turn > 0) break;
      const result = await api.runAction(this.request(step, input, battleVersion, sheetVersion, pieceVersion));
      battleVersion = result.version;
      sheetVersion = result.sheetVersion ?? sheetVersion;
      if (result.movement === null || result.movement === undefined) {
        throw new Error('Сервер не вернул результат шага движения');
      }
      pieceVersion = result.movement.piece.version;
      executed += 1;
      last = step;
      if (result.movement.status === 'interrupted') {
        interrupted = true;
        break;
      }
    }

    const remaining = input.plan.steps.length - executed;
    const shouldCloseProcess = last?.processRuleCode !== undefined && (remaining === 0 || input.closeProcessOnStop);
    if (shouldCloseProcess) {
      const aborted = await api.abortProcess({
        gameId: input.gameId,
        idempotencyKey: createRandomId(),
        battleId: input.battleId,
        expectedBattleVersion: battleVersion,
        expectedSheetVersion: sheetVersion,
        mode: 'normal',
      });
      battleVersion = aborted.version;
      sheetVersion = aborted.sheetVersion ?? sheetVersion;
    }

    return {
      status: interrupted ? 'interrupted' : remaining > 0 ? 'stopped' : 'completed',
      executed,
      remaining,
      battleVersion,
      sheetVersion,
      pieceVersion,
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
          x: step.to.x,
          y: step.to.y,
          surfaceLevel: step.to.surfaceLevel,
        },
        facingAfter: step.facingAfter,
      };
    } else {
      context.turn = {
        pieceId: input.plan.pieceId,
        expectedPieceVersion: pieceVersion,
        facingAfter: step.facingAfter,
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
