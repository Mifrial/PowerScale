import earcut, { flatten } from 'earcut';
// ESM-сборка пакета отдаёт булевы операции только объектом по умолчанию:
// именованные импорты в браузере падают, хотя типы их объявляют.
import polygonClipping from 'polygon-clipping';
import type { MultiPolygon, Pair, Polygon } from 'polygon-clipping';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type {
  SceneNavMesh,
  SceneNavRegion,
  SceneNavRoute,
  SceneNavSegment,
  SceneNavTransition,
  SceneNavTransitionType,
  SceneNavTriangle,
} from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import { SCENE_NAVIGATION } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_NAVIGATION';
import { SCENE_SURFACE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_SURFACE';
import { scenePerfTraceService } from '@/modules/Roleplay/Scene/Service/Instance/scenePerfTraceService';
import type { SceneNavSurface } from '@/modules/Roleplay/Scene/Enum/SceneNavSurface';
import type { SceneDeckFrame } from '@/modules/Roleplay/Scene/Service/SceneDeck';
import { sceneDecorFootprint, type SceneWorldFootprint } from '@/modules/Roleplay/Scene/Service/SceneDecorFootprint';
import {
  sceneDeckBaseBlockers,
  sceneDeckEndEdge,
  sceneDeckFrame,
  sceneDeckRailHeight,
  sceneDeckRailPolygons,
  sceneDeckRailShare,
  sceneDeckRailSlope,
  sceneRampBaseBlocker,
} from '@/modules/Roleplay/Scene/Service/SceneDeck';
import { SceneGeometryService } from '@/modules/Roleplay/Scene/Service/SceneGeometryService';
import { sceneRoofHatches } from '@/modules/Roleplay/Scene/Service/SceneRoofHatch';
import { sceneObstacleTop, sceneWallTop } from '@/modules/Roleplay/Scene/Service/SceneCeiling';
import type { SceneRampSlope } from '@/modules/Roleplay/Scene/Dto/SceneRampSlope';
import {
  isSceneDeck,
  isSceneRamp,
  isSceneRoof,
  isWalkableRoof,
  sceneDeckClearance,
  sceneRampSlope,
  sceneSlopeElevation,
  sceneSurfaceElevation,
} from '@/modules/Roleplay/Scene/Service/SceneHeight';
import { sceneRotation } from '@/modules/Roleplay/Scene/Service/SceneRotation';
import { sceneSurfaceSpecOf } from '@/modules/Roleplay/Scene/Service/SceneSurfaceSpec';

const { difference, intersection } = polygonClipping;

/**
 * Круглое тело на уровне: чужая фигура, которую навмеш обходит.
 *
 * Радиус — физическое тело; запас агента навмеш добавляет сам. Отметка
 * решает, какой уровень режется: тело на полу не закрывает настил над ним.
 */
export interface SceneNavBody {
  /** Поле, к которому относится тело. */
  boardId: number;
  x: number;
  y: number;
  /** Радиус тела в единицах сцены. */
  radius: number;
  /** Отметка уровня над нулём поля. */
  elevation: number;
}

/** Настройки построения навигации. */
export interface SceneNavigationOptions {
  /** Радиус агента в единицах сцены; по умолчанию — радиус манекена. */
  agentRadius?: number;
  /** Чужие фигуры: режут проход на своём уровне. */
  bodies?: readonly SceneNavBody[];
  /** Уровень старта: 0 — земля, больше — настил. По умолчанию земля. */
  fromLevel?: number;
  /** Уровень цели: 0 — земля, больше — настил. Без него берётся верхний. */
  toLevel?: number;
  /**
   * Личный предел шага актора в единицах сцены.
   *
   * Без него работают общие пороги навмеша (`walk`/`climb`/`drop`). С ним
   * проходимы любые звенья с перепадом не больше предела: метка навмеша
   * физическая, а полоса — личная.
   */
  maxStep?: number;
  /**
   * Цена смены уровня в единицах пути; без неё — общие константы навмеша.
   *
   * Маршрут ищется по длине, а действия тратят ОД: подъём на стол — это
   * отдельная карточка, а не бесплатный крюк. Цена ставит переход в те же
   * единицы, что и путь, чтобы A* сравнивал обход с подъёмом.
   */
  levelCost?: (delta: number) => number;
}

/** Ребро треугольника для склейки соседей. */
interface NavEdge {
  id: number;
  triangle: number;
  a: ScenePoint;
  b: ScenePoint;
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/** Общий участок двух рёбер. */
interface NavPortal {
  left: ScenePoint;
  right: ScenePoint;
  length: number;
}

/** Направленный переход между треугольниками через портал. */
interface NavArc {
  from: number;
  to: number;
  mid: ScenePoint;
  /** Переход между уровнями; у обычного звена — `null`. */
  transition: SceneNavTransition | null;
}

/** Участок цепочки треугольников на одном уровне. */
interface NavLevelRun {
  level: number;
  elevation: number;
  slope: SceneRampSlope | null;
  triangles: number[];
}

/** Минимальная двоичная куча для A*. */
class MinHeap {
  private readonly indexes: number[] = [];

  private readonly priorities: number[] = [];

  /** Добавляет вершину. */
  push(index: number, priority: number): void {
    this.indexes.push(index);
    this.priorities.push(priority);
    let child = this.indexes.length - 1;
    while (child > 0) {
      const parent = (child - 1) >> 1;
      if (this.priorities[parent] <= this.priorities[child]) {
        break;
      }

      this.swap(parent, child);
      child = parent;
    }
  }

  /** Забирает вершину с наименьшим приоритетом. */
  pop(): number | null {
    if (this.indexes.length === 0) {
      return null;
    }

    const top = this.indexes[0];
    const lastIndex = this.indexes.length - 1;
    this.swap(0, lastIndex);
    this.indexes.pop();
    this.priorities.pop();

    let parent = 0;
    for (;;) {
      const left = parent * 2 + 1;
      const right = left + 1;
      let smallest = parent;
      if (left < this.indexes.length && this.priorities[left] < this.priorities[smallest]) {
        smallest = left;
      }
      if (right < this.indexes.length && this.priorities[right] < this.priorities[smallest]) {
        smallest = right;
      }
      if (smallest === parent) {
        break;
      }

      this.swap(parent, smallest);
      parent = smallest;
    }

    return top;
  }

  /** Есть ли ещё вершины. */
  get size(): number {
    return this.indexes.length;
  }

  private swap(left: number, right: number): void {
    [this.indexes[left], this.indexes[right]] = [this.indexes[right], this.indexes[left]];
    [this.priorities[left], this.priorities[right]] = [this.priorities[right], this.priorities[left]];
  }
}

/**
 * Навигационная сетка сцены.
 *
 * Проходимая область собирается из террейна и опор булевыми операциями,
 * препятствия и основания декора вычитаются. Каждый регион одинаковой
 * скорости триангулируется, треугольники склеиваются по общим рёбрам, маршрут
 * ищется A* и спрямляется проверкой видимости. Это не occupancy-сетка света:
 * у навигации своя геометрия и явные скорости элементов.
 */
export class SceneNavigationService {
  /**
   * Сетки по полям: маршрут через этажи строится сразу по нескольким полям,
   * поэтому кэш не может быть один.
   */
  private readonly caches = new Map<number, { key: string; mesh: SceneNavMesh | null }>();

  /** Габариты контура региона: отсекают проверку полигона для далёких точек. */
  private readonly regionBounds = new WeakMap<
    SceneNavRegion,
    { x: number; y: number; width: number; height: number }
  >();

  /** Габариты вырезов: точка далеко от дыры не должна обходить её контур. */
  private readonly holeBounds = new WeakMap<ScenePoint[], { x: number; y: number; width: number; height: number }>();

  constructor(private readonly geometry: SceneGeometryService = new SceneGeometryService()) {}

  /** Строит навигацию по активному полю; результат кэшируется. */
  build(
    board: SceneBoard,
    elements: readonly SceneElement[],
    resolution: number,
    options: SceneNavigationOptions = {},
  ): SceneNavMesh | null {
    const agentRadius = Math.max(1, options.agentRadius ?? resolution * SCENE_NAVIGATION.agentRadiusIpari);
    const bodies = options.bodies ?? [];
    const key = this.cacheKeyOf(board, elements, resolution, agentRadius, bodies);
    const cached = this.caches.get(board.id);
    if (cached !== undefined && cached.key === key) {
      return cached.mesh;
    }

    const started = performance.now();
    const mesh = this.buildNow(board, elements, resolution, agentRadius, bodies);
    scenePerfTraceService.record(
      'navmesh',
      performance.now() - started,
      `поле ${board.id}: ${mesh?.triangles.length ?? 0} треугольников`,
    );
    this.caches.set(board.id, { key, mesh });

    return mesh;
  }

  /** Строит маршрут между точками активного поля. */
  route(
    board: SceneBoard,
    elements: readonly SceneElement[],
    resolution: number,
    from: ScenePoint,
    to: ScenePoint,
    options: SceneNavigationOptions = {},
  ): SceneNavRoute | null {
    const mesh = this.build(board, elements, resolution, options);
    if (mesh === null) {
      return null;
    }

    return this.routeOn(mesh, from, to, options);
  }

  /** Маршрут по уже построенной сетке. */
  routeOn(
    mesh: SceneNavMesh,
    from: ScenePoint,
    to: ScenePoint,
    options: SceneNavigationOptions = {},
  ): SceneNavRoute | null {
    const startLevel = options.fromLevel ?? 0;
    let start = this.locate(mesh, from, startLevel);
    if (start < 0) {
      start = this.locateTop(mesh, from);
    }
    if (start < 0) {
      start = this.nearestTriangle(mesh, from, startLevel);
    }

    let goal = options.toLevel === undefined ? this.locateTop(mesh, to) : this.locate(mesh, to, options.toLevel);
    if (goal < 0) {
      goal = this.nearestTriangle(mesh, to, options.toLevel ?? 0);
    }
    if (start < 0 || goal < 0) {
      return null;
    }

    const startTriangle = mesh.triangles[start];
    const goalTriangle = mesh.triangles[goal];
    // Непроходимая точка клика заменяется ближайшей точкой треугольника, а не
    // его центроидом: центроид квантует цель ячейкой триангуляции, из-за чего
    // манекен встаёт на ощутимом расстоянии и не поддвигается повторным кликом.
    const startPoint =
      this.speedAt(mesh, from, startTriangle.level) > 0
        ? from
        : this.closestPointOnTriangle(from, startTriangle.points);
    const goalPoint =
      this.speedAt(mesh, to, goalTriangle.level) > 0 ? to : this.closestPointOnTriangle(to, goalTriangle.points);
    const findStarted = performance.now();
    const chain = this.findChain(mesh, start, goal, startPoint, goalPoint, options.maxStep, options.levelCost);
    if (chain === null) {
      scenePerfTraceService.record('route.find', performance.now() - findStarted, 'путь не найден');

      return null;
    }
    scenePerfTraceService.record('route.find', performance.now() - findStarted, `${chain.length} треугольников`);

    const buildStarted = performance.now();
    const built = this.buildRoute(mesh, chain, startPoint, goalPoint, options.levelCost);
    scenePerfTraceService.record('route.build', performance.now() - buildStarted, `цепочка ${chain.length}`);

    return built;
  }

  /**
   * Собирает маршрут по цепочке: режет её на участки одного уровня, спрямляет
   * каждый отдельно и считает стоимость.
   *
   * Спрямление через границу уровней запрещено: прямой отрезок «по настилу и
   * под ним» обошёл бы портал подъёма. Поэтому воронка работает внутри
   * участка, а стык уровней — общая точка на портале.
   */
  private buildRoute(
    mesh: SceneNavMesh,
    chain: readonly number[],
    from: ScenePoint,
    to: ScenePoint,
    levelCost?: (delta: number) => number,
  ): SceneNavRoute | null {
    const runs = this.levelRuns(mesh, chain);
    const segments: SceneNavSegment[] = [];
    let start = from;
    for (let index = 0; index < runs.length; index += 1) {
      const run = runs[index];
      const last = index === runs.length - 1;
      const end = last
        ? to
        : this.portalMidpoint(mesh, run.triangles[run.triangles.length - 1], runs[index + 1].triangles[0]);
      if (end === null) {
        return null;
      }

      const path = this.funnel(mesh, run.triangles, start, end);
      const points = this.dedupe(this.smooth(mesh, path, run.level));
      const previous = index === 0 ? undefined : runs[index - 1].triangles[runs[index - 1].triangles.length - 1];
      const link =
        previous === undefined
          ? undefined
          : mesh.triangles[previous].links.find((candidate) => candidate.to === run.triangles[0]);
      segments.push(...this.splitSegments(mesh, points, run.level, run.elevation, run.slope, link?.transition ?? null));
      start = end;
    }

    if (segments.length === 0) {
      return null;
    }

    const measureStarted = performance.now();
    const measured = this.measure(mesh, segments, levelCost);
    scenePerfTraceService.record('route.measure', performance.now() - measureStarted, `${segments.length} участков`);

    return measured;
  }

  /** Режет цепочку на участки одного уровня. */
  private levelRuns(mesh: SceneNavMesh, chain: readonly number[]): NavLevelRun[] {
    const runs: NavLevelRun[] = [];
    for (const triangle of chain) {
      const level = mesh.triangles[triangle].level;
      const last = runs[runs.length - 1];
      if (last !== undefined && last.level === level) {
        last.triangles.push(triangle);
        continue;
      }

      runs.push({
        level,
        elevation: mesh.triangles[triangle].elevation,
        slope: mesh.regions.find((region) => region.level === level)?.slope ?? null,
        triangles: [triangle],
      });
    }

    return runs;
  }

  /** Середина общего портала двух треугольников; null — звена нет. */
  private portalMidpoint(mesh: SceneNavMesh, from: number, to: number): ScenePoint | null {
    const link = mesh.triangles[from].links.find((candidate) => candidate.to === to);
    if (link === undefined) {
      return null;
    }

    return [(link.left[0] + link.right[0]) / 2, (link.left[1] + link.right[1]) / 2];
  }

  /**
   * Делит участок уровня на открытые и закрытые настилом куски.
   *
   * Так линия маршрута приглушается только там, где действительно идёт под
   * мостом, а не целиком из-за одного пересечения.
   */
  private splitSegments(
    mesh: SceneNavMesh,
    points: readonly ScenePoint[],
    level: number,
    elevation: number,
    slope: SceneRampSlope | null,
    transition: SceneNavTransition | null,
  ): SceneNavSegment[] {
    const segments: SceneNavSegment[] = [];
    // Пробы вдоль отрезка, а не только по его концам: иначе длинная прямая
    // под мостом целиком считалась бы закрытой.
    const step = Math.max(1, mesh.resolution * 0.5);
    let current: SceneNavSegment | null = null;
    for (let index = 1; index < points.length; index += 1) {
      const from = points[index - 1];
      const to = points[index];
      const length = this.distance(from, to);
      const pieces = Math.max(1, Math.ceil(length / step));
      for (let piece = 0; piece < pieces; piece += 1) {
        const t0 = piece / pieces;
        const t1 = (piece + 1) / pieces;
        const a: ScenePoint = [from[0] + (to[0] - from[0]) * t0, from[1] + (to[1] - from[1]) * t0];
        const b: ScenePoint = [from[0] + (to[0] - from[0]) * t1, from[1] + (to[1] - from[1]) * t1];
        const mid: ScenePoint = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
        const covered = mesh.regions.some((region) => region.level > level && this.regionContains(region, mid));
        if (current === null || current.covered !== covered) {
          const first = segments.length === 0;
          current = {
            boardId: mesh.boardId,
            level,
            elevation,
            slope,
            covered,
            transition: first ? transition : null,
            points: [a, b],
          };
          segments.push(current);
        } else {
          current.points.push(b);
        }
      }
    }

    return segments;
  }

  /** Собирает проходимые регионы по уровням. */
  private buildNow(
    board: SceneBoard,
    elements: readonly SceneElement[],
    resolution: number,
    agentRadius: number,
    bodies: readonly SceneNavBody[] = [],
  ): SceneNavMesh | null {
    const own = elements.filter((element) => element.boardId === board.id);
    const built = this.buildRegions(board, own, resolution, agentRadius, bodies);
    const regions = built.regions;
    if (regions.length === 0) {
      return null;
    }

    const triangles = this.triangulate(regions, resolution);
    if (triangles.length === 0) {
      return null;
    }

    this.link(triangles, resolution);
    this.connectLevels(triangles, regions, resolution, built.barriers);
    const maxSpeed = Math.max(...regions.map((region) => region.speed));

    return {
      boardId: board.id,
      triangles,
      regions,
      agentRadius,
      resolution,
      maxSpeed: Math.max(1, maxSpeed),
      bounds: { x: 0, y: 0, width: board.boundWidth, height: board.boundHeight },
    };
  }

  /**
   * Препятствия, которые перекрывают уровень настила.
   *
   * Уровень выше верхушки забора проходит над ним; стена дома выше марша
   * перекрывает марш. Берём самый низкий край уровня: если стена выше низкой
   * части лестницы, она режет и её.
   */
  private obstacleCuts(
    obstacleTops: readonly { top: number; polygon: Polygon }[],
    clipLow: number,
    step: number,
  ): Polygon[] {
    return obstacleTops.filter((obstacle) => obstacle.top > clipLow + step).map((obstacle) => obstacle.polygon);
  }

  /**
   * Площадка перехода стоит на верху марша, а не на полу поля.
   *
   * Под такой площадкой не пол, а шахта лестницы. Если оставить там базовый
   * слой, с верхней ступени в шахту можно спрыгнуть и остаться замурованным:
   * выхода из закрытой клетки марша нет.
   *
   * @param pad Площадка перехода.
   * @param elements Элементы поля.
   * @param base Разрешение сцены.
   *
   * @returns true, если под площадкой лежит наклонный марш.
   */
  private landingAboveFlight(pad: SceneElement, elements: readonly SceneElement[], base: number): boolean {
    if (pad.shape.type !== 'rect') {
      return false;
    }

    const center: ScenePoint = [pad.shape.x + pad.shape.w / 2, pad.shape.y + pad.shape.h / 2];
    const step = base * SCENE_NAVIGATION.stepIpari;

    return elements.some(
      (element) =>
        element.boardId === pad.boardId &&
        isSceneRamp(element) &&
        sceneSurfaceElevation(element) > step &&
        this.geometry.contains(element.shape, center, 1, sceneRotation(element)),
    );
  }

  /**
   * Собирает непересекающиеся регионы по уровням.
   *
   * Базовый слой — террейн и опоры на земле: верхний элемент задаёт скорость.
   * Настил выше `stepIpari` становится отдельным уровнем и не прячет то, что
   * под ним: вода и берег остаются проходимыми, если зазор не меньше роста
   * тела. Настил ниже шага — обычная замена пола, как раньше.
   */
  private buildRegions(
    board: SceneBoard,
    elements: readonly SceneElement[],
    resolution: number,
    agentRadius: number,
    bodies: readonly SceneNavBody[] = [],
  ): { regions: SceneNavRegion[]; barriers: { top: number; polygon: Polygon }[] } {
    const frame = this.rectPolygon(
      agentRadius,
      agentRadius,
      board.boundWidth - agentRadius * 2,
      board.boundHeight - agentRadius * 2,
    );
    if (frame === null) {
      return { regions: [], barriers: [] };
    }

    const base = Math.max(1, resolution);
    const step = base * SCENE_NAVIGATION.stepIpari;
    const blockerPad = agentRadius + SCENE_NAVIGATION.obstacleMargin;
    const bodyHeight = base * SCENE_NAVIGATION.bodyHeightIpari;
    const blockers: Polygon[] = [];
    const carves: Polygon[] = [];
    /** Открытые проёмы режут и расширенный слой стен, иначе остаётся щель в 1 единицу. */
    const expandedCarves: Polygon[] = [];
    const hasPassages = elements.some(
      (element) =>
        element.kind === 'opening' && element.props.state === 'open' && (element.props.kind ?? 'door') !== 'window',
    );
    const exactBlockers: Polygon[] = [];
    /** Площадки перехода: твёрдый пол верхней ступени, а не проём в стене. */
    const landingPads: Polygon[] = [];
    /** Колодцы лестниц: их запас тела не действует под площадкой верхней ступени. */
    const wellBlockers: Polygon[] = [];
    const positives: { element: SceneElement; speed: number }[] = [];
    const decks: {
      element: SceneElement;
      speed: number;
      elevation: number;
      slope: SceneRampSlope | null;
      surface: SceneNavSurface;
      frame: SceneDeckFrame | null;
      railBlocks: Polygon[];
      blockers: Polygon[];
      /** Низ уровня: по нему решается, какие препятствия его перекрывают. */
      clipLow: number;
    }[] = [];
    const rails: {
      speed: number;
      elevation: number;
      slope: SceneRampSlope | null;
      surface: SceneNavSurface;
      frame: SceneDeckFrame | null;
      ring: ScenePoint[];
      blockers: Polygon[];
      order: number;
      id: number;
      /** Низ перил: по нему режется полоса стеной. */
      clipLow: number;
    }[] = [];
    const levelBlockers: { elevation: number; polygon: Polygon }[] = [];
    /** Препятствия с верхом: стены и мебель, которые нельзя пройти по настилу. */
    const obstacleTops: { top: number; polygon: Polygon }[] = [];
    /** Верхимые верхушки предметов: стол, кровать, ящик с `climbable`. */
    const furnitureTops: { element: SceneElement; top: number; speed: number }[] = [];

    for (const element of elements) {
      if (element.kind === 'obstacle') {
        // Верхушка выводится из spec, а не из подтипа мебели: произвольному
        // препятствию достаточно `props.climbable`, новый тип не нужен.
        const spec = sceneSurfaceSpecOf(element, elements, resolution);
        if (spec.walkable && spec.slope === null && spec.elevation > 0) {
          furnitureTops.push({ element, top: spec.elevation, speed: spec.speed });
        }

        if (element.props.blocksMovement !== false) {
          const blocker = this.polygonOf(element, resolution, blockerPad);
          if (blocker !== null) {
            blockers.push(blocker);
            if (hasPassages) {
              const exact = this.polygonOf(element, resolution, agentRadius);
              if (exact !== null) exactBlockers.push(exact);
            }
            levelBlockers.push({ elevation: sceneSurfaceElevation(element), polygon: blocker });
            // Верх препятствия нужен настилам: стена дома не должна давать
            // сойти с лестницы или перил наружу. У стены верх задаёт потолок
            // пола, а не собственная высота.
            const top =
              element.shape.type === 'wall' ? sceneWallTop(element, elements, resolution) : sceneObstacleTop(element);
            obstacleTops.push({ top, polygon: blocker });
          }
        }
        continue;
      }

      if (element.kind === 'decor') {
        const spec = sceneSurfaceSpecOf(element, elements, resolution);
        if (spec.walkable && spec.slope === null && spec.elevation > 0) {
          furnitureTops.push({ element, top: spec.elevation, speed: spec.speed });
        }
        const blocker = this.decorBlocker(element, resolution, blockerPad);
        if (blocker !== null) {
          blockers.push(blocker);
          if (hasPassages) {
            const exact = this.decorBlocker(element, resolution, agentRadius);
            if (exact !== null) exactBlockers.push(exact);
          }
        }
        continue;
      }

      if (element.kind === 'opening') {
        const shape = this.polygonOf(element, resolution, agentRadius);
        if (shape === null) continue;
        const expandedShape = this.polygonOf(element, resolution, blockerPad) ?? shape;
        // Площадка перехода — не дверь в стене: это верхняя ступень марша,
        // помеченная ромбом. Стены и мебель она не режет: вырез площадки с
        // запасом радиуса тела прорезал бы соседнюю стену и пол под ней.
        if (element.shape.type === 'rect' && element.props.kind === 'stairs' && element.targetBoardId !== null) {
          landingPads.push(shape);
          // Над маршем площадка — дверь, а не пол: под ней шахта лестницы.
          // Оставить там базовый слой значит позволить спрыгнуть с верхней
          // ступени в закрытую клетку марша и застрять без выхода.
          if (this.landingAboveFlight(element, elements, base)) {
            blockers.push(shape);
          }
          continue;
        }
        // Окно не проход даже открытым: створка открывает вид, а не стену.
        // Дверь, ворота, лестница и телепорт при открытии вырезают проход.
        const passable = element.props.kind !== 'window';
        if (element.props.state === 'open' && passable) {
          carves.push(...this.passageCarves(element, elements, resolution, agentRadius));
          if (hasPassages) expandedCarves.push(...this.passageCarves(element, elements, resolution, blockerPad));
        } else {
          // Колодец — лестничный проём без пары полей. Он остаётся
          // препятствием, но под площадкой верхней ступени провала нет:
          // площадка и есть твёрдый верх марша, поэтому запас её тела снимает
          // запас колодца, а не режет стены вокруг.
          if (element.props.kind === 'stairs' && element.targetBoardId === null && element.shape.type === 'rect') {
            wellBlockers.push(shape);
          } else {
            blockers.push(expandedShape);
            if (hasPassages) exactBlockers.push(shape);
          }
          levelBlockers.push({ elevation: sceneSurfaceElevation(element), polygon: expandedShape });
        }
        continue;
      }

      if (element.kind === 'terrain' || element.kind === 'support') {
        // Обычная крыша — потолок, а не пол: по ней не ходят, поверхности она
        // не даёт. Проходимая крыша идёт путём настила.
        if (isSceneRoof(element) && !isWalkableRoof(element)) {
          continue;
        }

        const speed = this.speedOf(element);
        const elevation = sceneSurfaceElevation(element);
        const deck = isSceneDeck(element);
        const surface = this.surfaceOf(element);
        // У крыши нет торцов настила: на неё заходят с любой стороны, где
        // рядом лестница. Рамка нужна мосту, съезду и лестнице с перилами.
        const deckFrame = deck && !isWalkableRoof(element) ? sceneDeckFrame(element) : null;
        // Перила — у моста и съезда всегда, у лестницы по свойству: марш может
        // идти в клетке стен, и полосы перил отрезали бы его по краям.
        const railed =
          element.props.kind === 'bridge' ||
          element.props.kind === 'ramp' ||
          (element.props.kind === 'stairs' && element.props.railing === true);
        const railShare = sceneDeckRailShare(element);
        const railBlocks =
          deckFrame === null || !railed
            ? []
            : sceneDeckRailPolygons(deckFrame, resolution, agentRadius, railShare).map((ring) => [ring] as Polygon);
        const railRings =
          deckFrame === null || !railed ? [] : sceneDeckRailPolygons(deckFrame, resolution, 0, railShare);
        const slope = isSceneRamp(element) ? sceneRampSlope(element, elements, resolution) : null;
        const railElevation = elevation + sceneDeckRailHeight(resolution);
        const railSlope = slope === null ? null : sceneDeckRailSlope(slope, resolution);

        // Настил отдельный уровень, если он выше шага над полем или если под
        // ним есть место для тела: мост через врезанное русло стоит на уровне
        // берега, но над водой он всё равно потолок.
        const clearance = deck ? sceneDeckClearance(element, elements, resolution) : 0;
        if (deck && (elevation > step || clearance >= bodyHeight)) {
          // Под настилом закрыты только те полосы, где просвет меньше роста
          // тела: у моста через реку это торцы на берегу, а вода под серединой
          // остаётся проходимой. У съезда закрыта низкая часть.
          if (isSceneRamp(element)) {
            const rampBlocker = sceneRampBaseBlocker(element, elements, resolution, agentRadius);
            if (rampBlocker !== null) {
              blockers.push([rampBlocker]);
            }
          } else {
            for (const band of sceneDeckBaseBlockers(element, elements, resolution, agentRadius)) {
              blockers.push([band]);
            }
          }
          if (speed > 0) {
            const deckBlockers = levelBlockers
              .filter((blocker) => Math.abs(blocker.elevation - elevation) <= step)
              .map((blocker) => blocker.polygon);
            decks.push({
              element,
              speed,
              elevation,
              slope,
              surface,
              frame: deckFrame,
              railBlocks,
              blockers: deckBlockers,
              clipLow: slope === null ? elevation : Math.min(slope.low, slope.high),
            });
            for (const ring of railRings) {
              rails.push({
                speed,
                elevation: railElevation,
                slope: railSlope,
                surface,
                frame: deckFrame,
                ring,
                blockers: deckBlockers,
                order: element.sortOrder,
                id: element.id,
                clipLow: railSlope === null ? railElevation : Math.min(railSlope.low, railSlope.high),
              });
            }
          }
          continue;
        }

        if (speed <= 0) {
          const blocker = this.polygonOf(element, resolution, blockerPad);
          if (blocker !== null) {
            blockers.push(blocker);
            if (hasPassages) {
              const exact = this.polygonOf(element, resolution, agentRadius);
              if (exact !== null) exactBlockers.push(exact);
            }
          }
        } else {
          // Настил на уровне пола: его перила закрывают свои полосы, а сам
          // настил остаётся обычной проходимой поверхностью.
          if (deck) {
            for (const block of railBlocks) {
              blockers.push(block);
            }
            const floorBlockers = levelBlockers
              .filter((blocker) => Math.abs(blocker.elevation - elevation) <= step)
              .map((blocker) => blocker.polygon);
            for (const ring of railRings) {
              rails.push({
                speed,
                elevation: railElevation,
                slope: railSlope,
                surface,
                frame: deckFrame,
                ring,
                blockers: floorBlockers,
                order: element.sortOrder,
                id: element.id,
                clipLow: railSlope === null ? railElevation : Math.min(railSlope.low, railSlope.high),
              });
            }
          }
          positives.push({ element, speed });
        }
      }
    }

    // Чужие фигуры: тело на полу режет базовый слой, тело на настиле — только
    // свой настил. Иначе фигура на крыше закрыла бы пол под ней.
    for (const body of bodies) {
      if (body.boardId !== board.id) {
        continue;
      }

      const polygon = this.circlePolygon([body.x, body.y], body.radius + agentRadius);
      if (polygon === null) {
        continue;
      }
      if (Math.abs(body.elevation) <= step) {
        blockers.push(polygon);
      }
      levelBlockers.push({ elevation: body.elevation, polygon });
    }

    let blocked = this.unionMany(blockers);
    if (wellBlockers.length > 0) {
      const wells =
        landingPads.length > 0
          ? this.subtract(this.unionMany(wellBlockers), this.unionMany(landingPads))
          : this.unionMany(wellBlockers);
      blocked = this.unionMany([...this.polygonsOf(blocked), ...wells]);
    }
    if (hasPassages) {
      if (expandedCarves.length > 0) {
        blocked = this.subtract(blocked, this.unionMany(expandedCarves));
      }
      // Точный слой стен возвращает проёму серверную ширину: расширенный
      // слой нужен только на округление и не должен пускать центр в стену у
      // косяка. Без него вырез расширенного слоя оставлял бы 1-единичную
      // перемычку поперёк проёма.
      if (exactBlockers.length > 0) {
        let exactBlocked = this.unionMany(exactBlockers);
        if (carves.length > 0) {
          exactBlocked = this.subtract(exactBlocked, this.unionMany(carves));
        }
        if (exactBlocked.length > 0) {
          blocked = this.unionMany([...this.polygonsOf(blocked), ...this.polygonsOf(exactBlocked)]);
        }
      }
    } else if (carves.length > 0) {
      blocked = this.subtract(blocked, this.unionMany(carves));
    }

    positives.sort(
      (left, right) =>
        this.priority(left.element) - this.priority(right.element) ||
        right.element.sortOrder - left.element.sortOrder ||
        right.element.id - left.element.id,
    );

    const regions: SceneNavRegion[] = [];
    let covered: MultiPolygon = [];
    const roofHatches = sceneRoofHatches(elements, resolution);
    for (const positive of positives) {
      const shape = this.polygonOf(positive.element, resolution, 0);
      if (shape === null) {
        continue;
      }

      let region = this.subtract([shape], covered);
      region = this.subtract(region, blocked);
      region = this.intersect(region, [frame]);
      this.pushRegions(regions, region, positive.speed, 0, 0);
      covered = this.unionMany([...this.polygonsOf(covered), shape]);
    }

    // Настилы и их перила снизу вверх: уровень — это высота, а не порядок
    // создания. Перила выше настила на `railHeightIpari`, поэтому попадают
    // на следующий уровень.
    const levelEntries: {
      polygon: MultiPolygon;
      speed: number;
      elevation: number;
      slope: SceneRampSlope | null;
      rail: boolean;
      surface: SceneNavSurface;
      frame: SceneDeckFrame | null;
      order: number;
      id: number;
    }[] = [];

    for (const deck of decks) {
      const shape = this.polygonOf(deck.element, resolution, 0);
      if (shape === null) {
        continue;
      }

      let region: MultiPolygon = [shape];
      // Люк — настоящая дыра в настиле крыши: с крыши в него спускаются на
      // марш, а не ходят поверх ступеней.
      const hatches = roofHatches.filter((hatch) => hatch.roofId === deck.element.id);
      if (hatches.length > 0) {
        region = this.subtract(
          region,
          hatches.map((hatch) => [hatch.polygon] as Polygon),
        );
      }
      if (deck.blockers.length > 0) {
        region = this.subtract(region, this.unionMany(deck.blockers));
      }
      if (deck.railBlocks.length > 0) {
        region = this.subtract(region, this.unionMany(deck.railBlocks));
      }
      // Стена выше настила перекрывает его: иначе с марша или перил можно
      // сойти прямо в стену. Высокий мост над низким забором остаётся целым.
      const deckCuts = this.obstacleCuts(obstacleTops, deck.clipLow, step);
      if (deckCuts.length > 0) {
        region = this.subtract(region, deckCuts);
      }
      region = this.intersect(region, [frame]);
      levelEntries.push({
        polygon: region,
        speed: deck.speed,
        elevation: deck.elevation,
        slope: deck.slope,
        rail: false,
        surface: deck.surface,
        frame: deck.frame,
        order: deck.element.sortOrder,
        id: deck.element.id,
      });
    }

    for (const rail of rails) {
      let region: MultiPolygon = [[rail.ring]];
      if (rail.blockers.length > 0) {
        region = this.subtract(region, this.unionMany(rail.blockers));
      }
      const railCuts = this.obstacleCuts(obstacleTops, rail.clipLow, step);
      if (railCuts.length > 0) {
        region = this.subtract(region, railCuts);
      }
      region = this.intersect(region, [frame]);
      levelEntries.push({
        polygon: region,
        speed: rail.speed,
        elevation: rail.elevation,
        slope: rail.slope,
        rail: true,
        surface: rail.surface,
        frame: rail.frame,
        order: rail.order,
        id: rail.id,
      });
    }

    // Верх мебели — такой же уровень, как настил: на него входят с земли
    // шагом или лазанием и спрыгивают обратно.
    for (const item of furnitureTops) {
      const shape = this.polygonOf(item.element, resolution, 0);
      if (shape === null) {
        continue;
      }

      let region = this.intersect([shape], [frame]);
      const cuts = this.obstacleCuts(obstacleTops, item.top, step);
      if (cuts.length > 0) {
        region = this.subtract(region, cuts);
      }
      levelEntries.push({
        polygon: region,
        speed: item.speed,
        elevation: item.top,
        slope: null,
        rail: false,
        surface: 'furniture',
        frame: null,
        order: item.element.sortOrder,
        id: item.element.id,
      });
    }

    levelEntries.sort(
      (left, right) =>
        left.elevation - right.elevation ||
        Number(left.rail) - Number(right.rail) ||
        left.order - right.order ||
        left.id - right.id,
    );
    levelEntries.forEach((entry, index) => {
      this.pushRegions(
        regions,
        entry.polygon,
        entry.speed,
        index + 1,
        entry.elevation,
        entry.slope,
        entry.rail,
        entry.frame,
        entry.surface,
      );
    });

    return { regions, barriers: obstacleTops };
  }

  /** Превращает булеву геометрию в регионы с уровнем и высотой. */
  private pushRegions(
    regions: SceneNavRegion[],
    geometry: MultiPolygon,
    speed: number,
    level: number,
    elevation: number,
    slope: SceneRampSlope | null = null,
    rail = false,
    frame: SceneDeckFrame | null = null,
    surface: SceneNavSurface = 'ground',
  ): void {
    for (const polygon of geometry) {
      if (polygon.length === 0) continue;
      const outer = this.normalizeRing(polygon[0]);
      if (outer.length < 3) continue;
      regions.push({
        speed,
        level,
        elevation,
        slope,
        rail,
        surface,
        frame,
        outer,
        holes: polygon
          .slice(1)
          .map((ring) => this.normalizeRing(ring))
          .filter((ring) => ring.length >= 3),
      });
    }
  }

  /**
   * Связывает уровни порталами по контуру настила.
   *
   * Точка на краю настила ищет треугольник нижнего уровня снаружи: землю или
   * настил ниже. Перепад решает тип перехода: в пределах `stepIpari` — шаг, до
   * `climbIpari` — подъём, до `dropIpari` вниз — спуск. Больше — звена нет, и
   * настил доступен только через съезд или другой настил. Соседние точки
   * одного треугольника склеиваются в один портал.
   */
  private connectLevels(
    triangles: SceneNavTriangle[],
    regions: readonly SceneNavRegion[],
    resolution: number,
    barriers: readonly { top: number; polygon: Polygon }[] = [],
  ): void {
    const base = Math.max(1, resolution);
    const step = base * SCENE_NAVIGATION.stepIpari;
    const climb = base * SCENE_NAVIGATION.climbIpari;
    const drop = base * SCENE_NAVIGATION.dropIpari;
    const offsets = [1, base * 0.25, base * 0.5, base, base * 1.5 + 1];
    const levels = new Map<number, { elevation: number; slope: SceneRampSlope | null }>();
    for (const region of regions) {
      if (!levels.has(region.level)) {
        levels.set(region.level, { elevation: region.elevation, slope: region.slope });
      }
    }

    for (const region of regions) {
      if (region.level === 0) {
        continue;
      }

      // Контур региона и его вырезы — одна граница уровня. Люк в проходимой
      // крыше связывает настил с маршем под ним; у остальных настилов вырезы
      // (перила, препятствия на настиле) остаются прежними: спрыгивать через
      // них вниз нельзя.
      const rings = region.surface === 'roof' ? [region.outer, ...region.holes] : [region.outer];
      for (const ring of rings) {
        const hole = ring !== region.outer;
        const clockwise = this.signedArea(ring) < 0;
        for (let edge = 0; edge < ring.length; edge += 1) {
          const a = ring[edge];
          const b = ring[(edge + 1) % ring.length];
          const length = this.distance(a, b);
          if (length <= SCENE_NAVIGATION.linkEpsilon) {
            continue;
          }

          // Верхний торец съезда не обрывается вниз: под ним пол, а не край
          // настила. Но если прямо над торцом лежит уровень — крыша или настил
          // выше, — марш в него упирается: лестница внутри дома так выходит на
          // проходимую крышу.
          if (!hole && region.slope !== null) {
            const edgeMid: ScenePoint = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
            if (this.distance(edgeMid, region.slope.to) <= base * 0.5) {
              const stairs = this.locateLevel(triangles, edgeMid, region.level);
              const upperTriangle = this.locateAbove(triangles, edgeMid, region.level);
              if (stairs >= 0 && upperTriangle >= 0) {
                const lower = this.levelElevation(levels.get(region.level), edgeMid);
                const upper = this.levelElevation(levels.get(triangles[upperTriangle].level), edgeMid);
                const delta = upper - lower;
                const up = this.transitionType(delta, step, climb, drop);
                const down = this.transitionType(-delta, step, climb, drop);
                if (up !== null || down !== null) {
                  this.addLevelLink(triangles, upperTriangle, stairs, a, b, up, down, delta);
                }
              }

              continue;
            }
          }

          // Перила стоят по длинным сторонам, вход — с торцов. Уровень перил
          // соединяется только длинными сторонами, уровень настила — только
          // торцами: иначе A* перескочил бы перила как обычный край. У выреза
          // торцов нет.
          if (!hole && region.frame !== null) {
            const end = sceneDeckEndEdge(region.frame, a, b);
            if (region.rail ? end : !end) {
              continue;
            }
          }

          const dx = (b[0] - a[0]) / length;
          const dy = (b[1] - a[1]) / length;
          const sign = clockwise ? -1 : 1;
          const normal: ScenePoint = [sign * dy, -sign * dx];
          const inward: ScenePoint = hole ? normal : [-normal[0], -normal[1]];
          const outward: ScenePoint = [-inward[0], -inward[1]];
          const samples = Math.max(1, Math.ceil(length / base));
          let group: { below: number; deckTriangle: number; from: ScenePoint; to: ScenePoint } | null = null;
          const flush = (): void => {
            if (group === null) {
              return;
            }

            const mid: ScenePoint = [(group.from[0] + group.to[0]) / 2, (group.from[1] + group.to[1]) / 2];
            const above = this.levelElevation(levels.get(region.level), mid);
            const belowLevel = triangles[group.below].level;
            const below = this.levelElevation(levels.get(belowLevel), mid);
            const delta = above - below;
            // Переход направленный: вверх — `climb`, вниз — `drop`. Один и тот
            // же перепад не может быть одновременно подъёмом и спуском, поэтому
            // звено пишется в каждую сторону со своим типом и знаком.
            const up = this.transitionType(delta, step, climb, drop);
            const down = this.transitionType(-delta, step, climb, drop);
            if (up !== null || down !== null) {
              this.addLevelLink(triangles, group.deckTriangle, group.below, group.from, group.to, up, down, delta);
            }
            group = null;
          };

          for (let sample = 0; sample <= samples; sample += 1) {
            const t = sample / samples;
            const point: ScenePoint = [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t];
            const deckTriangle = this.locateLevel(
              triangles,
              [point[0] + inward[0], point[1] + inward[1]],
              region.level,
            );
            let below = -1;
            let reached = 0;
            for (const offset of offsets) {
              below = this.locateBelow(
                triangles,
                [point[0] + outward[0] * offset, point[1] + outward[1] * offset],
                region.level,
              );
              if (below >= 0) {
                reached = offset;
                break;
              }
            }
            if (deckTriangle < 0 || below < 0) {
              flush();
              continue;
            }

            // Стена выше настила рвёт звено: проба «снаружи» иначе перескочила
            // бы через неё и нашла землю по другую сторону. Именно так с
            // верхней площадки лестницы открывался спуск сквозь стену дома.
            if (this.linkBlocked(point, outward, reached, region, barriers, step)) {
              flush();
              continue;
            }

            if (group !== null && group.below === below && group.deckTriangle === deckTriangle) {
              group.to = point;
              continue;
            }

            flush();
            group = { below, deckTriangle, from: point, to: point };
          }

          flush();
        }
      }
    }
  }

  /**
   * Перекрывает ли стена пробу от края настила наружу.
   *
   * Стена выше низкого края уровня отделяет настил от того, что лежит за
   * ней: земля за стеной — не спуск с настила, а другой мир. Сравнение идёт
   * с низом настила, поэтому у марша режется и его верхняя часть.
   *
   * @param from Край настила.
   * @param outward Направление пробы.
   * @param distance Длина пробы до найденного нижнего уровня.
   * @param region Уровень настила.
   * @param barriers Препятствия с верхом: стены и высокая мебель.
   * @param step Порог шага, единицы сцены.
   *
   * @returns true, если проба пересекает стену.
   */
  private linkBlocked(
    from: ScenePoint,
    outward: ScenePoint,
    distance: number,
    region: SceneNavRegion,
    barriers: readonly { top: number; polygon: Polygon }[],
    step: number,
  ): boolean {
    if (barriers.length === 0 || distance <= 0) {
      return false;
    }

    const low = region.slope === null ? region.elevation : Math.min(region.slope.low, region.slope.high);
    const to: ScenePoint = [from[0] + outward[0] * distance, from[1] + outward[1] * distance];

    return barriers.some(
      (barrier) =>
        barrier.top > low + step &&
        barrier.polygon.some((ring) => {
          for (let index = 1; index < ring.length; index += 1) {
            const [ax, ay] = ring[index - 1];
            const [bx, by] = ring[index];
            if (this.segmentsCross(from, to, [ax, ay], [bx, by])) {
              return true;
            }
          }

          return false;
        }),
    );
  }

  /** Строгое пересечение двух отрезков: касание концом не считается. */
  private segmentsCross(a: ScenePoint, b: ScenePoint, c: ScenePoint, d: ScenePoint): boolean {
    const side = (p: ScenePoint, q: ScenePoint, r: ScenePoint): number =>
      (q[0] - p[0]) * (r[1] - p[1]) - (q[1] - p[1]) * (r[0] - p[0]);
    const d1 = side(a, b, c);
    const d2 = side(a, b, d);
    const d3 = side(c, d, a);
    const d4 = side(c, d, b);

    return ((d1 > 0 && d2 < 0) || (d1 < 0 && d2 > 0)) && ((d3 > 0 && d4 < 0) || (d3 < 0 && d4 > 0));
  }

  /** Высота уровня в точке: у съезда — по наклону. */
  private levelElevation(
    level: { elevation: number; slope: SceneRampSlope | null } | undefined,
    point: ScenePoint,
  ): number {
    if (level === undefined) {
      return 0;
    }

    return level.slope === null ? level.elevation : sceneSlopeElevation(level.slope, point);
  }

  /** Самый высокий уровень ниже указанного, содержащий точку. */
  private locateBelow(triangles: readonly SceneNavTriangle[], point: ScenePoint, level: number): number {
    let best = -1;
    for (let index = 0; index < triangles.length; index += 1) {
      const triangle = triangles[index];
      if (triangle.level >= level || triangle.level <= (best < 0 ? -1 : triangles[best].level)) {
        continue;
      }
      if (this.inTriangle(point, triangle.points)) {
        best = index;
      }
    }

    return best;
  }

  /** Ближайший уровень выше указанного, содержащий точку. */
  private locateAbove(triangles: readonly SceneNavTriangle[], point: ScenePoint, level: number): number {
    let best = -1;
    for (let index = 0; index < triangles.length; index += 1) {
      const triangle = triangles[index];
      if (triangle.level <= level || triangle.rail) {
        continue;
      }
      if (best >= 0 && triangle.level >= triangles[best].level) {
        continue;
      }
      if (this.inTriangle(point, triangle.points)) {
        best = index;
      }
    }

    return best;
  }

  /** Тип перехода по перепаду; null — перепад слишком велик. */
  private transitionType(delta: number, step: number, climb: number, drop: number): SceneNavTransitionType | null {
    if (Math.abs(delta) <= step) {
      return 'walk';
    }
    if (delta > 0 && delta <= climb) {
      return 'climb';
    }
    if (delta < 0 && -delta <= drop) {
      return 'drop';
    }

    return null;
  }

  /** Двустороннее звено между уровнями. */
  /**
   * Добавляет звено между настилом и нижним уровнем.
   *
   * `up` — переход снизу вверх, `down` — сверху вниз. Направления
   * независимы: спуск может быть разрешён, когда подъём уже нет (настил выше
   * `climbIpari`, но в пределах `dropIpari`). Тогда звено существует только
   * в одну сторону, и маршрут не полезет наверх там, где не сможет.
   */
  private addLevelLink(
    triangles: SceneNavTriangle[],
    deck: number,
    base: number,
    from: ScenePoint,
    to: ScenePoint,
    up: SceneNavTransitionType | null,
    down: SceneNavTransitionType | null,
    delta: number,
  ): void {
    const length = this.distance(from, to);
    if (down !== null) {
      const transition: SceneNavTransition = { type: down, delta: -delta };
      triangles[deck].links.push({ to: base, left: from, right: to, length, transition });
    }
    if (up !== null) {
      const transition: SceneNavTransition = { type: up, delta };
      triangles[base].links.push({ to: deck, left: from, right: to, length, transition });
    }
  }

  /** Ориентированная площадь кольца. */
  private signedArea(points: readonly ScenePoint[]): number {
    let area = 0;
    for (let index = 0; index < points.length; index += 1) {
      const a = points[index];
      const b = points[(index + 1) % points.length];
      area += a[0] * b[1] - b[0] * a[1];
    }

    return area / 2;
  }

  /**
   * Триангулирует регионы; у каждой треугольной грани своя скорость.
   *
   * Регион режется сеткой перед `earcut`. Иначе вырез декора сшивается с
   * внешним контуром одним длинным разрезом: A* получает «шоссе» через
   * вырожденный треугольник, и маршрут уходит к дальнему концу выреза.
   * После нарезки разрез не длиннее ячейки, а сетка остаётся связной.
   */
  private triangulate(regions: readonly SceneNavRegion[], resolution: number): SceneNavTriangle[] {
    const triangles: SceneNavTriangle[] = [];
    const cell = Math.max(32, resolution * SCENE_NAVIGATION.triangulationCellIpari);
    for (const region of regions) {
      const polygon: Polygon = [region.outer, ...region.holes];
      const rings = [region.outer, ...region.holes];
      const bounds = this.boundsOfRing(region.outer);
      const spans = Math.ceil(bounds.width / cell) > 1 || Math.ceil(bounds.height / cell) > 1;
      if (!spans) {
        this.pushTriangles(
          triangles,
          polygon,
          region.speed,
          region.level,
          region.elevation,
          region.rail,
          region.surface,
        );
        continue;
      }

      const startX = Math.floor(bounds.x / cell) * cell;
      const startY = Math.floor(bounds.y / cell) * cell;
      const endX = bounds.x + bounds.width;
      const endY = bounds.y + bounds.height;
      for (let y = startY; y < endY; y += cell) {
        // Полоса на всю ширину поля: тяжёлое пересечение с контуром считается
        // один раз на ряд. Иначе оно повторялось бы для каждой ячейки ряда, и
        // линейка резала весь контур столько раз, сколько в ряду ячеек.
        const rowPolygon = intersection(polygon, [
          [
            [startX, y],
            [endX + cell, y],
            [endX + cell, y + cell],
            [startX, y + cell],
            [startX, y],
          ],
        ]);
        if (rowPolygon.length === 0) {
          continue;
        }

        for (let x = startX; x < endX; x += cell) {
          const square: Polygon = [
            [
              [x, y],
              [x + cell, y],
              [x + cell, y + cell],
              [x, y + cell],
              [x, y],
            ],
          ];
          // Ячейка без единого пересечения с контуром целиком внутри или
          // снаружи региона: булева операция ей не нужна. На большом поле
          // таких ячеек большинство.
          if (!this.ringsCrossRect(rings, x, y, cell, cell)) {
            const center: ScenePoint = [x + cell / 2, y + cell / 2];
            const inside =
              this.geometry.pointInPolygon(center, region.outer) &&
              !region.holes.some((hole) => this.geometry.pointInPolygon(center, hole));
            if (inside) {
              this.pushTriangles(
                triangles,
                square,
                region.speed,
                region.level,
                region.elevation,
                region.rail,
                region.surface,
              );
            }
            continue;
          }

          const clipped = intersection(rowPolygon, square);
          for (const piece of clipped) {
            this.pushTriangles(
              triangles,
              piece,
              region.speed,
              region.level,
              region.elevation,
              region.rail,
              region.surface,
            );
          }
        }
      }
    }

    return triangles;
  }

  /** Задевает ли хоть один контур (внешний или дыры) прямоугольник ячейки. */
  private ringsCrossRect(rings: readonly ScenePoint[][], x: number, y: number, width: number, height: number): boolean {
    const right = x + width;
    const bottom = y + height;
    const inside = (point: ScenePoint): boolean =>
      point[0] >= x && point[0] <= right && point[1] >= y && point[1] <= bottom;

    for (const ring of rings) {
      for (let index = 0; index < ring.length; index += 1) {
        const start = ring[index];
        const end = ring[(index + 1) % ring.length];
        if (inside(start) || inside(end)) {
          return true;
        }
        if (this.segmentCrossesRect(start, end, x, y, right, bottom)) {
          return true;
        }
      }
    }

    return false;
  }

  /** Отрезок пересекает прямоугольник (Лианг — Барски). */
  private segmentCrossesRect(
    start: ScenePoint,
    end: ScenePoint,
    left: number,
    top: number,
    right: number,
    bottom: number,
  ): boolean {
    const dx = end[0] - start[0];
    const dy = end[1] - start[1];
    let from = 0;
    let to = 1;
    const clip = (direction: number, offset: number): boolean => {
      if (direction === 0) {
        return offset >= 0;
      }
      const ratio = offset / direction;
      if (direction < 0) {
        if (ratio > to) {
          return false;
        }
        if (ratio > from) {
          from = ratio;
        }
      } else {
        if (ratio < from) {
          return false;
        }
        if (ratio < to) {
          to = ratio;
        }
      }

      return true;
    };

    return (
      clip(-dx, start[0] - left) &&
      clip(dx, right - start[0]) &&
      clip(-dy, start[1] - top) &&
      clip(dy, bottom - start[1]) &&
      from <= to
    );
  }

  /** Треугольники одного простого полигона с дырками. */
  private pushTriangles(
    triangles: SceneNavTriangle[],
    polygon: Polygon,
    speed: number,
    level: number,
    elevation: number,
    rail: boolean,
    surface: SceneNavSurface,
  ): void {
    if (polygon.length === 0 || polygon[0].length < 3) {
      return;
    }

    const rings: Pair[][] = polygon;
    const flat = flatten(rings);
    if (flat.vertices.length < 6) {
      return;
    }

    const indexes = earcut(flat.vertices, flat.holes, flat.dimensions);
    for (let index = 0; index + 2 < indexes.length; index += 3) {
      const points: [ScenePoint, ScenePoint, ScenePoint] = [
        this.vertexAt(flat.vertices, indexes[index]),
        this.vertexAt(flat.vertices, indexes[index + 1]),
        this.vertexAt(flat.vertices, indexes[index + 2]),
      ];
      if (this.area(points) < 0.01) {
        continue;
      }

      triangles.push({
        points,
        speed,
        level,
        elevation,
        rail,
        surface,
        centroid: [(points[0][0] + points[1][0] + points[2][0]) / 3, (points[0][1] + points[1][1] + points[2][1]) / 3],
        links: [],
      });
    }
  }

  /** Границы кольца. */
  private boundsOfRing(ring: Pair[]): { x: number; y: number; width: number; height: number } {
    let minX = Number.POSITIVE_INFINITY;
    let minY = Number.POSITIVE_INFINITY;
    let maxX = Number.NEGATIVE_INFINITY;
    let maxY = Number.NEGATIVE_INFINITY;
    for (const point of ring) {
      minX = Math.min(minX, point[0]);
      minY = Math.min(minY, point[1]);
      maxX = Math.max(maxX, point[0]);
      maxY = Math.max(maxY, point[1]);
    }

    return {
      x: minX,
      y: minY,
      width: Math.max(0, maxX - minX),
      height: Math.max(0, maxY - minY),
    };
  }

  /** Склеивает треугольники по общим или частично совпадающим рёбрам. */
  private link(triangles: SceneNavTriangle[], resolution: number): void {
    const edges: NavEdge[] = [];
    for (let triangle = 0; triangle < triangles.length; triangle += 1) {
      const points = triangles[triangle].points;
      for (let side = 0; side < 3; side += 1) {
        const a = points[side];
        const b = points[(side + 1) % 3];
        if (this.distance(a, b) <= SCENE_NAVIGATION.linkEpsilon) {
          continue;
        }

        edges.push({
          id: edges.length,
          triangle,
          a,
          b,
          minX: Math.min(a[0], b[0]),
          minY: Math.min(a[1], b[1]),
          maxX: Math.max(a[0], b[0]),
          maxY: Math.max(a[1], b[1]),
        });
      }
    }

    const cell = Math.max(1, resolution * SCENE_NAVIGATION.linkGridFactor);
    const cellKey = (x: number, y: number): number => (x + 32768) * 65536 + (y + 32768);
    const buckets = new Map<number, number[]>();
    for (const edge of edges) {
      const left = Math.floor(edge.minX / cell);
      const right = Math.floor(edge.maxX / cell);
      const top = Math.floor(edge.minY / cell);
      const bottom = Math.floor(edge.maxY / cell);
      for (let x = left; x <= right; x += 1) {
        for (let y = top; y <= bottom; y += 1) {
          const key = cellKey(x, y);
          const bucket = buckets.get(key);
          if (bucket === undefined) {
            buckets.set(key, [edge.id]);
          } else {
            bucket.push(edge.id);
          }
        }
      }
    }

    const edgeCount = Math.max(1, edges.length);
    const triangleCount = Math.max(1, triangles.length);
    const best = new Map<number, { from: number; to: number; portal: NavPortal }>();
    const checked = new Set<number>();
    for (const bucket of buckets.values()) {
      for (let left = 0; left < bucket.length; left += 1) {
        for (let right = left + 1; right < bucket.length; right += 1) {
          const first = edges[bucket[left]];
          const second = edges[bucket[right]];
          if (first.triangle === second.triangle) {
            continue;
          }
          // Уровни склеиваются только порталами: общий участок контура не
          // делает настил соседом земли, иначе A* перескакивает высоту.
          if (triangles[first.triangle].level !== triangles[second.triangle].level) {
            continue;
          }

          const pair = first.id < second.id ? first.id * edgeCount + second.id : second.id * edgeCount + first.id;
          if (checked.has(pair)) {
            continue;
          }
          checked.add(pair);

          const portal = this.overlap(first, second);
          if (portal === null) {
            continue;
          }

          const from = Math.min(first.triangle, second.triangle);
          const to = Math.max(first.triangle, second.triangle);
          const key = from * triangleCount + to;
          const current = best.get(key);
          if (current === undefined || portal.length > current.portal.length) {
            best.set(key, { from, to, portal });
          }
        }
      }
    }

    for (const { from, to, portal } of best.values()) {
      triangles[from].links.push({
        to,
        left: portal.left,
        right: portal.right,
        length: portal.length,
        transition: null,
      });
      triangles[to].links.push({
        to: from,
        left: portal.left,
        right: portal.right,
        length: portal.length,
        transition: null,
      });
    }
  }

  /** Пересечение двух рёбер: общий участок прямой. */
  private overlap(first: NavEdge, second: NavEdge): NavPortal | null {
    const length = this.distance(first.a, first.b);
    if (length <= SCENE_NAVIGATION.linkEpsilon) {
      return null;
    }

    const direction: ScenePoint = [(first.b[0] - first.a[0]) / length, (first.b[1] - first.a[1]) / length];
    const lineDistance = (point: ScenePoint): number =>
      Math.abs((point[0] - first.a[0]) * direction[1] - (point[1] - first.a[1]) * direction[0]);
    if (
      lineDistance(second.a) > SCENE_NAVIGATION.linkEpsilon ||
      lineDistance(second.b) > SCENE_NAVIGATION.linkEpsilon
    ) {
      return null;
    }

    const project = (point: ScenePoint): number =>
      (point[0] - first.a[0]) * direction[0] + (point[1] - first.a[1]) * direction[1];
    const start = Math.max(0, Math.min(project(second.a), project(second.b)));
    const end = Math.min(length, Math.max(project(second.a), project(second.b)));
    if (end - start <= SCENE_NAVIGATION.linkEpsilon) {
      return null;
    }

    return {
      left: [first.a[0] + direction[0] * start, first.a[1] + direction[1] * start],
      right: [first.a[0] + direction[0] * end, first.a[1] + direction[1] * end],
      length: end - start,
    };
  }

  /**
   * A* по направленным порталам.
   *
   * Состояние — не треугольник, а вход в треугольник через конкретный портал:
   * только так стоимость перехода считается по серединам общих рёбер, а не
   * между центрами. У вытянутого треугольника центр далеко от портала, и
   * оценка «центр-центр» делала такой коридор дешевле, чем он есть.
   */
  private findChain(
    mesh: SceneNavMesh,
    start: number,
    goal: number,
    from: ScenePoint,
    to: ScenePoint,
    maxStep?: number,
    levelCost?: (delta: number) => number,
  ): number[] | null {
    if (start === goal) {
      return [start];
    }

    const arcs: NavArc[] = [];
    const outgoing: number[][] = mesh.triangles.map(() => []);
    for (let triangle = 0; triangle < mesh.triangles.length; triangle += 1) {
      for (const link of mesh.triangles[triangle].links) {
        const arc: NavArc = {
          from: triangle,
          to: link.to,
          mid: [(link.left[0] + link.right[0]) / 2, (link.left[1] + link.right[1]) / 2],
          transition: link.transition,
        };
        outgoing[triangle].push(arcs.length);
        arcs.push(arc);
      }
    }

    const costs = new Float64Array(arcs.length).fill(Number.POSITIVE_INFINITY);
    const previous = new Int32Array(arcs.length).fill(-1);
    const closed = new Uint8Array(arcs.length);
    const heap = new MinHeap();
    const startSpeed = Math.max(1, mesh.triangles[start].speed);
    for (const arc of outgoing[start]) {
      const cost =
        (this.distance(from, arcs[arc].mid) * 100) / startSpeed +
        this.transitionCost(arcs[arc].transition, mesh, maxStep, levelCost);
      costs[arc] = cost;
      heap.push(arc, cost + this.arcHeuristic(mesh, arcs[arc], to));
    }

    let finish = -1;
    let finishCost = Number.POSITIVE_INFINITY;
    while (heap.size > 0) {
      const current = heap.pop();
      if (current === null) {
        break;
      }
      if (closed[current] === 1) {
        continue;
      }
      closed[current] = 1;
      const arc = arcs[current];
      if (arc.to === goal) {
        const total = costs[current] + (this.distance(arc.mid, to) * 100) / Math.max(1, mesh.triangles[goal].speed);
        if (total < finishCost) {
          finish = current;
          finishCost = total;
        }
        continue;
      }

      const speed = Math.max(1, mesh.triangles[arc.to].speed);
      for (const next of outgoing[arc.to]) {
        if (closed[next] === 1) {
          continue;
        }

        const nextArc = arcs[next];
        const cost =
          costs[current] +
          (this.distance(arc.mid, nextArc.mid) * 100) / speed +
          this.transitionCost(nextArc.transition, mesh, maxStep, levelCost);
        if (cost >= costs[next]) {
          continue;
        }

        costs[next] = cost;
        previous[next] = current;
        heap.push(next, cost + this.arcHeuristic(mesh, nextArc, to));
      }
    }

    if (finish < 0) {
      return null;
    }

    const chain: number[] = [];
    let current = finish;
    while (current >= 0) {
      chain.push(arcs[current].to);
      current = previous[current];
    }
    chain.push(start);
    chain.reverse();

    return chain;
  }

  /**
   * Доплата за переход между уровнями.
   *
   * Порог личного шага только запрещает непроходимый перепад: сама смена
   * уровня не бесплатна. Иначе A* считает подъём на мебель «крюком без цены»
   * и ведёт короткой дорогой через стол, хотя в ОД это лишние действия.
   */
  private transitionCost(
    transition: SceneNavTransition | null,
    mesh: SceneNavMesh,
    maxStep?: number,
    levelCost?: (delta: number) => number,
  ): number {
    if (transition === null) {
      return 0;
    }

    if (maxStep !== undefined && Math.abs(transition.delta) > maxStep) {
      return Number.POSITIVE_INFINITY;
    }

    if (transition.type === 'walk') {
      return 0;
    }

    if (levelCost !== undefined) {
      const cost = levelCost(transition.delta);

      return Number.isFinite(cost) ? Math.max(0, cost) : Number.POSITIVE_INFINITY;
    }

    const ipari = transition.type === 'climb' ? SCENE_NAVIGATION.climbCostIpari : SCENE_NAVIGATION.dropCostIpari;

    return Math.max(1, mesh.resolution) * ipari;
  }

  /** Эвристика A* по порталу: расстояние до цели с максимальной скоростью. */
  private arcHeuristic(mesh: SceneNavMesh, arc: NavArc, goal: ScenePoint): number {
    return (this.distance(arc.mid, goal) * 100) / mesh.maxSpeed;
  }

  /** Эвристика A*: расстояние с максимальной скоростью сцены. */
  private heuristic(mesh: SceneNavMesh, triangle: number, goal: number): number {
    const from = mesh.triangles[triangle].centroid;
    const to = mesh.triangles[goal].centroid;

    return (this.distance(from, to) * 100) / mesh.maxSpeed;
  }

  /**
   * Строит путь по коридору треугольников.
   *
   * Порталы обходятся funnel-алгоритмом: путь прижимается к краю коридора, а
   * не идёт через середины общих рёбер. У вырожденных треугольников середина
   * ребра может быть далеко от самого коридора, и маршрут уходил бы в сторону.
   */
  private funnel(mesh: SceneNavMesh, chain: readonly number[], start: ScenePoint, goal: ScenePoint): ScenePoint[] {
    if (chain.length < 2) {
      return [start, goal];
    }

    const portals: [ScenePoint, ScenePoint][] = [];
    for (let index = 0; index < chain.length - 1; index += 1) {
      const from = mesh.triangles[chain[index]];
      const to = mesh.triangles[chain[index + 1]];
      const link = from.links.find((candidate) => candidate.to === chain[index + 1]);
      if (link === undefined) {
        continue;
      }

      // Ориентируем портал по ходу движения: funnel требует, чтобы left и
      // right были согласованы вдоль коридора.
      const travel: ScenePoint = [to.centroid[0] - from.centroid[0], to.centroid[1] - from.centroid[1]];
      const cross = (link.right[0] - link.left[0]) * travel[1] - (link.right[1] - link.left[1]) * travel[0];
      portals.push(cross > 0 ? [link.right, link.left] : [link.left, link.right]);
    }

    const path: ScenePoint[] = [start];
    let apex = start;
    let left = start;
    let right = start;
    let leftIndex = 0;
    let rightIndex = 0;
    const list: [ScenePoint, ScenePoint][] = [...portals, [goal, goal]];

    for (let index = 0; index < list.length; index += 1) {
      const [portalLeft, portalRight] = list[index];

      // Правая граница: вершина подтягивается, пока коридор не повернёт.
      if (this.turn(apex, right, portalRight) <= 0) {
        if (this.samePoint(apex, right) || this.turn(apex, left, portalRight) > 0) {
          right = portalRight;
          rightIndex = index;
        } else {
          const restart = leftIndex;
          path.push(left);
          apex = left;
          left = apex;
          right = apex;
          leftIndex = restart;
          rightIndex = restart;
          index = restart;
          continue;
        }
      }

      // Левая граница.
      if (this.turn(apex, left, portalLeft) >= 0) {
        if (this.samePoint(apex, left) || this.turn(apex, right, portalLeft) < 0) {
          left = portalLeft;
          leftIndex = index;
        } else {
          const restart = rightIndex;
          path.push(right);
          apex = right;
          left = apex;
          right = apex;
          leftIndex = restart;
          rightIndex = restart;
          index = restart;
          continue;
        }
      }
    }

    path.push(goal);

    return path;
  }

  /** Знак поворота a → b → c. */
  private turn(a: ScenePoint, b: ScenePoint, c: ScenePoint): number {
    return (b[0] - a[0]) * (c[1] - a[1]) - (b[1] - a[1]) * (c[0] - a[0]);
  }

  /** Совпадают ли точки в пределах допуска склейки. */
  private samePoint(a: ScenePoint, b: ScenePoint): boolean {
    return this.distance(a, b) <= SCENE_NAVIGATION.linkEpsilon;
  }

  /** Спрямляет участок одного уровня проверкой видимости и стоимости. */
  private smooth(mesh: SceneNavMesh, points: ScenePoint[], level: number): ScenePoint[] {
    if (points.length <= 2) {
      return points;
    }

    const started = performance.now();
    // Стоимость вдоль исходной цепочки: спрямление допустимо, только если
    // прямой отрезок не дороже заменяемого участка. Иначе маршрут через мост
    // схлопнулся бы в прямую через воду: та тоже проходима, но медленнее.
    const along = new Array<number>(points.length).fill(0);
    for (let index = 1; index < points.length; index += 1) {
      along[index] = along[index - 1] + this.segmentCost(mesh, points[index - 1], points[index], level);
    }

    const result: ScenePoint[] = [points[0]];
    let anchor = 0;
    while (anchor < points.length - 1) {
      let next = Math.min(points.length - 1, anchor + SCENE_NAVIGATION.smoothLookahead);
      while (next > anchor + 1) {
        const alongCost = along[next] - along[anchor];
        if (!Number.isFinite(alongCost)) {
          next -= 1;
          continue;
        }

        // Стоимость только растёт вдоль отрезка: как только она превысила
        // стоимость заменяемого участка, дальше сэмплировать незачем. На
        // изломанных маршрутах это отсекает почти все неудачные кандидаты.
        const direct = this.segmentCost(mesh, points[anchor], points[next], level, alongCost + 1e-6);
        if (Number.isFinite(direct) && direct <= alongCost + 1e-6) {
          break;
        }
        next -= 1;
      }
      result.push(points[next]);
      anchor = next;
    }

    scenePerfTraceService.record('route.smooth', performance.now() - started, `${points.length} точек`);

    return result;
  }

  /** Стоимость отрезка на уровне; `Infinity`, если он выходит из области. */
  private segmentCost(
    mesh: SceneNavMesh,
    from: ScenePoint,
    to: ScenePoint,
    level: number,
    limit = Number.POSITIVE_INFINITY,
  ): number {
    const length = this.distance(from, to);
    const step = Math.max(1, this.sampleStep(mesh));
    const steps = Math.max(1, Math.ceil(length / step));
    const piece = length / steps;
    let cost = 0;
    for (let index = 0; index < steps; index += 1) {
      const t = (index + 0.5) / steps;
      const point: ScenePoint = [from[0] + (to[0] - from[0]) * t, from[1] + (to[1] - from[1]) * t];
      const speed = this.speedAt(mesh, point, level);
      if (speed <= 0) {
        return Number.POSITIVE_INFINITY;
      }
      cost += piece * (100 / Math.max(1, speed));
      if (cost > limit) {
        return cost;
      }
    }

    return cost;
  }

  /** Длина и стоимость маршрута по участкам уровней. */
  private measure(
    mesh: SceneNavMesh,
    segments: readonly SceneNavSegment[],
    levelCost?: (delta: number) => number,
  ): SceneNavRoute {
    const points: ScenePoint[] = [];
    let distance = 0;
    let spatialDistance = 0;
    let cost = 0;
    const step = Math.max(1, this.sampleStep(mesh));
    for (const segment of segments) {
      for (const point of segment.points) {
        const last = points[points.length - 1];
        if (last === undefined || this.distance(last, point) > SCENE_NAVIGATION.linkEpsilon) {
          points.push(point);
        }
      }

      for (let index = 1; index < segment.points.length; index += 1) {
        const from = segment.points[index - 1];
        const to = segment.points[index];
        const length = this.distance(from, to);
        distance += length;
        // В подписи freeform показываем длину пути с учётом высоты: у съезда
        // она больше горизонтальной проекции, у подъёма добавляет перепад.
        // У ровного участка перепада нет: искать регион на каждой паре точек
        // незачем.
        const rise =
          segment.slope === null
            ? 0
            : this.elevationAtLevel(mesh, segment.level, to) - this.elevationAtLevel(mesh, segment.level, from);
        spatialDistance += Math.hypot(length, rise);
        const steps = Math.max(1, Math.ceil(length / step));
        const piece = length / steps;
        const fallback = this.speedAt(mesh, from, segment.level) || this.speedAt(mesh, to, segment.level);
        for (let sample = 0; sample < steps; sample += 1) {
          const t = (sample + 0.5) / steps;
          const point: ScenePoint = [from[0] + (to[0] - from[0]) * t, from[1] + (to[1] - from[1]) * t];
          const speed = this.speedAt(mesh, point, segment.level) || fallback;
          cost += piece * (100 / Math.max(1, speed));
        }
      }
    }

    // Переходы между уровнями: подъём и спуск стоят как участок пути.
    // Тип берётся у звена, а не из разницы `elevation`: у съезда высота
    // участка — это высокий конец, но переход с него на землю всё равно `walk`.
    for (let index = 1; index < segments.length; index += 1) {
      const transition = segments[index].transition;
      if (transition === null || transition.type === 'walk') {
        continue;
      }
      const resolution = Math.max(1, mesh.resolution);
      spatialDistance += Math.abs(transition.delta);
      // Та же цена, что и в поиске: иначе итоговая стоимость маршрута
      // расходится с тем, по чему A* реально выбирал дорогу.
      const price =
        levelCost === undefined
          ? resolution *
            (transition.type === 'climb' ? SCENE_NAVIGATION.climbCostIpari : SCENE_NAVIGATION.dropCostIpari)
          : levelCost(transition.delta);
      cost += Number.isFinite(price) ? Math.max(0, price) : 0;
    }

    return { points, segments: [...segments], distance, spatialDistance, cost };
  }

  /** Отметка уровня в точке: у съезда и лестницы она меняется вдоль марша. */
  private elevationAtLevel(mesh: SceneNavMesh, level: number, point: ScenePoint): number {
    const region =
      mesh.regions.find((item) => item.level === level && this.regionContains(item, point)) ??
      mesh.regions.find((item) => item.level === level);
    if (region === undefined) return 0;

    return region.slope === null ? region.elevation : sceneSlopeElevation(region.slope, point);
  }

  /** Скорость в точке на уровне. */
  private speedAt(mesh: SceneNavMesh, point: ScenePoint, level: number): number {
    for (const region of mesh.regions) {
      if (region.level !== level || !this.regionContains(region, point)) {
        continue;
      }

      return region.speed;
    }

    return 0;
  }

  /** Точка внутри региона; небольшая граница считается проходимой. */
  private regionContains(region: SceneNavRegion, point: ScenePoint): boolean {
    let bounds = this.regionBounds.get(region);
    if (bounds === undefined) {
      bounds = this.boundsOfRing(region.outer);
      this.regionBounds.set(region, bounds);
    }
    const epsilon = SCENE_NAVIGATION.linkEpsilon;
    if (
      point[0] < bounds.x - epsilon ||
      point[1] < bounds.y - epsilon ||
      point[0] > bounds.x + bounds.width + epsilon ||
      point[1] > bounds.y + bounds.height + epsilon
    ) {
      return false;
    }

    const inside = this.geometry.pointInPolygon(point, region.outer);
    if (!inside && this.geometry.distanceToPolyline(point, region.outer, true) > SCENE_NAVIGATION.linkEpsilon) {
      return false;
    }
    for (const hole of region.holes) {
      let holeBox = this.holeBounds.get(hole);
      if (holeBox === undefined) {
        holeBox = this.boundsOfRing(hole);
        this.holeBounds.set(hole, holeBox);
      }
      if (
        point[0] < holeBox.x - epsilon ||
        point[1] < holeBox.y - epsilon ||
        point[0] > holeBox.x + holeBox.width + epsilon ||
        point[1] > holeBox.y + holeBox.height + epsilon
      ) {
        continue;
      }
      // Точка на самой кромке выреза — ещё проходима: путь по границе обрезки
      // не должен стоить как сквозь препятствие.
      if (
        this.geometry.pointInPolygon(point, hole) &&
        this.geometry.distanceToPolyline(point, hole, true) > SCENE_NAVIGATION.linkEpsilon
      ) {
        return false;
      }
    }

    return true;
  }

  /** Треугольник, содержащий точку. */
  /** Треугольник уровня, содержащий точку; `-1` — точка вне уровня. */
  private locate(mesh: SceneNavMesh, point: ScenePoint, level: number): number {
    return this.locateLevel(mesh.triangles, point, level);
  }

  /** Треугольник уровня по массиву: нужен и до сборки сетки. */
  private locateLevel(triangles: readonly SceneNavTriangle[], point: ScenePoint, level: number): number {
    for (let index = 0; index < triangles.length; index += 1) {
      const triangle = triangles[index];
      if (triangle.level !== level) {
        continue;
      }
      if (this.inTriangle(point, triangle.points)) {
        return index;
      }
    }

    return -1;
  }

  /**
   * Верхний уровень под точкой.
   *
   * Клик по настилу должен вести на настил, а не под него. Если настила нет,
   * это обычная земля. Выбор уровня, когда под настилом тоже хочется пройти, —
   * отдельный шаг: пока приоритет у верхней поверхности.
   */
  private locateTop(mesh: SceneNavMesh, point: ScenePoint): number {
    let best = -1;
    for (let index = 0; index < mesh.triangles.length; index += 1) {
      const triangle = mesh.triangles[index];
      if (triangle.rail || !this.inTriangle(point, triangle.points)) {
        continue;
      }
      if (best < 0 || triangle.level > mesh.triangles[best].level) {
        best = index;
      }
    }

    return best;
  }

  /**
   * Уровни, на которых лежит точка: земля, настилы, без перил.
   *
   * Нужно для выбора «на настил или под настил»: если уровней несколько,
   * маршрут строится до каждого, а выбор остаётся за игроком.
   */
  levelsAt(mesh: SceneNavMesh, point: ScenePoint): { level: number; elevation: number; surface: SceneNavSurface }[] {
    const found = new Map<number, { elevation: number; surface: SceneNavSurface }>();
    for (const triangle of mesh.triangles) {
      if (triangle.rail || !this.inTriangle(point, triangle.points)) {
        continue;
      }

      const current = found.get(triangle.level);
      if (current === undefined || triangle.elevation > current.elevation) {
        found.set(triangle.level, { elevation: triangle.elevation, surface: triangle.surface });
      }
    }

    return [...found.entries()]
      .map(([level, item]) => ({ level, elevation: item.elevation, surface: item.surface }))
      .sort((left, right) => right.elevation - left.elevation || right.level - left.level);
  }

  /**
   * Уровень ближайшей проходимой поверхности, если в точке её нет.
   *
   * Сетка сужает поверхность на радиус агента, поэтому фигура, поставленная
   * у самой кромки лестницы, может оказаться вне triangles. Маршрут всё равно
   * должен строиться: старт берётся с ближайшей точки той же поверхности.
   * С отметкой `elevation` чужая поверхность (стол над полом) не подменяет
   * нужную.
   */
  nearestLevel(mesh: SceneNavMesh, point: ScenePoint, elevation?: number): number | undefined {
    let best: number | undefined;
    let bestDistance = Number.POSITIVE_INFINITY;
    for (const triangle of mesh.triangles) {
      if (triangle.rail) continue;
      if (elevation !== undefined && Math.abs(triangle.elevation - elevation) > 0.5) continue;
      const distance = this.distanceToTriangle(point, triangle.points);
      if (distance < bestDistance) {
        bestDistance = distance;
        best = triangle.level;
      }
    }

    if (best !== undefined && bestDistance <= mesh.agentRadius * 2) return best;
    if (elevation === undefined) return undefined;

    // Нужной отметки рядом нет — не подменяем её чужой поверхностью (столом
    // над полом). Пусть вызывающий оставит уровень точки как есть.
    return undefined;
  }

  /** Ближайший треугольник уровня в пределах радиуса агента. */
  private nearestTriangle(mesh: SceneNavMesh, point: ScenePoint, level: number): number {
    let best = -1;
    let bestDistance = Number.POSITIVE_INFINITY;
    for (let index = 0; index < mesh.triangles.length; index += 1) {
      const triangle = mesh.triangles[index];
      if (triangle.level !== level) {
        continue;
      }
      const distance = this.distanceToTriangle(point, triangle.points);
      if (distance < bestDistance) {
        bestDistance = distance;
        best = index;
      }
    }

    return bestDistance <= mesh.agentRadius * 2 ? best : -1;
  }

  /** Точка внутри треугольника; граница включена. */
  private inTriangle(point: ScenePoint, triangle: [ScenePoint, ScenePoint, ScenePoint]): boolean {
    const sign = (p: ScenePoint, a: ScenePoint, b: ScenePoint): number =>
      (p[0] - b[0]) * (a[1] - b[1]) - (a[0] - b[0]) * (p[1] - b[1]);
    const d1 = sign(point, triangle[0], triangle[1]);
    const d2 = sign(point, triangle[1], triangle[2]);
    const d3 = sign(point, triangle[2], triangle[0]);
    const hasNegative = d1 < -1e-6 || d2 < -1e-6 || d3 < -1e-6;
    const hasPositive = d1 > 1e-6 || d2 > 1e-6 || d3 > 1e-6;

    return !(hasNegative && hasPositive);
  }

  /** Расстояние до треугольника. */
  private distanceToTriangle(point: ScenePoint, triangle: [ScenePoint, ScenePoint, ScenePoint]): number {
    if (this.inTriangle(point, triangle)) {
      return 0;
    }

    let distance = Number.POSITIVE_INFINITY;
    for (let index = 0; index < 3; index += 1) {
      distance = Math.min(distance, this.geometry.distanceToSegment(point, triangle[index], triangle[(index + 1) % 3]));
    }

    return distance;
  }

  /** Ближайшая точка треугольника: внутри — сама точка, снаружи — проекция на рёбра. */
  private closestPointOnTriangle(point: ScenePoint, triangle: [ScenePoint, ScenePoint, ScenePoint]): ScenePoint {
    if (this.inTriangle(point, triangle)) {
      return point;
    }

    let best = triangle[0];
    let bestDistance = Number.POSITIVE_INFINITY;
    for (let index = 0; index < 3; index += 1) {
      const candidate = this.geometry.closestPointOnSegment(point, triangle[index], triangle[(index + 1) % 3]);
      const distance = this.distance(point, candidate);
      if (distance < bestDistance) {
        bestDistance = distance;
        best = candidate;
      }
    }

    return best;
  }

  /** Полигон элемента для булевых операций; точка — не полигон. */
  private polygonOf(element: SceneElement, resolution: number, pad: number): Polygon | null {
    const shape = element.shape;
    if (shape.type === 'point') {
      return null;
    }

    const segments =
      shape.type === 'circle'
        ? Math.max(
            SCENE_NAVIGATION.circleSegmentsMin,
            Math.min(SCENE_NAVIGATION.circleSegmentsMax, Math.ceil((Math.PI * 2 * (shape.r + pad)) / 8)),
          )
        : SCENE_NAVIGATION.circleSegmentsMax;
    const outline = this.geometry.outline(shape, pad, segments, sceneRotation(element));
    const ring = this.normalizeRing(outline.map((point): Pair => [point[0], point[1]]));

    return ring.length >= 3 ? [ring] : null;
  }

  /**
   * Посадочная площадка проёма: место, куда проходит центр круга радиуса `pad`.
   *
   * Стена с дверью — это сплошное препятствие с дырой; тело проходит дверь,
   * только если центр отстоит от косяков на свой радиус. Расширять проём на
   * радиус нельзя: тогда маршрут срезает стену рядом с дверью. Для стены-ленты
   * площадка — прямоугольник вдоль оси, укороченный на `pad` с торцов.
   */
  private passageCarves(
    element: SceneElement,
    elements: readonly SceneElement[],
    resolution: number,
    pad: number,
  ): Polygon[] {
    const shape = element.shape;
    if (shape.type === 'wall') {
      const result: Polygon[] = [];
      const half = shape.width / 2 + pad;
      for (let index = 1; index < shape.points.length; index += 1) {
        const start = shape.points[index - 1];
        const end = shape.points[index];
        const dx = end[0] - start[0];
        const dy = end[1] - start[1];
        const length = Math.hypot(dx, dy);
        if (length <= 1e-9 || length <= pad * 2) continue;
        const ux = dx / length;
        const uy = dy / length;
        const ax = start[0] + ux * pad;
        const ay = start[1] + uy * pad;
        const bx = end[0] - ux * pad;
        const by = end[1] - uy * pad;
        const nx = -uy * half;
        const ny = ux * half;
        result.push([
          [
            [ax + nx, ay + ny],
            [bx + nx, by + ny],
            [bx - nx, by - ny],
            [ax - nx, ay - ny],
          ],
        ]);
      }

      return result;
    }

    if (shape.type === 'rect') {
      const axis = this.passageWallAxis(element, elements);
      if (axis === 'x') {
        const ring = this.rectPolygon(shape.x + pad, shape.y - pad, shape.w - pad * 2, shape.h + pad * 2);

        return ring === null ? [] : [ring];
      }
      if (axis === 'y') {
        const ring = this.rectPolygon(shape.x - pad, shape.y + pad, shape.w + pad * 2, shape.h - pad * 2);

        return ring === null ? [] : [ring];
      }
      const width = shape.w - pad * 2;
      const height = shape.h - pad * 2;
      if (width <= 0 || height <= 0) return [];
      const ring = this.rectPolygon(shape.x + pad, shape.y + pad, width, height);

      return ring === null ? [] : [ring];
    }

    if (shape.type === 'circle') {
      const ring = this.circlePolygon([shape.cx, shape.cy], shape.r - pad);

      return ring === null ? [] : [ring];
    }

    if (shape.type === 'polygon') {
      const outline = this.geometry.outline(shape, 0);
      if (outline.length < 3) return [];
      const inset = this.geometry.offsetPolygon(outline, -pad);
      if (inset === null) return [];
      const ring = this.normalizeRing(inset.map((point): Pair => [point[0], point[1]]));

      return ring.length >= 3 ? [[ring]] : [];
    }

    return [];
  }

  /** Ось стены, в которую врезан прямоугольный проём; null — стены рядом нет. */
  private passageWallAxis(element: SceneElement, elements: readonly SceneElement[]): 'x' | 'y' | null {
    const shape = element.shape;
    if (shape.type !== 'rect') return null;
    const cx = shape.x + shape.w / 2;
    const cy = shape.y + shape.h / 2;
    for (const other of elements) {
      if (
        other.boardId !== element.boardId ||
        other.kind !== 'obstacle' ||
        other.shape.type !== 'wall' ||
        other.props.blocksMovement === false
      ) {
        continue;
      }
      const half = other.shape.width / 2;
      for (let index = 1; index < other.shape.points.length; index += 1) {
        const a = other.shape.points[index - 1];
        const b = other.shape.points[index];
        const minX = Math.min(a[0], b[0]) - half;
        const maxX = Math.max(a[0], b[0]) + half;
        const minY = Math.min(a[1], b[1]) - half;
        const maxY = Math.max(a[1], b[1]) + half;
        if (cx < minX || cx > maxX || cy < minY || cy > maxY) continue;

        return Math.abs(b[0] - a[0]) >= Math.abs(b[1] - a[1]) ? 'x' : 'y';
      }
    }

    return null;
  }

  /** Основание декора: явное поле или старый круг от ширины спрайта. */
  private decorBlocker(element: SceneElement, resolution: number, agentRadius: number): Polygon | null {
    // Проходимый декор (трава, ковёр) не вычитается из навмеша: скорость выше
    // нуля — это поверхность, а не препятствие.
    if (this.decorSpeed(element) > 0) {
      return null;
    }

    if (element.shape.type !== 'point') {
      return this.polygonOf(element, resolution, agentRadius);
    }

    const footprint = sceneDecorFootprint(element, resolution);

    return footprint === null ? null : this.footprintPolygon(footprint, agentRadius);
  }

  /** Мировое основание как полигон с запасом на радиус тела. */
  private footprintPolygon(area: SceneWorldFootprint, pad: number): Polygon | null {
    if (area.shape === 'circle') {
      return this.circlePolygon(area.center, area.radius + pad);
    }

    const offset = this.geometry.offsetPolygon(area.points, pad);
    const ring = this.normalizeRing(offset ?? area.points);

    return ring.length >= 3 ? [ring] : null;
  }

  /** Скорость декора: явная или непроходимость по умолчанию. */
  private decorSpeed(element: SceneElement): number {
    const speed = element.props.speed;
    if (typeof speed !== 'number' || !Number.isFinite(speed)) {
      return 0;
    }

    return Math.max(0, Math.min(SCENE_NAVIGATION.maxSpeed, speed));
  }

  /** Пресет или явная скорость элемента. */
  private speedOf(element: SceneElement): number {
    const kind = element.props.kind ?? '';
    const preset =
      element.kind === 'support'
        ? kind === 'bridge' || kind === 'ramp'
          ? SCENE_SURFACE.speeds.bridge
          : 100
        : (SCENE_SURFACE.speeds[kind as keyof typeof SCENE_SURFACE.speeds] ?? 100);
    const speed = element.props.speed;

    return typeof speed === 'number' && Number.isFinite(speed)
      ? Math.max(0, Math.min(SCENE_NAVIGATION.maxSpeed, speed))
      : preset;
  }

  /** Вид поверхности элемента для подписи выбора уровня. */
  private surfaceOf(element: SceneElement): SceneNavSurface {
    if (element.kind !== 'support') {
      return 'ground';
    }

    switch (element.props.kind) {
      case 'roof':
        return 'roof';
      case 'stairs':
        return 'stairs';
      case 'ramp':
        return 'ramp';
      case 'bridge':
        return 'bridge';
      default:
        return 'ground';
    }
  }

  /** Порядок наложения: опоры, поверх воды, вода, остальной террейн. */
  private priority(element: SceneElement): number {
    if (element.kind === 'support') return 0;
    if (element.props.overWater === true) return 1;
    if (element.props.kind === 'water') return 2;

    return 3;
  }

  /** Прямоугольник как полигон. */
  private rectPolygon(x: number, y: number, width: number, height: number): Polygon | null {
    if (width <= 0 || height <= 0) {
      return null;
    }

    return [
      [
        [x, y],
        [x + width, y],
        [x + width, y + height],
        [x, y + height],
      ],
    ];
  }

  /** Круг как полигон. */
  private circlePolygon(center: ScenePoint, radius: number): Polygon | null {
    if (radius <= 0) {
      return null;
    }

    const segments = Math.max(
      SCENE_NAVIGATION.circleSegmentsMin,
      Math.min(SCENE_NAVIGATION.circleSegmentsMax, Math.ceil((Math.PI * 2 * radius) / 8)),
    );
    const ring: Pair[] = [];
    for (let index = 0; index < segments; index += 1) {
      const angle = (index / segments) * Math.PI * 2;
      ring.push([center[0] + Math.cos(angle) * radius, center[1] + Math.sin(angle) * radius]);
    }

    return [ring];
  }

  /** Убирает замыкающую точку и дубликаты кольца. */
  private normalizeRing(points: Pair[]): ScenePoint[] {
    const ring: ScenePoint[] = [];
    for (const point of points) {
      const last = ring[ring.length - 1];
      if (last !== undefined && this.distance(last, [point[0], point[1]]) <= 1e-6) {
        continue;
      }
      ring.push([point[0], point[1]]);
    }
    if (ring.length > 1 && this.distance(ring[0], ring[ring.length - 1]) <= 1e-6) {
      ring.pop();
    }

    return ring;
  }

  /** Плоский список полигонов из MultiPolygon. */
  private polygonsOf(geometry: MultiPolygon): Polygon[] {
    return geometry;
  }

  /** Объединение набора полигонов. */
  private unionMany(polygons: readonly Polygon[]): MultiPolygon {
    if (polygons.length === 0) {
      return [];
    }

    // Вариативная операция строит общий граф один раз; последовательное
    // попарное объединение пересобирало бы всю накопленную геометрию на
    // каждый полигон и на большом поле стоило бы секунды.
    return polygonClipping.union(polygons[0], ...polygons.slice(1));
  }

  /** Разность с пустыми операндами. */
  private subtract(subject: MultiPolygon, clip: MultiPolygon): MultiPolygon {
    if (subject.length === 0 || clip.length === 0) {
      return subject;
    }

    return difference(subject, clip);
  }

  /** Пересечение с пустыми операндами. */
  private intersect(subject: MultiPolygon, clip: MultiPolygon): MultiPolygon {
    if (subject.length === 0 || clip.length === 0) {
      return [];
    }

    return intersection(subject, clip);
  }

  /** Вершина из плоского массива earcut. */
  private vertexAt(vertices: number[], index: number): ScenePoint {
    return [vertices[index * 2], vertices[index * 2 + 1]];
  }

  /** Удвоенная площадь треугольника. */
  private area(triangle: [ScenePoint, ScenePoint, ScenePoint]): number {
    return Math.abs(
      (triangle[1][0] - triangle[0][0]) * (triangle[2][1] - triangle[0][1]) -
        (triangle[2][0] - triangle[0][0]) * (triangle[1][1] - triangle[0][1]),
    );
  }

  /** Убирает слишком близкие точки. */
  private dedupe(points: ScenePoint[]): ScenePoint[] {
    const result: ScenePoint[] = [];
    for (const point of points) {
      const last = result[result.length - 1];
      if (last !== undefined && this.distance(last, point) <= SCENE_NAVIGATION.linkEpsilon) {
        continue;
      }
      result.push(point);
    }

    return result;
  }

  /** Шаг выборки вдоль отрезка. */
  private sampleStep(mesh: SceneNavMesh): number {
    return Math.max(1, mesh.agentRadius / SCENE_NAVIGATION.agentRadiusIpari / SCENE_NAVIGATION.sampleFactor);
  }

  /** Ключ кэша: поле, разрешение, радиус и форма элементов. */
  private cacheKeyOf(
    board: SceneBoard,
    elements: readonly SceneElement[],
    resolution: number,
    agentRadius: number,
    bodies: readonly SceneNavBody[] = [],
  ): string {
    const shapes = elements
      .filter((element) => element.boardId === board.id)
      .map((element) =>
        [
          element.id,
          element.kind,
          element.sortOrder,
          element.props.kind ?? '',
          element.props.speed ?? '',
          element.props.height ?? '',
          element.props.elevation ?? '',
          element.props.depth ?? '',
          element.props.ceiling ?? '',
          element.props.shoreWidth ?? '',
          element.props.rotation ?? '',
          element.props.scale ?? '',
          element.props.baseRadius ?? '',
          element.props.sightRadius ?? '',
          element.props.sightBottom ?? '',
          JSON.stringify(element.props.footprint ?? null),
          JSON.stringify(element.props.silhouette ?? null),
          element.props.blocksVision ?? '',
          element.props.blocksMovement ?? '',
          element.props.state ?? '',
          element.props.sill ?? '',
          element.props.walkable ?? '',
          element.props.railing ?? '',
          // Площадка перехода не режет стену, а открытый марш без пары —
          // режет: без пары полей поведение навигации разное.
          element.targetBoardId ?? '',
          JSON.stringify(element.shape),
        ].join(':'),
      );

    const circles = bodies
      .filter((body) => body.boardId === board.id)
      .map((body) => [body.x, body.y, body.radius, body.elevation].join(':'));

    return [
      board.id,
      board.boundWidth,
      board.boundHeight,
      resolution,
      agentRadius.toFixed(3),
      ...shapes,
      ...circles,
    ].join('|');
  }

  /** Расстояние между точками. */
  private distance(from: ScenePoint, to: ScenePoint): number {
    return Math.hypot(to[0] - from[0], to[1] - from[1]);
  }
}
