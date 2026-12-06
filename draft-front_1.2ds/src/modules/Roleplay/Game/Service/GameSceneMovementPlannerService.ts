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
import { SceneUnits, sceneSlopeElevation } from '@/modules/Roleplay/Scene/init';

/** Прямой участок маршрута: соседние точки одной линии склеены. */
interface SceneMovementRun {
  dx: number;
  dy: number;
  /** Длина участка в целых единицах сцены. */
  units: number;
  start: ScenePoint;
  end: ScenePoint;
  /** Поле, в координатах которого задан участок. */
  boardId: number;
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
  /** Предельный перепад высоты для этой карточки, единицы сцены. */
  maxStepUnits: number;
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

/** Достигнутое состояние поиска. */
interface SceneMovementStateNode {
  od: number;
  actions: number;
  /** Дистанция первого действия: при равной цене выгоднее начать дальше. */
  first: number;
  previous: number;
  option: number;
  advance: number;
  distance: number;
  facing: number;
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

  /** Ответы `standable` на один план: поиск многократно проверяет одни и те же точки. */
  private standableCache: Map<string, boolean> | null = null;

  plan(request: SceneMovementPlanRequest): SceneMovementPlanResult {
    const previous = this.standableCache;
    this.standableCache = new Map();
    try {
      return this.planRoute(request);
    } finally {
      this.standableCache = previous;
    }
  }

  private planRoute(request: SceneMovementPlanRequest): SceneMovementPlanResult {
    const resolution = Math.max(1, request.resolution);
    const stepUnits = Math.max(1, this.units.fromIpari(request.movementStep, resolution));
    const disabled = new Set(request.disabledCapabilities ?? []);
    const options = this.options(request, disabled, resolution);
    const movementOptions = options.filter((option) => option.kind === 'movement');
    const turnOptions = options.filter((option) => option.kind === 'turn');
    if (movementOptions.length === 0) return this.fail('no_movement');
    // Маршрут строится под самую смелую карточку: конкретный шаг потом
    // проверяется по её собственному пределу перепада.
    const maxStep = Math.max(1, ...movementOptions.map((option) => option.maxStepUnits));
    const segments = this.segments(request, maxStep);
    if (segments === null) return this.fail('transition');
    const geometry = this.routeGeometry(segments);
    const runs = this.runs(geometry.points, geometry.boards);
    if (runs.length === 0) return this.fail('no_route');

    let cursor = 0;
    for (const run of runs) {
      run.startUnit = cursor;
      cursor += run.units;
    }
    const total = cursor;
    if (total <= 0) return this.fail('no_route');
    const limit = Math.max(0, request.actionPoints.limit);
    // За один ход можно пройти не больше расстояния всех действий хода. Если
    // даже эта оценка снизу не укладывается в лимит ОД, полный перебор
    // состояний не нужен: ответ «не хватает ОД» уже известен.
    if (!request.actionPoints.refill) {
      const perOd = Math.max(
        ...movementOptions.map((option) =>
          option.odCost > 0 ? option.maxUnits / option.odCost : Number.POSITIVE_INFINITY,
        ),
      );
      if (Number.isFinite(perOd) && perOd > 0 && Math.ceil(total / perOd) > limit) {
        return this.fail('not_enough_od');
      }
    }
    const levelAt = this.levelPositions(geometry.breakpoints, total);
    const elevationAt = this.elevationPositions(geometry.breakpoints, total);
    const lowEdges = geometry.lowEdges;
    const runAt = this.runPositions(runs, total);
    const landings = this.landings(request, geometry.breakpoints, runs, runAt, levelAt, total);

    const initialTurnOd = Math.max(0, Math.min(limit, limit - request.actionPoints.current));
    const initialCanSprint = this.canSprint(request.currentSpeed);
    const desiredAngle = request.desiredFacing == null ? null : this.roundAngle(request.desiredFacing);
    const facingAngles = this.facingAngles(request.pose.facing, runs, desiredAngle);
    const startFacing = facingAngles.indexOf(this.roundAngle(request.pose.facing));
    if (startFacing < 0) return this.fail('no_route');
    const desiredFacing = desiredAngle === null ? -1 : facingAngles.indexOf(desiredAngle);
    if (desiredAngle !== null && desiredFacing < 0) return this.fail('no_route');

    const plan = this.search(
      request,
      runs,
      total,
      options,
      facingAngles,
      startFacing,
      desiredFacing,
      stepUnits,
      limit,
      initialTurnOd,
      initialCanSprint,
      levelAt,
      elevationAt,
      lowEdges,
      runAt,
      landings,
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
    desiredFacing: number,
    stepUnits: number,
    limit: number,
    initialTurnOd: number,
    initialCanSprint: boolean,
    levelAt: Int32Array,
    elevationAt: Float64Array,
    lowEdges: ReadonlySet<number>,
    runAt: Int32Array,
    landings: { descents: ReadonlyMap<number, number>; ascents: ReadonlyMap<number, number> },
  ): SceneMovementPlan | null {
    const facingCount = facingAngles.length;
    const turnSlots = limit + 1;
    // Длина прямого участка на единицу маршрута: позволяет оценить максимальный
    // ход без перебора всех длин. У обычных участков коэффициент близок к 1.
    const factors = runs.map((run) => (run.units > 0 ? Math.hypot(run.dx, run.dy) / run.units : 1));
    // Бесплатные взгляды после карточки не зависят от позиции — считаем один раз.
    const freeFacings = options.map((option) =>
      facingAngles.map((_, facing) =>
        this.facingsWithin(
          facing,
          facingAngles,
          option.kind === 'turn' ? (option.turnDegrees ?? 0) : option.freeTurnDegrees,
        ),
      ),
    );
    // Достижимых состояний после отсечения длин немного: разреженное хранилище
    // дешевле массивов на весь маршрут и не разрастается на длинных путях.
    const nodes = new Map<number, SceneMovementStateNode>();
    const done = new Set<number>();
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
      const known = nodes.get(state);
      const knownOd = known?.od ?? INF;
      const knownActions = known?.actions ?? INF;
      const knownFirst = known?.first ?? -1;
      const knownDistance = known?.distance ?? 0;
      const betterCost = nextOd < knownOd || (nextOd === knownOd && nextActions < knownActions);
      const betterPrefix =
        !betterCost &&
        nextOd === knownOd &&
        nextActions === knownActions &&
        (nextFirst > knownFirst || (nextFirst === knownFirst && distance < knownDistance));
      if (!betterCost && !betterPrefix) return false;

      const node = known ?? {
        od: nextOd,
        actions: nextActions,
        first: nextFirst,
        previous: fromState,
        option: optionIndex,
        advance,
        distance,
        facing,
      };
      if (betterCost) {
        node.od = nextOd;
        node.actions = nextActions;
      }
      node.first = nextFirst;
      node.previous = fromState;
      node.option = optionIndex;
      node.advance = advance;
      node.distance = distance;
      node.facing = facing;
      nodes.set(state, node);
      if (betterCost && !isGoal) heap.push({ state, od: nextOd, actions: nextActions });

      return true;
    };

    const startState = index(0, startFacing, initialCanSprint, initialTurnOd);
    nodes.set(startState, {
      od: 0,
      actions: 0,
      first: -1,
      previous: -1,
      option: -1,
      advance: 0,
      distance: 0,
      facing: startFacing,
    });
    heap.push({ state: startState, od: 0, actions: 0 });

    let bestOd = INF;
    let bestActions = INF;
    let bestFirst = -1;
    let bestDistance = INF;
    let bestDelta = INF;
    let bestState = -1;
    const finalHeading = runs[runs.length - 1].heading;

    const takeGoal = (state: number, nextOd: number, nextActions: number, after: number): void => {
      const node = nodes.get(state);
      if (node === undefined) return;
      const first = node.first;
      const distance = node.distance;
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
      if (done.has(entry.state)) continue;
      const entryNode = nodes.get(entry.state);
      if (entryNode === undefined || entry.od !== entryNode.od || entry.actions !== entryNode.actions) continue;
      done.add(entry.state);

      const turnOd = entry.state % turnSlots;
      const withoutTurn = (entry.state - turnOd) / turnSlots;
      const canSprint = withoutTurn % 2 === 1;
      const withoutSpeed = (withoutTurn - (canSprint ? 1 : 0)) / 2;
      const facing = withoutSpeed % facingCount;
      const position = (withoutSpeed - facing) / facingCount;
      const atGoal = position >= total;
      if (atGoal && desiredFacing < 0) continue;

      const runAtPosition = atGoal ? -1 : runAt[position];
      const run = atGoal ? null : runs[runAtPosition];
      if (!atGoal && run === undefined) continue;
      const remaining = run === null || run === undefined ? 0 : run.startUnit + run.units - position;
      const sector =
        run === null || run === undefined ? 'front' : this.sector(this.angleDelta(facingAngles[facing], run.heading));
      const prefixFirst = entryNode.first >= 0 ? entryNode.first : 0;
      const fromPoint = run === null || run === undefined ? null : this.pointAt(runs, runAt, total, position);
      const distanceAt = (advance: number): number => {
        if (run === null || run === undefined || fromPoint === null) return advance;
        const nextPosition = position + advance;
        // Шаг заканчивается стыком полей: координаты новой точки лежат в
        // других осях, поэтому длину берём из пройденных единиц старого поля.
        if (this.boardAt(runs, runAt, total, nextPosition) !== run.boardId) return advance;

        const point = this.pointAt(runs, runAt, total, nextPosition);

        return Math.round(Math.hypot(point[0] - fromPoint[0], point[1] - fromPoint[1]));
      };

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
          for (const after of freeFacings[optionIndex][facing]) {
            if (after === facing) continue;
            const state = index(position, after, false, nextTurnOd);
            const isGoal = atGoal && (desiredFacing < 0 || after === desiredFacing);
            if (relax(state, nextOd, nextActions, optionIndex, 0, 0, after, isGoal, entry.state, prefixFirst)) {
              if (isGoal) takeGoal(state, nextOd, nextActions, after);
            }
          }
          continue;
        }

        if (atGoal || run === null || run === undefined) continue;
        if (!option.directions.includes(sector)) continue;
        if (remaining < option.minUnits) continue;

        // Дальше по тому же участку с тем же взглядом всегда не хуже: цена
        // действия та же, а маршрута остаётся меньше. Поэтому перебираем не все
        // длины, а максимальный ход и поправки на конец маршрута.
        const factor = Math.max(0.5, factors[runAtPosition]);
        const estimate = Math.floor((option.maxUnits + 2) / factor);
        let maxAdvance = Math.min(remaining, Math.max(option.minUnits, estimate));
        while (maxAdvance >= option.minUnits && distanceAt(maxAdvance) > option.maxUnits) {
          maxAdvance -= 1;
        }
        if (maxAdvance < option.minUnits) continue;

        const advances = new Set<number>([maxAdvance]);
        // Шаг, который меняет уровень, не должен перепрыгнуть предел высоты
        // самой карточки между началом и концом. Если максимальный ход упирается
        // в марш слишком высоко, пробуем ближайший ход, который ещё проходит:
        // это либо точка чуть ниже кромки, либо место, где подъём достиг предела.
        // Предел шага — это перепад высот, а не смена номера уровня. Уровень
        // на кромке мебели может остаться прежним, но высота меняется; раньше
        // такой шаг проходил любой карточкой, в том числе бегом.
        const levelJumpTooHigh = (advance: number): boolean => {
          const nextPosition = position + advance;
          const nextBoard = this.boardAt(runs, runAt, total, nextPosition);
          if (nextBoard !== run.boardId) return false;
          const delta = Math.abs(elevationAt[nextPosition] - elevationAt[position]);
          if (delta === 0) return false;
          // Спуск с марша ровно у его нижней кромки — это продолжение ходьбы,
          // а не перепад высоты: шаг вниз с кромки не должен стоить отдельного
          // действия. Отход в сторону с высокого марша сюда не попадает.
          const lowExit = elevationAt[nextPosition] < elevationAt[position] && lowEdges.has(nextPosition);

          return delta > option.maxStepUnits && !lowExit;
        };
        if (levelJumpTooHigh(maxAdvance)) {
          let allowed = maxAdvance - 1;
          while (allowed >= option.minUnits && levelJumpTooHigh(allowed)) allowed -= 1;
          if (allowed >= option.minUnits) advances.add(allowed);
        }
        const rest = total - position;
        if (rest <= remaining) advances.add(rest);
        // Остаток разбивается на несколько действий: оставляем минимум на все,
        // кроме текущего. Это спасает случаи, когда максимум оставляет огрызок
        // короче минимума (спринт 300 = 172 + 128).
        const needed = Math.max(1, Math.ceil(rest / option.maxUnits));
        const adjustment = rest - (needed - 1) * option.minUnits;
        if (adjustment >= option.minUnits) advances.add(adjustment);
        // Узкая вилка (максимум меньше двух минимумов) даёт разрывы в суммах:
        // здесь перебор длин дешевле, чем риск потерять допустимый план.
        if (option.maxUnits < 2 * option.minUnits) {
          for (let advance = option.minUnits; advance <= maxAdvance; advance += 1) advances.add(advance);
        }
        // Спуск с мебели: конец шага на её кромке сервер считает пересечением
        // с предметом. Пробуем разделить путь по кромке и дойти до первой
        // безопасной точки уже на нижнем уровне. Перед подъёмом шаг, наоборот,
        // должен кончиться там, где круг тела ещё не задевает предмет.
        for (const [transition, landing] of landings.descents) {
          if (transition <= position || transition > total) continue;
          const split = transition - position;
          if (split >= option.minUnits && split <= option.maxUnits) advances.add(split);
          const toLanding = landing - position;
          if (toLanding >= option.minUnits && toLanding <= option.maxUnits) advances.add(toLanding);
        }
        for (const [transition, before] of landings.ascents) {
          if (transition <= position || transition > total) continue;
          const split = transition - position;
          if (split >= option.minUnits && split <= option.maxUnits) advances.add(split);
          const toBefore = before - position;
          if (toBefore >= option.minUnits && toBefore <= option.maxUnits) advances.add(toBefore);
        }

        for (const advance of advances) {
          if (advance < option.minUnits || advance > remaining) continue;
          const distance = distanceAt(advance);
          if (distance < option.minUnits || distance > option.maxUnits) continue;
          const nextPosition = position + advance;
          if (levelJumpTooHigh(advance)) continue;
          if (!this.canStand(request, runs, runAt, total, levelAt, nextPosition)) continue;
          const nextCanSprint = sector === 'front' && this.speedAfter(distance, stepUnits, option.odCost) >= 2;
          const nextFirst = entry.state === startState ? distance : prefixFirst;
          for (const after of freeFacings[optionIndex][facing]) {
            const reachedGoal = nextPosition === total && (desiredFacing < 0 || after === desiredFacing);
            const state = index(nextPosition, after, nextCanSprint, nextTurnOd);
            if (
              relax(
                state,
                nextOd,
                nextActions,
                optionIndex,
                distance,
                advance,
                after,
                reachedGoal,
                entry.state,
                nextFirst,
              )
            ) {
              if (reachedGoal) takeGoal(state, nextOd, nextActions, after);
            }
          }
        }
      }
    }

    if (bestState < 0 || bestOd === INF) return null;

    const path: SceneMovementAction[] = [];
    let state = bestState;
    let node = nodes.get(state);
    while (node !== undefined && node.previous !== -1) {
      const option = options[node.option];
      if (option === undefined) return null;
      path.push({
        option,
        advance: node.advance,
        distance: node.distance,
        facing: node.facing,
      });
      state = node.previous;
      node = nodes.get(state);
    }
    path.reverse();
    if (path.length === 0 || state !== startState) return null;

    return this.buildPlan(request, runs, runAt, levelAt, total, path, facingAngles, limit, initialTurnOd);
  }

  /** Собирает шаги плана из найденного пути. */
  private buildPlan(
    request: SceneMovementPlanRequest,
    runs: readonly SceneMovementRun[],
    runAt: Int32Array,
    levelAt: Int32Array,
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
        distanceUnits = action.distance;
        if (distanceUnits < action.option.minUnits || distanceUnits > action.option.maxUnits) return null;
        to = {
          boardId: this.boardAt(runs, runAt, total, position),
          x: point[0],
          y: point[1],
          surfaceLevel: levelAt[Math.min(position, total)],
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
          maxStepUnits: 0,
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
        maxStepUnits: Math.max(1, this.units.fromIpari(capability.maxStep, resolution)),
        directions: capability.directions,
        freeTurnDegrees: capability.freeTurnDegrees,
        turnDegrees: null,
        requiresPreviousSpeed: capability.requiresPreviousSpeed,
      });
    }

    return result;
  }

  /** Участки маршрута: уровни и переходы между полями. */
  private segments(request: SceneMovementPlanRequest, maxStep: number): SceneNavSegment[] | null {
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
    // Стартовый участок обязан совпасть с фигурой. Смена поля допустима
    // только через парную площадку: маршрут по полям строит `SceneRouteService`,
    // а планировщик лишь раскладывает его на действия. Смена уровня внутри
    // поля — только шагом: перепад не больше предела самой смелой карточки
    // (`maxStep`). Метка навмеша (`walk`, `climb`) грубее личного роста,
    // поэтому решает высота, а не тип звена.
    if (first.boardId !== request.pose.boardId || first.level !== request.pose.surfaceLevel) return null;
    for (const segment of segments) {
      if (segment.transition !== null && Math.abs(segment.transition.delta) > maxStep) return null;
    }

    return segments;
  }

  /**
   * Полилиния маршрута, поля и границы уровней.
   *
   * Точки склеиваются, но граница уровня и смена поля запоминаются отдельно:
   * смена уровня не разрывает действие, а стык полей — одна точка мира с
   * нулевой длиной. Координаты стыка разные: каждое поле живёт в своих осях.
   */
  private routeGeometry(segments: readonly SceneNavSegment[]): {
    points: ScenePoint[];
    boards: number[];
    breakpoints: { position: number; level: number; boardId: number; elevation: number; slope: boolean }[];
    lowEdges: Set<number>;
  } {
    const points: ScenePoint[] = [];
    const boards: number[] = [];
    const breakpoints: {
      position: number;
      level: number;
      boardId: number;
      elevation: number;
      slope: boolean;
    }[] = [];
    const lowEdges = new Set<number>();
    let distance = 0;
    let boardId = segments[0]?.boardId ?? 0;
    for (const segment of segments) {
      const first = segment.points[0];
      if (first === undefined) continue;

      const last = points[points.length - 1];
      if (last === undefined) {
        points.push(first);
        boards.push(segment.boardId);
      } else if (segment.boardId !== boardId) {
        // Стык полей: точка нового поля встаёт сразу за точкой старого, но
        // длина между ними нулевая — это одна точка мира.
        points.push(first);
        boards.push(segment.boardId);
      } else {
        const gap = Math.hypot(first[0] - last[0], first[1] - last[1]);
        if (gap > 1e-6) {
          points.push(first);
          boards.push(segment.boardId);
          distance += gap;
        }
      }
      boardId = segment.boardId;
      breakpoints.push({
        position: Math.round(distance),
        level: segment.level,
        boardId: segment.boardId,
        elevation: this.segmentElevation(segment, first),
        // Высота меняется постепенно только на марше. Перепад уровня —
        // ступенька: до неё действует высота прошлого участка.
        slope: segment.slope !== null && segment.slope !== undefined,
      });
      this.markLowEdge(segment, first, Math.round(distance), lowEdges);

      for (let index = 1; index < segment.points.length; index += 1) {
        const point = segment.points[index];
        const previous = points[points.length - 1];
        const gap = Math.hypot(point[0] - previous[0], point[1] - previous[1]);
        if (gap <= 1e-6) continue;
        points.push(point);
        boards.push(segment.boardId);
        distance += gap;
      }
      this.markLowEdge(segment, segment.points[segment.points.length - 1], Math.round(distance), lowEdges);
    }

    // Конец полилинии: без него высота на последнем отрезке не с чем
    // интерполировать.
    const finalSegment = segments[segments.length - 1];
    const finalPoint = finalSegment?.points[finalSegment.points.length - 1];
    if (finalSegment !== undefined && finalPoint !== undefined) {
      breakpoints.push({
        position: Math.round(distance),
        level: finalSegment.level,
        boardId: finalSegment.boardId,
        elevation: this.segmentElevation(finalSegment, finalPoint),
        slope: false,
      });
    }

    return { points, boards, breakpoints, lowEdges };
  }

  /** Помечает позицию у нижней кромки марша: с неё шаг вниз не считается перепадом. */
  private markLowEdge(segment: SceneNavSegment, point: ScenePoint, position: number, lowEdges: Set<number>): void {
    if (segment.slope === null || segment.slope === undefined) return;
    if (Math.abs(this.segmentElevation(segment, point) - segment.slope.low) > 0.5) return;

    lowEdges.add(position);
  }

  /** Высота сегмента в точке: у марша — по наклону, у ровной поверхности — его отметка. */
  private segmentElevation(segment: SceneNavSegment, point: ScenePoint): number {
    return segment.slope === null || segment.slope === undefined
      ? segment.elevation
      : sceneSlopeElevation(segment.slope, point);
  }

  /**
   * Высота поверхности на каждой целой позиции маршрута.
   *
   * На ровном участке высота постоянна до его конца: перепад уровня — это
   * ступенька в точке перехода, а не наклон на всю длину предыдущего участка.
   * Интерполяция нужна только на марше (`slope`), иначе последний юнит
   * подъёма получает почти нулевой перепад и проходит любой карточкой.
   */
  private elevationPositions(
    breakpoints: readonly { position: number; elevation: number; slope: boolean }[],
    total: number,
  ): Float64Array {
    const result = new Float64Array(Math.max(1, total + 1));
    if (breakpoints.length === 0) return result;

    let from = { position: 0, elevation: breakpoints[0].elevation, slope: breakpoints[0].slope };
    let next = 0;
    for (let position = 0; position <= total; position += 1) {
      while (next < breakpoints.length && breakpoints[next].position <= position) {
        const breakpoint = breakpoints[next];
        from = { position: breakpoint.position, elevation: breakpoint.elevation, slope: breakpoint.slope };
        next += 1;
      }

      const to = breakpoints[next];
      if (to === undefined || to.position === from.position || !from.slope) {
        result[position] = from.elevation;
        continue;
      }

      const share = (position - from.position) / (to.position - from.position);
      result[position] = from.elevation + (to.elevation - from.elevation) * share;
    }

    // Спуск с мебели: на самой кромке высота ещё верхняя, иначе шаг,
    // кончающийся ровно там, не увидел бы перепад и его карточка не проверила
    // бы предел шага. Нижняя высота начинается следующим юнитом.
    for (let index = 1; index < breakpoints.length; index += 1) {
      const breakpoint = breakpoints[index];
      const previous = breakpoints[index - 1];
      if (previous.slope || breakpoint.slope) continue;
      const position = Math.min(Math.max(0, breakpoint.position), total);
      if (position <= 0 || breakpoint.elevation >= previous.elevation) continue;
      result[position] = Math.max(result[position], result[position - 1]);
    }

    return result;
  }

  /**
   * Уровень поверхности на каждой целой позиции маршрута.
   *
   * На самой кромке мебели или настила фигура ещё стоит на верхней
   * поверхности: спуск начинается следующим юнитом. Иначе шаг, кончающийся
   * ровно на кромке, объявлял бы нижний уровень и сервер видел бы тело,
   * пересекающее предмет.
   */
  private levelPositions(
    breakpoints: readonly { position: number; level: number; slope: boolean }[],
    total: number,
  ): Int32Array {
    const result = new Int32Array(Math.max(1, total + 1));
    if (breakpoints.length === 0) return result;

    let level = breakpoints[0].level;
    let fillFrom = 0;
    for (let index = 0; index < breakpoints.length; index += 1) {
      const breakpoint = breakpoints[index];
      const position = Math.min(Math.max(0, breakpoint.position), total);
      for (let fill = fillFrom; fill < position; fill += 1) result[fill] = level;
      const stepFromSurface = index > 0 && !breakpoints[index - 1].slope && !breakpoint.slope;
      result[position] = stepFromSurface ? Math.max(level, breakpoint.level) : breakpoint.level;
      fillFrom = Math.max(fillFrom, position + 1);
      level = breakpoint.level;
    }
    for (let fill = fillFrom; fill <= total; fill += 1) result[fill] = level;

    return result;
  }

  /**
   * Точки, до которых спуск с мебели безопасен.
   *
   * Кромка предмета — середина портала между уровнями, а круг тела на нижнем
   * уровне ещё задевает сам предмет. Планировщик ищет первую точку после
   * кромки, где фигура уже может стоять.
   */
  private landings(
    request: SceneMovementPlanRequest,
    breakpoints: readonly { position: number; level: number; elevation: number; slope: boolean }[],
    runs: readonly SceneMovementRun[],
    runAt: Int32Array,
    levelAt: Int32Array,
    total: number,
  ): { descents: Map<number, number>; ascents: Map<number, number> } {
    const descents = new Map<number, number>();
    const ascents = new Map<number, number>();
    if (request.standable === undefined) return { descents, ascents };
    const scan = Math.max(2, Math.round(Math.max(1, request.piece.radius) * 3));
    const canStandAt = (position: number): boolean =>
      this.standableAt(
        request,
        this.boardAt(runs, runAt, total, position),
        this.pointAt(runs, runAt, total, position),
        levelAt[position],
      );

    for (let index = 1; index < breakpoints.length; index += 1) {
      const breakpoint = breakpoints[index];
      const previous = breakpoints[index - 1];
      if (previous.slope || breakpoint.slope) continue;
      const transition = Math.min(Math.max(0, breakpoint.position), total);
      if (breakpoint.elevation < previous.elevation) {
        if (descents.has(transition)) continue;
        const limit = Math.min(total, transition + scan);
        for (let position = transition + 1; position <= limit; position += 1) {
          if (canStandAt(position)) {
            descents.set(transition, position);
            break;
          }
        }
        continue;
      }

      if (breakpoint.elevation <= previous.elevation || ascents.has(transition)) continue;
      // Подъём: шаг перед кромкой должен кончиться там, где фигура ещё
      // помещается на нижнем уровне, не задевая предмет.
      const limit = Math.max(0, transition - scan);
      for (let position = transition - 1; position >= limit; position -= 1) {
        if (canStandAt(position)) {
          ascents.set(transition, position);
          break;
        }
      }
    }

    return { descents, ascents };
  }

  /** Может ли фигура закончить шаг в этой позиции. */
  private canStand(
    request: SceneMovementPlanRequest,
    runs: readonly SceneMovementRun[],
    runAt: Int32Array,
    total: number,
    levelAt: Int32Array,
    position: number,
  ): boolean {
    const boardId = this.boardAt(runs, runAt, total, position);

    return this.standableAt(request, boardId, this.pointAt(runs, runAt, total, position), levelAt[position]);
  }

  /**
   * Ответ проверки точки с кэшем на план.
   *
   * `standable` в игре — полная проверка размещения по всем элементам поля, и
   * поиск зовёт её для каждой пары «состояние × вариант шага». Такие пары
   * многократно повторяют одну и ту же точку, поэтому кэш убирает основную
   * часть цены лестниц и длинных маршрутов. Геометрия и фигуры внутри одного
   * плана не меняются, так что ответ стабилен.
   */
  private standableAt(
    request: SceneMovementPlanRequest,
    boardId: number,
    point: ScenePoint,
    surfaceLevel: number,
  ): boolean {
    const check = request.standable;
    if (check === undefined) return true;
    const cache = this.standableCache;
    if (cache === null) return check(boardId, point, surfaceLevel);

    const key = `${boardId}:${surfaceLevel}:${point[0]}:${point[1]}`;
    const known = cache.get(key);
    if (known !== undefined) return known;
    const value = check(boardId, point, surfaceLevel);
    cache.set(key, value);

    return value;
  }

  /**
   * Прямые участки: навигационная полилиния склеивается по направлению.
   *
   * Длины считаются по накопленному расстоянию и округляются на границах
   * участков, поэтому сумма целых длин совпадает с длиной маршрута без
   * накопления ошибки.
   */
  private runs(points: readonly ScenePoint[], boards: readonly number[]): SceneMovementRun[] {
    if (points.length < 2) return [];

    const cumulative: number[] = [0];
    for (let index = 1; index < points.length; index += 1) {
      const previous = points[index - 1];
      const point = points[index];
      // Стык полей — одна точка мира: координаты разные, длина нулевая.
      const gap = boards[index] === boards[index - 1] ? Math.hypot(point[0] - previous[0], point[1] - previous[1]) : 0;
      cumulative.push(cumulative[index - 1] + gap);
    }

    const runs: SceneMovementRun[] = [];
    let startIndex = 0;
    for (let index = 1; index < points.length; index += 1) {
      const last = index === points.length - 1;
      const boardId = boards[startIndex];
      // Стык полей рвёт участок даже у коллинеарных в своих осях точек:
      // координаты соседних полей несравнимы.
      if (
        !last &&
        boards[index] === boardId &&
        boards[index + 1] === boardId &&
        this.collinear(points[startIndex], points[index], points[index + 1])
      ) {
        continue;
      }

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
          boardId,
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

  /**
   * Поле маршрута по целой позиции.
   *
   * Стык полей имеет нулевую длину: позиция стыка уже принадлежит новому
   * полю, поэтому шаг, кончающийся на площадке, объявляет новое поле.
   */
  private boardAt(runs: readonly SceneMovementRun[], runAt: Int32Array, total: number, position: number): number {
    if (position >= total) return runs[runs.length - 1].boardId;

    return runs[runAt[position]].boardId;
  }

  /** Углы взгляда, между которыми выбирает поиск. */
  private facingAngles(initial: number, runs: readonly SceneMovementRun[], desired: number | null = null): number[] {
    const angles = new Set<number>([this.roundAngle(initial)]);
    if (desired !== null) angles.add(this.roundAngle(desired));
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

    if (request.desiredFacing != null && turnOptions.length === 0) {
      const desired = this.roundAngle(request.desiredFacing);
      if (this.angleDelta(runs[runs.length - 1].heading, desired) > maxFree) return 'no_turn';
    }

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
