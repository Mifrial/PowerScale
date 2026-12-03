import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { mixHex, withAlpha } from '@/modules/Roleplay/Map/Utils/color';
import { pathHash } from '@/modules/Roleplay/Map/Utils/pathHash';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

/** Геометрия, которая нужна подложке: площадь и попадание точки. */
export interface MapGroundGeometry {
  polygonArea(polygon: MapPoint[]): number;
  pointInPolygon(point: MapPoint, polygon: MapPoint[]): boolean;
}

/** Пятно подложки: место, размер и слой тона. */
export interface MapGroundBlob {
  x: number;
  y: number;
  /** Радиус по X, px мира. */
  radius: number;
  /** Сжатие по Y: пятна не идеальные круги. */
  squash: number;
  /** 0 — светлее заливки, 1 — темнее, 2 — лесная подстилка. */
  tone: number;
  /** Прозрачность пятна. */
  alpha: number;
}

/** Всё, что нужно подложке от области и холста. */
export interface MapGroundPaintOptions {
  areaId: number;
  /** Полигон области: по нему раскладываются пятна. */
  polygon: MapPoint[];
  /** Тот же полигон готовым путём: клип и юбка. */
  path: Path2D;
  /** Цвет заливки уже на подложке: тона считаются от него, а не от чистого цвета. */
  baseColor: string;
  /** Точки засева: из них собирается маска плотности крон. */
  points: MapSeedPoint[];
  /** Зерно засева; 0 — id области. */
  seed: number;
  /** Насколько кроны свисают за контур, px мира. */
  spill: number;
  /** Высота спрайта по коду, px мира при 100 %. */
  sizeOf: (code: string) => number;
  /** Экранных пикселей на единицу мира. */
  pixelScale: number;
  /** Счётчик правок: маска пересобирается вместе с картой. */
  revision: number;
  /** Видимая часть мира: пятна за кадром не тратят заливку. */
  visible?: { minX: number; minY: number; maxX: number; maxY: number };
}

/** Пятен на 10 000 px²: крупные, средние и подстилка. */
const BLOBS_PER_10K = { large: 7, medium: 8, litter: 3 };
/** Предел пятен на область: гигантский полигон не должен съедать кадр. */
const MAX_BLOBS = 1400;
/** Во сколько раз маска плотности мельче мира. */
const MASK_SCALE = 4;
/** Тона выводятся из цвета области, чтобы подложка жила в её палитре. */
const TONE_LIGHT = '#b7c68f';
const TONE_DARK = '#0a120a';
const TONE_LITTER = '#7a6140';
const MASK_TINT = '#101d10';

/**
 * Подложка лесной области: земля под кронами.
 *
 * Заливка области — один цвет, поэтому между стволами читается ровное
 * зелёное поле. Подложка разбивает его пятнами мха и подстилки, а маска
 * плотности крон даёт глубину: под сгустками темнее, на прогалинах светлее.
 * Всё производное от уже сохранённого засева, новых полей в данных нет.
 */
export class MapGroundPainter {
  private readonly layouts = new Map<string, MapGroundBlob[]>();

  /** Маски плотности крон: одна картинка на область и правку. */
  private readonly masks = new Map<string, MapGroundMask>();

  /** Мягкие диски по цвету: тона и тень подложки. */
  private readonly discs = new Map<string, HTMLCanvasElement>();

  /** Тайлы крупы по цвету заливки. */
  private readonly grains = new Map<string, HTMLCanvasElement>();

  constructor(private readonly geometry: MapGroundGeometry = new MapGeometryService()) {}

  /** Рисует землю в мировых координатах: пятна внутри контура, юбка снаружи. */
  paint(context: CanvasRenderingContext2D, options: MapGroundPaintOptions): void {
    if (options.polygon.length < 3) return;

    const blobs = this.layoutOf(options);
    if (blobs.length === 0) return;

    if (options.spill > 0) this.paintSkirt(context, options);

    // Тона считаются от текущего цвета: смена цвета области не пересобирает
    // раскладку, но сразу перекрашивает пятна.
    const tones = [
      mixHex(options.baseColor, TONE_LIGHT, 0.5),
      mixHex(options.baseColor, TONE_DARK, 0.62),
      mixHex(TONE_LITTER, options.baseColor, 0.35),
    ];

    context.save();
    context.clip(options.path);
    // Земля под кронами темнее заливки: в чаще свет доходит только пятнами.
    context.fillStyle = withAlpha(mixHex(options.baseColor, TONE_DARK, 0.6), 0.4);
    context.fill(options.path);
    for (const blob of blobs) {
      // На общем плане крупа мельче двух экранных пикселей не читается.
      if (blob.radius * options.pixelScale < 2) continue;
      if (!this.visible(blob, options.visible)) continue;
      const sprite = this.discOf(tones[blob.tone]);
      if (sprite === null) continue;
      const height = blob.radius * blob.squash;
      context.globalAlpha = blob.alpha;
      context.drawImage(sprite, blob.x - blob.radius, blob.y - height, blob.radius * 2, height * 2);
    }
    context.globalAlpha = 1;

    // Крупа: на 5–9× крупные пятна читаются как ровный тон, нужна фактура.
    const grain = this.grainOf(options.baseColor, tones);
    if (grain !== null) {
      const pattern = context.createPattern(grain, 'repeat');
      if (pattern !== null) {
        context.globalAlpha = 1;
        context.fillStyle = pattern;
        context.fill(options.path);
        context.globalAlpha = 1;
      }
    }

    const mask = this.maskOf(options);
    if (mask !== null) {
      context.globalAlpha = 0.6;
      context.drawImage(mask.canvas, mask.minX, mask.minY, mask.width, mask.height);
      context.globalAlpha = 1;
    }
    context.restore();
  }

  /** Раскладка пятен: детерминирована путём, зерном и id области. */
  layoutOf(options: Pick<MapGroundPaintOptions, 'areaId' | 'polygon' | 'seed'>): MapGroundBlob[] {
    const key = `${options.areaId}:${pathHash(options.polygon)}:${options.seed}`;
    const cached = this.layouts.get(key);
    if (cached !== undefined) {
      this.layouts.delete(key);
      this.layouts.set(key, cached);

      return cached;
    }

    const area = Math.abs(this.geometry.polygonArea(options.polygon));
    if (area <= 0) return [];
    const density = (value: number) => Math.round((area / 10000) * value);
    const planned = density(BLOBS_PER_10K.large) + density(BLOBS_PER_10K.medium) + density(BLOBS_PER_10K.litter);
    // Гигантский полигон прореживаем целиком, сохраняя пропорции слоёв.
    const scale = planned > MAX_BLOBS ? MAX_BLOBS / planned : 1;
    const seed = (options.seed || options.areaId || 1) >>> 0;
    const layers: {
      radius: [number, number];
      alpha: [number, number];
      tone: number;
      flip: number;
      points: MapPoint[];
    }[] = [
      {
        radius: [28, 68],
        alpha: [0.22, 0.32],
        tone: 0,
        flip: 0.35,
        points: this.scatter(
          options.polygon,
          area,
          Math.round(density(BLOBS_PER_10K.large) * scale),
          80,
          seed ^ 0x1f123bb5,
        ),
      },
      {
        radius: [10, 28],
        alpha: [0.18, 0.26],
        tone: 1,
        flip: 0.35,
        points: this.scatter(
          options.polygon,
          area,
          Math.round(density(BLOBS_PER_10K.medium) * scale),
          85,
          seed ^ 0x7f4a7c15,
        ),
      },
      {
        radius: [5, 18],
        alpha: [0.22, 0.34],
        tone: 2,
        flip: 0,
        points: this.scatter(
          options.polygon,
          area,
          Math.round(density(BLOBS_PER_10K.litter) * scale),
          90,
          seed ^ 0x51ed270b,
        ),
      },
    ];
    const blobs: MapGroundBlob[] = [];
    for (const layer of layers) {
      for (const point of layer.points) {
        blobs.push(this.blobOf(point, layer.radius, layer.alpha, layer.tone, layer.flip));
      }
    }

    this.layouts.set(key, blobs);
    if (this.layouts.size > 64) {
      const oldest = this.layouts.keys().next().value;
      if (oldest !== undefined) this.layouts.delete(oldest);
    }

    return blobs;
  }

  /** Пятно пересекает кадр; без этого зум 9× заливает сотни больших кругов. */
  private visible(blob: MapGroundBlob, rect: MapGroundPaintOptions['visible']): boolean {
    if (!rect) return true;
    const height = blob.radius * blob.squash;

    return (
      blob.x + blob.radius >= rect.minX &&
      blob.x - blob.radius <= rect.maxX &&
      blob.y + height >= rect.minY &&
      blob.y - height <= rect.maxY
    );
  }

  /** Мягкая юбка: деревья за контуром стоят на земле, а не на беже. */
  private paintSkirt(context: CanvasRenderingContext2D, options: MapGroundPaintOptions): void {
    const width = Math.min(96, Math.max(24, options.spill * 2));
    context.save();
    context.strokeStyle = withAlpha(options.baseColor, 0.4);
    context.lineWidth = width;
    context.filter = `blur(${Math.round(width * 0.18)}px)`;
    context.stroke(options.path);
    context.restore();
  }

  /** Пятно с размером и прозрачностью из заданного коридора. */
  private blobOf(
    point: MapPoint,
    radius: [number, number],
    alpha: [number, number],
    tone: number,
    flip: number,
  ): MapGroundBlob {
    // Свой поток на точку: правка одного слоя не сдвигает остальные.
    const random = seededRandom(
      Math.round(point[0] * 73856093) ^ Math.round(point[1] * 19349663) ^ (tone * 0x9e3779b9),
    );

    return {
      x: point[0],
      y: point[1],
      radius: radius[0] + random() * (radius[1] - radius[0]),
      squash: 0.55 + random() * 0.35,
      // Часть пятен меняет тон: ровная масса одного цвета читается как грязь.
      tone: tone !== 2 && random() < flip ? (tone === 1 ? 0 : 1) : tone,
      alpha: alpha[0] + random() * (alpha[1] - alpha[0]),
    };
  }

  /** Сетка внутри полигона: ровная основа, без рядков и пустых полос. */
  private scatter(polygon: MapPoint[], area: number, count: number, jitter: number, seed: number): MapPoint[] {
    if (count <= 0) return [];
    const bounds = boundsOf(polygon);
    let cell = Math.sqrt(area / count);
    if (cell <= 0) return [];
    const spanX = Math.max(cell, bounds.maxX - bounds.minX);
    const spanY = Math.max(cell, bounds.maxY - bounds.minY);
    if ((spanX / cell) * (spanY / cell) > 20000) cell = Math.sqrt((spanX * spanY) / 20000);

    const columns = Math.max(1, Math.ceil((bounds.maxX - bounds.minX) / cell));
    const rows = Math.max(1, Math.ceil((bounds.maxY - bounds.minY) / cell));
    const spread = (jitter / 100) * cell * 0.5;
    const random = seededRandom(seed);
    const points: MapPoint[] = [];
    for (let row = 0; row < rows; row += 1) {
      for (let column = 0; column < columns; column += 1) {
        const x = bounds.minX + (column + 0.5) * cell + (random() - 0.5) * 2 * spread;
        const y = bounds.minY + (row + 0.5) * cell + (random() - 0.5) * 2 * spread;
        if (!this.geometry.pointInPolygon([x, y], polygon)) continue;
        points.push([x, y]);
      }
    }

    return points.length <= count ? points : thin(points, count);
  }

  /**
   * Тайл крупы: мелкие мазки подстилки в мировом масштабе.
   *
   * Паттерн повторяется, но мазки случайны и малоконтрастны, поэтому шва не
   * видно; при зуме крупа растёт вместе с картой, как и остальная земля.
   */
  private grainOf(baseColor: string, tones: string[]): HTMLCanvasElement | null {
    const cached = this.grains.get(baseColor);
    if (cached !== undefined) return cached;

    const size = 256;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const random = seededRandom(0x2f6e2b1);
    for (let index = 0; index < 8000; index += 1) {
      const x = random() * size;
      const y = random() * size;
      const radius = 0.5 + random() * 0.9;
      // Подстилка чаще травяных мазков: иначе земля остаётся зелёной.
      const tone = tones[random() < 0.45 ? 2 : random() < 0.5 ? 0 : 1];
      context.fillStyle = withAlpha(tone, 0.5 + random() * 0.45);
      // Копии за краями делают тайл бесшовным; рисуем только те, что попадают
      // в тайл, иначе первый кадр тратит десятки тысяч дуг впустую.
      for (let offsetY = -1; offsetY <= 1; offsetY += 1) {
        for (let offsetX = -1; offsetX <= 1; offsetX += 1) {
          const centerX = x + offsetX * size;
          const centerY = y + offsetY * size;
          if (centerX + radius < 0 || centerX - radius > size || centerY + radius < 0 || centerY - radius > size) {
            continue;
          }
          context.beginPath();
          context.arc(centerX, centerY, radius, 0, Math.PI * 2);
          context.fill();
        }
      }
    }

    this.grains.set(baseColor, canvas);
    if (this.grains.size > 12) {
      const oldest = this.grains.keys().next().value;
      if (oldest !== undefined) this.grains.delete(oldest);
    }

    return canvas;
  }

  /** Маска плотности крон: тёмные пятна под основаниями деревьев. */
  private maskOf(options: MapGroundPaintOptions): MapGroundMask | null {
    const key = `${options.areaId}:${options.revision}:${pathHash(options.polygon)}`;
    const cached = this.masks.get(key);
    if (cached !== undefined) {
      this.masks.delete(key);
      this.masks.set(key, cached);

      return cached;
    }

    if (options.points.length === 0) return null;
    const tint = mixHex(options.baseColor, MASK_TINT, 0.7);
    const sprite = this.discOf(tint);
    if (sprite === null) return null;

    const bounds = boundsOf(options.polygon);
    const width = Math.max(1, Math.ceil((bounds.maxX - bounds.minX) / MASK_SCALE));
    const height = Math.max(1, Math.ceil((bounds.maxY - bounds.minY) / MASK_SCALE));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    // Мир → маска: точки засева ложатся в мелкую сетку один раз на правку.
    context.setTransform(1 / MASK_SCALE, 0, 0, 1 / MASK_SCALE, -bounds.minX / MASK_SCALE, -bounds.minY / MASK_SCALE);
    // Крон много и они перекрываются: большая альфа на точку быстро
    // насыщает маску и превращает подложку в ровное тёмное поле.
    context.globalAlpha = 0.075;
    for (const point of options.points) {
      const size = options.sizeOf(point.code) * point.size;
      if (size <= 0) continue;
      const radius = Math.max(5, size * 0.45);
      context.drawImage(sprite, point.x - radius, point.y - radius * 0.8, radius * 2, radius * 1.6);
    }

    const mask: MapGroundMask = {
      canvas,
      minX: bounds.minX,
      minY: bounds.minY,
      width: bounds.maxX - bounds.minX,
      height: bounds.maxY - bounds.minY,
    };
    this.masks.set(key, mask);
    if (this.masks.size > 24) {
      const oldest = this.masks.keys().next().value;
      if (oldest !== undefined) this.masks.delete(oldest);
    }

    return mask;
  }

  /** Мягкий диск нужного цвета: один спрайт на тон. */
  private discOf(color: string): HTMLCanvasElement | null {
    const cached = this.discs.get(color);
    if (cached !== undefined) return cached;

    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const center = size / 2;
    const gradient = context.createRadialGradient(center, center, 0, center, center, center);
    gradient.addColorStop(0, withAlpha(color, 1));
    gradient.addColorStop(0.45, withAlpha(color, 0.9));
    gradient.addColorStop(0.75, withAlpha(color, 0.45));
    gradient.addColorStop(1, withAlpha(color, 0));
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.discs.set(color, canvas);
    if (this.discs.size > 24) {
      const oldest = this.discs.keys().next().value;
      if (oldest !== undefined) this.discs.delete(oldest);
    }

    return canvas;
  }
}

interface MapGroundMask {
  canvas: HTMLCanvasElement;
  minX: number;
  minY: number;
  width: number;
  height: number;
}

/** Границы полигона. */
function boundsOf(polygon: MapPoint[]): { minX: number; minY: number; maxX: number; maxY: number } {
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

/** Равномерное прореживание: не срезает низ полигона. */
function thin<T>(points: T[], count: number): T[] {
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
