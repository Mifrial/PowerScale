import type { MapLineRoad } from '@/modules/Roleplay/Map/Enum/MapLineRoad';
import { MAP_LINE_ROAD } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_ROAD';
import { parseHex, withAlpha } from '@/modules/Roleplay/Map/Utils/color';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

/**
 * Общая фактура земли: зерно, мягкие пятна и камни.
 *
 * Дорога и утоптанная площадка у города должны читаться одним материалом,
 * поэтому тайл зерна и спрайты пятен живут в одном кэше. Координаты тайла
 * мировые: при зуме зерно не перескакивает.
 */
export class MapDirtTexture {
  /** Мягкие пятна, камни и зерно по цвету и варианту. */
  private readonly blobs = new Map<string, HTMLCanvasElement>();
  private readonly stoneSprites = new Map<string, HTMLCanvasElement>();
  private readonly grains = new Map<MapLineRoad, HTMLCanvasElement>();
  /** Готовые паттерны зерна на контекст: слоёв много, создавать на каждый — расточительно. */
  private readonly grainPatterns = new WeakMap<CanvasRenderingContext2D, Map<MapLineRoad, CanvasPattern | null>>();

  /**
   * Паттерн зерна покрытия.
   *
   * @param context Контекст, в котором будет заливка.
   * @param kind Вид покрытия: грунт или мостовая.
   *
   * @returns Паттерн или null, если собрать не удалось.
   */
  grainPattern(context: CanvasRenderingContext2D, kind: MapLineRoad): CanvasPattern | null {
    let byKind = this.grainPatterns.get(context);
    if (byKind === undefined) {
      byKind = new Map();
      this.grainPatterns.set(context, byKind);
    }
    if (byKind.has(kind)) return byKind.get(kind) ?? null;
    const tile = this.grainOf(kind);
    if (tile === null) {
      byKind.set(kind, null);

      return null;
    }
    const pattern = context.createPattern(tile, 'repeat');
    if (pattern === null) {
      byKind.set(kind, null);

      return null;
    }
    // Тайл плотнее мира: 2 пикселя на мировую единицу. Иначе на 4× каждая
    // крупа растягивается в мягкое пятно и дорога выглядит расфокусом.
    if (typeof DOMMatrix !== 'undefined' && typeof pattern.setTransform === 'function') {
      pattern.setTransform(new DOMMatrix().scale(0.5));
    }
    byKind.set(kind, pattern);

    return pattern;
  }

  /**
   * Мягкое пятно нужного цвета.
   *
   * @param color Цвет `#rrggbb`.
   *
   * @returns Спрайт или null, если canvas недоступен.
   */
  blobSprite(color: string): HTMLCanvasElement | null {
    const cached = this.blobs.get(color);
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
    gradient.addColorStop(0.45, withAlpha(color, 0.7));
    gradient.addColorStop(0.75, withAlpha(color, 0.22));
    gradient.addColorStop(1, withAlpha(color, 0));
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.blobs.set(color, canvas);

    return canvas;
  }

  /**
   * Камень: неровный многоугольник, достаточно крупный для мягкого края.
   *
   * @param color Цвет `#rrggbb`.
   * @param variant Вариант формы.
   *
   * @returns Спрайт или null, если canvas недоступен.
   */
  stoneSprite(color: string, variant: number): HTMLCanvasElement | null {
    const key = `${color}:${variant}`;
    const cached = this.stoneSprites.get(key);
    if (cached !== undefined) return cached;

    const size = 32;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;
    const random = seededRandom(((variant + 1) * 7919 + 17) >>> 0 || 1);
    const center = size / 2;
    const radius = size * 0.46;
    const corners = 5 + Math.floor(random() * 3);
    const turn = random() * Math.PI;

    context.beginPath();
    for (let index = 0; index < corners; index += 1) {
      const angle = turn + (index / corners) * Math.PI * 2;
      const distance = radius * (0.78 + random() * 0.3);
      const x = center + Math.cos(angle) * distance;
      const y = center + Math.sin(angle) * distance;
      if (index === 0) context.moveTo(x, y);
      else context.lineTo(x, y);
    }
    context.closePath();
    context.fillStyle = color;
    context.fill();
    this.stoneSprites.set(key, canvas);

    return canvas;
  }

  /**
   * Бесшовный тайл гладкого шума в мировом масштабе.
   *
   * @param kind Вид покрытия.
   *
   * @returns Готовый тайл или null.
   */
  private grainOf(kind: MapLineRoad): HTMLCanvasElement | null {
    const cached = this.grains.get(kind);
    if (cached !== undefined) return cached;
    const config = kind === 'paved' ? MAP_LINE_ROAD.paved.grain : MAP_LINE_ROAD.dirt.grain;
    const light = parseHex(config.lightColor);
    const dark = parseHex(config.darkColor);
    const litter = parseHex(config.litterColor);
    if (light === null || dark === null || litter === null) return null;

    const size = 1024;
    const smoothSize = 256;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const random = seededRandom(kind === 'paved' ? 0x51f3a7 : 0x2f6e2b1);
    const octaves: { grid: NoiseGrid; weight: number }[] = [
      { grid: createNoiseGrid(random, 12), weight: 0.05 },
      { grid: createNoiseGrid(random, 28), weight: 0.08 },
      { grid: createNoiseGrid(random, 64), weight: 0.12 },
      { grid: createNoiseGrid(random, 140), weight: 0.2 },
      { grid: createNoiseGrid(random, 300), weight: 0.25 },
      { grid: createNoiseGrid(random, 480), weight: 0.3 },
    ];
    // Гладкую часть считаем вчетверо мельче и растягиваем: она всё равно
    // размытая, а полный шум на 1024² стоил бы кадр при первом показе.
    const smooth = context.createImageData(smoothSize, smoothSize);
    const smoothData = smooth.data;
    const smoothStep = 1 / smoothSize;
    let smoothCursor = 0;
    for (let y = 0; y < smoothSize; y += 1) {
      for (let x = 0; x < smoothSize; x += 1) {
        let noise = 0;
        for (const octave of octaves) {
          const cells = octave.grid.cells;
          noise += sampleNoise(octave.grid, x * smoothStep * cells, y * smoothStep * cells) * octave.weight;
        }
        const delta = Math.max(-1, Math.min(1, (noise - 0.5) * config.contrast));
        const color = delta < -config.litterCut ? litter : delta < 0 ? dark : light;
        smoothData[smoothCursor] = color[0];
        smoothData[smoothCursor + 1] = color[1];
        smoothData[smoothCursor + 2] = color[2];
        smoothData[smoothCursor + 3] = Math.round(Math.min(config.max, Math.abs(delta) * config.gain) * 255);
        smoothCursor += 4;
      }
    }

    const image = context.createImageData(size, size);
    const data = image.data;
    const ratio = smoothSize / size;
    let cursor = 0;
    for (let y = 0; y < size; y += 1) {
      const sourceY = y * ratio;
      const y0 = Math.floor(sourceY);
      const y1 = (y0 + 1) % smoothSize;
      const ty = sourceY - y0;
      for (let x = 0; x < size; x += 1) {
        const sourceX = x * ratio;
        const x0 = Math.floor(sourceX);
        const x1 = (x0 + 1) % smoothSize;
        const tx = sourceX - x0;
        const a = (y0 * smoothSize + x0) * 4;
        const b = (y0 * smoothSize + x1) * 4;
        const c = (y1 * smoothSize + x0) * 4;
        const d = (y1 * smoothSize + x1) * 4;
        const w00 = (1 - tx) * (1 - ty);
        const w10 = tx * (1 - ty);
        const w01 = (1 - tx) * ty;
        const w11 = tx * ty;
        // Крупа: редкие одиночные пиксели. Гладкий шум на 4× размывается в
        // дымку, а дорога должна читаться землёй с зёрнами.
        const speck = pixelHash(x, y);
        let red = smoothData[a] * w00 + smoothData[b] * w10 + smoothData[c] * w01 + smoothData[d] * w11;
        let green =
          smoothData[a + 1] * w00 + smoothData[b + 1] * w10 + smoothData[c + 1] * w01 + smoothData[d + 1] * w11;
        let blue =
          smoothData[a + 2] * w00 + smoothData[b + 2] * w10 + smoothData[c + 2] * w01 + smoothData[d + 2] * w11;
        let alpha =
          smoothData[a + 3] * w00 + smoothData[b + 3] * w10 + smoothData[c + 3] * w01 + smoothData[d + 3] * w11;
        if (speck < config.speck.darkShare) {
          red = dark[0];
          green = dark[1];
          blue = dark[2];
          alpha = config.speck.darkAlpha * 255;
        } else if (speck > 1 - config.speck.lightShare) {
          red = light[0];
          green = light[1];
          blue = light[2];
          alpha = config.speck.lightAlpha * 255;
        }
        data[cursor] = red;
        data[cursor + 1] = green;
        data[cursor + 2] = blue;
        data[cursor + 3] = alpha;
        cursor += 4;
      }
    }
    context.putImageData(image, 0, 0);
    this.grains.set(kind, canvas);

    return canvas;
  }
}

interface NoiseGrid {
  cells: number;
  values: Float32Array;
}

/** Случайные значения в узлах решётки; одинаковое зерно даёт тот же тайл. */
function createNoiseGrid(random: () => number, cells: number): NoiseGrid {
  const values = new Float32Array(cells * cells);
  for (let index = 0; index < values.length; index += 1) values[index] = random();

  return { cells, values };
}

/** Гладкая выборка шума с заворотом координат: тайл сходится по краям. */
function sampleNoise(grid: NoiseGrid, x: number, y: number): number {
  const cells = grid.cells;
  const x0 = Math.floor(x) % cells;
  const y0 = Math.floor(y) % cells;
  const fx = x - Math.floor(x);
  const fy = y - Math.floor(y);
  const sx = fx * fx * (3 - 2 * fx);
  const sy = fy * fy * (3 - 2 * fy);
  const x1 = (x0 + 1) % cells;
  const y1 = (y0 + 1) % cells;
  const values = grid.values;
  const top = values[y0 * cells + x0] + (values[y0 * cells + x1] - values[y0 * cells + x0]) * sx;
  const bottom = values[y1 * cells + x0] + (values[y1 * cells + x1] - values[y1 * cells + x0]) * sx;

  return top + (bottom - top) * sy;
}

/** Детерминированный шум пикселя 0..1: крупа не зависит от кадра. */
function pixelHash(x: number, y: number): number {
  let hash = (x * 374761393 + y * 668265263) >>> 0;
  hash = Math.imul(hash ^ (hash >>> 13), 1274126177) >>> 0;

  return ((hash ^ (hash >>> 16)) >>> 0) / 4294967296;
}
