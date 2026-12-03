import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import {
  MAP_SYMBOL_SHADOW,
  mapSymbolHasShadow,
  mapSymbolMirrorOf,
  mapSymbolSizeOf,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import { getFileApi } from '@/modules/Core/File/init';
import type { IMapSpriteAnchors } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';
import { MapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';

/** Что нужно рисованию от холста. */
export interface MapSymbolPaintOptions {
  /** Картинка догрузилась: слой пора пересобрать. */
  onImageLoad: () => void;
  /** Штамп, который сейчас тянут: его рисует динамический слой. */
  skipId?: number | null;
}

/** Размер спрайта в мире без поворота. */
export interface MapSymbolSize {
  width: number;
  height: number;
}

/** Зеркальные множители штампа. */
function mirrorFactors(symbol: MapSymbol): { x: number; y: number } {
  const mirror = mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta);

  return { x: mirror === 'x' ? -1 : 1, y: mirror === 'y' ? -1 : 1 };
}

/** Локальная точка штампа (100 %) → мировая. */
export function symbolLocalToWorld(symbol: MapSymbol, point: MapPoint): MapPoint {
  const scale = symbol.scale / 100;
  const mirror = mirrorFactors(symbol);
  const radians = (symbol.rotation * Math.PI) / 180;
  const cos = Math.cos(radians);
  const sin = Math.sin(radians);
  const x = point[0] * scale * mirror.x;
  const y = point[1] * scale * mirror.y;

  return [symbol.x + x * cos - y * sin, symbol.y + x * sin + y * cos];
}

/** Мировая точка → локальная точка штампа (100 %). */
export function symbolWorldToLocal(symbol: MapSymbol, point: MapPoint): MapPoint {
  const scale = symbol.scale / 100 || 1;
  const mirror = mirrorFactors(symbol);
  const radians = (symbol.rotation * Math.PI) / 180;
  const cos = Math.cos(radians);
  const sin = Math.sin(radians);
  const dx = point[0] - symbol.x;
  const dy = point[1] - symbol.y;
  const x = dx * cos + dy * sin;
  const y = -dx * sin + dy * cos;

  return [(x / scale) * mirror.x, (y / scale) * mirror.y];
}

/** Точка внутри многоугольника: луч вправо. */
export function pointInFootprint(point: MapPoint, polygon: MapPoint[]): boolean {
  let inside = false;
  for (let index = 0, previous = polygon.length - 1; index < polygon.length; previous = index, index += 1) {
    const [x, y] = polygon[index];
    const [px, py] = polygon[previous];
    if (y > point[1] !== py > point[1] && point[0] < ((px - x) * (point[1] - y)) / (py - y) + x) {
      inside = !inside;
    }
  }

  return inside;
}

/**
 * Рисует штампы карты в мировых координатах.
 *
 * Картинки ассетов грузятся по внешнему адресу и кэшируются: на карте сотни
 * штампов, а уникальных спрайтов — десятки. Пока картинки нет, штамп не
 * рисуется, а слой пересобирается по колбэку загрузки.
 */
export class MapSymbolPainter {
  private readonly images = new Map<string, HTMLImageElement>();

  private readonly loading = new Set<string>();

  private readonly broken = new Set<string>();

  constructor(private readonly anchors: IMapSpriteAnchors = new MapSpriteAnchorService()) {}

  /** Рисует штампы от дальних к ближним по Y. */
  paint(context: CanvasRenderingContext2D, symbols: MapSymbol[], options: MapSymbolPaintOptions): void {
    for (const symbol of this.ordered(symbols)) {
      if (options.skipId !== undefined && options.skipId !== null && symbol.id === options.skipId) continue;
      const image = this.imageOf(symbol.assetPublicId, options.onImageLoad);
      if (image === null) continue;
      this.paintSymbol(context, symbol, image);
    }
  }

  /** Рисует один штамп: динамический слой при перетаскивании. */
  paintOne(context: CanvasRenderingContext2D, symbol: MapSymbol, onImageLoad: () => void): void {
    const image = this.imageOf(symbol.assetPublicId, onImageLoad);
    if (image === null) return;
    this.paintSymbol(context, symbol, image);
  }

  /**
   * Обводит выбранный штамп.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп.
   * @param lineWidth Толщина линии в мировых единицах.
   */
  paintSelection(context: CanvasRenderingContext2D, symbol: MapSymbol, lineWidth: number): void {
    // Рамку рисуем и до загрузки картинки: пропорции уточнятся после неё.
    const size = this.sizeOf(symbol, this.images.get(symbol.assetPublicId ?? ''));
    context.save();
    context.translate(symbol.x, symbol.y);
    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    context.setLineDash([6 * lineWidth, 4 * lineWidth]);
    context.lineWidth = lineWidth;
    context.strokeStyle = '#ff9800';
    context.strokeRect(-size.width / 2, -size.height, size.width, size.height);
    context.setLineDash([]);
    context.fillStyle = '#ff9800';
    const handle = 4 * lineWidth;
    for (const [x, y] of [
      [-size.width / 2, -size.height],
      [size.width / 2, -size.height],
      [-size.width / 2, 0],
      [size.width / 2, 0],
    ]) {
      context.fillRect(x - handle / 2, y - handle / 2, handle, handle);
    }
    context.beginPath();
    context.arc(0, 0, 4 * lineWidth, 0, Math.PI * 2);
    context.fill();
    context.restore();
  }

  /**
   * Верхний штамп под точкой.
   *
   * Пока картинка не загрузилась, ширина считается равной высоте: все
   * спрайты набора квадратные, а промах на первых кадрах не критичен.
   */
  hitTest(symbols: MapSymbol[], point: MapPoint): MapSymbol | null {
    const ordered = this.ordered(symbols);
    for (let index = ordered.length - 1; index >= 0; index -= 1) {
      const symbol = ordered[index];
      this.imageOf(symbol.assetPublicId, () => {});
      const size = this.sizeOf(symbol, this.images.get(symbol.assetPublicId ?? ''));
      const dx = point[0] - symbol.x;
      const dy = point[1] - symbol.y;
      const radians = (symbol.rotation * Math.PI) / 180;
      const cos = Math.cos(radians);
      const sin = Math.sin(radians);
      // Обратный поворот: точка в системе спрайта, где (0,0) — основание.
      const localX = dx * cos + dy * sin;
      const localY = -dx * sin + dy * cos;
      if (Math.abs(localX) <= size.width / 2 && localY <= 0 && localY >= -size.height) return symbol;
      // Непроходимый контур — часть штампа: по нему тоже выбираем.
      const footprint = symbol.footprint ?? [];
      if (footprint.length >= 3 && pointInFootprint(point, this.footprintWorld(symbol))) return symbol;
    }

    return null;
  }

  /**
   * Рисует непроходимый контур штампа.
   *
   * В просмотре контур прозрачный; редактор показывает его у выбранного
   * штампа и при рисовании.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп.
   * @param lineWidth Толщина линии в мировых единицах.
   * @param draft Черновик: показать вершины.
   */
  paintFootprint(context: CanvasRenderingContext2D, symbol: MapSymbol, lineWidth: number, draft = false): void {
    const points = this.footprintWorld(symbol);
    if (points.length < 2) return;
    context.save();
    context.beginPath();
    points.forEach((point, index) => {
      if (index === 0) context.moveTo(point[0], point[1]);
      else context.lineTo(point[0], point[1]);
    });
    if (points.length >= 3) context.closePath();
    if (points.length >= 3) {
      context.fillStyle = 'rgba(255, 152, 0, 0.12)';
      context.fill();
    }
    context.setLineDash([6 * lineWidth, 4 * lineWidth]);
    context.lineWidth = lineWidth;
    context.strokeStyle = '#ff9800';
    context.stroke();
    context.setLineDash([]);
    if (draft) {
      context.fillStyle = '#ff9800';
      for (const point of points) {
        context.beginPath();
        context.arc(point[0], point[1], 3 * lineWidth, 0, Math.PI * 2);
        context.fill();
      }
    }
    context.restore();
  }

  /** Контур штампа в мировых координатах. */
  private footprintWorld(symbol: MapSymbol): MapPoint[] {
    return (symbol.footprint ?? []).map((point) => symbolLocalToWorld(symbol, point));
  }

  /** Спрайт по адресу: общий кэш картинок для штампов и засева. */
  image(publicId: string | null, onLoad: () => void): HTMLImageElement | null {
    return this.imageOf(publicId, onLoad);
  }

  /** Сбрасывает кэш картинок. */
  clear(): void {
    this.images.clear();
    this.loading.clear();
    this.broken.clear();
  }

  /** Штампы в порядке отрисовки: дальние по Y, затем по порядку вставки. */
  private ordered(symbols: MapSymbol[]): MapSymbol[] {
    return [...symbols].sort((left, right) => left.y - right.y || left.sortOrder - right.sortOrder);
  }

  /** Размеры спрайта; без картинки ширина равна высоте. */
  private sizeOf(symbol: MapSymbol, image: HTMLImageElement | undefined): MapSymbolSize {
    const height = mapSymbolSizeOf(symbol.assetMeta) * (symbol.scale / 100);
    const ratio = image !== undefined && image.naturalHeight > 0 ? image.naturalWidth / image.naturalHeight : 1;

    return { width: height * ratio, height };
  }

  /** Спрайт по адресу или null, пока его нет. */
  private imageOf(publicId: string | null, onLoad: () => void): HTMLImageElement | null {
    if (publicId === null || this.broken.has(publicId)) return null;
    const cached = this.images.get(publicId);
    if (cached !== undefined) return cached.naturalWidth > 0 ? cached : null;
    if (this.loading.has(publicId)) return null;

    this.loading.add(publicId);
    const image = new Image();
    image.onload = () => {
      this.loading.delete(publicId);
      this.images.set(publicId, image);
      onLoad();
    };
    image.onerror = () => {
      this.loading.delete(publicId);
      this.broken.add(publicId);
    };
    image.src = getFileApi().getViewUrl(publicId);

    return null;
  }

  /** Один штамп: тень под основанием, затем спрайт с поворотом и зеркалом. */
  private paintSymbol(context: CanvasRenderingContext2D, symbol: MapSymbol, image: HTMLImageElement): void {
    const size = this.sizeOf(symbol, image);
    if (size.width <= 0 || size.height <= 0) return;

    const anchor = this.anchors.of(symbol.assetPublicId, image);
    const naturalWidth = anchor.width > 0 ? anchor.width : 1;
    const naturalHeight = anchor.height > 0 ? anchor.height : 1;
    // Прозрачное поле снизу не должно поднимать дерево над тенью.
    const bottomInset = (anchor.bottomInset / naturalHeight) * size.height;
    const baseShift = (anchor.baseX / naturalWidth - 0.5) * size.width;
    const mirror = mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta);

    context.save();
    context.translate(symbol.x, symbol.y);
    if (mapSymbolHasShadow(symbol.assetMeta)) {
      context.fillStyle = `rgba(40, 30, 20, ${MAP_SYMBOL_SHADOW.alpha})`;
      context.beginPath();
      context.ellipse(
        mirror === 'x' ? -baseShift : baseShift,
        MAP_SYMBOL_SHADOW.offsetY,
        size.width * MAP_SYMBOL_SHADOW.radiusX,
        size.width * MAP_SYMBOL_SHADOW.radiusY,
        0,
        0,
        Math.PI * 2,
      );
      context.fill();
    }

    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    context.scale(mirror === 'x' ? -1 : 1, mirror === 'y' ? -1 : 1);
    context.drawImage(image, -size.width / 2, -size.height + bottomInset, size.width, size.height);
    context.restore();
  }
}
