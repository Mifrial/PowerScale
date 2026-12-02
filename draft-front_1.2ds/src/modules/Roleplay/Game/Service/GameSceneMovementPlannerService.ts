import type { SceneNavSegment } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { HorizontalMovementDirection } from '@/modules/Roleplay/Rule/Dto/Ability/MovementOperation';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPlanFailure } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanFailure';
import type { SceneMovementPlanResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanResult';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
import type { SceneMovementPlanRequest } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanRequest';
import type { SceneMovementPose } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPose';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/** Прямой участок маршрута: соседние точки одной линии склеены. */
interface SceneMovementRun {
  dx: number;
  dy: number;
  /** Длина участка в целых единицах сцены. */
  units: number;
  start: ScenePoint;
  end: ScenePoint;
}

/**
 * Раскладывает маршрут на действия проверяемой сцены.
 *
 * Поиска по точкам нет: маршрут уже построен навигацией. Навигация отдаёт
 * полилинию, нарезанную для проверки укрытий, поэтому соседние коллинеарные
 * точки сначала склеиваются в прямые участки. Дальше каждый участок
 * раскладывается на действия целыми единицами сцены: карточки задают вилку в
 * ипари, а маршрут и позиции живут в единицах разрешения.
 *
 * Действия берут максимум доступной дистанции, а не делят участок поровну:
 * при прерывании персонаж должен успеть пройти ровно то, за что заплатил.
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

      let remaining = run.units;
      while (remaining > 0) {
        const candidates = movement.filter(
          (capability) =>
            !disabled.has(capability.key) &&
            capability.directions.includes(movementSector) &&
            this.available(capability, canSprint) &&
            (!fallback || capability.freeTurnDegrees >= delta),
        );
        const choice = this.take(candidates, remaining, request.resolution, stepUnits);
        if (choice === null) return this.fail(fallback ? 'no_turn' : 'direction_blocked');

        const packed = this.charge(steps, choice.capability, request, turn, turnOd, cumulativeOd);
        if (packed.reason !== null) return this.fail(packed.reason);
        ({ turn, turnOd, cumulativeOd } = packed);

        const from = { ...pose };
        const distance = choice.distance;
        const to: SceneMovementPose =
          distance >= remaining
            ? { ...pose, x: run.end[0], y: run.end[1], facing }
            : {
                ...pose,
                x: Math.round(pose.x + (run.dx / run.units) * distance),
                y: Math.round(pose.y + (run.dy / run.units) * distance),
                facing,
              };
        steps.push(this.step(steps.length, choice.capability, distance, from, to, facing, cumulativeOd, turn));
        pose = to;
        totalDistance += distance;
        remaining -= distance;
        canSprint = Math.floor(distance / stepUnits) >= 2;
        previousFreeTurn = choice.capability.freeTurnDegrees;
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

  /**
   * Прямые участки: навигационная полилиния склеивается по направлению.
   *
   * Длины считаются по накопленному расстоянию и округляются на границах
   * участков, поэтому сумма целых длин совпадает с длиной маршрута без
   * накопления ошибки.
   */
  private runs(segments: readonly SceneNavSegment[]): SceneMovementRun[] {
    const points: ScenePoint[] = [];
    for (const segment of segments) {
      for (const point of segment.points) {
        const last = points[points.length - 1];
        if (last === undefined || Math.hypot(point[0] - last[0], point[1] - last[1]) > 1e-6) {
          points.push(point);
        }
      }
    }
    if (points.length < 2) return [];

    const cumulative: number[] = [0];
    for (let index = 1; index < points.length; index += 1) {
      const previous = points[index - 1];
      const point = points[index];
      cumulative.push(cumulative[index - 1] + Math.hypot(point[0] - previous[0], point[1] - previous[1]));
    }

    const runs: SceneMovementRun[] = [];
    let startIndex = 0;
    for (let index = 1; index < points.length; index += 1) {
      const last = index === points.length - 1;
      if (!last && this.collinear(points[startIndex], points[index], points[index + 1])) continue;

      const start = points[startIndex];
      const end = points[index];
      const units = Math.round(cumulative[index]) - Math.round(cumulative[startIndex]);
      if (units > 0) {
        runs.push({ dx: end[0] - start[0], dy: end[1] - start[1], units, start, end });
      }
      startIndex = index;
    }

    return runs;
  }

  /** Точка продолжает линию участка: отклонение меньше точности сцены. */
  private collinear(start: ScenePoint, current: ScenePoint, next: ScenePoint): boolean {
    const dx = current[0] - start[0];
    const dy = current[1] - start[1];
    const length = Math.hypot(dx, dy);
    if (length < 1e-6) return false;

    const ex = next[0] - start[0];
    const ey = next[1] - start[1];
    const offset = Math.abs(dx * ey - dy * ex) / length;

    return offset <= 0.5 && dx * ex + dy * ey > 0;
  }

  /** Возможность доступна: не выключена и не ждёт разгона без него. */
  private available(capability: SceneMovementCapability, canSprint: boolean): boolean {
    if (capability.requiresPreviousSpeed) return canSprint;

    return !capability.disabled;
  }

  /**
   * Следующее действие: максимум доступной дистанции.
   *
   * Если остаток после максимума меньше минимальной дистанции любой доступной
   * карточки, действие укорачивается ровно настолько, чтобы остаток можно было
   * закрыть. Равномерная нарезка запрещена: при прерывании она искажает цену.
   */
  private take(
    capabilities: readonly SceneMovementCapability[],
    remaining: number,
    resolution: number,
    stepUnits: number,
  ): { capability: SceneMovementCapability; distance: number } | null {
    if (capabilities.length === 0) return null;
    const minimum = Math.max(
      Math.max(1, stepUnits),
      Math.min(
        ...capabilities.map((capability) => Math.max(1, this.units.fromIpari(capability.minDistance, resolution))),
      ),
    );
    const ordered = [...capabilities].sort(
      (left, right) => this.maximum(right, resolution) - this.maximum(left, resolution),
    );
    for (const capability of ordered) {
      const min = Math.max(1, this.units.fromIpari(capability.minDistance, resolution));
      const max = this.maximum(capability, resolution);
      if (max < 1 || remaining < min) continue;

      const distance = Math.min(max, remaining);
      const leftover = remaining - distance;
      if (leftover > 0 && leftover < minimum) {
        const adjusted = remaining - minimum;
        if (adjusted >= min && adjusted <= max) return { capability, distance: adjusted };
        continue;
      }

      return { capability, distance };
    }

    return null;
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
