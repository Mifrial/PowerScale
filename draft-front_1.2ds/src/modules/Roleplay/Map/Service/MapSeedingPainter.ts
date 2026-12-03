import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { MAP_SYMBOL_SHADOW } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import type { IMapSpriteAnchors } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';
import { MapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';

/** Спрайт засева: картинка и её мета из библиотеки. */
export interface MapSeedSprite {
  /** Адрес картинки: ключ якоря и кэша. */
  publicId: string;
  image: HTMLImageElement;
  meta: MapSymbolMeta;
}

/** Что нужно рисованию засева от холста. */
export interface MapSeedPaintOptions {
  points: MapSeedPoint[];
  /** Спрайт по коду; null — ассета нет или картинка ещё грузится. */
  spriteOf: (code: string, onLoad: () => void) => MapSeedSprite | null;
  /** Картинка догрузилась: слой пора пересобрать. */
  onImageLoad: () => void;
}

/**
 * Рисует производный лес области.
 *
 * Засев не хранится штампами: точки считаются из настроек области, поэтому
 * painter только раскладывает готовые точки по глубине. Тень получают лишь
 * деревья у края массива — внутри чащи она превращала бы каждую крону в
 * отдельное пятно.
 */
export class MapSeedingPainter {
  constructor(private readonly anchors: IMapSpriteAnchors = new MapSpriteAnchorService()) {}

  /** Рисует точки от дальних к ближним по Y. */
  paint(context: CanvasRenderingContext2D, options: MapSeedPaintOptions): void {
    if (options.points.length === 0) return;

    const ordered = [...options.points].sort((left, right) => left.y - right.y);
    for (const point of ordered) {
      const sprite = options.spriteOf(point.code, options.onImageLoad);
      if (sprite === null) continue;
      this.paintSeed(context, point, sprite);
    }
  }

  /** Один спрайт: тень у края, затем крона с лёгким наклоном. */
  private paintSeed(context: CanvasRenderingContext2D, point: MapSeedPoint, sprite: MapSeedSprite): void {
    const ratio = sprite.image.naturalHeight > 0 ? sprite.image.naturalWidth / sprite.image.naturalHeight : 1;
    const height = Number(sprite.meta.size ?? 0) * point.size;
    if (height <= 0) return;
    const width = height * ratio;

    const anchor = this.anchors.of(sprite.publicId, sprite.image);
    const naturalWidth = anchor.width > 0 ? anchor.width : 1;
    const naturalHeight = anchor.height > 0 ? anchor.height : 1;
    // Прозрачное поле снизу не должно поднимать дерево над тенью.
    const bottomInset = (anchor.bottomInset / naturalHeight) * height;
    const baseShift = (anchor.baseX / naturalWidth - 0.5) * width;

    context.save();
    context.translate(point.x, point.y);

    if (point.edge) {
      context.fillStyle = `rgba(40, 30, 20, ${MAP_SYMBOL_SHADOW.alpha})`;
      context.beginPath();
      context.ellipse(
        baseShift,
        MAP_SYMBOL_SHADOW.offsetY,
        width * MAP_SYMBOL_SHADOW.radiusX,
        width * MAP_SYMBOL_SHADOW.radiusY,
        0,
        0,
        Math.PI * 2,
      );
      context.fill();
    }

    if (point.angle !== 0) context.rotate(point.angle);
    // Основание спрайта — точка: крона растёт вверх, как у штампов.
    context.drawImage(sprite.image, -width / 2, -height + bottomInset, width, height);
    context.restore();
  }
}
