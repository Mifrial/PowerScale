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
import { characterBodyService } from '@/modules/Roleplay/Character/init';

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
  /** Габарит движения с учётом сдвига карточки, единицы сцены. */
  clearanceRadius: number;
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
  /** Оценка полной стоимости: потраченные ОД плюс нижняя граница остатка. */
  priority: number;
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

interface SceneMovementPathVertex {
  point: ScenePoint;
  position: number;
  surfaceLevel: number;
  elevation: number;
}

/** Геометрия среза маршрута одного действия. */
interface SceneMovementPathGeometry {
  start: ScenePoint;
  end: ScenePoint;
  /** Куда шаг объявляет прибытие: при смене поля это точка нового поля. */
  to: ScenePoint;
  endBoard: number;
  /** Уровень поверхности в точке прибытия (нового поля при стыке). */
  toLevel: number;
  /** Уровень конца движения на старом поле (для проверки перепада). */
  endLevel: number;
  boardChanged: boolean;
  vertices: SceneMovementPathVertex[];
  /** Направления подотрезков: вершины + конечная точка. */
  headings: number[];
  /** Позиции концов подотрезков: [старт, ...вершины, конец]. */
  positions: number[];
  elevations: number[];
  length: number;
  distance: number;
  netHeading: number;
}

/** Взгляд тела по подотрезкам среза и потраченный в движении поворот. */
interface SceneMovementPathFacingsBase {
  /** Взгляд для каждого подотрезка. */
  segments: number[];
  /** Взгляд на промежуточных вершинах (для следующего подотрезка). */
  vertices: number[];
  /** Взгляд после последнего подотрезка (до финального доворота). */
  last: number;
  during: number;
}

interface SceneMovementPathFacings extends SceneMovementPathFacingsBase {
  /** Взгляд после последнего подотрезка (до финального доворота). */
  last: number;
}

/** Предрасчёт маршрута на один план. */
interface SceneMovementRoute {
  runs: SceneMovementRun[];
  total: number;
  runAt: Int32Array;
  levelAt: Int32Array;
  elevationAt: Float64Array;
  lowEdges: ReadonlySet<number>;
  /** Позиции изломов направления и стыков полей. */
  cuts: number[];
  /** Позиции смен уровня или высоты. */
  levelCuts: number[];
  /** Накопленная длина вдоль маршрута по целым позициям. */
  exactPrefix: Float64Array;
  /** Конец текущего блока одного поля для каждой позиции. */
  boardEnd: Int32Array;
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

  /** Геометрия срезов маршрута на один план: пары «позиция × длина» повторяются. */
  private pathCache: Map<string, SceneMovementPathGeometry | null> | null = null;

  /** Проверка габарита подотрезка на один план: позиция, длина и радиус. */
  private clearanceCache: Map<string, boolean> | null = null;

  /** Ответы свипа элементарного отрезка между двумя соседними вершинами среза. */
  private passesCache: Map<string, boolean> | null = null;

  plan(request: SceneMovementPlanRequest): SceneMovementPlanResult {
    const previous = this.standableCache;
    const previousPaths = this.pathCache;
    const previousClearance = this.clearanceCache;
    const previousPasses = this.passesCache;
    this.standableCache = new Map();
    this.pathCache = new Map();
    this.clearanceCache = new Map();
    this.passesCache = new Map();
    try {
      return this.planRoute(request);
    } finally {
      this.standableCache = previous;
      this.pathCache = previousPaths;
      this.clearanceCache = previousClearance;
      this.passesCache = previousPasses;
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
    const levelAt = this.levelPositions(geometry.breakpoints, total);
    // Маршрут строится без фигур: прямые могут пройти сквозь соседа.
    // Сквозь фигуру ходить нельзя, а обойти её по этому маршруту уже не
    // выйдет — проверяем весь путь до поиска действий.
    if (request.clear !== undefined && !this.runsClear(request, runs, levelAt)) {
      return this.fail('path_blocked');
    }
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
    const elevationAt = this.elevationPositions(geometry.breakpoints, total);
    const lowEdges = geometry.lowEdges;
    const runAt = this.runPositions(runs, total);
    const route = this.routeContext(runs, total, runAt, levelAt, elevationAt, lowEdges, geometry.breakpoints);
    const landings = this.landings(request, geometry.breakpoints, runs, runAt, levelAt, total);
    // Если цель не держит ни один габарит движения, поиск не найдёт финиш и
    // будет перебирать все состояния маршрута до конца. Отсекаем сразу.
    if (
      request.standable !== undefined &&
      !movementOptions.some((option) =>
        this.canStand(request, runs, runAt, total, levelAt, total, option.clearanceRadius),
      )
    ) {
      return this.fail(this.failureReason(runs, movementOptions, turnOptions, request));
    }

    const initialTurnOd = Math.max(0, Math.min(limit, limit - request.actionPoints.current));
    const initialCanSprint = this.canSprint(request.currentSpeed);
    const desiredAngle = request.desiredFacing == null ? null : this.roundAngle(request.desiredFacing);
    const startFacing = this.roundAngle(request.pose.facing);
    const desiredFacing = desiredAngle === null ? -1 : desiredAngle;

    const plan = this.search(
      request,
      route,
      options,
      startFacing,
      desiredFacing,
      stepUnits,
      limit,
      initialTurnOd,
      initialCanSprint,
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
    route: SceneMovementRoute,
    options: readonly SceneMovementOption[],
    startFacing: number,
    desiredFacing: number,
    stepUnits: number,
    limit: number,
    initialTurnOd: number,
    initialCanSprint: boolean,
    landings: { descents: ReadonlyMap<number, number>; ascents: ReadonlyMap<number, number> },
  ): SceneMovementPlan | null {
    const total = route.total;
    const turnSlots = limit + 1;
    // Взгляд — целый угол 0..359, а не индекс угла маршрута: уникальных
    // изломов на дуге может быть много, и общий список направлений раздувал
    // перебор до взрыва. Соседние действия рассматривают только локальные
    // направления у текущей позиции.
    const angleCount = 360;
    // Нижняя граница оставшихся ОД: даже самая быстрая карточка не пройдёт
    // больше своего максимума за ОД. Без неё A* по одним потраченным ОД
    // перебирает все разбиения длинного маршрута до оптимальной цены, и на
    // восьмидесяти ипари это превращается в десятки тысяч состояний.
    let maxUnitsPerOd = 0;
    for (const option of options) {
      if (option.kind !== 'movement' || option.maxUnits <= 0) continue;
      if (option.odCost <= 0) {
        maxUnitsPerOd = Number.POSITIVE_INFINITY;
        break;
      }
      maxUnitsPerOd = Math.max(maxUnitsPerOd, (option.maxUnits + 0.5) / option.odCost);
    }
    const singleBoard = route.runs.every((run) => run.boardId === route.runs[route.runs.length - 1].boardId);
    // Длина оставшейся полилинии по округлённым вершинам изломов. Любое
    // разбиение на действия проходит через те же вершины и по неравенству
    // треугольника не короче; поэтому это честная нижняя граница пути, а не
    // только прямая до цели (на зигзаге вокруг мебели прямая заметно слабее).
    const remaining = new Float64Array(total + 1);
    if (singleBoard && route.runs.length > 0) {
      const ends = route.runs.map((run): ScenePoint => [Math.round(run.end[0]), Math.round(run.end[1])]);
      const tail = new Float64Array(route.runs.length);
      for (let index = route.runs.length - 2; index >= 0; index -= 1) {
        tail[index] =
          tail[index + 1] + Math.hypot(ends[index][0] - ends[index + 1][0], ends[index][1] - ends[index + 1][1]);
      }
      let runIndex = 0;
      for (let position = 0; position < total; position += 1) {
        while (
          runIndex < route.runs.length - 1 &&
          position >= route.runs[runIndex].startUnit + route.runs[runIndex].units
        ) {
          runIndex += 1;
        }
        const point = this.pointAt(route.runs, route.runAt, total, position);
        remaining[position] = Math.hypot(ends[runIndex][0] - point[0], ends[runIndex][1] - point[1]) + tail[runIndex];
      }
    }
    const estimate = (position: number): number => {
      if (!Number.isFinite(maxUnitsPerOd) || maxUnitsPerOd <= 0) return 0;

      return remaining[Math.min(position, total)] / maxUnitsPerOd;
    };
    // Достижимых состояний после отсечения длин немного: разреженное хранилище
    // дешевле массивов на весь маршрут и не разрастается на длинных путях.
    const nodes = new Map<number, SceneMovementStateNode>();
    const done = new Set<number>();
    const heap = new SceneMovementStateHeap();

    const index = (position: number, facing: number, canSprint: boolean, turnOd: number): number =>
      ((position * angleCount + facing) * 2 + (canSprint ? 1 : 0)) * turnSlots + turnOd;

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
      position: number,
    ): boolean => {
      if (bestOd < INF && nextOd + estimate(position) > bestOd + 1e-9) return false;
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
      if (betterCost && !isGoal) {
        heap.push({ state, od: nextOd, actions: nextActions, priority: nextOd + estimate(position) });
      }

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
    heap.push({ state: startState, od: 0, actions: 0, priority: estimate(0) });

    let bestOd = INF;
    let bestActions = INF;
    let bestFirst = -1;
    let bestDistance = INF;
    let bestDelta = INF;
    let bestState = -1;
    const finalHeading = route.runs[route.runs.length - 1].heading;

    const takeGoal = (state: number, nextOd: number, nextActions: number, after: number): void => {
      const node = nodes.get(state);
      if (node === undefined) return;
      const first = node.first;
      const distance = node.distance;
      const delta = this.angleDelta(after, finalHeading);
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
      if (bestOd < INF && entry.priority > bestOd + 1e-9) break;
      if (done.has(entry.state)) continue;
      const entryNode = nodes.get(entry.state);
      if (entryNode === undefined || entry.od !== entryNode.od || entry.actions !== entryNode.actions) continue;
      done.add(entry.state);

      const turnOd = entry.state % turnSlots;
      const withoutTurn = (entry.state - turnOd) / turnSlots;
      const canSprint = withoutTurn % 2 === 1;
      const withoutSpeed = (withoutTurn - (canSprint ? 1 : 0)) / 2;
      const facing = withoutSpeed % angleCount;
      const position = (withoutSpeed - facing) / angleCount;
      const atGoal = position >= total;
      if (atGoal && desiredFacing < 0) continue;

      const prefixFirst = entryNode.first >= 0 ? entryNode.first : 0;
      const startAngle = facing;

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
          for (const after of this.facingCandidates(route, position, facing, option.turnDegrees, desiredFacing, true)) {
            if (after === facing) continue;
            const state = index(position, after, false, nextTurnOd);
            const isGoal = atGoal && (desiredFacing < 0 || after === desiredFacing);
            if (
              relax(state, nextOd, nextActions, optionIndex, 0, 0, after, isGoal, entry.state, prefixFirst, position)
            ) {
              if (isGoal) takeGoal(state, nextOd, nextActions, after);
            }
          }
          continue;
        }

        if (atGoal) continue;

        const remainingBoard = route.boardEnd[position] - position;
        const remaining = Math.min(total - position, remainingBoard);
        if (remaining < option.minUnits) continue;

        let maxAdvance = this.maxAdvanceByDistance(route, position, remaining, option.maxUnits);
        while (maxAdvance >= option.minUnits) {
          const geometry = this.pathGeometryAt(route, position, maxAdvance);
          if (geometry !== null && geometry.distance <= option.maxUnits) break;
          maxAdvance -= 1;
        }
        if (maxAdvance < option.minUnits) continue;

        const advances = new Set<number>([maxAdvance]);
        for (
          let cutIndex = this.lowerBound(route.levelCuts, position + 1);
          cutIndex < route.levelCuts.length;
          cutIndex += 1
        ) {
          const cut = route.levelCuts[cutIndex];
          if (cut >= position + maxAdvance) break;
          const advance = cut - position;
          if (advance >= option.minUnits) advances.add(advance);
          if (advance > 1 && advance - 1 >= option.minUnits) advances.add(advance - 1);
        }
        const maxGeometry = this.pathGeometryAt(route, position, maxAdvance);
        // Сначала дешёвые проверки: направление и перепад отсекают почти все
        // длинные срезы на изломах, и только потом считаются тяжёлые свипы
        // геометрии и проверка точки стояния.
        const maxUsable =
          maxGeometry !== null &&
          maxGeometry.distance >= option.minUnits &&
          maxGeometry.distance <= option.maxUnits &&
          this.geometryLevelAllowed(route, maxGeometry, option.maxStepUnits) &&
          this.pathFacingsBase(maxGeometry, startAngle, option) !== null &&
          this.geometryClearanceAllowed(request, route, maxGeometry, position, maxAdvance, option.clearanceRadius) &&
          this.canStand(
            request,
            route.runs,
            route.runAt,
            total,
            route.levelAt,
            position + maxAdvance,
            option.clearanceRadius,
          );
        if (!maxUsable) {
          for (let cutIndex = this.lowerBound(route.cuts, position + 1); cutIndex < route.cuts.length; cutIndex += 1) {
            const cut = route.cuts[cutIndex];
            if (cut >= position + maxAdvance) break;
            const advance = cut - position;
            if (advance >= option.minUnits) advances.add(advance);
            if (advance > 1 && advance - 1 >= option.minUnits) advances.add(advance - 1);
          }
        }
        const rest = total - position;
        if (rest >= option.minUnits && rest <= maxAdvance) advances.add(rest);
        const needed = Math.max(1, Math.ceil(rest / option.maxUnits));
        const adjustment = rest - (needed - 1) * option.minUnits;
        if (adjustment >= option.minUnits && adjustment <= maxAdvance) advances.add(adjustment);
        if (option.maxUnits < 2 * option.minUnits) {
          for (let advance = option.minUnits; advance <= maxAdvance; advance += 1) advances.add(advance);
        }
        for (const [transition, landing] of landings.descents) {
          if (transition <= position || transition > total) continue;
          const split = transition - position;
          if (split >= option.minUnits && split <= maxAdvance) advances.add(split);
          const toLanding = landing - position;
          if (toLanding >= option.minUnits && toLanding <= maxAdvance) advances.add(toLanding);
        }
        for (const [transition, before] of landings.ascents) {
          if (transition <= position || transition > total) continue;
          const split = transition - position;
          if (split >= option.minUnits && split <= maxAdvance) advances.add(split);
          const toBefore = before - position;
          if (toBefore >= option.minUnits && toBefore <= maxAdvance) advances.add(toBefore);
        }

        for (const advance of advances) {
          if (advance < option.minUnits || advance > maxAdvance || advance > remaining) continue;
          const geometry = this.pathGeometryAt(route, position, advance);
          if (geometry === null) continue;
          const distance = geometry.distance;
          if (distance < option.minUnits || distance > option.maxUnits) continue;
          if (!this.geometryLevelAllowed(route, geometry, option.maxStepUnits)) continue;
          const facingsBase = this.pathFacingsBase(geometry, startAngle, option);
          if (facingsBase === null) continue;
          if (!this.geometryClearanceAllowed(request, route, geometry, position, advance, option.clearanceRadius)) {
            continue;
          }
          const nextPosition = position + advance;
          if (
            !this.canStand(request, route.runs, route.runAt, total, route.levelAt, nextPosition, option.clearanceRadius)
          )
            continue;
          const netSector = this.sector(this.angleDelta(startAngle, geometry.netHeading));
          const nextCanSprint = netSector === 'front' && this.speedAfter(distance, stepUnits, option.odCost) >= 2;
          const nextFirst = entry.state === startState ? distance : prefixFirst;
          const remainingTurn = option.freeTurnDegrees - facingsBase.during;
          if (remainingTurn < -1e-9) continue;
          for (const after of this.facingCandidates(
            route,
            nextPosition,
            facingsBase.last,
            remainingTurn,
            desiredFacing,
            nextPosition >= total,
          )) {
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
                nextPosition,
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

    return this.buildPlan(request, route, path, total, limit, initialTurnOd);
  }

  /** Собирает шаги плана из найденного пути. */
  private buildPlan(
    request: SceneMovementPlanRequest,
    route: SceneMovementRoute,
    path: readonly SceneMovementAction[],
    total: number,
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
      let stepPath: SceneMovementPlanStep['path'];
      if (action.option.kind === 'movement') {
        const geometry = this.pathGeometryAt(route, position, action.advance);
        if (geometry === null) return null;
        const facings = this.pathFacings(geometry, from.facing, action.option, action.facing);
        if (facings === null) return null;
        position += action.advance;
        distanceUnits = geometry.distance;
        if (distanceUnits < action.option.minUnits || distanceUnits > action.option.maxUnits) return null;
        if (geometry.vertices.length > 0) {
          stepPath = geometry.vertices.map((vertex, index) => ({
            x: vertex.point[0],
            y: vertex.point[1],
            surfaceLevel: vertex.surfaceLevel,
            facing: facings.vertices[index] ?? this.roundAngle(from.facing),
          }));
        }
        to = {
          boardId: geometry.endBoard,
          x: geometry.to[0],
          y: geometry.to[1],
          surfaceLevel: geometry.toLevel,
          facing: action.facing,
        };
      } else {
        to = { ...pose, facing: action.facing };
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
        ...(stepPath === undefined ? {} : { path: stepPath }),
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

  /** Предрасчёт маршрута: изломы, длина вдоль позиций, границы полей. */
  private routeContext(
    runs: SceneMovementRun[],
    total: number,
    runAt: Int32Array,
    levelAt: Int32Array,
    elevationAt: Float64Array,
    lowEdges: ReadonlySet<number>,
    breakpoints: readonly { position: number; level: number; elevation: number; slope: boolean }[],
  ): SceneMovementRoute {
    const cutSet = new Set<number>();
    for (const run of runs) {
      cutSet.add(run.startUnit);
      cutSet.add(run.startUnit + run.units);
    }
    const cuts = [...cutSet].sort((left, right) => left - right);

    const levelCutSet = new Set<number>();
    let previousBreakpoint: { level: number; elevation: number; slope: boolean } | null = null;
    for (const breakpoint of breakpoints) {
      const position = Math.min(Math.max(0, breakpoint.position), total);
      if (previousBreakpoint !== null) {
        if (
          breakpoint.level !== previousBreakpoint.level ||
          breakpoint.elevation !== previousBreakpoint.elevation ||
          breakpoint.slope !== previousBreakpoint.slope
        ) {
          levelCutSet.add(position);
        }
      }
      previousBreakpoint = { level: breakpoint.level, elevation: breakpoint.elevation, slope: breakpoint.slope };
    }
    const levelCuts = [...levelCutSet].sort((left, right) => left - right);

    const exactPrefix = new Float64Array(total + 1);
    for (let position = 1; position <= total; position += 1) {
      const sameBoard = this.boardAt(runs, runAt, total, position) === this.boardAt(runs, runAt, total, position - 1);
      const previous = this.pointAt(runs, runAt, total, position - 1);
      const point = this.pointAt(runs, runAt, total, position);
      exactPrefix[position] =
        exactPrefix[position - 1] + (sameBoard ? Math.hypot(point[0] - previous[0], point[1] - previous[1]) : 0);
    }

    const boardEnd = new Int32Array(total + 1);
    boardEnd[total] = total;
    for (let position = total - 1; position >= 0; position -= 1) {
      const board = this.boardAt(runs, runAt, total, position);
      const nextBoard = this.boardAt(runs, runAt, total, position + 1);
      boardEnd[position] = board === nextBoard ? boardEnd[position + 1] : position + 1;
    }

    return { runs, total, runAt, levelAt, elevationAt, lowEdges, cuts, levelCuts, exactPrefix, boardEnd };
  }

  /** Наибольший сдвиг позиции, чья приблизительная длина не больше лимита. */
  private maxAdvanceByDistance(
    route: SceneMovementRoute,
    position: number,
    maxAdvance: number,
    maxUnits: number,
  ): number {
    let low = 1;
    let high = maxAdvance;
    let best = 0;
    while (low <= high) {
      const middle = Math.floor((low + high) / 2);
      const length = route.exactPrefix[position + middle] - route.exactPrefix[position];
      if (length <= maxUnits + 1) {
        best = middle;
        low = middle + 1;
      } else {
        high = middle - 1;
      }
    }

    return best;
  }

  /** Индекс первого элемента отсортированного массива не меньше значения. */
  private lowerBound(values: readonly number[], target: number): number {
    let low = 0;
    let high = values.length;
    while (low < high) {
      const middle = (low + high) >> 1;
      if (values[middle] < target) low = middle + 1;
      else high = middle;
    }

    return low;
  }

  /** Геометрия среза маршрута с кэшем на план. */
  private pathGeometryAt(
    route: SceneMovementRoute,
    position: number,
    advance: number,
  ): SceneMovementPathGeometry | null {
    const cache = this.pathCache;
    const key = `${position}:${advance}`;
    if (cache !== null) {
      const known = cache.get(key);
      if (known !== undefined) return known;
    }
    const geometry = this.pathGeometry(route, position, advance);
    if (cache !== null) cache.set(key, geometry);

    return geometry;
  }

  /** Срез маршрута одного действия: вершины, направления, длины и уровни. */
  private pathGeometry(route: SceneMovementRoute, position: number, advance: number): SceneMovementPathGeometry | null {
    if (advance < 1 || position < 0 || position + advance > route.total) return null;
    const endPosition = position + advance;
    const start = this.pointAt(route.runs, route.runAt, route.total, position);
    const startBoard = this.boardAt(route.runs, route.runAt, route.total, position);
    const endBoard = this.boardAt(route.runs, route.runAt, route.total, endPosition);
    const boardChanged = endBoard !== startBoard;
    const to = this.pointAt(route.runs, route.runAt, route.total, endPosition);
    const toLevel = route.levelAt[Math.min(endPosition, route.total)];

    let end: ScenePoint;
    let endLevel: number;
    let endElevation: number;
    if (boardChanged) {
      const lastPosition = Math.max(position, endPosition - 1);
      const lastRun = route.runs[route.runAt[Math.min(lastPosition, route.total - 1)]];
      if (lastRun === undefined || lastRun.boardId !== startBoard) return null;
      end = [Math.round(lastRun.end[0]), Math.round(lastRun.end[1])];
      endLevel = route.levelAt[Math.min(lastPosition, route.total)];
      endElevation = route.elevationAt[Math.min(lastPosition, route.total)];
    } else {
      end = to;
      endLevel = toLevel;
      endElevation = route.elevationAt[Math.min(endPosition, route.total)];
    }

    const intermediatePositions = new Set<number>();
    for (let cutIndex = this.lowerBound(route.cuts, position + 1); cutIndex < route.cuts.length; cutIndex += 1) {
      const cut = route.cuts[cutIndex];
      if (cut >= endPosition) break;
      intermediatePositions.add(cut);
    }

    const vertices: SceneMovementPathVertex[] = [];
    let previousPoint = start;
    for (const vertexPosition of [...intermediatePositions].sort((left, right) => left - right)) {
      const point = this.pointAt(route.runs, route.runAt, route.total, vertexPosition);
      if (point[0] === previousPoint[0] && point[1] === previousPoint[1]) continue;
      vertices.push({
        point,
        position: vertexPosition,
        surfaceLevel: route.levelAt[vertexPosition],
        elevation: route.elevationAt[vertexPosition],
      });
      previousPoint = point;
    }

    if (end[0] === previousPoint[0] && end[1] === previousPoint[1] && vertices.length === 0) return null;

    const points: ScenePoint[] = [start, ...vertices.map((vertex) => vertex.point), end];
    const positions: number[] = [position, ...vertices.map((vertex) => vertex.position), endPosition];
    const elevations: number[] = [
      route.elevationAt[Math.min(position, route.total)],
      ...vertices.map((vertex) => vertex.elevation),
      endElevation,
    ];
    const headings: number[] = [];
    let length = 0;
    for (let index = 1; index < points.length; index += 1) {
      const from = points[index - 1];
      const toPoint = points[index];
      const dx = toPoint[0] - from[0];
      const dy = toPoint[1] - from[1];
      const segmentLength = Math.hypot(dx, dy);
      if (segmentLength < 1e-6) continue;
      headings.push(this.angle(dx, dy));
      length += segmentLength;
    }
    const distance = Math.round(length);
    if (headings.length === 0 || distance < 1) return null;

    return {
      start,
      end,
      to,
      endBoard,
      toLevel,
      endLevel,
      boardChanged,
      vertices,
      headings,
      positions,
      elevations,
      length,
      distance,
      netHeading: this.angle(end[0] - start[0], end[1] - start[1]),
    };
  }

  /** Все уровневые переходы среза укладываются в предел перепада карточки. */
  private geometryLevelAllowed(
    route: SceneMovementRoute,
    geometry: SceneMovementPathGeometry,
    maxStepUnits: number,
  ): boolean {
    for (let index = 0; index + 1 < geometry.positions.length; index += 1) {
      const from = geometry.elevations[index];
      const to = geometry.elevations[index + 1];
      const delta = Math.abs(to - from);
      if (delta <= maxStepUnits) continue;
      const lowExit = to < from && route.lowEdges.has(geometry.positions[index + 1]);
      if (!lowExit) return false;
    }

    return true;
  }

  /**
   * Все подотрезки среза свободны для габарита карточки.
   *
   * Проверяется только статичная геометрия на стартовом поле: чужие фигуры
   * уже проверены по базам, а смена поля заканчивает шаг на стыке.
   */
  private geometryClearanceAllowed(
    request: SceneMovementPlanRequest,
    route: SceneMovementRoute,
    geometry: SceneMovementPathGeometry,
    position: number,
    advance: number,
    radius: number,
  ): boolean {
    if (request.passes === undefined) return true;
    const key = `${position}:${advance}:${radius}`;
    const cache = this.clearanceCache;
    if (cache !== null) {
      const known = cache.get(key);
      if (known !== undefined) return known;
    }
    const boardId = route.runs[route.runAt[Math.min(position, route.total - 1)]]?.boardId;
    if (boardId === undefined) return true;
    const points: { point: ScenePoint; level: number }[] = [
      { point: geometry.start, level: route.levelAt[Math.min(position, route.total)] },
    ];
    for (const vertex of geometry.vertices) {
      points.push({ point: vertex.point, level: vertex.surfaceLevel });
    }
    points.push({
      point: geometry.boardChanged ? geometry.end : geometry.to,
      level: geometry.boardChanged ? geometry.endLevel : geometry.toLevel,
    });
    let allowed = true;
    for (let index = 1; index < points.length; index += 1) {
      const from = points[index - 1];
      const to = points[index];
      if (from.point[0] === to.point[0] && from.point[1] === to.point[1] && from.level === to.level) continue;
      const passKey = `${boardId}:${from.point[0]}:${from.point[1]}:${from.level}:${to.point[0]}:${to.point[1]}:${to.level}:${radius}`;
      const knownPass = this.passesCache?.get(passKey);
      const passed = knownPass ?? request.passes(boardId, from.point, from.level, to.point, to.level, radius);
      if (knownPass === undefined) this.passesCache?.set(passKey, passed);
      if (!passed) {
        allowed = false;
        break;
      }
    }
    if (cache !== null) cache.set(key, allowed);

    return allowed;
  }

  /** Направление движения разрешено карточкой относительно взгляда тела. */
  private allowsHeading(heading: number, facing: number, directions: readonly HorizontalMovementDirection[]): boolean {
    return directions.includes(this.sector(this.angleDelta(facing, heading)));
  }

  /** Ближайший взгляд, при котором направление разрешено, не дальше бюджета. */
  private nearestAllowedFacing(
    heading: number,
    current: number,
    directions: readonly HorizontalMovementDirection[],
    maxDelta: number,
  ): number | null {
    const limit = Math.floor(maxDelta + 1e-9);
    for (let offset = 0; offset <= limit; offset += 1) {
      if (offset === 0) {
        if (this.allowsHeading(heading, current, directions)) return current;
        continue;
      }
      for (const sign of [1, -1]) {
        const candidate = this.roundAngle(current + sign * offset);
        if (!this.allowsHeading(heading, candidate, directions)) continue;
        if (this.angleDelta(current, candidate) <= maxDelta + 1e-9) return candidate;
      }
    }

    return null;
  }

  /**
   * Взгляд тела по подотрезкам среза.
   *
   * Первый подотрезок проверяется от стартового взгляда без предповорота.
   * На изломах тело доворачивается не больше чем на половину freeTurn
   * суммарно; остаток freeTurn остаётся на финальный взгляд.
   */
  private pathFacingsBase(
    geometry: SceneMovementPathGeometry,
    startFacing: number,
    option: SceneMovementOption,
  ): SceneMovementPathFacingsBase | null {
    const duringLimit = Math.max(0, Math.floor(option.freeTurnDegrees / 2));
    // Итоговое смещение тоже должно оставаться в секторе карточки: иначе
    // «Ходьба» могла бы толкнуться вперёд и сразу уйти вбок.
    if (!this.allowsHeading(geometry.netHeading, startFacing, option.directions)) return null;
    if (this.isForwardOnly(option.directions)) {
      return this.forwardPathFacings(geometry, startFacing, duringLimit, option.directions);
    }
    const segments: number[] = [startFacing];
    const vertices: number[] = [];
    let during = 0;
    for (let index = 0; index < geometry.headings.length; index += 1) {
      const heading = geometry.headings[index];
      if (index === 0) {
        if (!this.allowsHeading(heading, startFacing, option.directions)) return null;
        continue;
      }
      const current = segments[index - 1];
      if (this.allowsHeading(heading, current, option.directions)) {
        segments.push(current);
        vertices.push(current);
        continue;
      }
      const remaining = duringLimit - during;
      if (remaining <= 0) return null;
      const nextFacing = this.nearestAllowedFacing(heading, current, option.directions, remaining);
      if (nextFacing === null) return null;
      during += this.angleDelta(current, nextFacing);
      if (during > duringLimit + 1e-9) return null;
      segments.push(nextFacing);
      vertices.push(nextFacing);
    }
    const last = segments[segments.length - 1];

    return { segments, vertices, last, during };
  }

  /** Движение только вперёд: тело не доворачивается, чтобы расширить сектор. */
  private isForwardOnly(directions: readonly HorizontalMovementDirection[]): boolean {
    return directions.length === 1 && directions[0] === 'front';
  }

  /**
   * Взгляд среза для движения только вперёд.
   *
   * Все подотрезки остаются в переднем секторе стартового взгляда, а сумма
   * изгибов среза не больше половины freeTurn. Раньше тело на изломе
   * доворачивалось, и два подотрезка на краях сектора давали излом до 135°
   * при формально потраченных 45°.
   */
  private forwardPathFacings(
    geometry: SceneMovementPathGeometry,
    startFacing: number,
    duringLimit: number,
    directions: HorizontalMovementDirection[],
  ): SceneMovementPathFacingsBase | null {
    let bend = 0;
    let previous: number | null = null;
    for (const heading of geometry.headings) {
      if (!this.allowsHeading(heading, startFacing, directions)) return null;
      if (previous !== null) {
        bend += this.angleDelta(previous, heading);
        if (bend > duringLimit + 1e-9) return null;
      }
      previous = heading;
    }

    return {
      segments: geometry.headings.map(() => startFacing),
      vertices: geometry.headings.slice(1).map(() => startFacing),
      last: startFacing,
      during: 0,
    };
  }

  /** То же с проверкой финального взгляда в остатке freeTurn. */
  private pathFacings(
    geometry: SceneMovementPathGeometry,
    startFacing: number,
    option: SceneMovementOption,
    finalFacing: number,
  ): SceneMovementPathFacings | null {
    const base = this.pathFacingsBase(geometry, startFacing, option);
    if (base === null) return null;
    if (base.during + this.angleDelta(base.last, finalFacing) > option.freeTurnDegrees + 1e-9) return null;

    return { ...base, last: base.last };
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
          clearanceRadius: 0,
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
      const baseClearance = request.piece.clearanceRadius ?? characterBodyService.shiftRadius(request.piece.radius, -1);
      result.push({
        kind: 'movement',
        capability,
        odCost: Math.max(0, capability.odCost),
        minUnits,
        maxUnits,
        maxStepUnits: Math.max(1, this.units.fromIpari(capability.maxStep, resolution)),
        clearanceRadius: characterBodyService.shiftRadius(baseClearance, capability.clearanceShift ?? 0),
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

  /**
   * Свободны ли все прямые участки маршрута от чужих фигур.
   *
   * Шаг идёт вдоль участка, поэтому достаточно проверить каждый участок
   * целиком: если он задевает фигуру, обойти её по маршруту нельзя.
   */
  private runsClear(
    request: SceneMovementPlanRequest,
    runs: readonly SceneMovementRun[],
    levelAt: Int32Array,
  ): boolean {
    const clear = request.clear;
    if (clear === undefined) return true;
    for (const run of runs) {
      const level = levelAt[Math.min(run.startUnit, levelAt.length - 1)] ?? 0;
      if (!clear(run.boardId, run.start, run.end, level)) return false;
    }

    return true;
  }

  /** Может ли фигура закончить шаг в этой позиции. */
  private canStand(
    request: SceneMovementPlanRequest,
    runs: readonly SceneMovementRun[],
    runAt: Int32Array,
    total: number,
    levelAt: Int32Array,
    position: number,
    clearanceRadius?: number,
  ): boolean {
    const boardId = this.boardAt(runs, runAt, total, position);

    return this.standableAt(
      request,
      boardId,
      this.pointAt(runs, runAt, total, position),
      levelAt[position],
      clearanceRadius,
    );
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
    clearanceRadius?: number,
  ): boolean {
    const check = request.standable;
    if (check === undefined) return true;
    const cache = this.standableCache;
    if (cache === null) return check(boardId, point, surfaceLevel, clearanceRadius);

    const key = `${boardId}:${surfaceLevel}:${point[0]}:${point[1]}:${clearanceRadius ?? 'base'}`;
    const known = cache.get(key);
    if (known !== undefined) return known;
    const value = check(boardId, point, surfaceLevel, clearanceRadius);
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
    const rounded = (point: ScenePoint): ScenePoint => [Math.round(point[0]), Math.round(point[1])];
    if (position >= total) return rounded(runs[runs.length - 1].end);
    const run = runs[runAt[position]];
    const offset = position - run.startUnit;
    if (offset <= 0) return rounded(run.start);
    if (offset >= run.units) return rounded(run.end);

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

  /**
   * Направления взгляда после действия, которые стоит рассмотреть.
   *
   * Следующему шагу нужен взгляд на локальное направление маршрута и его
   * сектора, а не на любой излом оставшегося пути. Глобальный список
   * направлений рос вместе с длиной дуги и взрывал перебор состояний.
   */
  private facingCandidates(
    route: SceneMovementRoute,
    position: number,
    last: number,
    maxTurn: number,
    desired: number,
    keepLast: boolean,
  ): number[] {
    const result = new Set<number>();
    const add = (angle: number): void => {
      const normalized = this.roundAngle(angle);
      if (this.angleDelta(last, normalized) <= maxTurn + 1e-9) result.add(normalized);
    };
    const addClamped = (angle: number): void => {
      const target = this.roundAngle(angle);
      let delta = (target - last) % 360;
      if (delta > 180) delta -= 360;
      if (delta < -180) delta += 360;
      if (Math.abs(delta) > maxTurn + 1e-9) add(last + Math.sign(delta) * maxTurn);
      else add(target);
    };
    if (keepLast) add(last);
    if (desired >= 0) addClamped(desired);

    if (position < route.total) {
      const run = route.runs[route.runAt[Math.min(position, route.total - 1)]];
      if (run !== undefined) addClamped(run.heading);
    } else {
      const finalRun = route.runs[route.runs.length - 1];
      if (finalRun !== undefined) add(finalRun.heading);
    }

    return [...result];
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
    if (left.priority !== right.priority) return left.priority < right.priority;
    // При равной оценке вперёд идёт более близкое к цели состояние: так
    // оптимальная цена находится раньше, а не после обхода всего слоя.
    if (left.od !== right.od) return left.od > right.od;

    return left.actions < right.actions;
  }
}
