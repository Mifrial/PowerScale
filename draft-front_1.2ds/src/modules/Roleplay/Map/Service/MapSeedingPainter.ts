import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import type { MapSeedingShadow } from '@/modules/Roleplay/Map/Enum/MapSeedingShadow';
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
  /** Тени деревьев; нет — только у открытого края. */
  shadow?: MapSeedingShadow;
}

/** Дерево в общем проходе по глубине: ключ сортировки и отрисовка кроны. */
export interface MapSeedTree {
  /** Мировой X ствола: по нему сверяется подножие горы. */
  x: number;
  /** Основание ствола: по нему дерево сортируется со штампами. */
  y: number;
  paint(context: CanvasRenderingContext2D): void;
  /** Мягкая тень дерева: рисуется общим проходом или поверх горы. */
  shadow(context: CanvasRenderingContext2D): void;
}

/**
 * Готовый набор к отрисовке: тени и кроны раздельно.
 *
 * Тени обязаны лечь после вырезания домов и до крон, поэтому painter не рисует
 * всё одной функцией, а отдаёт два прохода. Раскладка при этом считается один
 * раз: `MapCanvas` держит проход между маской и кронами.
 */
export interface MapSeedPass {
  shadows(context: CanvasRenderingContext2D, skip?: (x: number, y: number) => boolean): void;
  trees(context: CanvasRenderingContext2D): void;
  /** Кроны по одной: их можно смешать со штампами в общем порядке по Y. */
  items(): MapSeedTree[];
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
}

/** Мягкая тень рисуется спрайтом: эллипс из одной path режется маской слоя. */
const SHADOW_SPRITE_SIZE = 64;

/**
 * Рисует производный лес области.
 *
 * Засев не хранится штампами: точки считаются из настроек области, поэтому
 * painter только раскладывает готовые точки по глубине. Тень — мягкий спрайт
 * у деревьев открытого края; в чаще темноту дают заливка области и плотность
 * крон, а не наложение тысяч пятен.
 */
export class MapSeedingPainter {
  /** Порядок по Y не зависит от вида: сортируем один раз на набор точек. */
  private readonly ordered = new WeakMap<MapSeedPoint[], MapSeedPoint[]>();

  /** Уменьшенные копии спрайтов по коду и высоте: ключ — `publicId:height`. */
  private readonly thumbs = new Map<string, HTMLCanvasElement>();

  /** Готовая мягкая тень: одна картинка на все деревья. */
  private shadowSprite: HTMLCanvasElement | null | undefined;

  constructor(private readonly anchors: IMapSpriteAnchors = new MapSpriteAnchorService()) {}

  /** Рисует точки от дальних к ближним: тени, затем кроны. */
  paint(context: CanvasRenderingContext2D, options: MapSeedPaintOptions): void {
    const pass = this.prepare(options);
    pass.shadows(context);
    pass.trees(context);
  }

  /** Считает раскладку кадра; рисовать её можно после маски блокеров. */
  prepare(options: MapSeedPaintOptions): MapSeedPass {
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
      });
    }

    const shadow = options.shadow ?? 'edge';
    const items: MapSeedTree[] = draws.map((draw) => ({
      x: draw.point.x,
      y: draw.point.y,
      paint: (context) => this.paintTree(context, draw),
      shadow: (context) => this.paintShadow(context, draw, shadow),
    }));

    return {
      shadows: (context, skip) => this.paintShadows(context, draws, shadow, skip),
      trees: (context) => {
        for (const item of items) item.paint(context);
      },
      items: () => items,
    };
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
   * Мягкая тень открытого края.
   *
   * Спрайт с радиальным градиентом растягивается под эллипс дерева. В отличие
   * от общей `Path2D`, такая тень не режется маской слоя и не даёт ступенек на
   * разном масштабе. Внутри массива отдельной тени нет: чаща получает глубину
   * от заливки области и плотности крон.
   */
  private paintShadows(
    context: CanvasRenderingContext2D,
    draws: SeedDraw[],
    mode: MapSeedingShadow,
    skip?: (x: number, y: number) => boolean,
  ): void {
    if (mode === 'none') return;
    const sprite = this.shadowSpriteOf();
    if (sprite === null) return;

    context.save();
    for (const draw of draws) {
      if (mode === 'edge' && !draw.point.edge) continue;
      if (skip !== undefined && skip(draw.point.x, draw.point.y)) continue;
      this.drawShadow(context, sprite, draw);
    }
    context.restore();
  }

  /** Одна мягкая тень: центр плотный, к краю альфа сходит на нет. */
  private paintShadow(context: CanvasRenderingContext2D, draw: SeedDraw, mode: MapSeedingShadow): void {
    if (mode === 'none' || (mode === 'edge' && !draw.point.edge)) return;
    const sprite = this.shadowSpriteOf();
    if (sprite === null) return;
    context.save();
    this.drawShadow(context, sprite, draw);
    context.restore();
  }

  /** Рисует спрайт тени под деревом. */
  private drawShadow(context: CanvasRenderingContext2D, sprite: HTMLCanvasElement, draw: SeedDraw): void {
    const rx = draw.width * MAP_SYMBOL_SHADOW.radiusX;
    const ry = draw.width * MAP_SYMBOL_SHADOW.radiusY;
    context.globalAlpha = MAP_SYMBOL_SHADOW.alpha;
    context.drawImage(
      sprite,
      draw.point.x + draw.baseShift + draw.width * MAP_SYMBOL_SHADOW.offsetX - rx,
      draw.point.y + MAP_SYMBOL_SHADOW.offsetY - ry,
      rx * 2,
      ry * 2,
    );
  }

  /** Спрайт мягкой тени: центр плотный, к краю альфа сходит на нет. */
  private shadowSpriteOf(): HTMLCanvasElement | null {
    if (this.shadowSprite !== undefined) return this.shadowSprite;

    const size = SHADOW_SPRITE_SIZE;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) {
      this.shadowSprite = null;

      return null;
    }

    const center = size / 2;
    const gradient = context.createRadialGradient(center, center, 0, center, center, center);
    // Плотное ядро и мягкий край: тень читается на открытом грунте, но не
    // превращается в жёсткий эллипс.
    gradient.addColorStop(0, 'rgba(40, 30, 20, 1)');
    gradient.addColorStop(0.55, 'rgba(40, 30, 20, 0.92)');
    gradient.addColorStop(0.8, 'rgba(40, 30, 20, 0.55)');
    gradient.addColorStop(1, 'rgba(40, 30, 20, 0)');
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.shadowSprite = canvas;

    return canvas;
  }

  /** Крона; основание спрайта стоит в точке. */
  private paintTree(context: CanvasRenderingContext2D, draw: SeedDraw): void {
    context.drawImage(
      draw.source,
      draw.point.x - draw.width / 2,
      draw.point.y - draw.height + draw.bottomInset,
      draw.width,
      draw.height,
    );
  }
}
