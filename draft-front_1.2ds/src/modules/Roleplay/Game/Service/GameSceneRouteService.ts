import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneNavRoute, SceneNavSegment } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import {
  SceneNavigationService,
  SceneRouteService,
  SceneUnits,
  type SceneNavBody,
  type SceneRoutePoint,
} from '@/modules/Roleplay/Scene/init';
import {
  GameScenePathClearanceService,
  type ScenePathBody,
} from '@/modules/Roleplay/Game/Service/GameScenePathClearanceService';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { GameScenePlacementValidator } from '@/modules/Roleplay/Game/Service/GameScenePlacementValidator';
import { scenePerfTraceService } from '@/modules/Roleplay/Scene/init';

/** Точка информационного маршрута: уровень хранится как `surface_level` фигуры. */
export interface GameSceneRouteEndpoint {
  boardId: number;
  point: ScenePoint;
  surfaceLevel: number;
}

/** Чужая фигура, которую маршрут обходит. */
export interface GameSceneRouteBody {
  boardId: number;
  surfaceLevel: number;
  x: number;
  y: number;
  radius: number;
}

export interface GameSceneRouteInput {
  model: SceneRenderModel;
  from: GameSceneRouteEndpoint;
  to: GameSceneRouteEndpoint;
  /** Габарит движения фигуры в единицах сцены: зазор со стенами и мебелью. */
  agentRadius: number;
  /** Полная база фигуры: зазор с чужими фигурами остаётся по базам. */
  baseRadius?: number;
  /** Личный предел шага фигуры в единицах сцены; без него — общие пороги навмеша. */
  maxStep?: number;
  /** Цена смены уровня в единицах пути; без неё — общие константы навмеша. */
  levelCost?: (delta: number) => number;
  /** Чужие фигуры: маршрут обходит их, а не проходит сквозь. */
  bodies?: readonly GameSceneRouteBody[];
  /** Рост тела для проверки препятствий на концах; без него — разрешение. */
  bodyHeight?: number;
}

/**
 * Информационный маршрут фигуры freeform-сцены.
 *
 * Маршрут ничего не ограничивает: он нужен только для линии на карте и подписи
 * расстояния. Геометрия, этажи и переходы живут в `Scene`; `Game` переводит
 * `surface_level` в уровень навигации и форматирует стоимость пути в ипари.
 */
export class GameSceneRouteService {
  private readonly navigation = new SceneNavigationService();

  private readonly routes = new SceneRouteService(this.navigation);

  private readonly surfaces = new GameSceneSurfaceService();

  private readonly clearance = new GameScenePathClearanceService();

  private readonly placement = new GameScenePlacementValidator();

  private readonly units = new SceneUnits();

  /** Маршрут между фигурой и точкой; null — пути нет, перенос это не блокирует. */
  route(input: GameSceneRouteInput): SceneNavRoute | null {
    const started = performance.now();
    const agentRadius = Math.max(1, input.agentRadius);
    const baseRadius = Math.max(1, input.baseRadius ?? agentRadius);
    const bodies = input.bodies ?? [];
    const navBodies = this.navBodies(bodies, input.model, baseRadius, agentRadius);
    const route = this.routes.route(
      input.model,
      this.endpoint(input.from, agentRadius, input.model, navBodies),
      this.endpoint(input.to, agentRadius, input.model, navBodies),
      { agentRadius, maxStep: input.maxStep, levelCost: input.levelCost, bodies: navBodies },
    );

    // Планировщик и сервер работают с уровнем поверхности, а навмеш — со
    // своим глобальным индексом настилов поля. У пола они совпадают, у
    // лестницы или настила с мебелью вокруг — нет: план отправил бы на сервер
    // номер слоя навмеша вместо `surface_level`.
    const relabeled =
      route === null
        ? null
        : {
            ...route,
            segments: route.segments.map((segment) => ({
              ...segment,
              level: this.surfaceLevelOf(segment, input.model),
            })),
          };
    const pinned = relabeled === null ? null : this.pinEnds(relabeled, input, baseRadius, bodies);
    const result = pinned === null ? null : this.remeasure(pinned);
    scenePerfTraceService.record(
      'route',
      performance.now() - started,
      `${input.model.boards.length} полей, ${input.model.elements.length} элементов, ${bodies.length} фигур`,
    );

    return result;
  }

  /**
   * Возвращает концы маршрута к точкам постановки.
   *
   * Фигуры в навмеше чуть шире тела (запас на округление сетки), поэтому
   * точка контакта и старт у соседа оказываются за кромкой проходимого: навмеш
   * срезает их до ближайшей точки. Возвращаем настоящие концы, если короткий
   * отрезок к ним свободен.
   */
  private pinEnds(
    route: SceneNavRoute,
    input: GameSceneRouteInput,
    baseRadius: number,
    bodies: readonly GameSceneRouteBody[],
  ): SceneNavRoute | null {
    const segments = route.segments.map((segment) => ({ ...segment, points: [...segment.points] }));
    const first = segments[0];
    const last = segments[segments.length - 1];
    if (first === undefined || last === undefined) return route;

    const start = input.from.point;
    const firstPoint = first.points[0];
    if (first.boardId === input.from.boardId && firstPoint !== undefined && !this.samePoint(firstPoint, start)) {
      if (
        !this.clearsStaticGeometry(input, first.boardId, start, first.level, firstPoint, first.level) ||
        !this.clearsToBodies(start, firstPoint, first.boardId, first.level, baseRadius, bodies)
      ) {
        return null;
      }
      first.points.unshift(start);
    }

    const end = input.to.point;
    const lastPoint = last.points[last.points.length - 1];
    if (last.boardId === input.to.boardId && lastPoint !== undefined && !this.samePoint(lastPoint, end)) {
      if (
        !this.clearsStaticGeometry(input, last.boardId, lastPoint, last.level, end, last.level) ||
        !this.clearsToBodies(lastPoint, end, last.boardId, last.level, baseRadius, bodies)
      ) {
        return null;
      }
      last.points.push(end);
    }

    return { ...route, segments, points: segments.flatMap((segment) => segment.points) };
  }

  /** Свободен ли отрезок до конца маршрута для статичной геометрии. */
  private clearsStaticGeometry(
    input: GameSceneRouteInput,
    boardId: number,
    from: ScenePoint,
    fromLevel: number,
    to: ScenePoint,
    toLevel: number,
  ): boolean {
    return this.placement.passesSegment({
      board: input.model.boards.find((item) => item.id === boardId),
      elements: input.model.elements,
      from,
      to,
      fromLevel,
      toLevel,
      clearanceRadius: Math.max(1, input.agentRadius),
      bodyHeight: input.bodyHeight ?? input.model.resolution,
      resolution: input.model.resolution,
    });
  }

  /** Свободен ли короткий отрезок до тела: та же геометрия, что у планировщика. */
  private clearsToBodies(
    from: ScenePoint,
    to: ScenePoint,
    boardId: number,
    surfaceLevel: number,
    radius: number,
    bodies: readonly GameSceneRouteBody[],
  ): boolean {
    const circles: ScenePathBody[] = bodies.map((body) => ({
      boardId: body.boardId,
      surfaceLevel: body.surfaceLevel,
      x: body.x,
      y: body.y,
      radius: body.radius,
    }));

    return this.clearance.clearsBodies({ from, to, boardId, surfaceLevel, radius, bodies: circles });
  }

  /** Пересчитывает длину после вставки концов: вертикаль не менялась. */
  private remeasure(route: SceneNavRoute): SceneNavRoute {
    let distance = 0;
    for (const segment of route.segments) {
      for (let index = 1; index < segment.points.length; index += 1) {
        const from = segment.points[index - 1];
        const to = segment.points[index];
        distance += Math.hypot(to[0] - from[0], to[1] - from[1]);
      }
    }
    const delta = distance - route.distance;

    return {
      ...route,
      distance,
      spatialDistance: route.spatialDistance + delta,
      cost: route.cost + delta,
    };
  }

  /** Тела навмеша: запас на округление сетки и отметка своего уровня. */
  private navBodies(
    bodies: readonly GameSceneRouteBody[],
    model: SceneRenderModel,
    baseRadius: number,
    agentRadius: number,
  ): SceneNavBody[] {
    if (bodies.length === 0) return [];
    // Двух единиц сцены хватает на округление точек шага до целых координат
    // и хорду аппроксимации круга; больший запас закрывал бы проходимые щели
    // шириной чуть больше тела.
    const margin = 2;
    // Навмеш расширяет препятствие на agentRadius. Для чужой фигуры зазор
    // должен остаться суммой баз, поэтому её тело в навмеше получает разницу
    // base - clearance: после эрозии на тело выходит baseSelf + baseOther.
    const baseExtra = Math.max(0, baseRadius - agentRadius);
    const byBoard = new Map<number, SceneElement[]>();

    return bodies.map((body) => {
      let elements = byBoard.get(body.boardId);
      if (elements === undefined) {
        elements = model.elements.filter((element) => element.boardId === body.boardId);
        byBoard.set(body.boardId, elements);
      }
      // Базовый слой навмеша — всегда 0, даже если у террейна своя отметка:
      // уровни навмеша считаются от пола. У настила отметка абсолютная.
      const levels = this.surfaces.levels(elements, [body.x, body.y], model.resolution);
      const elevation = body.surfaceLevel === 0 ? 0 : (levels[body.surfaceLevel] ?? 0);

      return {
        boardId: body.boardId,
        x: body.x,
        y: body.y,
        radius: body.radius + baseExtra + margin,
        elevation,
      };
    });
  }

  /** Совпадают ли точки в пределах склейки маршрута. */
  private samePoint(first: ScenePoint, second: ScenePoint): boolean {
    return Math.hypot(first[0] - second[0], first[1] - second[1]) < 0.5;
  }

  /**
   * Расстояние маршрута, ипари числом.
   *
   * Берём `spatialDistance`: это длина пути вместе с вертикалью, включая
   * наклон лестницы и перепад подъёма. `cost` — только эвристика A*, её игроку
   * не показываем.
   */
  distanceIpari(route: SceneNavRoute | null, resolution: number): number | null {
    if (route === null) return null;
    const exact = this.units.toIpari(Math.round(route.spatialDistance), Math.max(1, resolution));

    return exact.base * 2 ** exact.size;
  }

  /** Человекочитаемая подпись: `2.5 ипари`, а не `{5|-1} ипари`. */
  distance(route: SceneNavRoute | null, resolution: number): string | null {
    const ipari = this.distanceIpari(route, resolution);

    return ipari === null ? null : `${Number(ipari.toFixed(1))} ипари`;
  }

  /**
   * Расстояние по прямой между двумя точками: сцена без маршрута.
   *
   * Единицы те же, что у маршрута: длина в единицах сцены переводится
   * `SceneUnits.toIpari`, иначе при нестандартном разрешении подпись врёт.
   */
  straightDistance(from: ScenePoint, to: ScenePoint, resolution: number): string {
    const units = Math.hypot(to[0] - from[0], to[1] - from[1]);
    const exact = this.units.toIpari(Math.round(units), Math.max(1, resolution));
    const ipari = exact.base * 2 ** exact.size;

    return `${Number(ipari.toFixed(1))} ипари`;
  }

  /** Уровень навигации, соответствующий уровню поверхности фигуры. */
  private endpoint(
    endpoint: GameSceneRouteEndpoint,
    agentRadius: number,
    model: SceneRenderModel,
    bodies: readonly SceneNavBody[],
  ): SceneRoutePoint {
    const result: SceneRoutePoint = {
      boardId: endpoint.boardId,
      point: endpoint.point,
      level: endpoint.surfaceLevel,
    };
    const board = model.boards.find((item) => item.id === endpoint.boardId);
    if (board === undefined) return result;

    const mesh = this.navigation.build(board, model.elements, model.resolution, { agentRadius, bodies });
    if (mesh === null) return result;

    const elevation = this.surfaces.levels(
      model.elements.filter((element) => element.boardId === endpoint.boardId),
      endpoint.point,
      model.resolution,
    )[endpoint.surfaceLevel];
    if (elevation === null || elevation === undefined) return result;

    let best: number | undefined;
    let bestScore = Number.POSITIVE_INFINITY;
    for (const level of this.navigation.levelsAt(mesh, endpoint.point)) {
      // Настил и крыша могут стоять на одной отметке: фигура на настиле не
      // «взбирается» на крышу над ним.
      const score = Math.abs(level.elevation - elevation) + (level.surface === 'roof' ? 0.5 : 0);
      if (score < bestScore) {
        best = level.level;
        bestScore = score;
      }
    }

    // Фигура у кромки узкой лестницы может стоять вне суженной сетки: по
    // радиусу агента в её точке поверхности нет. Берём уровень ближайшей
    // проходимой точки — маршрут начинается с неё, а не обрывается.
    if (best === undefined) {
      best = this.navigation.nearestLevel(mesh, endpoint.point, elevation);
    }

    return best === undefined ? result : { ...result, level: best };
  }

  /**
   * Уровень поверхности участка маршрута.
   *
   * Навмеш нумерует все настилы поля подряд, а `surface_level` фигуры — только
   * поверхности над точкой. Отметка верхушки у наклона не меняется, поэтому
   * ищем её в списке уровней точки, а не в высоте под ногами.
   */
  private surfaceLevelOf(segment: SceneNavSegment, model: SceneRenderModel): number {
    const point = segment.points[0];
    if (point === undefined) return segment.level;

    const elements = model.elements.filter((element) => element.boardId === segment.boardId);
    const levels = this.surfaces.levels(elements, point, model.resolution);
    const index = levels.findIndex((elevation) => Math.abs(elevation - segment.elevation) <= 0.5);

    return index < 0 ? segment.level : index;
  }
}
