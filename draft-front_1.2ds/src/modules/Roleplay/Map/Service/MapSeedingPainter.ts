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

/** Видимый прямоугольник мира: точки за ним не рисуются. */
export interface MapSeedPaintRect {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/** Что нужно рисованию засева от холста. */
export interface MapSeedPaintOptions {
  points: MapSeedPoint[];
  /** Спрайт по коду; null — ассета нет или картинка ещё грузится. */
  spriteOf: (code: string, onLoad: () => void) => MapSeedSprite | null;
  /** Картинка догрузилась: слой пора пересобрать. */
  onImageLoad: () => void;
  /** Видимая часть мира: точки за ней не попадают в кадр. */
  visible?: MapSeedPaintRect;
  /** Экранных пикселей на единицу мира: для миниатюр спрайтов. */
  pixelScale?: number;
}

/** Дерево, готовое к рисованию: размеры посчитаны один раз на кадр. */
interface SeedDraw {
  point: MapSeedPoint;
  /** Уменьшенная копия для мелкого леса: не тянем 512 px в 20 px. */
  source: CanvasImageSource;
  width: number;
  height: number;
  /** Насколько прозрачное поле снизу поднимает крону. */
  bottomInset: number;
  /** Сдвиг центра ствола от центра картинки. */
  baseShift: number;
  /** Крутить ли спрайт: на мелком плане наклон не виден, а стоит дорого. */
  rotate: boolean;
}

/**
 * Рисует производный лес области.
 *
 * Засев не хранится штампами: точки считаются из настроек области, поэтому
 * painter только раскладывает готовые точки по глубине. Тени идут отдельным
 * проходом: так они лежат на земле, а не ложатся пятнами на кроны дальних
 * деревьев. В чаще тень слабее, у открытого края — обычная.
 */
export class MapSeedingPainter {
  /** Порядок по Y не зависит от вида: сортируем один раз на набор точек. */
  private readonly ordered = new WeakMap<MapSeedPoint[], MapSeedPoint[]>();

  /** Уменьшенные копии спрайтов по коду и высоте: ключ — `publicId:height`. */
  private readonly thumbs = new Map<string, HTMLCanvasElement>();

  constructor(private readonly anchors: IMapSpriteAnchors = new MapSpriteAnchorService()) {}

  /** Рисует точки от дальних к ближним по Y. */
  paint(context: CanvasRenderingContext2D, options: MapSeedPaintOptions): void {
    if (options.points.length === 0) return;

    const draws: SeedDraw[] = [];
    for (const point of this.orderedOf(options.points)) {
      const sprite = options.spriteOf(point.code, options.onImageLoad);
      if (sprite === null) continue;
      const ratio = sprite.image.naturalHeight > 0 ? sprite.image.naturalWidth / sprite.image.naturalHeight : 1;
      const height = Number(sprite.meta.size ?? 0) * point.size;
      if (height <= 0) continue;
      const width = height * ratio;
      if (options.visible && !this.intersects(point, width, height, options.visible)) continue;

      const anchor = this.anchors.of(sprite.publicId, sprite.image);
      const naturalWidth = anchor.width > 0 ? anchor.width : 1;
      const naturalHeight = anchor.height > 0 ? anchor.height : 1;
      draws.push({
        point,
        source: options.pixelScale === undefined ? sprite.image : this.sourceOf(sprite, height * options.pixelScale),
        width,
        height,
        // Прозрачное поле снизу не должно поднимать дерево над тенью.
        bottomInset: (anchor.bottomInset / naturalHeight) * height,
        baseShift: (anchor.baseX / naturalWidth - 0.5) * width,
        // До ~96 экранных px поворот на 3° не читается, а save/rotate/restore
        // на каждом дереве — читается очень хорошо по времени кадра.
        rotate: height * (options.pixelScale ?? 0) >= 96,
      });
    }
    if (draws.length === 0) return;

    // Тени на землю: отдельный проход до крон. Иначе тень ближнего дерева
    // попадает на крону дальнего и читается как грязное пятно. Одинаковые
    // по плотности тени собираются в один путь: шесть тысяч отдельных fill
    // на кадр — это лишние миллисекунды без пользы для картинки.
    this.paintShadows(context, draws, false);
    this.paintShadows(context, draws, true);
    for (const draw of draws) this.paintTree(context, draw);
  }

  /** Кэш порядка по Y: новый набор после правки засева сортируется один раз. */
  private orderedOf(points: MapSeedPoint[]): MapSeedPoint[] {
    const cached = this.ordered.get(points);
    if (cached !== undefined) return cached;

    const sorted = [...points].sort((left, right) => left.y - right.y);
    this.ordered.set(points, sorted);

    return sorted;
  }

  /**
   * Картинка под текущий экранный размер.
   *
   * На общем плане дерево занимает 20–40 px, а исходник — 512 px. Браузер
   * тратит время на фильтрацию каждой из тысяч таких картинок, поэтому
   * заранее готовим уменьшенную копию под ближайшую степень двойки. На зуме
   * возвращается исходник: там важна детализация.
   */
  private sourceOf(sprite: MapSeedSprite, pixelHeight: number): CanvasImageSource {
    const naturalHeight = sprite.image.naturalHeight;
    if (pixelHeight <= 0 || naturalHeight <= 0 || pixelHeight >= naturalHeight) return sprite.image;

    const bucket = Math.min(naturalHeight, 2 ** Math.max(4, Math.ceil(Math.log2(pixelHeight))));
    if (bucket >= naturalHeight) return sprite.image;

    const key = `${sprite.publicId}:${bucket}`;
    const cached = this.thumbs.get(key);
    if (cached !== undefined) return cached;

    const ratio = sprite.image.naturalWidth / naturalHeight;
    const thumb = document.createElement('canvas');
    thumb.width = Math.max(1, Math.round(bucket * ratio));
    thumb.height = bucket;
    const context = thumb.getContext('2d');
    if (context === null) return sprite.image;
    context.imageSmoothingEnabled = true;
    context.imageSmoothingQuality = 'high';
    context.drawImage(sprite.image, 0, 0, thumb.width, thumb.height);
    this.thumbs.set(key, thumb);

    return thumb;
  }

  /** Точка со спрайтом вообще попадает в кадр. */
  private intersects(point: MapSeedPoint, width: number, height: number, rect: MapSeedPaintRect): boolean {
    return (
      point.x + width / 2 >= rect.minX &&
      point.x - width / 2 <= rect.maxX &&
      point.y >= rect.minY &&
      point.y - height <= rect.maxY
    );
  }

  /**
   * Контактные тени одной плотности: у края плотнее, внутри массива слабее.
   *
   * @param edge true — плотная тень открытого края, false — слабая в чаще.
   */
  private paintShadows(context: CanvasRenderingContext2D, draws: SeedDraw[], edge: boolean): void {
    const batch = draws.filter((draw) => draw.point.edge === edge);
    if (batch.length === 0) return;

    context.save();
    context.fillStyle = `rgba(40, 30, 20, ${edge ? MAP_SYMBOL_SHADOW.alpha : MAP_SYMBOL_SHADOW.interiorAlpha})`;
    context.beginPath();
    for (const draw of batch) {
      context.ellipse(
        draw.point.x + draw.baseShift,
        draw.point.y + MAP_SYMBOL_SHADOW.offsetY,
        draw.width * MAP_SYMBOL_SHADOW.radiusX,
        draw.width * MAP_SYMBOL_SHADOW.radiusY,
        0,
        0,
        Math.PI * 2,
      );
    }
    context.fill();
    context.restore();
  }

  /**
   * Крона; основание спрайта стоит в точке.
   *
   * На общем плане дерево занимает считанные пиксели: наклон в нём не виден,
   * а save/rotate/restore на тысячи деревьев дороже пользы. Крупный план
   * крутит спрайт, там точек в кадре немного.
   */
  private paintTree(context: CanvasRenderingContext2D, draw: SeedDraw): void {
    if (!draw.rotate || draw.point.angle === 0) {
      context.drawImage(
        draw.source,
        draw.point.x - draw.width / 2,
        draw.point.y - draw.height + draw.bottomInset,
        draw.width,
        draw.height,
      );

      return;
    }

    context.save();
    context.translate(draw.point.x, draw.point.y);
    context.rotate(draw.point.angle);
    context.drawImage(draw.source, -draw.width / 2, -draw.height + draw.bottomInset, draw.width, draw.height);
    context.restore();
  }
}
