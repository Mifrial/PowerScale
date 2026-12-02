import type { SceneNavSegment } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { HorizontalMovementDirection } from '@/modules/Roleplay/Rule/Dto/Ability/MovementOperation';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPlanFailure } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanFailure';
import type { SceneMovementPlanResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanResult';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import type { SceneMovementPlanRequest } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanRequest';
import type { SceneMovementPose } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPose';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/**
 * Раскладывает маршрут на действия проверяемой сцены.
 *
 * Поиска по точкам нет: маршрут уже построен навигацией. Планировщик режет
 * его на прямые участки, поворачивает фигуру и упаковывает действия в ходы по
 * вилкам карточек. Единицы маршрута — единицы сцены, дистанции карточек —
 * ипари.
 */
export class GameSceneMovementPlannerService {
  private readonly units = new SceneUnits();

  plan(request: SceneMovementPlanRequest): SceneMovementPlanResult {
    const segments = this.segments(request);
    if (segments === null) return this.fail('transition');
    const runs = this.runs(segments);
    if (runs.length === 0) return this.fail('no_route');

    const movement = request.capabilities.filter(
      (capability) =>
        capability.turnDegrees === null && capability.maxDistance.base * 2 ** capability.maxDistance.size > 0,
    );
    if (movement.length === 0) return this.fail('no_movement');
    if (request.actionPoints.current < Math.min(...movement.map((capability) => capability.odCost))) {
      return this.fail('not_enough_od');
    }

    const disabled = new Set(request.disabledCapabilities ?? []);
    const stepUnits = Math.max(1, this.units.fromIpari(request.movementStep, request.resolution));
    const turns = request.capabilities.filter(
      (capability) => capability.turnDegrees !== null && !disabled.has(capability.key),
    );
    const steps: SceneMovementPlanStep[] = [];
    let pose: SceneMovementPose = { ...request.pose };
    let facing = this.normalize(request.pose.facing);
    let previousFreeTurn = 0;
    let canSprint = false;
    let turn = 0;
    let turnOd = Math.max(0, request.actionPoints.limit - request.actionPoints.current);
    let cumulativeOd = 0;
    let totalDistance = 0;

    for (const run of runs) {
      const desired = this.angle(run.dx, run.dy);
      const delta = this.angleDelta(facing, desired);
      const sector = this.sector(delta);
      let movementSector: HorizontalMovementDirection = sector;
      let fallback = false;

      if (delta <= 45) {
        movementSector = 'front';
      } else if (previousFreeTurn > 0 && delta <= previousFreeTurn) {
        facing = desired;
        movementSector = 'front';
      } else {
        const turnCard = turns[0];
        if (turnCard !== undefined && turnCard.turnDegrees !== null && delta <= turnCard.turnDegrees) {
          const packed = this.charge(steps, turnCard, request, turn, turnOd, cumulativeOd);
          if (packed.reason !== null) return this.fail(packed.reason);
          ({ turn, turnOd, cumulativeOd } = packed);
          const from = { ...pose };
          const to = { ...pose, facing: desired };
          steps.push(this.step(steps.length, turnCard, 0, from, to, desired, cumulativeOd, turn));
          pose = to;
          facing = desired;
          movementSector = 'front';
          previousFreeTurn = 0;
          canSprint = false;
        } else {
          fallback = true;
          facing = desired;
        }
      }

      const candidates = movement.filter(
        (capability) =>
          !disabled.has(capability.key) &&
          capability.directions.includes(movementSector) &&
          this.available(capability, canSprint) &&
          (!fallback || capability.freeTurnDegrees >= delta),
      );
      const placement = this.choose(candidates, run.length, request.resolution);
      if (placement === null) return this.fail(fallback ? 'no_turn' : 'direction_blocked');

      const pieces = this.pieces(run.length, placement);
      for (const piece of pieces) {
        const packed = this.charge(steps, placement.capability, request, turn, turnOd, cumulativeOd);
        if (packed.reason !== null) return this.fail(packed.reason);
        ({ turn, turnOd, cumulativeOd } = packed);

        const from = { ...pose };
        const to: SceneMovementPose = {
          ...pose,
          x: Math.round(pose.x + (run.dx / run.length) * piece),
          y: Math.round(pose.y + (run.dy / run.length) * piece),
          facing,
        };
        steps.push(this.step(steps.length, placement.capability, piece, from, to, facing, cumulativeOd, turn));
        pose = to;
        totalDistance += piece;
        canSprint = Math.floor(piece / stepUnits) >= 2;
        previousFreeTurn = placement.capability.freeTurnDegrees;
      }

      if (fallback) canSprint = false;
    }

    if (steps.length === 0 || totalDistance <= 0) return this.fail('no_route');

    return {
      plan: {
        route: request.route,
        pieceId: request.piece.id,
        steps,
        totalDistance,
        totalOd: cumulativeOd,
        turns: turn + 1,
        currentOd: request.actionPoints.current,
        odLimit: request.actionPoints.limit,
      },
      reason: null,
    };
  }

  /** Участки маршрута без переходов между полями и уровнями. */
  private segments(request: SceneMovementPlanRequest): SceneNavSegment[] | null {
    const segments =
      request.route.segments.length > 0
        ? request.route.segments
        : [
            {
              boardId: request.pose.boardId,
              level: request.pose.surfaceLevel,
              elevation: 0,
              covered: false,
              transition: null,
              points: request.route.points,
            },
          ];
    if (segments.length === 0) return null;
    const first = segments[0];
    for (const segment of segments) {
      if (
        segment.boardId !== first.boardId ||
        segment.level !== first.level ||
        segment.transition !== null ||
        segment.boardId !== request.pose.boardId
      ) {
        return null;
      }
    }

    return segments;
  }

  /** Прямые участки между соседними точками. */
  private runs(segments: SceneNavSegment[]): { dx: number; dy: number; length: number }[] {
    const runs: { dx: number; dy: number; length: number }[] = [];
    for (const segment of segments) {
      for (let index = 1; index < segment.points.length; index += 1) {
        const from = segment.points[index - 1];
        const to = segment.points[index];
        const dx = to[0] - from[0];
        const dy = to[1] - from[1];
        const length = Math.hypot(dx, dy);
        if (length > 0) runs.push({ dx, dy, length });
      }
    }

    return runs;
  }

  /** Возможность доступна: не выключена и не ждёт разгона без него. */
  private available(capability: SceneMovementCapability, canSprint: boolean): boolean {
    if (capability.requiresPreviousSpeed) return canSprint;

    return !capability.disabled;
  }

  /** Карточка с наибольшим максимумом, которая покрывает участок целым числом действий. */
  private choose(
    capabilities: SceneMovementCapability[],
    length: number,
    resolution: number,
  ): { capability: SceneMovementCapability; count: number; min: number; max: number } | null {
    const ordered = [...capabilities].sort(
      (left, right) => this.maximum(right, resolution) - this.maximum(left, resolution),
    );
    for (const capability of ordered) {
      const min = this.units.fromIpari(capability.minDistance, resolution);
      const max = this.maximum(capability, resolution);
      if (max < 1) continue;
      const count = Math.max(1, Math.ceil(length / max));
      if (length + 1e-6 >= count * min && length <= count * max + 1e-6) {
        return { capability, count, min, max };
      }
    }

    return null;
  }

  /** Раскладка участка на равные действия. */
  private pieces(
    length: number,
    placement: { capability: SceneMovementCapability; count: number; min: number; max: number },
  ): number[] {
    const piece = Math.min(placement.max, Math.max(placement.min, length / placement.count));
    const pieces: number[] = [];
    let remaining = length;
    for (let index = 0; index < placement.count - 1; index += 1) {
      pieces.push(piece);
      remaining -= piece;
    }
    pieces.push(Math.max(0, remaining));

    return pieces;
  }

  /** Проверяет ОД и открывает новый ход, если действие не влезает. */
  private charge(
    steps: SceneMovementPlanStep[],
    capability: SceneMovementCapability,
    request: SceneMovementPlanRequest,
    turn: number,
    turnOd: number,
    cumulativeOd: number,
  ): { turn: number; turnOd: number; cumulativeOd: number; reason: SceneMovementPlanFailure | null } {
    const limit = request.actionPoints.limit;
    if (capability.odCost > limit) {
      return { turn, turnOd, cumulativeOd, reason: 'not_enough_od' };
    }
    if (turnOd + capability.odCost > limit) {
      if (!request.actionPoints.refill) return { turn, turnOd, cumulativeOd, reason: 'not_enough_od' };
      const previous = steps[steps.length - 1];
      if (previous !== undefined) previous.boundary = 'turn-end';
      turn += 1;
      turnOd = 0;
    }

    return {
      turn,
      turnOd: turnOd + capability.odCost,
      cumulativeOd: cumulativeOd + capability.odCost,
      reason: null,
    };
  }

  /** Строка плана. */
  private step(
    index: number,
    capability: SceneMovementCapability,
    distance: number,
    from: SceneMovementPose,
    to: SceneMovementPose,
    facingAfter: number,
    cumulativeOd: number,
    turn: number,
  ): SceneMovementPlanStep {
    return {
      index,
      ruleCode: capability.ruleCode,
      name: capability.name,
      kind: capability.kind,
      processRuleCode: capability.processRuleCode,
      processStepCode: capability.processStepCode,
      odCost: capability.odCost,
      distanceUnits: distance,
      from,
      to,
      facingAfter,
      cumulativeOd,
      turn,
      boundary: 'none',
    };
  }

  /** Максимум возможности в единицах сцены. */
  private maximum(capability: SceneMovementCapability, resolution: number): number {
    return this.units.fromIpari(capability.maxDistance, resolution);
  }

  /** Сектор по кратчайшей разнице углов. */
  private sector(delta: number): HorizontalMovementDirection {
    if (delta <= 45) return 'front';
    if (delta <= 135) return 'flank';

    return 'rear';
  }

  /** Абсолютное направление отрезка в градусах 0..360. */
  private angle(dx: number, dy: number): number {
    const angle = (Math.atan2(dy, dx) * 180) / Math.PI;

    return angle < 0 ? angle + 360 : angle;
  }

  /** Кратчайшая разница углов 0..180. */
  private angleDelta(from: number, to: number): number {
    let delta = (to - from) % 360;
    if (delta > 180) delta -= 360;
    if (delta < -180) delta += 360;

    return Math.abs(delta);
  }

  /** Угол в диапазоне 0..359. */
  private normalize(facing: number): number {
    const normalized = facing % 360;

    return normalized < 0 ? normalized + 360 : normalized;
  }

  /** Отказ с причиной. */
  private fail(reason: SceneMovementPlanFailure): SceneMovementPlanResult {
    return { plan: null, reason };
  }
}
