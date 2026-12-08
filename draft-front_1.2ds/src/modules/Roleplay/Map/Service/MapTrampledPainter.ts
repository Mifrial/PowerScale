import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { MAP_LINE_ROAD } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_ROAD';
import { MAP_TRAMPLED } from '@/modules/Roleplay/Map/Constant/Map/MAP_TRAMPLED';
import { mapSymbolMirrorOf, mapSymbolSizeOf } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import type { MapDirtTexture } from '@/modules/Roleplay/Map/Service/MapDirtTexture';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { mapDirtTexture } from '@/modules/Roleplay/Map/Service/Instance/mapDirtTexture';
import { pathHash } from '@/modules/Roleplay/Map/Utils/pathHash';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

/** Готовый патч земли в локальных координатах штампа. */
interface TrampledPatch {
  canvas: HTMLCanvasElement;
  minX: number;
  minY: number;
  width: number;
  height: number;
}

/** Пятно земли: место, форма и цвет. */
interface TrampledSpot {
  x: number;
  y: number;
  angle: number;
  length: number;
  width: number;
  color: string;
  alpha: number;
}

/** Рамка контура. */
interface TrampledBounds {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/**
 * Земля под штампом: утоптанная площадка вокруг крупного города.
 *
 * Контур хранится в локальных координатах штампа, поэтому площадка следует за
 * масштабом, поворотом и зеркалом. Патч собирается один раз на форму и масштаб
 * кадра: в кадре остаётся один drawImage.
 */
export class MapTrampledPainter {
  private readonly patches = new Map<string, TrampledPatch | null>();

  constructor(
    private readonly texture: MapDirtTexture = mapDirtTexture,
    private readonly geometry: MapGeometryService = new MapGeometryService(),
  ) {}

  /**
   * Рисует площадку под штампом.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп.
   * @param polygon Контур в локальных координатах штампа.
   * @param pixelScale Экранных пикселей на единицу мира.
   */
  paint(context: CanvasRenderingContext2D, symbol: MapSymbol, polygon: MapPoint[], pixelScale: number): void {
    if (polygon.length < 3) return;
    const patch = this.patchOf(symbol, polygon, pixelScale);
    if (patch === null) return;

    const scale = symbol.scale / 100;
    const mirror = mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta);
    context.save();
    context.translate(symbol.x, symbol.y);
    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    context.scale(scale * (mirror === 'x' ? -1 : 1), scale * (mirror === 'y' ? -1 : 1));
    context.drawImage(patch.canvas, patch.minX, patch.minY, patch.width, patch.height);
    context.restore();
  }

  /** Контур площадки в локальных координатах; без своего — контур основания. */
  contourOf(symbol: MapSymbol): MapPoint[] {
    const trampled = symbol.trampledFootprint ?? [];
    if (trampled.length >= 3) return this.geometry.flattenContour(trampled, symbol.trampledHandles ?? []);

    const footprint = symbol.footprint ?? [];
    if (footprint.length >= 3) return this.geometry.flattenContour(footprint, symbol.footprintHandles ?? []);

    const size = mapSymbolSizeOf(symbol.assetMeta);
    if (size <= 0) return [];
    const radiusX = size * 0.62;
    const radiusY = size * 0.24;
    const points: MapPoint[] = [];
    const steps = 40;
    for (let index = 0; index < steps; index += 1) {
      const angle = (index / steps) * Math.PI * 2;
      points.push([Math.cos(angle) * radiusX, Math.sin(angle) * radiusY]);
    }

    return points;
  }

  /** Патч по форме и экранному масштабу. */
  private patchOf(symbol: MapSymbol, polygon: MapPoint[], pixelScale: number): TrampledPatch | null {
    const ratio = Math.max(1, Math.min(MAP_TRAMPLED.maxPixelRatio, pixelScale * (symbol.scale / 100)));
    const key = `${symbol.assetId}|${pathHash(polygon)}|${symbol.scale}|${ratio.toFixed(2)}`;
    const cached = this.patches.get(key);
    if (cached !== undefined) return cached;

    const patch = this.buildPatch(polygon, ratio);
    if (this.patches.size >= MAP_TRAMPLED.cacheLimit) {
      const oldest = this.patches.keys().next().value;
      if (oldest !== undefined) this.patches.delete(oldest);
    }
    this.patches.set(key, patch);

    return patch;
  }

  /** Сборка мягкого патча: слои затухания, зерно и детали внутри ядра. */
  private buildPatch(polygon: MapPoint[], ratio: number): TrampledPatch | null {
    const bounds = boundsOf(polygon);
    const fade = MAP_TRAMPLED.fade;
    const minX = bounds.minX - fade;
    const minY = bounds.minY - fade;
    const width = bounds.maxX - bounds.minX + fade * 2;
    const height = bounds.maxY - bounds.minY + fade * 2;
    if (width <= 0 || height <= 0) return null;

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.ceil(width * ratio));
    canvas.height = Math.max(1, Math.ceil(height * ratio));
    const context = canvas.getContext('2d');
    if (context === null) return null;

    context.scale(ratio, ratio);
    context.translate(-minX, -minY);

    const centroid = this.geometry.polygonCentroid(polygon);
    const radius = Math.max(1, Math.max(width, height) / 2);
    const steps = Math.max(1, MAP_TRAMPLED.steps);
    const colorAlpha = this.perLayer(MAP_TRAMPLED.strength);
    const baseAlpha = this.perLayer(MAP_LINE_ROAD.dirt.base.alpha * MAP_TRAMPLED.strength);
    const grain = this.texture.grainPattern(context, 'dirt');
    const grainAlpha = Math.min(1, MAP_TRAMPLED.grain.alpha);

    // Наружные слои шире и прозрачнее: край растворяется, как у грунтовой
    // дороги, а не заканчивается ровной линией.
    for (let step = 0; step < steps; step += 1) {
      const t = steps === 1 ? 1 : step / (steps - 1);
      const grow = 1 + (fade / radius) * (1 - t);
      const path = this.scaledPath(polygon, centroid, grow);
      context.fillStyle = MAP_TRAMPLED.soil;
      context.globalAlpha = colorAlpha;
      context.fill(path);
      context.fillStyle = MAP_LINE_ROAD.dirt.base.color;
      context.globalAlpha = baseAlpha;
      context.fill(path);
      if (grain !== null) {
        context.fillStyle = grain;
        context.globalAlpha = grainAlpha;
        context.fill(path);
      }
    }
    context.globalAlpha = 1;

    const core = this.pathOf(polygon);
    context.save();
    context.clip(core);
    this.paintSpots(context, polygon);
    context.restore();

    return { canvas, minX, minY, width, height };
  }

  /** Пятна и галька внутри ядра: ровная заливка выглядит наклейкой. */
  private paintSpots(context: CanvasRenderingContext2D, polygon: MapPoint[]): void {
    const area = this.geometry.polygonArea(polygon);
    const bounds = boundsOf(polygon);
    const random = seededRandom(pathHash(polygon) || 1);
    const mottleCount = this.spotCount(area, MAP_TRAMPLED.mottleDensity, MAP_TRAMPLED.maxMottle);
    const gritCount = this.spotCount(area, MAP_TRAMPLED.gritDensity, MAP_TRAMPLED.maxGrit);

    for (const spot of this.mottlesOf(mottleCount, bounds, polygon, random)) this.paintSpot(context, spot);
    for (const spot of this.gritsOf(gritCount, bounds, polygon, random)) this.paintSpot(context, spot);
  }

  /** Мягкие пятна земли: ровная заливка без них выглядит наклейкой. */
  private mottlesOf(count: number, bounds: TrampledBounds, polygon: MapPoint[], random: () => number): TrampledSpot[] {
    const config = MAP_LINE_ROAD.dirt.mottle;
    const spots: TrampledSpot[] = [];
    let attempts = 0;
    const limit = count * 30;
    while (spots.length < count && attempts < limit) {
      attempts += 1;
      const point = this.randomPoint(bounds, polygon, random);
      if (point === null) continue;
      const alpha = config.alpha.min + random() * (config.alpha.max - config.alpha.min);
      if (alpha <= 0.004) continue;
      spots.push({
        x: point[0],
        y: point[1],
        angle: random() * Math.PI,
        length: config.length.min + random() * (config.length.max - config.length.min),
        width: config.width.min + random() * (config.width.max - config.width.min),
        color: random() < config.darkShare ? config.darkColor : config.lightColor,
        alpha,
      });
    }

    return spots;
  }

  /** Галька: мелкие светлые и тёмные зёрна внутри ядра. */
  private gritsOf(count: number, bounds: TrampledBounds, polygon: MapPoint[], random: () => number): TrampledSpot[] {
    const config = MAP_LINE_ROAD.dirt.grit;
    const spots: TrampledSpot[] = [];
    let attempts = 0;
    const limit = count * 30;
    while (spots.length < count && attempts < limit) {
      attempts += 1;
      const point = this.randomPoint(bounds, polygon, random);
      if (point === null) continue;
      const alpha = config.alpha.min + random() * (config.alpha.max - config.alpha.min);
      if (alpha <= 0.004) continue;
      const size = config.size.min + random() * (config.size.max - config.size.min);
      spots.push({
        x: point[0],
        y: point[1],
        angle: random() * Math.PI,
        length: size * (0.8 + random() * 0.5),
        width: size,
        color: random() < config.lightShare ? config.lightColor : config.darkColor,
        alpha,
      });
    }

    return spots;
  }

  /** Случайная точка внутри контура: отбраковка по рамке. */
  private randomPoint(bounds: TrampledBounds, polygon: MapPoint[], random: () => number): MapPoint | null {
    const point: MapPoint = [
      bounds.minX + random() * (bounds.maxX - bounds.minX),
      bounds.minY + random() * (bounds.maxY - bounds.minY),
    ];

    return this.geometry.pointInPolygon(point, polygon) ? point : null;
  }

  private paintSpot(context: CanvasRenderingContext2D, spot: TrampledSpot): void {
    const sprite = this.texture.blobSprite(spot.color);
    if (sprite === null) return;
    context.save();
    context.translate(spot.x, spot.y);
    context.rotate(spot.angle);
    context.globalAlpha = Math.max(0, Math.min(1, spot.alpha));
    context.drawImage(sprite, -spot.length / 2, -spot.width / 2, spot.length, spot.width);
    context.restore();
  }

  private spotCount(area: number, density: number, max: number): number {
    return Math.max(2, Math.min(max, Math.round((area / 10000) * density)));
  }

  /** Доля непрозрачности одного слоя: сумма слоёв даёт целевую плотность. */
  private perLayer(target: number): number {
    const value = Math.max(0, Math.min(1, target));
    const steps = Math.max(1, MAP_TRAMPLED.steps);

    return 1 - (1 - value) ** (1 / steps);
  }

  /** Контур, растянутый от центроида: слои мягкого края. */
  private scaledPath(polygon: MapPoint[], centroid: MapPoint, factor: number): Path2D {
    const path = new Path2D();
    polygon.forEach(([x, y], index) => {
      const px = centroid[0] + (x - centroid[0]) * factor;
      const py = centroid[1] + (y - centroid[1]) * factor;
      if (index === 0) path.moveTo(px, py);
      else path.lineTo(px, py);
    });
    path.closePath();

    return path;
  }

  private pathOf(polygon: MapPoint[]): Path2D {
    const path = new Path2D();
    polygon.forEach(([x, y], index) => {
      if (index === 0) path.moveTo(x, y);
      else path.lineTo(x, y);
    });
    path.closePath();

    return path;
  }
}

/** Рамка контура. */
function boundsOf(polygon: MapPoint[]): TrampledBounds {
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const [x, y] of polygon) {
    if (x < minX) minX = x;
    if (y < minY) minY = y;
    if (x > maxX) maxX = x;
    if (y > maxY) maxY = y;
  }

  return { minX, minY, maxX, maxY };
}
