import type { SceneBounds } from '@/modules/Roleplay/Scene/Dto/SceneBounds';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRectHandle, SceneRectHandlePoint } from '@/modules/Roleplay/Scene/Dto/SceneRectHandle';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { SceneCurveService } from '@/modules/Roleplay/Scene/Service/SceneCurveService';
import { SceneRibbonService } from '@/modules/Roleplay/Scene/Service/SceneRibbonService';

/** Насколько удлинять открытый конец ленты, ипари: торец уходит за край поля. */
const OPEN_END_PAST_IPARI = 1;

/** Дальше какого расстояния до края поля конец реки считается закрытым, ипари. */
const OPEN_END_REACH_IPARI = 10;

/** Подготовленная фигура: попадание и границы без повторной тесселяции контура. */
export interface SceneShapeProbe {
  bounds: SceneBounds;
  contains(point: ScenePoint, tolerance: number): boolean;
}

/**
 * Геометрия элементов поля: границы, попадание и расстояние до контура.
 */
export class SceneGeometryService {
  private readonly curves: SceneCurveService;

  private readonly ribbons: SceneRibbonService;

  /** Развёрнутые контуры полигонов: проверка круга идёт по многу раз за клик. */
  private readonly contours = new WeakMap<object, ScenePoint[]>();

  /** Габариты развёрнутого контура: далёкая точка отсекается без обхода рёбер. */
  private readonly contourBounds = new WeakMap<object, SceneBounds>();

  /** Тесселяция лент: дороги, реки и стены проверяются тысячи раз за план. */
  private readonly ribbonsCache = new WeakMap<object, Map<string, ReturnType<SceneRibbonService['geometry']>>>();

  /** Габариты тесселированной ленты для быстрого отсечения далёких точек. */
  private readonly ribbonBounds = new WeakMap<object, SceneBounds>();

  constructor(curves: SceneCurveService = new SceneCurveService()) {
    this.curves = curves;
    this.ribbons = new SceneRibbonService(curves);
  }

  /** Границы фигуры в единицах сцены; `rotation` — поворот прямоугольника. */
  bounds(shape: SceneShape, rotation = 0): SceneBounds {
    if (shape.type === 'rect') {
      if (this.normalizeRotation(rotation) === 0) {
        return { x: shape.x, y: shape.y, width: shape.w, height: shape.h };
      }

      return this.boundsOfPoints(this.rectCorners(shape, rotation));
    }

    if (shape.type === 'circle') {
      return { x: shape.cx - shape.r, y: shape.cy - shape.r, width: shape.r * 2, height: shape.r * 2 };
    }

    if (shape.type === 'point') {
      return { x: shape.x, y: shape.y, width: 0, height: 0 };
    }

    if (shape.type === 'path') {
      return this.ribbonBoundsOf(this.ribbonOf(shape, 1, 0));
    }

    const points = shape.type === 'polygon' ? this.contourOf(shape) : shape.points;
    const bounds = this.boundsOfPoints(points);
    const extra = shape.type === 'wall' ? shape.width / 2 : 0;

    return {
      x: bounds.x - extra,
      y: bounds.y - extra,
      width: bounds.width + extra * 2,
      height: bounds.height + extra * 2,
    };
  }

  /**
   * Продление открытых концов ленты в единицах сцены.
   *
   * Конец реки, стоящий у края поля, — не берег: его надо довести до края,
   * чтобы торец ушёл под обрезку поля. Конец в глубине поля (река впадает в
   * озеро) остаётся закрытым: там берег настоящий.
   */
  openEndPads(shape: SceneShape, board: SceneBounds | null, resolution: number): [number, number] {
    if (shape.type !== 'path' || board === null) {
      return [0, 0];
    }

    const geometry = this.ribbons.geometry(shape.points, shape.handles ?? [], shape.widths);
    const count = geometry.center.length;
    if (count < 2) {
      return [0, 0];
    }

    const base = Math.max(1, resolution);
    const reach = base * OPEN_END_REACH_IPARI;
    const past = base * OPEN_END_PAST_IPARI;
    const padAt = (point: ScenePoint, direction: ScenePoint): number => {
      const inside =
        point[0] > board.x &&
        point[0] < board.x + board.width &&
        point[1] > board.y &&
        point[1] < board.y + board.height;
      if (!inside) {
        // Торец уже за полем: хватит небольшого продления под обрезку.
        return past;
      }

      const exit = this.rayExit(point, direction, board);
      if (exit === null || exit > reach) {
        return 0;
      }

      return exit + past;
    };
    const startDirection = this.direction(geometry.center[0], geometry.center[1]);
    const endDirection = this.direction(geometry.center[count - 1], geometry.center[count - 2]);

    return [padAt(geometry.center[0], startDirection), padAt(geometry.center[count - 1], endDirection)];
  }

  /** Направление из `from` в `to`; ноль, если точки совпали. */
  private direction(from: ScenePoint, to: ScenePoint): ScenePoint {
    const dx = from[0] - to[0];
    const dy = from[1] - to[1];
    const length = Math.hypot(dx, dy);
    if (length === 0) {
      return [0, 0];
    }

    return [dx / length, dy / length];
  }

  /** Расстояние до края поля по лучу из точки внутри поля; null — луч не идёт. */
  private rayExit(point: ScenePoint, direction: ScenePoint, board: SceneBounds): number | null {
    if (direction[0] === 0 && direction[1] === 0) {
      return null;
    }

    let exit = Number.POSITIVE_INFINITY;
    if (direction[0] > 1e-6) {
      exit = Math.min(exit, (board.x + board.width - point[0]) / direction[0]);
    }
    if (direction[0] < -1e-6) {
      exit = Math.min(exit, (board.x - point[0]) / direction[0]);
    }
    if (direction[1] > 1e-6) {
      exit = Math.min(exit, (board.y + board.height - point[1]) / direction[1]);
    }
    if (direction[1] < -1e-6) {
      exit = Math.min(exit, (board.y - point[1]) / direction[1]);
    }

    return Number.isFinite(exit) && exit > 0 ? exit : null;
  }

  /** Точки контура фигуры; `rotation` — поворот прямоугольника. */
  points(shape: SceneShape, rotation = 0): ScenePoint[] {
    if (shape.type === 'point') {
      return [[shape.x, shape.y]];
    }

    if (shape.type === 'rect') {
      return this.rectCorners(shape, rotation);
    }

    if (shape.type === 'circle') {
      return [];
    }

    if (shape.type === 'polygon') {
      return this.contourOf(shape);
    }

    if (shape.type === 'path') {
      return this.ribbonOf(shape, 1, 0).center;
    }

    return shape.points;
  }

  /** Попадает ли точка в фигуру с допуском; `rotation` — поворот прямоугольника. */
  contains(shape: SceneShape, point: ScenePoint, tolerance: number, rotation = 0): boolean {
    if (shape.type === 'point') {
      return this.distance(point, [shape.x, shape.y]) <= tolerance;
    }

    if (shape.type === 'circle') {
      return this.distance(point, [shape.cx, shape.cy]) <= shape.r + tolerance;
    }

    if (shape.type === 'rect') {
      const local =
        this.normalizeRotation(rotation) === 0 ? point : this.rotatePoint(point, this.rectCenter(shape), -rotation);

      return (
        local[0] >= shape.x - tolerance &&
        local[0] <= shape.x + shape.w + tolerance &&
        local[1] >= shape.y - tolerance &&
        local[1] <= shape.y + shape.h + tolerance
      );
    }

    if (shape.type === 'wall') {
      return this.distanceToPolyline(point, shape.points) <= shape.width / 2 + tolerance;
    }

    if (shape.type === 'path') {
      const ribbon = this.ribbonOf(shape, 1, 0);
      const bounds = this.ribbonBoundsOf(ribbon);
      if (
        point[0] < bounds.x - tolerance ||
        point[1] < bounds.y - tolerance ||
        point[0] > bounds.x + bounds.width + tolerance ||
        point[1] > bounds.y + bounds.height + tolerance
      ) {
        return false;
      }

      return this.distanceToRibbon(point, ribbon) <= tolerance;
    }

    return this.polygonContains(shape, point, tolerance);
  }

  /**
   * Пересекает ли круг фигуру.
   *
   * Повторяет серверный `SceneGeometry::circleTouches`: у прямоугольника
   * считается расстояние до ближайшей точки, а не запас по осям. Осевой
   * запас раздувал углы и запрещал точки, которые сервер принимает.
   *
   * Граница у всех фигур строгая, как на сервере: точка ровно на
   * `radius + полуширина` стены или на `radius + r` круга ещё допустима.
   * Иначе клиент отвергал шаги, которые сервер принимает, — маршрут вдоль
   * стены в узком месте терял единственную точку разворота.
   */
  circleTouches(shape: SceneShape, point: ScenePoint, radius: number, rotation = 0): boolean {
    if (shape.type === 'circle') {
      return this.distance(point, [shape.cx, shape.cy]) < shape.r + radius;
    }

    if (shape.type === 'wall') {
      return this.distanceToPolyline(point, shape.points) < shape.width / 2 + radius;
    }

    if (shape.type === 'polygon') {
      return this.polygonTouches(shape, point, radius);
    }

    if (shape.type !== 'rect') {
      return this.contains(shape, point, radius, rotation);
    }

    const local =
      this.normalizeRotation(rotation) === 0 ? point : this.rotatePoint(point, this.rectCenter(shape), -rotation);
    const closestX = Math.min(Math.max(local[0], shape.x), shape.x + shape.w);
    const closestY = Math.min(Math.max(local[1], shape.y), shape.y + shape.h);

    return Math.hypot(local[0] - closestX, local[1] - closestY) < radius;
  }

  /**
   * Готовит фигуру для многократных проверок попадания.
   *
   * Контур полигона и осевая ленты тесселируются один раз: `contains` для
   * каждой точки делает это заново, и на десятках тысяч проверок раскладка
   * травы упирается в кривые. Возвращённая проверка даёт тот же результат.
   */
  probe(shape: SceneShape, rotation = 0): SceneShapeProbe {
    if (shape.type === 'rect' && this.normalizeRotation(rotation) !== 0) {
      return {
        bounds: this.bounds(shape, rotation),
        contains: (point, tolerance) => this.contains(shape, point, tolerance, rotation),
      };
    }

    if (shape.type === 'polygon') {
      return {
        bounds: this.polygonBounds(shape),
        contains: (point, tolerance) => this.polygonContains(shape, point, tolerance),
      };
    }

    if (shape.type === 'path') {
      const ribbon = this.ribbonOf(shape, 1, 0);
      const bounds = this.ribbonBoundsOf(ribbon);

      return {
        bounds,
        contains: (point, tolerance) => {
          if (
            point[0] < bounds.x - tolerance ||
            point[1] < bounds.y - tolerance ||
            point[0] > bounds.x + bounds.width + tolerance ||
            point[1] > bounds.y + bounds.height + tolerance
          ) {
            return false;
          }

          return this.distanceToRibbon(point, ribbon) <= tolerance;
        },
      };
    }

    return {
      bounds: this.bounds(shape),
      contains: (point, tolerance) => this.contains(shape, point, tolerance),
    };
  }

  /** Развёрнутый контур полигона с кэшем по объекту фигуры. */
  private contourOf(shape: Extract<SceneShape, { type: 'polygon' }>): ScenePoint[] {
    const cached = this.contours.get(shape);
    if (cached !== undefined) return cached;
    const outline = this.curves.flattenContour(shape.points, shape.handles ?? []);
    this.contours.set(shape, outline);

    return outline;
  }

  /** Габариты развёрнутого контура полигона. */
  private polygonBounds(shape: Extract<SceneShape, { type: 'polygon' }>): SceneBounds {
    const cached = this.contourBounds.get(shape);
    if (cached !== undefined) return cached;
    const bounds = this.boundsOfPoints(this.contourOf(shape));
    this.contourBounds.set(shape, bounds);

    return bounds;
  }

  /** Точка внутри полигона или в допуске от его контура. */
  private polygonContains(
    shape: Extract<SceneShape, { type: 'polygon' }>,
    point: ScenePoint,
    tolerance: number,
  ): boolean {
    const bounds = this.polygonBounds(shape);
    if (
      point[0] < bounds.x - tolerance ||
      point[1] < bounds.y - tolerance ||
      point[0] > bounds.x + bounds.width + tolerance ||
      point[1] > bounds.y + bounds.height + tolerance
    ) {
      return false;
    }
    const outline = this.contourOf(shape);

    return this.pointInPolygon(point, outline) || this.distanceToPolyline(point, outline, true) <= tolerance;
  }

  /** Круг пересекает полигон. */
  private polygonTouches(shape: Extract<SceneShape, { type: 'polygon' }>, point: ScenePoint, radius: number): boolean {
    const bounds = this.polygonBounds(shape);
    if (
      point[0] < bounds.x - radius ||
      point[1] < bounds.y - radius ||
      point[0] > bounds.x + bounds.width + radius ||
      point[1] > bounds.y + bounds.height + radius
    ) {
      return false;
    }
    const outline = this.contourOf(shape);

    return this.pointInPolygon(point, outline) || this.distanceToPolyline(point, outline, true) < radius;
  }

  /** Тесселированная лента с кэшем по фигуре и запасу. */
  private ribbonOf(
    shape: Extract<SceneShape, { type: 'path' | 'wall' }>,
    tolerance: number,
    pad: number,
  ): ReturnType<SceneRibbonService['geometry']> {
    let byKey = this.ribbonsCache.get(shape);
    if (byKey === undefined) {
      byKey = new Map();
      this.ribbonsCache.set(shape, byKey);
    }
    const key = `${tolerance}:${pad}`;
    const cached = byKey.get(key);
    if (cached !== undefined) return cached;
    const geometry =
      shape.type === 'wall'
        ? this.ribbons.geometry(
            shape.points,
            [],
            shape.points.map(() => shape.width),
            tolerance,
            pad,
          )
        : this.ribbons.geometry(shape.points, shape.handles ?? [], shape.widths, tolerance, pad);
    byKey.set(key, geometry);

    return geometry;
  }

  /** Круг целиком помещается в фигуру: проём должен пропускать тело, а не только центр. */
  circleInside(shape: SceneShape, point: ScenePoint, radius: number): boolean {
    if (shape.type === 'circle') {
      return this.distance(point, [shape.cx, shape.cy]) <= shape.r - radius;
    }

    if (shape.type === 'rect') {
      return (
        point[0] - radius >= shape.x &&
        point[0] + radius <= shape.x + shape.w &&
        point[1] - radius >= shape.y &&
        point[1] + radius <= shape.y + shape.h
      );
    }

    if (shape.type === 'polygon') {
      if (!this.polygonContains(shape, point, 0)) return false;
      const outline = this.contourOf(shape);

      return this.pointInPolygon(point, outline) && this.distanceToPolyline(point, outline, true) >= radius;
    }

    return false;
  }

  /** Габариты тесселированной ленты. */
  private ribbonBoundsOf(ribbon: object & { left: ScenePoint[]; right: ScenePoint[] }): SceneBounds {
    const cached = this.ribbonBounds.get(ribbon);
    if (cached !== undefined) return cached;
    const bounds = this.boundsOfPoints([...ribbon.left, ...ribbon.right]);
    this.ribbonBounds.set(ribbon, bounds);

    return bounds;
  }

  /** Расстояние до уже тесселированной ленты. */
  private distanceToRibbon(point: ScenePoint, ribbon: { center: ScenePoint[]; widths: number[] }): number {
    let nearest = Number.POSITIVE_INFINITY;
    for (let index = 1; index < ribbon.center.length; index += 1) {
      const half = Math.max(ribbon.widths[index - 1], ribbon.widths[index]) / 2;
      const segment = this.distanceToSegment(point, ribbon.center[index - 1], ribbon.center[index]);
      nearest = Math.min(nearest, Math.max(0, segment - half));
    }

    return nearest;
  }

  /** Центр фигуры; у прямоугольника поворот не меняет центр. */
  center(shape: SceneShape, rotation = 0): ScenePoint {
    const bounds = this.bounds(shape, rotation);

    return [bounds.x + bounds.width / 2, bounds.y + bounds.height / 2];
  }

  /** Расстояние между точками. */
  distance(from: ScenePoint, to: ScenePoint): number {
    return Math.hypot(to[0] - from[0], to[1] - from[1]);
  }

  /** Минимальное расстояние до полилинии. */
  distanceToPolyline(point: ScenePoint, points: ScenePoint[], closed = false): number {
    let result = Number.POSITIVE_INFINITY;
    for (let index = 0; index < points.length - 1; index += 1) {
      result = Math.min(result, this.distanceToSegment(point, points[index], points[index + 1]));
    }
    // Кольцо замкнуто: последнее ребро `последняя → первая` иначе выпадает,
    // и точка на нём считается лежащей внутри выреза.
    if (closed && points.length > 2) {
      result = Math.min(result, this.distanceToSegment(point, points[points.length - 1], points[0]));
    }

    return result;
  }

  /** Ближайшая точка на отрезке: проекция с отсечением по концам. */
  closestPointOnSegment(point: ScenePoint, start: ScenePoint, end: ScenePoint): ScenePoint {
    const dx = end[0] - start[0];
    const dy = end[1] - start[1];
    const lengthSquared = dx * dx + dy * dy;
    if (lengthSquared === 0) {
      return [start[0], start[1]];
    }

    const t = Math.max(0, Math.min(1, ((point[0] - start[0]) * dx + (point[1] - start[1]) * dy) / lengthSquared));

    return [start[0] + t * dx, start[1] + t * dy];
  }

  /** Расстояние до отрезка. */
  distanceToSegment(point: ScenePoint, start: ScenePoint, end: ScenePoint): number {
    return this.distance(point, this.closestPointOnSegment(point, start, end));
  }

  /**
   * Сдвигает замкнутый контур наружу на `distance` единиц сцены.
   *
   * Митра с пределом: на острых углах точка не улетает далеко, поэтому
   * контур остаётся читаемым. Вогнутые углы могут дать самопересечение —
   * его снимают булевы операции навигации. `null` — контур вырожден.
   */
  offsetPolygon(points: ScenePoint[], distance: number): ScenePoint[] | null {
    const ring: ScenePoint[] = [];
    for (const point of points) {
      const last = ring[ring.length - 1];
      if (last === undefined || last[0] !== point[0] || last[1] !== point[1]) {
        ring.push(point);
      }
    }

    const first = ring[0];
    const last = ring[ring.length - 1];
    if (first !== undefined && last !== undefined && first[0] === last[0] && first[1] === last[1]) {
      ring.pop();
    }

    if (ring.length < 3 || Math.abs(distance) < 1e-9) {
      return ring.length >= 3 ? ring : null;
    }

    let doubledArea = 0;
    for (let index = 0; index < ring.length; index += 1) {
      const current = ring[index];
      const next = ring[(index + 1) % ring.length];
      doubledArea += current[0] * next[1] - next[0] * current[1];
    }

    if (Math.abs(doubledArea) < 1e-9) {
      return null;
    }

    const clockwise = doubledArea < 0;
    const result: ScenePoint[] = [];
    for (let index = 0; index < ring.length; index += 1) {
      const current = ring[index];
      const previous = ring[(index + ring.length - 1) % ring.length];
      const next = ring[(index + 1) % ring.length];
      const before = this.outwardNormal(previous, current, clockwise);
      const after = this.outwardNormal(current, next, clockwise);
      if (before === null || after === null) {
        return null;
      }

      const sum: ScenePoint = [before[0] + after[0], before[1] + after[1]];
      const length = Math.hypot(sum[0], sum[1]);
      const normal: ScenePoint = length < 1e-6 ? before : [sum[0] / length, sum[1] / length];
      // Косинус половины угла: чем острее угол, тем длиннее митра.
      const cosine = normal[0] * before[0] + normal[1] * before[1];
      const miter = Math.min(Math.abs(distance) * 3, Math.abs(distance) / Math.max(0.25, cosine));

      result.push([current[0] + normal[0] * miter, current[1] + normal[1] * miter]);
    }

    return result;
  }

  /** Единичная внешняя нормаль ребра. */
  private outwardNormal(from: ScenePoint, to: ScenePoint, clockwise: boolean): ScenePoint | null {
    const dx = to[0] - from[0];
    const dy = to[1] - from[1];
    const length = Math.hypot(dx, dy);
    if (length < 1e-9) {
      return null;
    }

    // У контура с положительной площадью внешняя сторона — справа от ребра.
    return clockwise ? [-dy / length, dx / length] : [dy / length, -dx / length];
  }

  /** Точка внутри многоугольника. */
  pointInPolygon(point: ScenePoint, polygon: ScenePoint[]): boolean {
    let inside = false;
    for (let current = 0, previous = polygon.length - 1; current < polygon.length; previous = current++) {
      const currentPoint = polygon[current];
      const previousPoint = polygon[previous];
      const crosses =
        currentPoint[1] > point[1] !== previousPoint[1] > point[1] &&
        point[0] <
          ((previousPoint[0] - currentPoint[0]) * (point[1] - currentPoint[1])) / (previousPoint[1] - currentPoint[1]) +
            currentPoint[0];
      if (crosses) {
        inside = !inside;
      }
    }

    return inside;
  }

  /**
   * Замкнутый контур фигуры для навигации.
   *
   * Кривые разворачиваются с тем же допуском, что и в рендере. Круг
   * аппроксимируется многоугольником: навигации не нужен аналитический круг,
   * а булевы операции работают с полигонами. Прямоугольник с запасом
   * скругляет углы дугой запаса, как проверка столкновений тела. Точка контура
   * не имеет.
   */
  outline(shape: SceneShape, pad = 0, circleSegments = 48, rotation = 0): ScenePoint[] {
    if (shape.type === 'point') {
      return [];
    }

    if (shape.type === 'rect') {
      if (pad > 0) {
        // Запас вокруг прямоугольника — это окружность радиуса тела у углов,
        // как в `circleTouches` и на сервере. Осевой квадрат срезал бы угол
        // настолько, что закрывал бы проходы, которые на деле проходимы.
        const perCorner = Math.max(2, Math.min(16, Math.ceil(pad / 8)));
        const arcs: { center: ScenePoint; start: number }[] = [
          { center: [shape.x, shape.y], start: Math.PI },
          { center: [shape.x + shape.w, shape.y], start: (Math.PI * 3) / 2 },
          { center: [shape.x + shape.w, shape.y + shape.h], start: 0 },
          { center: [shape.x, shape.y + shape.h], start: Math.PI / 2 },
        ];
        const corners: ScenePoint[] = [];
        for (const arc of arcs) {
          for (let step = 0; step <= perCorner; step += 1) {
            const angle = arc.start + ((Math.PI / 2) * step) / perCorner;
            corners.push([arc.center[0] + Math.cos(angle) * pad, arc.center[1] + Math.sin(angle) * pad]);
          }
        }

        return this.normalizeRotation(rotation) === 0
          ? corners
          : corners.map((point) => this.rotatePoint(point, this.rectCenter(shape), rotation));
      }

      const corners: ScenePoint[] = [
        [shape.x, shape.y],
        [shape.x + shape.w, shape.y],
        [shape.x + shape.w, shape.y + shape.h],
        [shape.x, shape.y + shape.h],
      ];

      return this.normalizeRotation(rotation) === 0
        ? corners
        : corners.map((point) => this.rotatePoint(point, this.rectCenter(shape), rotation));
    }

    if (shape.type === 'circle') {
      const radius = Math.max(0, shape.r + pad);
      const segments = Math.max(12, Math.min(128, Math.floor(circleSegments)));
      const points: ScenePoint[] = [];
      for (let index = 0; index < segments; index += 1) {
        const angle = (index / segments) * Math.PI * 2;
        points.push([shape.cx + Math.cos(angle) * radius, shape.cy + Math.sin(angle) * radius]);
      }

      return points;
    }

    if (shape.type === 'polygon') {
      const contour = this.contourOf(shape);
      if (pad <= 0) return contour;

      return this.offsetPolygon(contour, pad) ?? contour;
    }

    return this.ribbonOutline(shape, pad);
  }

  /**
   * Замкнутый контур ленты с запасом и скруглёнными торцами.
   *
   * Проверка тела считает расстояние до осевой линии с полушириной, поэтому
   * у конца стены или ленты запас — полукруг радиуса `width / 2 + pad`, а не
   * плоский торец. Иначе навмеш пропускает путь сквозь конец стены.
   */
  private ribbonOutline(shape: Extract<SceneShape, { type: 'path' | 'wall' }>, pad: number): ScenePoint[] {
    const ribbon = this.ribbonOf(shape, 1, pad);
    const count = ribbon.center.length;
    if (count < 2) return [...ribbon.left, ...[...ribbon.right].reverse()];

    const result: ScenePoint[] = [];
    for (const point of ribbon.left) result.push(point);

    const endIndex = count - 1;
    const endTangent = this.segmentDirection(ribbon.center[endIndex - 1], ribbon.center[endIndex]);
    const endRadius = ribbon.widths[endIndex] / 2 + pad;
    const endAngle = Math.atan2(endTangent[1], endTangent[0]) + Math.PI / 2;
    this.appendCap(result, ribbon.center[endIndex], endRadius, endAngle, -Math.PI);

    for (let index = endIndex - 1; index >= 0; index -= 1) {
      result.push(ribbon.right[index]);
    }

    const startTangent = this.segmentDirection(ribbon.center[0], ribbon.center[1]);
    const startRadius = ribbon.widths[0] / 2 + pad;
    const startAngle = Math.atan2(startTangent[1], startTangent[0]) - Math.PI / 2;
    this.appendCap(result, ribbon.center[0], startRadius, startAngle, -Math.PI);

    const ring: ScenePoint[] = [];
    for (const point of result) {
      const last = ring[ring.length - 1];
      if (last !== undefined && this.distance(last, point) <= 1e-6) continue;
      ring.push(point);
    }
    if (ring.length > 1 && this.distance(ring[0], ring[ring.length - 1]) <= 1e-6) ring.pop();

    return ring;
  }

  /** Добавляет дугу торца без совпадающих с уже добавленными крайних точек. */
  private appendCap(outline: ScenePoint[], center: ScenePoint, radius: number, start: number, sweep: number): void {
    if (radius <= 0) return;
    const segments = Math.max(6, Math.min(32, Math.ceil((Math.PI * radius) / 4)));
    for (let step = 1; step < segments; step += 1) {
      const angle = start + (sweep * step) / segments;
      outline.push([center[0] + Math.cos(angle) * radius, center[1] + Math.sin(angle) * radius]);
    }
  }

  /** Единичное направление отрезка. */
  private segmentDirection(from: ScenePoint, to: ScenePoint): ScenePoint {
    const dx = to[0] - from[0];
    const dy = to[1] - from[1];
    const length = Math.hypot(dx, dy);

    return length < 1e-9 ? [1, 0] : [dx / length, dy / length];
  }

  /** Восемь ручек прямоугольника в мировых координатах. */
  rectHandles(shape: { x: number; y: number; w: number; h: number }, rotation: number): SceneRectHandlePoint[] {
    const center = this.rectCenter(shape);
    const right = shape.x + shape.w;
    const bottom = shape.y + shape.h;
    const middleX = center[0];
    const middleY = center[1];
    const local: SceneRectHandlePoint[] = [
      { handle: 'nw', point: [shape.x, shape.y] },
      { handle: 'n', point: [middleX, shape.y] },
      { handle: 'ne', point: [right, shape.y] },
      { handle: 'e', point: [right, middleY] },
      { handle: 'se', point: [right, bottom] },
      { handle: 's', point: [middleX, bottom] },
      { handle: 'sw', point: [shape.x, bottom] },
      { handle: 'w', point: [shape.x, middleY] },
    ];

    if (this.normalizeRotation(rotation) === 0) {
      return local;
    }

    return local.map((handle) => ({ handle: handle.handle, point: this.rotatePoint(handle.point, center, rotation) }));
  }

  /**
   * Новый прямоугольник при перетаскивании ручки.
   *
   * Противоположный угол или край остаётся на месте, поэтому размер меняется
   * от ручки, а не от центра. Поворот учитывается: точка указателя
   * переводится в локальные оси прямоугольника.
   */
  resizeRect(
    shape: { x: number; y: number; w: number; h: number },
    rotation: number,
    handle: SceneRectHandle,
    point: ScenePoint,
    bounds: { width: number; height: number },
  ): { x: number; y: number; w: number; h: number } {
    const center = this.rectCenter(shape);
    const local = this.normalizeRotation(rotation) === 0 ? point : this.rotatePoint(point, center, -rotation);
    let left = shape.x;
    let top = shape.y;
    let right = shape.x + shape.w;
    let bottom = shape.y + shape.h;

    if (handle.includes('w')) {
      left = Math.min(local[0], right - 1);
    }
    if (handle.includes('e')) {
      right = Math.max(local[0], left + 1);
    }
    if (handle.includes('n')) {
      top = Math.min(local[1], bottom - 1);
    }
    if (handle.includes('s')) {
      bottom = Math.max(local[1], top + 1);
    }

    const width = Math.max(1, Math.min(bounds.width, Math.round(right - left)));
    const height = Math.max(1, Math.min(bounds.height, Math.round(bottom - top)));
    const localCenter: ScenePoint = [left + (right - left) / 2, top + (bottom - top) / 2];
    const worldCenter =
      this.normalizeRotation(rotation) === 0 ? localCenter : this.rotatePoint(localCenter, center, rotation);

    return {
      x: Math.max(0, Math.min(bounds.width - width, Math.round(worldCenter[0] - width / 2))),
      y: Math.max(0, Math.min(bounds.height - height, Math.round(worldCenter[1] - height / 2))),
      w: width,
      h: height,
    };
  }

  /** Углы прямоугольника с поворотом вокруг центра. */
  private rectCorners(shape: { x: number; y: number; w: number; h: number }, rotation: number): ScenePoint[] {
    const corners: ScenePoint[] = [
      [shape.x, shape.y],
      [shape.x + shape.w, shape.y],
      [shape.x + shape.w, shape.y + shape.h],
      [shape.x, shape.y + shape.h],
    ];
    if (this.normalizeRotation(rotation) === 0) {
      return corners;
    }

    const center = this.rectCenter(shape);

    return corners.map((point) => this.rotatePoint(point, center, rotation));
  }

  /** Центр прямоугольника. */
  private rectCenter(shape: { x: number; y: number; w: number; h: number }): ScenePoint {
    return [shape.x + shape.w / 2, shape.y + shape.h / 2];
  }

  /** Поворот точки вокруг центра на угол в градусах. */
  private rotatePoint(point: ScenePoint, center: ScenePoint, degrees: number): ScenePoint {
    const radians = (degrees * Math.PI) / 180;
    const cosine = Math.cos(radians);
    const sine = Math.sin(radians);
    const dx = point[0] - center[0];
    const dy = point[1] - center[1];

    return [center[0] + dx * cosine - dy * sine, center[1] + dx * sine + dy * cosine];
  }

  /** Угол в диапазон 0–360. */
  private normalizeRotation(rotation: number): number {
    return ((rotation % 360) + 360) % 360;
  }

  /** Границы набора точек. */
  private boundsOfPoints(points: ScenePoint[]): SceneBounds {
    if (points.length === 0) {
      return { x: 0, y: 0, width: 0, height: 0 };
    }

    const xs = points.map((point) => point[0]);
    const ys = points.map((point) => point[1]);

    return {
      x: Math.min(...xs),
      y: Math.min(...ys),
      width: Math.max(...xs) - Math.min(...xs),
      height: Math.max(...ys) - Math.min(...ys),
    };
  }
}
