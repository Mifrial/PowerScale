import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { terrainBiomeAlpha, terrainMaskNoise } from '@/modules/Roleplay/Map/Utils/terrainMask';

/** Рамка области в мире: по ней вырезается холст маски. */
export interface SurfaceMaskBounds {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/** Что закрасить: путь в мировых координатах и готовый стиль. */
export interface SurfaceMaskPaint {
  path: Path2D;
  color: string;
  /** Итоговая непрозрачность заливки 0..1. */
  alpha: number;
  /** Радиус растушёвки, px устройства. */
  feather: number;
  /** Рамка заливки в мире. */
  bounds: SurfaceMaskBounds;
}

/** Обрезка готового слоя по маске кромки: путь, растушёвка и рамка. */
export interface SurfaceMaskClip {
  path: Path2D;
  /** Радиус растушёвки, px устройства. */
  feather: number;
  /** Рамка слоя в мире. */
  bounds: SurfaceMaskBounds;
  /**
   * Ключ повторного использования маски.
   *
   * У поля подложка и борозды режутся одной и той же маской: без кэша её
   * пришлось бы считать дважды. Ключ живёт в пределах одного кадра, его
   * сбрасывает `clearMasks`.
   */
  cacheKey?: string;
  /**
   * Стереть прежний рисунок под будущим слоем по той же альфе.
   *
   * Так поле убирает чужой грунт ровно там, где ляжет само, а не по всему
   * сглаженному контуру: иначе в полосе между контуром и рваной кромкой
   * остаётся пустая земля и читается ровная дуга-разграничитель.
   */
  erase?: boolean;
}

/** Срезанная по рамке маска области: пиксели и их место на холсте. */
interface SurfaceMaskPixels {
  image: ImageData;
  /** Смещение маски на холсте кадра, px устройства. */
  left: number;
  top: number;
  /** Смещение начала мира внутри маски, px устройства. */
  originX: number;
  originY: number;
}

/**
 * Заливка поверхности с фактурной кромкой.
 *
 * Растушёвка задаёт ширину перехода, но сама по себе ровна: край читался
 * гладким облаком. Поэтому заливка собирается в стороне от сцены: путь
 * размывается, а затем полупрозрачные пиксели сдвигаются полем шума —
 * крупной волной и плотной фактурой. Внутри пятна альфа равна единице и не
 * трогается, снаружи — нулю: меняется только рисунок перехода.
 *
 * Шум считается от координат мира, а не экрана: рисунок кромки не плывёт
 * при панораме и не меняется от зума, хотя маска каждый раз собирается в
 * пикселях устройства.
 */
export class MapSurfaceMaskPainter {
  private canvas: HTMLCanvasElement | null = null;
  private context: CanvasRenderingContext2D | null = null;
  /** Слой произвольного рисунка, который кладётся через маску. */
  private layerCanvas: HTMLCanvasElement | null = null;
  private layerContext: CanvasRenderingContext2D | null = null;
  /** Маски обрезки на текущий кадр: подложка и борозды поля делят одну. */
  private readonly clips = new Map<string, SurfaceMaskPixels>();

  /** Сбрасывает кэш масок: вызывается в начале отрисовки слоя. */
  clearMasks(): void {
    this.clips.clear();
  }

  /** Заливает путь с фактурной кромкой. */
  paint(target: CanvasRenderingContext2D, options: SurfaceMaskPaint): void {
    const matrix = this.matrixOf(target);
    if (matrix === null) {
      this.paintPlain(target, options);

      return;
    }
    const pixels = this.maskOf(target, matrix, options);
    if (pixels === null) {
      this.paintPlain(target, options);

      return;
    }

    this.textureMask(pixels, matrix);
    this.tintMask(pixels, options.color);
    this.compose(target, pixels, matrix, options);
  }

  /**
   * Рисует произвольный слой через ту же маску кромки.
   *
   * Поле кладёт на траву не только заливку: под ним лежат подложка земли и
   * борозды. Без общей маски они вылезают за заливку полупрозрачной вуалью и
   * дают ровный «разграничитель» по старому контуру. Слой собирается в
   * стороне от сцены, умножается на альфу маски и кладётся одним проходом.
   */
  paintClipped(
    target: CanvasRenderingContext2D,
    clip: SurfaceMaskClip,
    draw: (context: CanvasRenderingContext2D) => void,
  ): void {
    const matrix = this.matrixOf(target);
    const pixels = matrix === null ? null : this.clippedMaskOf(target, matrix, clip);
    const layer = pixels === null ? null : this.layerOf(pixels.image.width, pixels.image.height);
    if (matrix === null || pixels === null || layer === null) {
      draw(target);

      return;
    }
    const mask = this.putMask(pixels);
    if (mask === null) {
      draw(target);

      return;
    }
    if (clip.erase === true) this.eraseThrough(target, mask, pixels);

    layer.setTransform(1, 0, 0, 1, 0, 0);
    layer.clearRect(0, 0, pixels.image.width, pixels.image.height);
    layer.setTransform(matrix.a, matrix.b, matrix.c, matrix.d, matrix.e - pixels.left, matrix.f - pixels.top);
    draw(layer);
    layer.setTransform(1, 0, 0, 1, 0, 0);
    layer.globalCompositeOperation = 'destination-in';
    layer.drawImage(mask, 0, 0);
    layer.globalCompositeOperation = 'source-over';

    if (this.layerCanvas === null) return;
    target.save();
    target.setTransform(1, 0, 0, 1, 0, 0);
    target.drawImage(this.layerCanvas, pixels.left, pixels.top);
    target.restore();
  }

  /** Маска обрезки: считается один раз на кадр и переиспользуется. */
  private clippedMaskOf(
    target: CanvasRenderingContext2D,
    matrix: DOMMatrix,
    clip: SurfaceMaskClip,
  ): SurfaceMaskPixels | null {
    const cached = clip.cacheKey === undefined ? undefined : this.clips.get(clip.cacheKey);
    if (cached !== undefined) return cached;

    const pixels = this.maskOf(target, matrix, { ...clip, color: '#ffffff', alpha: 1 });
    if (pixels === null) return null;
    this.textureMask(pixels, matrix);
    if (clip.cacheKey !== undefined) this.clips.set(clip.cacheKey, pixels);

    return pixels;
  }

  /** Кладёт пиксели маски на её холст: холст мог быть другого размера. */
  private putMask(pixels: SurfaceMaskPixels): HTMLCanvasElement | null {
    const context = this.context;
    const canvas = this.canvas;
    if (context === null || canvas === null) return null;
    if (canvas.width !== pixels.image.width || canvas.height !== pixels.image.height) {
      canvas.width = pixels.image.width;
      canvas.height = pixels.image.height;
    }
    context.setTransform(1, 0, 0, 1, 0, 0);
    context.putImageData(pixels.image, 0, 0);

    return canvas;
  }

  /** Стирает прежний рисунок сцены ровно там, где ляжет новый слой. */
  private eraseThrough(target: CanvasRenderingContext2D, mask: HTMLCanvasElement, pixels: SurfaceMaskPixels): void {
    target.save();
    target.setTransform(1, 0, 0, 1, 0, 0);
    target.globalCompositeOperation = 'destination-out';
    target.drawImage(mask, pixels.left, pixels.top);
    target.restore();
  }

  /** Ровная растушёвка без фактуры: запасной путь для сред без пикселей. */
  private paintPlain(target: CanvasRenderingContext2D, options: SurfaceMaskPaint): void {
    target.save();
    target.filter = `blur(${options.feather}px)`;
    target.globalAlpha = options.alpha;
    target.fillStyle = options.color;
    target.fill(options.path);
    target.restore();
  }

  /** Матрица мира: сколько пикселей устройства приходится на единицу мира. */
  private matrixOf(target: CanvasRenderingContext2D): DOMMatrix | null {
    if (typeof target.getTransform !== 'function') return null;
    const matrix = target.getTransform();
    if (!Number.isFinite(matrix.a) || matrix.a === 0 || matrix.d === 0) return null;

    return matrix;
  }

  /**
   * Маска в пикселях устройства, только по рамке области.
   *
   * Холст режется по рамке, а не берётся на весь кадр: на маленькой области
   * читать и писать приходится меньше пикселей. Запас покрывает и растушёвку,
   * и выеденный контур с крошкой.
   */
  private maskOf(
    target: CanvasRenderingContext2D,
    matrix: DOMMatrix,
    options: SurfaceMaskPaint,
  ): SurfaceMaskPixels | null {
    const context = this.scratchOf();
    if (context === null || typeof context.getImageData !== 'function') return null;

    const pad = Math.ceil(options.feather * 3 + MAP_TERRAIN_SEAM.margin * Math.abs(matrix.a));
    const left = Math.max(0, Math.floor(matrix.a * options.bounds.minX + matrix.e) - pad);
    const top = Math.max(0, Math.floor(matrix.d * options.bounds.minY + matrix.f) - pad);
    const right = Math.min(target.canvas.width, Math.ceil(matrix.a * options.bounds.maxX + matrix.e) + pad);
    const bottom = Math.min(target.canvas.height, Math.ceil(matrix.d * options.bounds.maxY + matrix.f) + pad);
    const width = right - left;
    const height = bottom - top;
    if (width < 2 || height < 2) return null;

    const canvas = context.canvas;
    if (canvas.width !== width || canvas.height !== height) {
      canvas.width = width;
      canvas.height = height;
    }
    // Холст общий на все пачки: без очистки на нём осталась бы прошлая маска
    // и новый цвет лёг бы поверх чужого силуэта.
    context.setTransform(1, 0, 0, 1, 0, 0);
    context.clearRect(0, 0, width, height);
    context.setTransform(matrix.a, matrix.b, matrix.c, matrix.d, matrix.e - left, matrix.f - top);
    context.filter = `blur(${options.feather}px)`;
    context.fillStyle = '#ffffff';
    context.fill(options.path);
    context.filter = 'none';
    const image = context.getImageData(0, 0, width, height);

    return { image, left, top, originX: matrix.e - left, originY: matrix.f - top };
  }

  /**
   * Симметрично рвёт покрытие полем шума вокруг контура.
   *
   * Пиксели глубокого ядра (1) и далёкого фона (0) не трогаются: их покрытие
   * далеко от 0.5, и шум их не переворачивает. Меняется только полоса вокруг
   * контура, причём в обе стороны — снаружи шум кладёт островки биома на
   * траву, внутри выгрызает траву в биоме.
   */
  private textureMask(pixels: SurfaceMaskPixels, matrix: DOMMatrix): void {
    const { data } = pixels.image;
    const width = pixels.image.width;
    const height = pixels.image.height;
    const { amount, rim, slope } = MAP_TERRAIN_SEAM.mask;
    const perWorldX = 1 / matrix.a;
    const perWorldY = 1 / matrix.d;
    for (let y = 0; y < height; y += 1) {
      const worldY = (y - pixels.originY) * perWorldY;
      let index = (y * width + 1) * 4 - 1;
      for (let x = 0; x < width; x += 1) {
        const cover = data[index];
        if (cover !== 0 && cover !== 255) {
          const worldX = (x - pixels.originX) * perWorldX;
          const noise = terrainMaskNoise(worldX, worldY, matrix.a);
          data[index] = Math.round(terrainBiomeAlpha(cover / 255, noise, slope, amount, rim) * 255);
        }
        index += 4;
      }
    }
  }

  /** Красит маску в цвет области: силуэт уже живёт в альфе. */
  private tintMask(pixels: SurfaceMaskPixels, color: string): void {
    const context = this.context;
    if (context === null) return;
    // Заливка красит маску один в один с её пикселями. Под мировым
    // трансформом `fillRect` накрыл бы только часть холста, а `source-in`
    // стёр бы всё остальное — на 1× это незаметно, на 0.5× режет маску
    // прямоугольником.
    context.setTransform(1, 0, 0, 1, 0, 0);
    context.putImageData(pixels.image, 0, 0);
    context.globalCompositeOperation = 'source-in';
    context.fillStyle = color;
    context.fillRect(0, 0, pixels.image.width, pixels.image.height);
    context.globalCompositeOperation = 'source-over';
  }

  /** Кладёт готовую маску на сцену в пикселях устройства. */
  private compose(
    target: CanvasRenderingContext2D,
    pixels: SurfaceMaskPixels,
    matrix: DOMMatrix,
    options: SurfaceMaskPaint,
  ): void {
    if (this.canvas === null) return;
    const soft = MAP_TERRAIN_SEAM.mask.soft * Math.abs(matrix.a);
    target.save();
    target.setTransform(1, 0, 0, 1, 0, 0);
    target.globalAlpha = options.alpha;
    if (soft > 0.01) target.filter = `blur(${soft}px)`;
    target.drawImage(this.canvas, pixels.left, pixels.top);
    target.restore();
  }

  /** Переиспользуемый холст маски: чтение пикселей без синхронизации с GPU. */
  private scratchOf(): CanvasRenderingContext2D | null {
    if (this.context !== null) return this.context;
    if (typeof document === 'undefined') return null;
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    if (context === null) return null;
    this.canvas = canvas;
    this.context = context;

    return context;
  }

  /** Переиспользуемый холст слоя: рисунок, который режется маской. */
  private layerOf(width: number, height: number): CanvasRenderingContext2D | null {
    if (this.layerContext === null) {
      if (typeof document === 'undefined') return null;
      const canvas = document.createElement('canvas');
      const context = canvas.getContext('2d');
      if (context === null) return null;
      this.layerCanvas = canvas;
      this.layerContext = context;
    }
    if (this.layerCanvas === null) return null;
    if (this.layerCanvas.width !== width || this.layerCanvas.height !== height) {
      this.layerCanvas.width = width;
      this.layerCanvas.height = height;
    }

    return this.layerContext;
  }
}
