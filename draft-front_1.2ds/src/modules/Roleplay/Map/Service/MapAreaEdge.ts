import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapTerrainSeamProfile } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { loopNoise } from '@/modules/Roleplay/Map/Utils/noise';
import { pathHash } from '@/modules/Roleplay/Map/Utils/pathHash';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

/** Точка выеденного контура и нормаль, по которой отходит крошка. */
export interface MapAreaEdgeSample {
  point: MapPoint;
  /** Единичная нормаль контура в этой точке. */
  normal: MapPoint;
  /** Пройденная доля периметра 0..1. */
  progress: number;
}

/** Выеденный контур области: форма для заливки, грунта и крошки. */
export interface MapAreaEdge {
  /** Контур с буграми, без повтора первой точки. */
  points: MapPoint[];
  /** Сэмплы выеденного контура: по ним сыплется крошка. */
  samples: MapAreaEdgeSample[];
  /** Наибольшее смещение от настоящего контура, px мира. */
  amplitude: number;
  /** Готовый путь: клип и заливка. */
  path: Path2D;
}

/**
 * Выеденная кромка области.
 *
 * Настоящий полигон не меняется: вдоль него в обе стороны набираются бугры —
 * где-то язык наружу, где-то выгрыз внутрь. Бугры локальные (приподнятая
 * косинусная шапка), а между ними остаются ровные участки: поэтому край
 * читается изъеденным, а не волнистым. В выгрызах видна нижняя область,
 * языки заходят на соседнюю — шов живёт с двух сторон без подгонки чужого
 * цвета.
 *
 * Раскладка детерминирована id области и хэшем контура, поэтому кэшируется и
 * не мерцает при панораме.
 */
export class MapAreaEdgeService {
  private readonly edges = new Map<string, MapAreaEdge>();

  /** Контур с буграми и готовым путём. */
  edgeOf(areaId: number, polygon: MapPoint[], profile: MapTerrainSeamProfile): MapAreaEdge {
    const key = `${areaId}:${profile}:${pathHash(polygon)}`;
    const cached = this.edges.get(key);
    if (cached !== undefined) {
      this.edges.delete(key);
      this.edges.set(key, cached);

      return cached;
    }

    const edge = buildEdge(areaId, polygon, profile);
    this.edges.set(key, edge);
    if (this.edges.size > 256) {
      const oldest = this.edges.keys().next().value;
      if (oldest !== undefined) this.edges.delete(oldest);
    }

    return edge;
  }
}

/** Строит выеденный контур: пересэмплирование, нормали, бугры и путь. */
function buildEdge(areaId: number, polygon: MapPoint[], profile: MapTerrainSeamProfile): MapAreaEdge {
  const perimeter = perimeterOf(polygon);
  const config = MAP_TERRAIN_SEAM.edges[profile];
  if (polygon.length < 3 || perimeter < MAP_TERRAIN_SEAM.minPerimeter) {
    return { points: polygon, samples: samplesOf(polygon), amplitude: 0, path: pathOf(polygon) };
  }

  const step = Math.max(MAP_TERRAIN_SEAM.step, perimeter / MAP_TERRAIN_SEAM.maxSamples);
  const base = resample(polygon, step);
  const count = base.length;
  if (count < 3) {
    return { points: polygon, samples: samplesOf(polygon), amplitude: 0, path: pathOf(polygon) };
  }

  const normals = base.map((_, index) => normalAt(base, index));
  const seed = (Math.imul(areaId >>> 0, 2654435761) ^ pathHash(polygon) ^ profileSeed(profile)) >>> 0;
  const random = seededRandom(seed);
  const offsets = new Float64Array(count);

  // Мелкая рябь: даже между буграми кромка не должна быть линейкой.
  const fineCells = Math.max(6, Math.round(perimeter / 24));
  for (let index = 0; index < count; index += 1) {
    const noise = loopNoise(seed + 3, (index / count) * fineCells, fineCells);
    offsets[index] = (noise - 0.5) * 2 * config.jitter;
  }

  // Бугры: локальные шапки со знаком. Сумма соседних даёт тяжёлый хвост —
  // редкие глубокие выгрызы и крупные языки.
  const clumps = Math.max(2, Math.round(perimeter / config.spacing));
  const limit = config.amplitude * 1.2;
  addBumps(offsets, count, clumps, config.width, config.amplitude, step, random, limit);
  // Заливы помельче: кромка дробится, но остаётся округлой. Узкие глубокие
  // зазубрины давали иглы и читались вырезанной бумагой, поэтому заливы
  // широкие, а стыки дополнительно скругляются.
  const bays = Math.max(3, Math.round(perimeter / (config.spacing * 0.7)));
  addBumps(offsets, count, bays, [10, 22], config.amplitude * 0.45, step, random, limit);
  // Скругление: снимает углы на стыках бугров, но не съедает сами бугры.
  smoothLoop(offsets);
  for (let index = 0; index < count; index += 1) {
    offsets[index] = Math.max(-limit, Math.min(limit, offsets[index]));
  }

  const points: MapPoint[] = base.map((point, index) => [
    point[0] + normals[index][0] * offsets[index],
    point[1] + normals[index][1] * offsets[index],
  ]);

  return { points, samples: samplesOf(points), amplitude: config.amplitude, path: pathOf(points) };
}

/** Скругляет стыки бугров: три точки по кругу, три прохода. */
function smoothLoop(offsets: Float64Array): void {
  const count = offsets.length;
  if (count < 4) return;
  const source = Float64Array.from(offsets);
  for (let pass = 0; pass < 3; pass += 1) {
    for (let index = 0; index < count; index += 1) {
      const before = source[modulo(index - 1, count)];
      const after = source[modulo(index + 1, count)];
      offsets[index] = before * 0.25 + source[index] * 0.5 + after * 0.25;
    }
    source.set(offsets);
  }
}

/**
 * Добавляет к смещениям набор локальных бугров.
 *
 * Бугор — косинусная шапка на участке контура: край поднимается наружу или
 * вгрызается внутрь, а между буграми остаётся ровный участок. Сумма бугров
 * разных размеров и даёт изъеденный край.
 */
function addBumps(
  offsets: Float64Array,
  count: number,
  clumps: number,
  width: readonly [number, number],
  amplitude: number,
  step: number,
  random: () => number,
  limit: number,
): void {
  for (let clump = 0; clump < clumps; clump += 1) {
    const center = random() * count;
    const widthPx = width[0] + random() * (width[1] - width[0]);
    const half = Math.max(0.6, widthPx / step / 2);
    const sign = random() < 0.5 ? -1 : 1;
    // Тяжёлый хвост: большинство бугров мелкие, редкие — глубокие.
    const height = amplitude * (0.15 + 0.85 * random() ** 2.2) * sign;
    for (let index = Math.floor(center - half); index <= Math.ceil(center + half); index += 1) {
      const position = index - center;
      if (Math.abs(position) > half) continue;
      const weight = 0.5 * (1 + Math.cos((Math.PI * position) / half));
      const target = modulo(index, count);
      offsets[target] = Math.max(-limit, Math.min(limit, offsets[target] + height * weight));
    }
  }
}

/** Сэмплы контура: точка, нормаль и доля периметра через равный шаг. */ function samplesOf(
  polygon: MapPoint[],
): MapAreaEdgeSample[] {
  const perimeter = perimeterOf(polygon);
  if (polygon.length < 3 || perimeter <= 0) return [];
  const step = Math.max(MAP_TERRAIN_SEAM.step, perimeter / MAP_TERRAIN_SEAM.maxSamples);
  const points = resample(polygon, step);
  const result: MapAreaEdgeSample[] = [];
  let distance = 0;
  for (let index = 0; index < points.length; index += 1) {
    const from = points[index];
    const to = points[(index + 1) % points.length];
    const length = distanceBetween(from, to);
    result.push({
      point: from,
      normal: unitNormal(from, to),
      progress: distance / perimeter,
    });
    distance += length;
  }

  return result;
}

/** Точки через равный шаг по дуге: ровная кромка без длинных хорд. */
function resample(polygon: MapPoint[], step: number): MapPoint[] {
  const result: MapPoint[] = [polygon[0]];
  let next = step;
  for (let index = 0; index < polygon.length; index += 1) {
    const from = polygon[index];
    const to = polygon[(index + 1) % polygon.length];
    const length = distanceBetween(from, to);
    if (length <= 1e-6) continue;
    while (next <= length) {
      const t = next / length;
      result.push([from[0] + (to[0] - from[0]) * t, from[1] + (to[1] - from[1]) * t]);
      next += step;
    }
    next -= length;
  }

  return result;
}

/** Нормаль в вершине: единичная биссектриса угла, иначе нормаль сегмента. */
function normalAt(points: MapPoint[], index: number): MapPoint {
  const count = points.length;
  if (count < 2) return [1, 0];
  const before = unitNormal(points[(index - 1 + count) % count], points[index]);
  const after = unitNormal(points[index], points[(index + 1) % count]);
  const sum: MapPoint = [before[0] + after[0], before[1] + after[1]];
  const length = Math.hypot(sum[0], sum[1]);
  if (length < 1e-6) return after;

  return [sum[0] / length, sum[1] / length];
}

/** Единичная нормаль сегмента: левая относительно направления. */
function unitNormal(from: MapPoint, to: MapPoint): MapPoint {
  const dx = to[0] - from[0];
  const dy = to[1] - from[1];
  const length = Math.hypot(dx, dy);
  if (length < 1e-6) return [0, 0];

  return [-dy / length, dx / length];
}

/** Замкнутый путь по точкам. */
function pathOf(points: MapPoint[]): Path2D {
  const path = new Path2D();
  if (points.length < 3) return path;
  path.moveTo(points[0][0], points[0][1]);
  for (let index = 1; index < points.length; index += 1) {
    path.lineTo(points[index][0], points[index][1]);
  }
  path.closePath();

  return path;
}

/** Периметр замкнутого контура, px мира. */
function perimeterOf(polygon: MapPoint[]): number {
  let perimeter = 0;
  for (let index = 0; index < polygon.length; index += 1) {
    perimeter += distanceBetween(polygon[index], polygon[(index + 1) % polygon.length]);
  }

  return perimeter;
}

function distanceBetween(from: MapPoint, to: MapPoint): number {
  return Math.hypot(to[0] - from[0], to[1] - from[1]);
}

/** Зерно профиля: у леса и луга кромка не повторяет один рисунок. */
function profileSeed(profile: MapTerrainSeamProfile): number {
  let hash = 0x811c9dc5;
  for (let index = 0; index < profile.length; index += 1) {
    hash = Math.imul(hash ^ profile.charCodeAt(index), 0x01000193);
  }

  return hash >>> 0;
}

/** Остаток по модулю для неотрицательных индексов. */
function modulo(value: number, period: number): number {
  return ((value % period) + period) % period;
}
