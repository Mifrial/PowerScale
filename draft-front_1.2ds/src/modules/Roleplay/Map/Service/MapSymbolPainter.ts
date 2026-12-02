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
    const ordered = [...symbols].sort((left, right) => left.y - right.y || left.sortOrder - right.sortOrder);
    for (const symbol of ordered) {
      const image = this.imageOf(symbol.assetPublicId, options.onImageLoad);
      if (image === null) continue;
      this.paintSymbol(context, symbol, image);
    }
  }

  /** Сбрасывает кэш картинок. */
  clear(): void {
    this.images.clear();
    this.loading.clear();
    this.broken.clear();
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
    const height = mapSymbolSizeOf(symbol.assetMeta) * (symbol.scale / 100);
    const width = height * (image.naturalWidth / image.naturalHeight);
    if (width <= 0 || height <= 0) return;

    context.save();
    context.translate(symbol.x, symbol.y);
    if (mapSymbolHasShadow(symbol.assetMeta)) {
      context.fillStyle = `rgba(40, 30, 20, ${MAP_SYMBOL_SHADOW.alpha})`;
      context.beginPath();
      context.ellipse(
        0,
        MAP_SYMBOL_SHADOW.offsetY,
        (width * MAP_SYMBOL_SHADOW.radiusX) / 1,
        (width * MAP_SYMBOL_SHADOW.radiusY) / 1,
        0,
        0,
        Math.PI * 2,
      );
      context.fill();
    }

    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    const mirror = mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta);
    context.scale(mirror === 'x' ? -1 : 1, mirror === 'y' ? -1 : 1);
    context.drawImage(image, -width / 2, -height, width, height);
    context.restore();
  }
}
