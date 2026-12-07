import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { MAP_SYMBOL_SHADOW, mapSymbolMirrorOf } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { pathHash } from '@/modules/Roleplay/Map/Utils/pathHash';

/** Готовый патч тени в локальных координатах штампа. */
interface ShadowPatch {
  canvas: HTMLCanvasElement;
  minX: number;
  minY: number;
  width: number;
  height: number;
}

/** Рамка контура. */
interface ShadowBounds {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/**
 * Тень под штампом по нарисованному контуру.
 *
 * Силуэт города не годится: стены низкие, башни высокие, а на плоской картинке
 * тень от них не вывести. Поэтому контур задан рукой, а движок только заливает
 * его тёмным и растворяет край. Патч собирается один раз на форму и масштаб
 * кадра: в кадре остаётся один drawImage.
 */
export class MapSymbolShadowPainter {
  private readonly patches = new Map<string, ShadowPatch | null>();

  constructor(private readonly geometry: MapGeometryService = new MapGeometryService()) {}

  /** Контур тени в локальных координатах; пусто — тени у штампа нет. */
  contourOf(symbol: MapSymbol): MapPoint[] {
    const contour = symbol.shadowFootprint ?? [];
    if (contour.length < 3) return [];

    return this.geometry.flattenContour(contour, symbol.shadowHandles ?? []);
  }

  /**
   * Рисует тень под штампом.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп.
   * @param polygon Контур тени в локальных координатах штампа.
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

  /** Патч по форме и экранному масштабу. */
  private patchOf(symbol: MapSymbol, polygon: MapPoint[], pixelScale: number): ShadowPatch | null {
    const ratio = Math.max(1, Math.min(MAP_SYMBOL_SHADOW.patch.maxPixelRatio, pixelScale * (symbol.scale / 100)));
    const key = `${pathHash(polygon)}|${ratio.toFixed(2)}`;
    const cached = this.patches.get(key);
    if (cached !== undefined) return cached;

    const patch = this.buildPatch(polygon, ratio);
    if (this.patches.size >= MAP_SYMBOL_SHADOW.patch.cacheLimit) {
      const oldest = this.patches.keys().next().value;
      if (oldest !== undefined) this.patches.delete(oldest);
    }
    this.patches.set(key, patch);

    return patch;
  }

  /** Заливка контура с мягким краем наружу. */
  private buildPatch(polygon: MapPoint[], ratio: number): ShadowPatch | null {
    const bounds = boundsOf(polygon);
    const fade = MAP_SYMBOL_SHADOW.patch.fade;
    // Плюс пиксель на сглаживание самой широкой обводки: иначе её край
    // обрежется кромкой патча.
    const pad = fade + 1;
    const minX = bounds.minX - pad;
    const minY = bounds.minY - pad;
    const width = bounds.maxX - bounds.minX + pad * 2;
    const height = bounds.maxY - bounds.minY + pad * 2;
    if (width <= 0 || height <= 0 || typeof document === 'undefined') return null;

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.ceil(width * ratio));
    canvas.height = Math.max(1, Math.ceil(height * ratio));
    const context = canvas.getContext('2d');
    if (context === null) return null;

    context.scale(ratio, ratio);
    context.translate(-minX, -minY);
    const path = pathOf(polygon);
    const color = MAP_SYMBOL_SHADOW.patch.color;
    const core = Math.max(0, Math.min(1, MAP_SYMBOL_SHADOW.patch.alpha));
    const steps = Math.max(1, MAP_SYMBOL_SHADOW.patch.steps);
    const edge = 1 - (1 - core) ** (1 / steps);

    // Край растворяется наружу слоями обводки. Внутренние половины обводки
    // стираются, чтобы под спрайтом осталась ровная заливка, а на кромке не
    // было тёмного шва.
    context.strokeStyle = color;
    context.lineJoin = 'round';
    context.globalAlpha = edge;
    for (let step = steps; step >= 1; step -= 1) {
      context.lineWidth = ((fade * step) / steps) * 2;
      context.stroke(path);
    }
    context.globalAlpha = 1;
    context.globalCompositeOperation = 'destination-out';
    context.fill(path);
    context.globalCompositeOperation = 'source-over';
    context.fillStyle = color;
    context.globalAlpha = core;
    context.fill(path);
    context.globalAlpha = 1;

    return { canvas, minX, minY, width, height };
  }
}

/** Рамка контура. */
function boundsOf(polygon: MapPoint[]): ShadowBounds {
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

/** Контур в Path2D. */
function pathOf(polygon: MapPoint[]): Path2D {
  const path = new Path2D();
  polygon.forEach(([x, y], index) => {
    if (index === 0) path.moveTo(x, y);
    else path.lineTo(x, y);
  });
  path.closePath();

  return path;
}
