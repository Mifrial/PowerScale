import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import {
  MAP_SYMBOL_SHADOW,
  mapSymbolHasShadow,
  mapSymbolMirrorOf,
  mapSymbolSizeOf,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import { getFileApi } from '@/modules/Core/File/init';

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
    const image = this.images.get(symbol.assetPublicId ?? '');
    if (image === undefined) return;
    const size = this.sizeOf(symbol, image);
    context.save();
    context.translate(symbol.x, symbol.y);
    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    context.setLineDash([6 * lineWidth, 4 * lineWidth]);
    context.lineWidth = lineWidth;
    context.strokeStyle = '#ff9800';
    context.strokeRect(-size.width / 2, -size.height, size.width, size.height);
    context.setLineDash([]);
    context.fillStyle = '#ff9800';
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
    }

    return null;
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

    context.save();
    context.translate(symbol.x, symbol.y);
    if (mapSymbolHasShadow(symbol.assetMeta)) {
      context.fillStyle = `rgba(40, 30, 20, ${MAP_SYMBOL_SHADOW.alpha})`;
      context.beginPath();
      context.ellipse(
        0,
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
    const mirror = mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta);
    context.scale(mirror === 'x' ? -1 : 1, mirror === 'y' ? -1 : 1);
    context.drawImage(image, -size.width / 2, -size.height, size.width, size.height);
    context.restore();
  }
}
