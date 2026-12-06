import type { SceneNavRoute, SceneNavSegment } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import {
  SceneNavigationService,
  SceneRouteService,
  SceneUnits,
  type SceneRoutePoint,
} from '@/modules/Roleplay/Scene/init';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { scenePerfTraceService } from '@/modules/Roleplay/Scene/init';

/** Точка информационного маршрута: уровень хранится как `surface_level` фигуры. */
export interface GameSceneRouteEndpoint {
  boardId: number;
  point: ScenePoint;
  surfaceLevel: number;
}

export interface GameSceneRouteInput {
  model: SceneRenderModel;
  from: GameSceneRouteEndpoint;
  to: GameSceneRouteEndpoint;
  /** Радиус фигуры в единицах сцены. */
  agentRadius: number;
  /** Личный предел шага фигуры в единицах сцены; без него — общие пороги навмеша. */
  maxStep?: number;
  /** Цена смены уровня в единицах пути; без неё — общие константы навмеша. */
  levelCost?: (delta: number) => number;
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

  private readonly units = new SceneUnits();

  /** Маршрут между фигурой и точкой; null — пути нет, перенос это не блокирует. */
  route(input: GameSceneRouteInput): SceneNavRoute | null {
    const started = performance.now();
    const agentRadius = Math.max(1, input.agentRadius);
    const route = this.routes.route(
      input.model,
      this.endpoint(input.from, agentRadius, input.model),
      this.endpoint(input.to, agentRadius, input.model),
      { agentRadius, maxStep: input.maxStep, levelCost: input.levelCost },
    );

    // Планировщик и сервер работают с уровнем поверхности, а навмеш — со
    // своим глобальным индексом настилов поля. У пола они совпадают, у
    // лестницы или настила с мебелью вокруг — нет: план отправил бы на сервер
    // номер слоя навмеша вместо `surface_level`.
    const result =
      route === null
        ? null
        : {
            ...route,
            segments: route.segments.map((segment) => ({
              ...segment,
              level: this.surfaceLevelOf(segment, input.model),
            })),
          };
    scenePerfTraceService.record(
      'route',
      performance.now() - started,
      `${input.model.boards.length} полей, ${input.model.elements.length} элементов`,
    );

    return result;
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
  private endpoint(endpoint: GameSceneRouteEndpoint, agentRadius: number, model: SceneRenderModel): SceneRoutePoint {
    const result: SceneRoutePoint = {
      boardId: endpoint.boardId,
      point: endpoint.point,
      level: endpoint.surfaceLevel,
    };
    const board = model.boards.find((item) => item.id === endpoint.boardId);
    if (board === undefined) return result;

    const mesh = this.navigation.build(board, model.elements, model.resolution, { agentRadius });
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
      best = this.navigation.nearestLevel(mesh, endpoint.point);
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
