import type { MapAreaDecor, MapAreaSeeding, MapDecorSymbol } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import type { MapScatterLayer } from '@/modules/Roleplay/Map/Constant/Map/MAP_SCATTER';
import { MAP_DECOR_LIMITS, MAP_DECOR_SETS } from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';
import { MAP_SEEDING_LIMITS, MAP_SEEDING_MAX } from '@/modules/Roleplay/Map/Constant/Map/MAP_SEEDING';
import { MAP_SCATTER_LIMITS, MAP_SCATTER_MAX } from '@/modules/Roleplay/Map/Constant/Map/MAP_SCATTER';

/** Точка рассыпки: место, символ и множители формы. */
export interface MapDecorPoint {
  x: number;
  y: number;
  /** Какой символ рисуется в точке. */
  kind: MapDecorSymbol;
  /** Поворот, радианы. */
  angle: number;
  /** Множитель размера, 0.75–1.3. */
  size: number;
  /** Номер варианта формы, 0–3. */
  variant: number;
}

/** Точка рассыпки штампов: место, код ассета и множитель формы. */
export interface MapScatterPoint {
  x: number;
  y: number;
  /** Код ассета из слоя пресета. */
  code: string;
  /** Множитель размера, 0.8–1.0. */
  size: number;
}

/** Точка засева области спрайтом. */
export interface MapSeedPoint {
  x: number;
  y: number;
  /** Код ассета. */
  code: string;
  /** Множитель размера относительно `meta.size`. */
  size: number;
  /** Лёгкий поворот, радианы: применяется только на крупном плане. */
  angle: number;
  /** Точка у края полигона: контактная тень плотнее, внутри массива слабее. */
  edge: boolean;
}

/** Верхняя граница символов на одну область: защита панорамы от гигантских полигонов. */
export const MAP_DECOR_MAX_POINTS = 3000;

/** Предел ячеек выборки: тонкий полигон не должен раздувать проход. */
const MAX_CELLS = 20000;

/** Детерминированная раскладка символов внутри полигона области. */
export class MapDecorService {
  private readonly cache = new Map<string, MapDecorPoint[]>();

  private readonly seedCache = new Map<string, MapSeedPoint[]>();

  constructor(private readonly geometry: MapGeometryService) {}

  /** Точки рассыпки; повторный вызов с теми же данными берётся из кэша. */
  layout(areaId: number, path: MapPoint[], decor: MapAreaDecor): MapDecorPoint[] {
    const set = decor.set;
    if (!set || path.length < 3) return [];

    // Незнакомый набор приходит из старых данных: рисуем область без символов,
    // а не падаем на отсутствующем описании.
    const info = MAP_DECOR_SETS[set];
    if (!info) return [];
    const density = clamp(decor.density ?? info.density, MAP_DECOR_LIMITS.density);
    if (density <= 0) return [];

    const jitter = clamp(decor.jitter ?? info.jitter, MAP_DECOR_LIMITS.jitter);
    const scale = clamp(decor.scale ?? info.scale, MAP_DECOR_LIMITS.scale);
    const seed = clamp(decor.seed ?? 0, MAP_DECOR_LIMITS.seed) || areaId || 1;
    const key = [areaId, set, density, jitter, scale, seed, pathHash(path)].join(':');

    const cached = this.cache.get(key);
    if (cached) {
      this.cache.delete(key);
      this.cache.set(key, cached);

      return cached;
    }

    const points = this.scatter(path, info.layers, density, jitter, seed);
    this.cache.set(key, points);
    if (this.cache.size > 128) {
      const oldest = this.cache.keys().next().value;
      if (oldest !== undefined) this.cache.delete(oldest);
    }

    return points;
  }

  /** Сбрасывает кэш раскладки. */
  clear(): void {
    this.cache.clear();
    this.seedCache.clear();
  }

  /**
   * Засев области спрайтами: детерминированная раскладка из настроек.
   *
   * Сгустки собирают деревья вокруг центров: без них равномерная сетка на
   * плотной чаще читается рядками, а не массой.
   *
   * @param areaId Id области: зерно по умолчанию.
   * @param path Полигон области в текущем варианте.
   * @param seeding Настройки засева.
   * @param edgeDistance Полоса у края, где дереву нужна контактная тень.
   * @param spill Насколько крона наплывает за контур, px мира.
   */
  seeding(areaId: number, path: MapPoint[], seeding: MapAreaSeeding, edgeDistance = 40, spill = 0): MapSeedPoint[] {
    const sprites = (seeding.sprites ?? []).filter(
      (sprite) => typeof sprite.code === 'string' && sprite.code !== '' && sprite.share > 0,
    );
    if (sprites.length === 0 || path.length < 3) return [];

    const area = Math.abs(this.geometry.polygonArea(path));
    if (area <= 0) return [];
    const density = clamp(seeding.density, MAP_SEEDING_LIMITS.density);
    const count = Math.min(MAP_SEEDING_MAX, Math.round((area / 10000) * density));
    if (count <= 0) return [];

    const scaleMin = clamp(seeding.scaleMin, MAP_SEEDING_LIMITS.scale);
    const scaleMax = Math.max(scaleMin, clamp(seeding.scaleMax, MAP_SEEDING_LIMITS.scale));
    const clump = clamp(seeding.clump, MAP_SEEDING_LIMITS.clump);
    const jitter = clamp(seeding.jitter, MAP_SEEDING_LIMITS.jitter);
    const seed = clamp(seeding.seed ?? 0, MAP_SEEDING_LIMITS.seed) || areaId || 1;
    const edge = Math.max(0, Math.round(edgeDistance));
    const overhang = Math.max(0, Math.round(spill));
    const key = [
      areaId,
      density,
      scaleMin,
      scaleMax,
      clump,
      jitter,
      seed,
      edge,
      overhang,
      sprites.map((sprite) => `${sprite.code}:${sprite.share}`).join(','),
      pathHash(path),
    ].join(':');

    const cached = this.seedCache.get(key);
    if (cached) {
      this.seedCache.delete(key);
      this.seedCache.set(key, cached);

      return cached;
    }

    const points = this.scatterSeeds(path, area, sprites, {
      count,
      scaleMin,
      scaleMax,
      clump,
      jitter,
      seed,
      edge,
      spill: overhang,
    });
    this.seedCache.set(key, points);
    if (this.seedCache.size > 64) {
      const oldest = this.seedCache.keys().next().value;
      if (oldest !== undefined) this.seedCache.delete(oldest);
    }

    return points;
  }

  /** Раскладка засева: точки, код, размер, поворот и признак края. */
  private scatterSeeds(
    path: MapPoint[],
    area: number,
    sprites: MapAreaSeeding['sprites'],
    options: {
      count: number;
      scaleMin: number;
      scaleMax: number;
      clump: number;
      jitter: number;
      seed: number;
      edge: number;
      spill: number;
    },
  ): MapSeedPoint[] {
    const cells =
      options.clump <= 0
        ? this.sampleCells([path], options.count, options.jitter, options.seed).points
        : this.clusterCells(path, area, options);
    if (cells.length === 0) return [];

    // Выбор кода и размера идёт своим потоком: правка густоты не должна
    // сдвигать смесь так, будто поменяли зерно.
    const random = seededRandom(options.seed ^ 0x9e3779b9);
    const shares = sprites.map((sprite) => Math.max(0, sprite.share));
    const total = shares.reduce((sum, share) => sum + share, 0) || 1;
    const points: MapSeedPoint[] = [];
    for (const cell of this.thin(cells, options.count)) {
      const pick = random() * total;
      let running = 0;
      let code = sprites[0].code;
      for (let index = 0; index < sprites.length; index += 1) {
        running += shares[index];
        if (pick <= running) {
          code = sprites[index].code;
          break;
        }
      }

      points.push({
        x: cell.x,
        y: cell.y,
        code,
        size: (options.scaleMin + random() * (options.scaleMax - options.scaleMin)) / 100,
        // Лёгкий наклон убирает ощущение клонированных спрайтов, но не
        // разворачивает запечённый свет. На общем плане painter его не крутит:
        // там дерево меньше пары десятков пикселей.
        angle: (random() - 0.5) * 0.12,
        edge: this.nearEdge(cell, path, options.edge),
      });
    }

    return points;
  }

  /** Сгустки: центры сеткой, вокруг каждого — несколько стволов. */
  private clusterCells(
    path: MapPoint[],
    area: number,
    options: { count: number; clump: number; jitter: number; seed: number; spill: number },
  ): { x: number; y: number }[] {
    const count = options.count;
    const centerCount = Math.max(1, Math.round(count / 6));
    const centers = this.sampleCells([path], centerCount, 90, options.seed + 17).points;
    if (centers.length === 0) {
      return this.sampleCells([path], count, options.jitter, options.seed).points;
    }

    const baseCell = Math.sqrt(area / count);
    // Чем выше скучкованность, тем теснее сгусток и заметнее просветы между ними.
    const radius = baseCell * 1.4 * (1.15 - (options.clump / 100) * 0.45);
    const random = seededRandom(options.seed ^ 0x85ebca6b);
    const points: { x: number; y: number }[] = [];
    let guard = count * 12;
    while (points.length < count && guard > 0) {
      guard -= 1;
      const center = centers[Math.floor(random() * centers.length)];
      const angle = random() * Math.PI * 2;
      const distance = radius * Math.sqrt(random());
      const x = center.x + Math.cos(angle) * distance;
      const y = center.y + Math.sin(angle) * distance;
      // Край массива не режем ножницами: крона может свисать за контур.
      if (
        !this.geometry.pointInPolygon([x, y], path) &&
        (options.spill <= 0 || !this.nearEdge({ x, y }, path, options.spill))
      ) {
        continue;
      }
      points.push({ x, y });
    }

    // Узкое место полигона могло не набрать сгустков: добираем сеткой.
    if (points.length < count) {
      const rest = this.sampleCells([path], count - points.length, options.jitter, options.seed + 29).points;
      for (const point of rest) {
        if (points.length >= count) break;
        points.push(point);
      }
    }

    return points;
  }

  /** Точка ближе `distance` к границе полигона. */
  private nearEdge(point: { x: number; y: number }, path: MapPoint[], distance: number): boolean {
    if (distance <= 0) return false;
    const limit = distance * distance;
    for (let index = 0, previous = path.length - 1; index < path.length; previous = index, index += 1) {
      const [x1, y1] = path[previous];
      const [x2, y2] = path[index];
      const dx = x2 - x1;
      const dy = y2 - y1;
      const length = dx * dx + dy * dy;
      const t = length === 0 ? 0 : Math.max(0, Math.min(1, ((point.x - x1) * dx + (point.y - y1) * dy) / length));
      const offsetX = x1 + t * dx - point.x;
      const offsetY = y1 + t * dy - point.y;
      if (offsetX * offsetX + offsetY * offsetY <= limit) return true;
    }

    return false;
  }

  /**
   * Рассыпка штампов по области: та же сетка, зерно и разброс, что у декора.
   *
   * Возвращает точки в мировых координатах; загрузку ассетов и запись штампов
   * делает вызывающий слой.
   *
   * @param areaId Id области: зерно по умолчанию.
   * @param polygons Полигоны области в текущем варианте.
   * @param layers Коды ассетов и их доли.
   * @param options Плотность, разброс и зерно.
   */
  scatterAssets(
    areaId: number,
    polygons: MapPoint[][],
    layers: MapScatterLayer[],
    options: { density: number; jitter: number; seed: number },
  ): MapScatterPoint[] {
    const valid = polygons.filter((polygon) => polygon.length >= 3);
    if (valid.length === 0 || layers.length === 0) return [];

    const area = valid.reduce((sum, polygon) => sum + Math.abs(this.geometry.polygonArea(polygon)), 0);
    if (area <= 0 || options.density <= 0) return [];

    const density = clamp(options.density, MAP_SCATTER_LIMITS.density);

    const count = Math.min(MAP_SCATTER_MAX, Math.round((area / 10000) * density));
    if (count <= 0) return [];

    const jitter = clamp(options.jitter, MAP_DECOR_LIMITS.jitter);
    const seed = clamp(options.seed ?? 0, MAP_SCATTER_LIMITS.seed) || areaId || 1;
    const { points: cells, random } = this.sampleCells(valid, count, jitter, seed);
    if (cells.length === 0) return [];

    // Веса кодов внутри пресета: накопленная доля выбирает ассет точки.
    const shares = layers.map((layer) => Math.max(0, layer.share));
    const total = shares.reduce((sum, share) => sum + share, 0) || 1;

    const points = cells.map(({ x, y }) => {
      const pick = random() * total;
      let running = 0;
      let code = layers[0].code;
      for (let index = 0; index < layers.length; index += 1) {
        running += shares[index];
        if (pick <= running) {
          code = layers[index].code;
          break;
        }
      }

      return {
        x,
        y,
        code,
        // Разброс только вниз: штампы рассыпки не крупнее заданного размера.
        size: 0.8 + random() * 0.2,
      } satisfies MapScatterPoint;
    });

    return this.thin(points, count);
  }

  private scatter(
    path: MapPoint[],
    layers: { symbol: MapDecorSymbol; share: number }[],
    density: number,
    jitter: number,
    seed: number,
  ): MapDecorPoint[] {
    const area = Math.abs(this.geometry.polygonArea(path));
    const count = Math.min(MAP_DECOR_MAX_POINTS, Math.round((area / 10000) * density));
    if (count <= 0 || layers.length === 0) return [];

    const { points: cells, random } = this.sampleCells([path], count, jitter, seed);
    if (cells.length === 0) return [];

    // Веса символов внутри набора: накопленная доля выбирает символ точки.
    const shares = layers.map((layer) => Math.max(0, layer.share));
    const total = shares.reduce((sum, share) => sum + share, 0) || 1;

    const points = cells.map(({ x, y }) => {
      const angle = (random() - 0.5) * 0.6;
      const size = 0.75 + random() * 0.55;
      const variant = Math.floor(random() * 4);
      const pick = random() * total;

      let running = 0;
      let kind = layers[0].symbol;
      for (let index = 0; index < layers.length; index += 1) {
        running += shares[index];
        if (pick <= running) {
          kind = layers[index].symbol;
          break;
        }
      }

      return { x, y, kind, angle, size, variant };
    });

    return this.thin(points, count);
  }

  /** Ячейки сетки внутри объединения полигонов и общий генератор. */
  private sampleCells(
    polygons: MapPoint[][],
    count: number,
    jitter: number,
    seed: number,
  ): { points: { x: number; y: number }[]; random: () => number } {
    const random = seededRandom(seed);
    const area = polygons.reduce((sum, polygon) => sum + Math.abs(this.geometry.polygonArea(polygon)), 0);
    if (area <= 0 || count <= 0) return { points: [], random };

    const [minX, minY, maxX, maxY] = boundsOf(polygons);
    let cell = Math.sqrt(area / count);
    if (cell <= 0) return { points: [], random };

    const spanX = Math.max(cell, maxX - minX);
    const spanY = Math.max(cell, maxY - minY);
    if ((spanX / cell) * (spanY / cell) > MAX_CELLS) {
      cell = Math.sqrt((spanX * spanY) / MAX_CELLS);
    }

    const columns = Math.max(1, Math.ceil(spanX / cell));
    const rows = Math.max(1, Math.ceil(spanY / cell));
    const spread = (jitter / 100) * cell * 0.5;
    const points: { x: number; y: number }[] = [];

    for (let row = 0; row < rows; row += 1) {
      for (let column = 0; column < columns; column += 1) {
        const x = minX + (column + 0.5) * cell + (random() - 0.5) * 2 * spread;
        const y = minY + (row + 0.5) * cell + (random() - 0.5) * 2 * spread;
        if (!this.inPolygons([x, y], polygons)) continue;
        points.push({ x, y });
      }
    }

    return { points, random };
  }

  /** Точка внутри хотя бы одного полигона. */
  private inPolygons(point: MapPoint, polygons: MapPoint[][]): boolean {
    return polygons.some((polygon) => this.geometry.pointInPolygon(point, polygon));
  }

  /**
   * Сетка даёт примерно `count` точек; лишние прореживаем равномерно по
   * списку, чтобы не срезать низ полигона.
   */
  private thin<T>(points: T[], count: number): T[] {
    if (points.length <= count) return points;

    const thinned: T[] = [];
    const step = count / points.length;
    let carry = 0;
    for (const point of points) {
      carry += step;
      if (carry >= 1) {
        carry -= 1;
        thinned.push(point);
      }
    }

    return thinned;
  }
}

/** Границы объединения полигонов. */
function boundsOf(polygons: MapPoint[][]): [number, number, number, number] {
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const polygon of polygons) {
    for (const [x, y] of polygon) {
      minX = Math.min(minX, x);
      minY = Math.min(minY, y);
      maxX = Math.max(maxX, x);
      maxY = Math.max(maxY, y);
    }
  }

  return [minX, minY, maxX, maxY];
}

/** Компактный хеш пути: правка геометрии меняет ключ кэша. */
function pathHash(path: MapPoint[]): number {
  let hash = 0x811c9dc5;
  for (const [x, y] of path) {
    hash = Math.imul(hash ^ Math.round(x * 100), 0x01000193);
    hash = Math.imul(hash ^ Math.round(y * 100), 0x01000193);
  }

  return hash >>> 0;
}

function clamp(value: number, range: { min: number; max: number }): number {
  const number = Math.round(Number(value));
  if (!Number.isFinite(number)) return range.min;

  return Math.min(range.max, Math.max(range.min, number));
}

/** Тот же генератор, что раскладывает рябь течения. */
function seededRandom(seed: number): () => number {
  let state = seed >>> 0;

  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let value = state;
    value = Math.imul(value ^ (value >>> 15), value | 1);
    value ^= value + Math.imul(value ^ (value >>> 7), value | 61);

    return ((value ^ (value >>> 14)) >>> 0) / 4294967296;
  };
}
