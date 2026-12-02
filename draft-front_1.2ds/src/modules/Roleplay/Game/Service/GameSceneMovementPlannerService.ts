import type { SceneNavSegment } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { HorizontalMovementDirection } from '@/modules/Roleplay/Rule/Dto/Ability/MovementOperation';
import type { SceneMovementCapability } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementCapability';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneMovementPlanFailure } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanFailure';
import type { SceneMovementPlanRequest } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanRequest';
import type { SceneMovementPlanResult } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanResult';
import type { SceneMovementPlanStep } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlanStep';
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
  /** Направление участка в градусах 0..360. */
  heading: number;
  /** Позиция начала участка от начала маршрута. */
  startUnit: number;
}

/** Возможность плана: движение или отдельный поворот. */
interface SceneMovementOption {
  kind: 'movement' | 'turn';
  capability: SceneMovementCapability;
  odCost: number;
  minUnits: number;
  maxUnits: number;
  directions: HorizontalMovementDirection[];
  freeTurnDegrees: number;
  turnDegrees: number | null;
  requiresPreviousSpeed: boolean;
}

/** Действие, выбранное поиском. */
interface SceneMovementAction {
  option: SceneMovementOption;
  /** Продвижение по маршруту до конечной точки. */
  advance: number;
  /** Фактическая дистанция между округлёнными точками. */
  distance: number;
  /** Индекс взгляда после действия. */
  facing: number;
}

/** Запись очереди состояний. */
interface SceneMovementHeapEntry {
  state: number;
  od: number;
  actions: number;
}

const INF = 1_000_000_000;

/**
 * Раскладывает маршрут на действия проверяемой сцены.
 *
 * Поиска по точкам нет: маршрут уже построен навигацией. Навигация отдаёт
 * полилинию, нарезанную для проверки укрытий, поэтому соседние коллинеарные
 * точки сначала склеиваются в прямые участки. Дальше работает поиск
 * минимальной стоимости по состояниям «позиция × взгляд × скорость × ОД
 * текущего хода»: он умеет заранее поставить шаг на угол, не тратить отдельное
 * действие на поворот и не начинать ход спринтом после сброса скорости.
 *
 * Процесс движения не моделируется: шаг процесса повторяемый, а границы
 * открытия и закрытия процесса расставляет исполнитель.
 */
export class GameSceneMovementPlannerService {
  private readonly units = new SceneUnits();

  plan(request: SceneMovementPlanRequest): SceneMovementPlanResult {
    const segments = this.segments(request);
    if (segments === null) return this.fail('transition');
    const runs = this.runs(segments);
    if (runs.length === 0) return this.fail('no_route');

    let cursor = 0;
    for (const run of runs) {
      run.startUnit = cursor;
      cursor += run.units;
    }
    const total = cursor;
    if (total <= 0) return this.fail('no_route');

    const resolution = Math.max(1, request.resolution);
    const stepUnits = Math.max(1, this.units.fromIpari(request.movementStep, resolution));
    const disabled = new Set(request.disabledCapabilities ?? []);
    const options = this.options(request, disabled, resolution);
    const movementOptions = options.filter((option) => option.kind === 'movement');
    const turnOptions = options.filter((option) => option.kind === 'turn');
    if (movementOptions.length === 0) return this.fail('no_movement');

    const limit = Math.max(0, request.actionPoints.limit);
    const initialTurnOd = Math.max(0, Math.min(limit, limit - request.actionPoints.current));
    const initialCanSprint = this.canSprint(request.currentSpeed);
    const facingAngles = this.facingAngles(request.pose.facing, runs);
    const startFacing = facingAngles.indexOf(this.roundAngle(request.pose.facing));
    if (startFacing < 0) return this.fail('no_route');

    const plan = this.search(
      request,
      runs,
      total,
      options,
      facingAngles,
      startFacing,
      stepUnits,
      limit,
      initialTurnOd,
      initialCanSprint,
    );
    if (plan !== null) return { plan, reason: null };
    if (limit <= 0 || (!request.actionPoints.refill && initialTurnOd <= 0)) {
      return this.fail('not_enough_od');
    }

    return this.fail(this.failureReason(runs, movementOptions, turnOptions, request));
  }

  /** Минимальный план по состояниям маршрута. */
  private search(
    request: SceneMovementPlanRequest,
    runs: readonly SceneMovementRun[],
    total: number,
    options: readonly SceneMovementOption[],
    facingAngles: readonly number[],
    startFacing: number,
    stepUnits: number,
    limit: number,
    initialTurnOd: number,
    initialCanSprint: boolean,
  ): SceneMovementPlan | null {
    const runAt = this.runPositions(runs, total);
    const facingCount = facingAngles.length;
    const turnSlots = limit + 1;
    const stateCount = (total + 1) * facingCount * 2 * turnSlots;
    const od = new Int32Array(stateCount).fill(INF);
    const actions = new Int32Array(stateCount).fill(INF);
    const previous = new Int32Array(stateCount).fill(-1);
    const previousOption = new Int32Array(stateCount).fill(-1);
    const previousDistance = new Int32Array(stateCount).fill(0);
    const previousAdvance = new Int32Array(stateCount).fill(0);
    const previousFacing = new Int32Array(stateCount).fill(-1);
    const firstDistance = new Int32Array(stateCount).fill(-1);
    const done = new Uint8Array(stateCount);
    const heap = new SceneMovementStateHeap();

    const index = (position: number, facing: number, canSprint: boolean, turnOd: number): number =>
      ((position * facingCount + facing) * 2 + (canSprint ? 1 : 0)) * turnSlots + turnOd;

    const relax = (
      state: number,
      nextOd: number,
      nextActions: number,
      optionIndex: number,
      distance: number,
      advance: number,
      facing: number,
      isGoal: boolean,
      fromState: number,
      nextFirst: number,
    ): boolean => {
      const knownOd = od[state];
      const knownActions = actions[state];
      const knownFirst = firstDistance[state];
      const betterCost = nextOd < knownOd || (nextOd === knownOd && nextActions < knownActions);
      const betterPrefix =
        !betterCost &&
        nextOd === knownOd &&
        nextActions === knownActions &&
        (nextFirst > knownFirst || (nextFirst === knownFirst && distance < previousDistance[state]));
      if (!betterCost && !betterPrefix) return false;

      if (betterCost) {
        od[state] = nextOd;
        actions[state] = nextActions;
      }
      firstDistance[state] = nextFirst;
      previous[state] = fromState;
      previousOption[state] = optionIndex;
      previousDistance[state] = distance;
      previousAdvance[state] = advance;
      previousFacing[state] = facing;
      if (betterCost && !isGoal) heap.push({ state, od: nextOd, actions: nextActions });

      return true;
    };

    const startState = index(0, startFacing, initialCanSprint, initialTurnOd);
    od[startState] = 0;
    actions[startState] = 0;
    heap.push({ state: startState, od: 0, actions: 0 });

    let bestOd = INF;
    let bestActions = INF;
    let bestFirst = -1;
    let bestDistance = INF;
    let bestDelta = INF;
    let bestState = -1;
    const finalHeading = runs[runs.length - 1].heading;

    const takeGoal = (state: number, nextOd: number, nextActions: number, after: number): void => {
      const first = firstDistance[state];
      const distance = previousDistance[state];
      const delta = this.angleDelta(facingAngles[after], finalHeading);
      const better =
        nextOd < bestOd ||
        (nextOd === bestOd && nextActions < bestActions) ||
        (nextOd === bestOd && nextActions === bestActions && first > bestFirst) ||
        (nextOd === bestOd &&
          nextActions === bestActions &&
          first === bestFirst &&
          (distance < bestDistance || (distance === bestDistance && delta < bestDelta)));
      if (!better) return;
      bestState = state;
      bestOd = nextOd;
      bestActions = nextActions;
      bestFirst = first;
      bestDistance = distance;
      bestDelta = delta;
    };

    while (heap.size > 0) {
      const entry = heap.pop();
      if (entry === null) break;
      if (done[entry.state] === 1) continue;
      if (entry.od !== od[entry.state] || entry.actions !== actions[entry.state]) continue;
      done[entry.state] = 1;

      const turnOd = entry.state % turnSlots;
      const withoutTurn = (entry.state - turnOd) / turnSlots;
      const canSprint = withoutTurn % 2 === 1;
      const withoutSpeed = (withoutTurn - (canSprint ? 1 : 0)) / 2;
      const facing = withoutSpeed % facingCount;
      const position = (withoutSpeed - facing) / facingCount;
      if (position >= total) continue;

      const run = runs[runAt[position]];
      const remaining = run.startUnit + run.units - position;
      const sector = this.sector(this.angleDelta(facingAngles[facing], run.heading));
      const prefixFirst = firstDistance[entry.state] >= 0 ? firstDistance[entry.state] : 0;

      for (let optionIndex = 0; optionIndex < options.length; optionIndex += 1) {
        const option = options[optionIndex];
        if (option.odCost > limit) continue;
        let startTurnOd = turnOd;
        let startCanSprint = canSprint;
        if (turnOd + option.odCost > limit) {
          if (!request.actionPoints.refill) continue;
          startTurnOd = 0;
          startCanSprint = false;
        }
        if (option.requiresPreviousSpeed && !startCanSprint) continue;

        const nextOd = entry.od + option.odCost;
        const nextActions = entry.actions + 1;
        const nextTurnOd = startTurnOd + option.odCost;

        if (option.kind === 'turn') {
          if (option.turnDegrees === null) continue;
          for (const after of this.facingsWithin(facing, facingAngles, option.turnDegrees)) {
            if (after === facing) continue;
            const state = index(position, after, false, nextTurnOd);
            relax(state, nextOd, nextActions, optionIndex, 0, 0, after, false, entry.state, prefixFirst);
          }
          continue;
        }

        if (!option.directions.includes(sector)) continue;
        const maxRoute = Math.min(option.maxUnits + 2, remaining);
        if (maxRoute < option.minUnits) continue;
        const freeFacings = this.facingsWithin(facing, facingAngles, option.freeTurnDegrees);
        const fromPoint = this.pointAt(runs, runAt, total, position);
        for (let advance = option.minUnits; advance <= maxRoute; advance += 1) {
          const nextPosition = position + advance;
          const toPoint = this.pointAt(runs, runAt, total, nextPosition);
          const distance = Math.round(Math.hypot(toPoint[0] - fromPoint[0], toPoint[1] - fromPoint[1]));
          if (distance < option.minUnits || distance > option.maxUnits) continue;
          const nextCanSprint = sector === 'front' && this.speedAfter(distance, stepUnits, option.odCost) >= 2;
          for (const after of freeFacings) {
            const state = index(nextPosition, after, nextCanSprint, nextTurnOd);
            const isGoal = nextPosition === total;
            const nextFirst = entry.state === startState ? distance : prefixFirst;
            if (
              relax(state, nextOd, nextActions, optionIndex, distance, advance, after, isGoal, entry.state, nextFirst)
            ) {
              if (isGoal) takeGoal(state, nextOd, nextActions, after);
            }
          }
        }
      }
    }

    if (bestState < 0 || bestOd === INF) return null;

    const path: SceneMovementAction[] = [];
    let state = bestState;
    while (previous[state] !== -1) {
      const optionIndex = previousOption[state];
      const option = options[optionIndex];
      if (option === undefined) return null;
      path.push({
        option,
        advance: previousAdvance[state],
        distance: previousDistance[state],
        facing: previousFacing[state],
      });
      state = previous[state];
    }
    path.reverse();
    if (path.length === 0 || state !== startState) return null;

    return this.buildPlan(request, runs, runAt, total, path, facingAngles, limit, initialTurnOd);
  }

  /** Собирает шаги плана из найденного пути. */
  private buildPlan(
    request: SceneMovementPlanRequest,
    runs: readonly SceneMovementRun[],
    runAt: Int32Array,
    total: number,
    path: readonly SceneMovementAction[],
    facingAngles: readonly number[],
    limit: number,
    initialTurnOd: number,
  ): SceneMovementPlan | null {
    const steps: SceneMovementPlanStep[] = [];
    let pose: SceneMovementPose = { ...request.pose };
    let position = 0;
    let turn = 0;
    let turnOd = initialTurnOd;
    let cumulativeOd = 0;

    for (const action of path) {
      if (turnOd + action.option.odCost > limit) {
        if (steps.length > 0) steps[steps.length - 1].boundary = 'turn-end';
        turn += 1;
        turnOd = 0;
      }
      turnOd += action.option.odCost;
      cumulativeOd += action.option.odCost;

      const from = { ...pose };
      let to: SceneMovementPose;
      let distanceUnits = 0;
      if (action.option.kind === 'movement') {
        position += action.advance;
        const point = this.pointAt(runs, runAt, total, position);
        distanceUnits = Math.round(Math.hypot(point[0] - from.x, point[1] - from.y));
        if (distanceUnits < action.option.minUnits || distanceUnits > action.option.maxUnits) return null;
        to = {
          boardId: pose.boardId,
          x: point[0],
          y: point[1],
          surfaceLevel: pose.surfaceLevel,
          facing: facingAngles[action.facing],
        };
      } else {
        to = { ...pose, facing: facingAngles[action.facing] };
      }

      steps.push({
        index: steps.length,
        ruleCode: action.option.capability.ruleCode,
        name: action.option.capability.name,
        kind: action.option.capability.kind,
        processRuleCode: action.option.capability.processRuleCode,
        processStepCode: action.option.capability.processStepCode,
        processStart: action.option.capability.processStart,
        processRepeatable: action.option.capability.processRepeatable,
        odCost: action.option.odCost,
        distanceUnits,
        from,
        to,
        facingAfter: to.facing,
        cumulativeOd,
        turn,
        boundary: 'none',
      });
      pose = to;
    }

    if (position !== total) return null;

    return {
      route: request.route,
      pieceId: request.piece.id,
      steps,
      totalDistance: steps.reduce((sum, step) => sum + step.distanceUnits, 0),
      totalOd: cumulativeOd,
      turns: Math.max(...steps.map((step) => step.turn)) + 1,
      currentOd: request.actionPoints.current,
      odLimit: limit,
    };
  }

  /** Возможности движения и поворота из каталога. */
  private options(
    request: SceneMovementPlanRequest,
    disabled: ReadonlySet<string>,
    resolution: number,
  ): SceneMovementOption[] {
    const result: SceneMovementOption[] = [];
    for (const capability of request.capabilities) {
      if (disabled.has(capability.key)) continue;
      if (capability.turnDegrees !== null) {
        if (capability.disabled) continue;
        result.push({
          kind: 'turn',
          capability,
          odCost: Math.max(0, capability.odCost),
          minUnits: 0,
          maxUnits: 0,
          directions: [],
          freeTurnDegrees: 0,
          turnDegrees: capability.turnDegrees,
          requiresPreviousSpeed: capability.requiresPreviousSpeed,
        });
        continue;
      }

      const minUnits = Math.max(1, this.units.fromIpari(capability.minDistance, resolution));
      const maxUnits = this.units.fromIpari(capability.maxDistance, resolution);
      if (maxUnits < 1) continue;
      if (capability.kind === 'process-step' && capability.processStart === false) continue;
      if (capability.disabled && !capability.requiresPreviousSpeed) continue;
      result.push({
        kind: 'movement',
        capability,
        odCost: Math.max(0, capability.odCost),
        minUnits,
        maxUnits,
        directions: capability.directions,
        freeTurnDegrees: capability.freeTurnDegrees,
        turnDegrees: null,
        requiresPreviousSpeed: capability.requiresPreviousSpeed,
      });
    }

    return result;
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
        runs.push({
          dx: end[0] - start[0],
          dy: end[1] - start[1],
          units,
          start,
          end,
          heading: this.angle(end[0] - start[0], end[1] - start[1]),
          startUnit: 0,
        });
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

  /** Для каждой позиции маршрута — индекс её прямого участка. */
  private runPositions(runs: readonly SceneMovementRun[], total: number): Int32Array {
    const result = new Int32Array(Math.max(1, total));
    let runIndex = 0;
    for (let position = 0; position < total; position += 1) {
      while (runIndex < runs.length - 1 && position >= runs[runIndex].startUnit + runs[runIndex].units) {
        runIndex += 1;
      }
      result[position] = runIndex;
    }

    return result;
  }

  /** Точка маршрута по целой позиции. */
  private pointAt(runs: readonly SceneMovementRun[], runAt: Int32Array, total: number, position: number): ScenePoint {
    if (position >= total) return runs[runs.length - 1].end;
    const run = runs[runAt[position]];
    const offset = position - run.startUnit;
    if (offset <= 0) return run.start;
    if (offset >= run.units) return run.end;

    return [
      Math.round(run.start[0] + (run.dx / run.units) * offset),
      Math.round(run.start[1] + (run.dy / run.units) * offset),
    ];
  }

  /** Углы взгляда, между которыми выбирает поиск. */
  private facingAngles(initial: number, runs: readonly SceneMovementRun[]): number[] {
    const angles = new Set<number>([this.roundAngle(initial)]);
    for (const run of runs) angles.add(this.roundAngle(run.heading));

    return [...angles].sort((left, right) => left - right);
  }

  /** Индексы взгляда в пределах бесплатного поворота. */
  private facingsWithin(facing: number, angles: readonly number[], maxDegrees: number): number[] {
    const current = angles[facing];
    const result: number[] = [];
    for (let index = 0; index < angles.length; index += 1) {
      if (this.angleDelta(current, angles[index]) <= maxDegrees + 1e-9) result.push(index);
    }

    return result.length > 0 ? result : [facing];
  }

  /** Скорость после движения в шагах за ОД. */
  private speedAfter(distance: number, stepUnits: number, odCost: number): number {
    if (odCost <= 0 || stepUnits <= 0) return 0;

    return Math.floor(distance / stepUnits / odCost);
  }

  /** Текущая скорость позволяет спринт. */
  private canSprint(speed: CurrentSpeed): boolean {
    return speed.horizontal.direction === 'front' && speed.horizontal.stepsPerActionPoint >= 2;
  }

  /** Почему план не построен. */
  private failureReason(
    runs: readonly SceneMovementRun[],
    movementOptions: readonly SceneMovementOption[],
    turnOptions: readonly SceneMovementOption[],
    request: SceneMovementPlanRequest,
  ): SceneMovementPlanFailure {
    if (movementOptions.length === 0) return 'no_movement';
    const facing = this.roundAngle(request.pose.facing);
    const firstSector = this.sector(this.angleDelta(facing, runs[0].heading));
    const canStart = movementOptions.some((option) => option.directions.includes(firstSector));
    const maxFree = Math.max(0, ...movementOptions.map((option) => option.freeTurnDegrees));
    const sharp = runs.some(
      (run, index) => index > 0 && this.angleDelta(runs[index - 1].heading, run.heading) > maxFree,
    );
    if (!canStart || sharp) return turnOptions.length === 0 ? 'no_turn' : 'direction_blocked';

    return 'not_enough_od';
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

  /** Целый угол для решётки взглядов. */
  private roundAngle(facing: number): number {
    return Math.round(this.normalize(facing)) % 360;
  }

  /** Отказ с причиной. */
  private fail(reason: SceneMovementPlanFailure): SceneMovementPlanResult {
    return { plan: null, reason };
  }
}

/** Двоичная очередь состояний по ОД и числу действий. */
class SceneMovementStateHeap {
  private readonly items: SceneMovementHeapEntry[] = [];

  get size(): number {
    return this.items.length;
  }

  push(entry: SceneMovementHeapEntry): void {
    this.items.push(entry);
    let index = this.items.length - 1;
    while (index > 0) {
      const parent = Math.floor((index - 1) / 2);
      if (!this.less(this.items[index], this.items[parent])) break;
      [this.items[index], this.items[parent]] = [this.items[parent], this.items[index]];
      index = parent;
    }
  }

  pop(): SceneMovementHeapEntry | null {
    const first = this.items[0];
    if (first === undefined) return null;
    const last = this.items.pop();
    if (this.items.length > 0 && last !== undefined) {
      this.items[0] = last;
      let index = 0;
      while (true) {
        const left = index * 2 + 1;
        const right = left + 1;
        let smallest = index;
        if (left < this.items.length && this.less(this.items[left], this.items[smallest])) smallest = left;
        if (right < this.items.length && this.less(this.items[right], this.items[smallest])) smallest = right;
        if (smallest === index) break;
        [this.items[index], this.items[smallest]] = [this.items[smallest], this.items[index]];
        index = smallest;
      }
    }

    return first;
  }

  private less(left: SceneMovementHeapEntry, right: SceneMovementHeapEntry): boolean {
    if (left.od !== right.od) return left.od < right.od;

    return left.actions < right.actions;
  }
}
