import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import { STANDEE_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_VIEWS';

/** Альфа-маска кадра: одна яркость на пиксель. */
export interface StandeeAlphaMask {
  width: number;
  height: number;
  alpha: Uint8ClampedArray;
}

/** Прямоугольник видимой фигуры. */
export interface StandeeAlphaBounds {
  x: number;
  y: number;
  width: number;
  height: number;
}

/** Опорная линия шеи и ступней в пикселях исходника. */
export interface StandeeSourceReference {
  neck: number;
  feet: number;
}

/** Режим выбора опоры для масштаба. */
export type StandeeReferenceMode = 'neck' | 'bbox' | 'manual';

/** Настройки нормализации исходников. */
export interface StandeeSourceOptions {
  /** Как искать опору: шея, габарит или ручные линии. */
  reference: StandeeReferenceMode;
  /** Размер общего холста. */
  canvasWidth?: number;
  canvasHeight?: number;
  /** Точка ступней на холсте. */
  anchorX?: number;
  anchorY?: number;
  /** Высота шеи→ступни на холсте. */
  neckHeight?: number;
  /** Высота фигуры для режима `bbox`. */
  targetDesignHeight?: number;
  /** Толщина контура, px. */
  outline?: number;
  /** Ручные линии по видам; нужны только для `manual`. */
  manual?: Partial<Record<SceneStandeeView, StandeeSourceReference>>;
}

/** Нормализация уже собранных кадров. */
export interface StandeePreparedOptions {
  /** Ничего не менять: размеры и якорь берутся из файлов. */
  mode: 'prepared';
}

/** Нормализованный кадр для загрузки. */
export interface StandeeNormalizedFrame {
  view: SceneStandeeView;
  file: File;
  width: number;
  height: number;
  meta: Record<string, unknown>;
}

/** Общая геометрия нормализованного набора. */
export interface StandeeNormalizationResult {
  frames: StandeeNormalizedFrame[];
  canvasWidth: number;
  canvasHeight: number;
  anchorX: number;
  anchorY: number;
  designHeight: number;
  mode: 'source' | 'prepared';
  reference: StandeeReferenceMode | null;
}

/** Вход одного вида. */
export interface StandeeFrameSourceFile {
  view: SceneStandeeView;
  file: File;
}

interface LoadedFrame {
  view: SceneStandeeView;
  file: File;
  width: number;
  height: number;
  canvas: HTMLCanvasElement;
  mask: StandeeAlphaMask;
}

const ALPHA_THRESHOLD = 64;
const DEFAULT_CANVAS_WIDTH = 208;
const DEFAULT_CANVAS_HEIGHT = 200;
const DEFAULT_ANCHOR_X = 104;
const DEFAULT_ANCHOR_Y = 192;
const DEFAULT_NECK_HEIGHT = 144;
const DEFAULT_DESIGN_HEIGHT = 180;
const DEFAULT_OUTLINE = 1;
const OUTLINE_COLOR = '#1a080c';

/** Прямоугольник видимой фигуры по альфе. */
export function alphaBounds(mask: StandeeAlphaMask, threshold = ALPHA_THRESHOLD): StandeeAlphaBounds | null {
  let minX = mask.width;
  let minY = mask.height;
  let maxX = -1;
  let maxY = -1;
  for (let y = 0; y < mask.height; y += 1) {
    for (let x = 0; x < mask.width; x += 1) {
      if ((mask.alpha[y * mask.width + x] ?? 0) <= threshold) continue;
      if (x < minX) minX = x;
      if (x > maxX) maxX = x;
      if (y < minY) minY = y;
      if (y > maxY) maxY = y;
    }
  }

  return maxX < minX ? null : { x: minX, y: minY, width: maxX - minX + 1, height: maxY - minY + 1 };
}

/** Ширина видимой массы по каждой строке. */
export function rowWidths(mask: StandeeAlphaMask, threshold = ALPHA_THRESHOLD): number[] {
  const widths: number[] = [];
  for (let y = 0; y < mask.height; y += 1) {
    let count = 0;
    for (let x = 0; x < mask.width; x += 1) {
      if ((mask.alpha[y * mask.width + x] ?? 0) > threshold) count += 1;
    }
    widths.push(count);
  }

  return widths;
}

/**
 * Самая узкая строка между головой и плечами.
 *
 * Совпадает с правилом CLI-пайплайна: рога в видах торчат по-разному, и
 * масштаб по габариту заставил бы тело прыгать при повороте.
 */
export function neckRowOf(widths: readonly number[]): number {
  if (widths.length === 0) return 0;
  const low = Math.floor(widths.length * 0.1);
  const high = Math.floor(widths.length * 0.5);
  if (high <= low) return Math.max(0, low);
  const band = widths.slice(low, high);
  let narrowest = Number.POSITIVE_INFINITY;
  for (const width of band) {
    if (width < narrowest) narrowest = width;
  }
  const same: number[] = [];
  band.forEach((width, index) => {
    if (width <= narrowest + 1) same.push(index);
  });
  const first = same[0] ?? 0;
  const last = same[same.length - 1] ?? first;

  return low + Math.trunc((first + last) / 2);
}

/** Нижняя строка видимой массы. */
export function feetRowOf(widths: readonly number[]): number {
  for (let y = widths.length - 1; y >= 0; y -= 1) {
    if ((widths[y] ?? 0) > 0) return y;
  }

  return Math.max(0, widths.length - 1);
}

/** Центр ступней по X: середина видимых пикселей у нижней кромки. */
export function feetCenterOf(mask: StandeeAlphaMask, bottom: number, band = 14, threshold = ALPHA_THRESHOLD): number {
  let minX = mask.width;
  let maxX = -1;
  const from = Math.max(0, bottom - band);
  for (let y = from; y <= bottom; y += 1) {
    for (let x = 0; x < mask.width; x += 1) {
      if ((mask.alpha[y * mask.width + x] ?? 0) <= threshold) continue;
      if (x < minX) minX = x;
      if (x > maxX) maxX = x;
    }
  }

  return maxX < minX ? mask.width / 2 : (minX + maxX) / 2;
}

/**
 * Масштаб исходника по опоре.
 *
 * `neck` — шея→ступни до `neckHeight`; `bbox`/`manual` — габарит до
 * `targetDesignHeight`. Ручные линии задаются в координатах исходника.
 */
export function sourceScaleOf(
  mask: StandeeAlphaMask,
  reference: StandeeReferenceMode,
  manual: StandeeSourceReference | undefined,
  neckHeight = DEFAULT_NECK_HEIGHT,
  targetDesignHeight = DEFAULT_DESIGN_HEIGHT,
): { factor: number; neck: number; feet: number; bounds: StandeeAlphaBounds } {
  const bounds = alphaBounds(mask);
  if (bounds === null) throw new Error('Кадр пуст: нет видимой фигуры');
  const widths = rowWidths(mask);
  const neck = manual?.neck ?? neckRowOf(widths);
  const feet = manual?.feet ?? feetRowOf(widths);
  if (feet <= neck) throw new Error('Линия ступней должна быть ниже линии шеи');

  if (reference === 'neck' || reference === 'manual') {
    return { factor: neckHeight / (feet - neck), neck, feet, bounds };
  }

  return { factor: targetDesignHeight / Math.max(1, bounds.height), neck, feet, bounds };
}

/** Собирает альфа-маску из пикселей `ImageData`. */
export function alphaMaskOf(data: ImageData): StandeeAlphaMask {
  const alpha = new Uint8ClampedArray(data.width * data.height);
  for (let index = 0; index < alpha.length; index += 1) {
    alpha[index] = data.data[index * 4 + 3] ?? 0;
  }

  return { width: data.width, height: data.height, alpha };
}

/** Проверяет, что набор готовых кадров лежит на одном холсте. */
export function preparedCanvasOf(
  frames: readonly { view: SceneStandeeView; width: number; height: number; mask: StandeeAlphaMask }[],
): { width: number; height: number; anchorX: number; anchorY: number; designHeight: number } {
  if (frames.length === 0) throw new Error('Нет кадров для проверки');
  const width = frames[0]?.width ?? 0;
  const height = frames[0]?.height ?? 0;
  if (width < 1 || height < 1) throw new Error('У кадра нет размеров');
  for (const frame of frames) {
    if (frame.width !== width || frame.height !== height) {
      throw new Error(
        `Кадр «${frame.view}» другого размера: ${frame.width}×${frame.height}, ожидался ${width}×${height}`,
      );
    }
    if (alphaBounds(frame.mask) === null) throw new Error(`Кадр «${frame.view}» пуст`);
  }

  const front = frames.find((frame) => frame.view === 'front') ?? frames[0];
  const bounds = front === undefined ? null : alphaBounds(front.mask);
  const anchorX = bounds === null ? Math.round(width / 2) : Math.round(bounds.x + bounds.width / 2);
  const anchorY = bounds === null ? height : Math.min(height, bounds.y + bounds.height);
  const designHeight = Math.max(...frames.map((frame) => alphaBounds(frame.mask)?.height ?? 1));

  return {
    width,
    height,
    anchorX: Math.max(0, Math.min(width, anchorX)),
    anchorY: Math.max(0, Math.min(height, anchorY)),
    designHeight: Math.max(1, designHeight),
  };
}

/** Создаёт canvas нужного размера. */
function canvasOf(width: number, height: number): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(width));
  canvas.height = Math.max(1, Math.round(height));

  return canvas;
}

/** Читает файл в canvas и альфа-маску. */
async function loadFrame(view: SceneStandeeView, file: File, crop: boolean): Promise<LoadedFrame> {
  const bitmap = await createImageBitmap(file);
  const canvas = canvasOf(bitmap.width, bitmap.height);
  const context = canvas.getContext('2d');
  if (context === null) throw new Error('Браузер не дал 2D-контекст');
  context.drawImage(bitmap, 0, 0);
  bitmap.close();
  const data = context.getImageData(0, 0, canvas.width, canvas.height);
  const frame: LoadedFrame = {
    view,
    file,
    width: canvas.width,
    height: canvas.height,
    canvas,
    mask: alphaMaskOf(data),
  };
  const bounds = alphaBounds(frame.mask);
  if (!crop || bounds === null) return frame;

  const cropped = canvasOf(bounds.width, bounds.height);
  const croppedContext = cropped.getContext('2d');
  if (croppedContext === null) throw new Error('Браузер не дал 2D-контекст');
  croppedContext.drawImage(canvas, bounds.x, bounds.y, bounds.width, bounds.height, 0, 0, bounds.width, bounds.height);
  const croppedData = croppedContext.getImageData(0, 0, cropped.width, cropped.height);

  return {
    view,
    file,
    width: cropped.width,
    height: cropped.height,
    canvas: cropped,
    mask: alphaMaskOf(croppedData),
  };
}

/** Кодирует canvas в PNG-файл с осмысленным именем. */
function toFile(canvas: HTMLCanvasElement, name: string): Promise<File> {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (blob === null) {
        reject(new Error('Не удалось собрать PNG'));

        return;
      }
      resolve(new File([blob], name, { type: 'image/png' }));
    }, 'image/png');
  });
}

/** Тонированный силуэт для контура. */
function tintedSilhouette(source: HTMLCanvasElement, width: number, height: number): HTMLCanvasElement {
  const canvas = canvasOf(width, height);
  const context = canvas.getContext('2d');
  if (context === null) return canvas;
  context.drawImage(source, 0, 0);
  context.globalCompositeOperation = 'source-in';
  context.fillStyle = OUTLINE_COLOR;
  context.fillRect(0, 0, width, height);
  context.globalCompositeOperation = 'source-over';

  return canvas;
}

/** Рисует кадр с контуром и сажает ступни на якорь. */
function composeSourceFrame(
  frame: LoadedFrame,
  factor: number,
  feetCenter: number,
  feet: number,
  options: Required<Pick<StandeeSourceOptions, 'canvasWidth' | 'canvasHeight' | 'anchorX' | 'anchorY' | 'outline'>>,
): HTMLCanvasElement {
  const canvas = canvasOf(options.canvasWidth, options.canvasHeight);
  const context = canvas.getContext('2d');
  if (context === null) throw new Error('Браузер не дал 2D-контекст');
  const drawX = options.anchorX - feetCenter * factor;
  const drawY = options.anchorY - feet * factor;
  const width = Math.max(1, Math.round(frame.width * factor));
  const height = Math.max(1, Math.round(frame.height * factor));
  const layer = canvasOf(canvas.width, canvas.height);
  const layerContext = layer.getContext('2d');
  if (layerContext === null) throw new Error('Браузер не дал 2D-контекст');
  layerContext.imageSmoothingEnabled = true;
  layerContext.imageSmoothingQuality = 'high';
  layerContext.drawImage(frame.canvas, 0, 0, frame.width, frame.height, drawX, drawY, width, height);

  if (options.outline > 0) {
    const tinted = tintedSilhouette(layer, canvas.width, canvas.height);
    for (let dy = -options.outline; dy <= options.outline; dy += 1) {
      for (let dx = -options.outline; dx <= options.outline; dx += 1) {
        if (dx === 0 && dy === 0) continue;
        context.drawImage(tinted, dx, dy);
      }
    }
  }
  context.drawImage(layer, 0, 0);

  return canvas;
}

/**
 * Нормализация исходников в браузере.
 *
 * Сервер видит только готовый PNG: ширину, высоту и коллекцию. Обрезка альфы,
 * шея, ступни и контур считаются здесь; исходные файлы никуда не уходят.
 */
export class StandeeFrameNormalizer {
  /** Собирает исходники в общий холст и добавляет контур. */
  async normalizeSource(
    files: readonly StandeeFrameSourceFile[],
    options: StandeeSourceOptions,
  ): Promise<StandeeNormalizationResult> {
    if (files.length === 0) throw new Error('Не выбраны кадры');
    const loaded = await Promise.all(files.map((entry) => loadFrame(entry.view, entry.file, true)));
    const canvasWidth = options.canvasWidth ?? DEFAULT_CANVAS_WIDTH;
    const canvasHeight = options.canvasHeight ?? DEFAULT_CANVAS_HEIGHT;
    const anchorX = options.anchorX ?? DEFAULT_ANCHOR_X;
    const anchorY = options.anchorY ?? DEFAULT_ANCHOR_Y;
    if (anchorX < 0 || anchorX > canvasWidth || anchorY < 0 || anchorY > canvasHeight) {
      throw new Error('Якорь вне холста');
    }

    const prepared = loaded.map((frame) => {
      const scale = sourceScaleOf(
        frame.mask,
        options.reference,
        options.manual?.[frame.view],
        options.neckHeight ?? DEFAULT_NECK_HEIGHT,
        options.targetDesignHeight ?? DEFAULT_DESIGN_HEIGHT,
      );
      const feetCenter = feetCenterOf(frame.mask, scale.feet);

      return { frame, scale, feetCenter };
    });

    const designHeight = Math.max(
      1,
      ...prepared.map((entry) => Math.round(entry.scale.bounds.height * entry.scale.factor)),
    );
    const outline = options.outline ?? DEFAULT_OUTLINE;
    const geometry = {
      canvasWidth,
      canvasHeight,
      anchorX,
      anchorY,
      outline,
    };
    const frames: StandeeNormalizedFrame[] = [];
    for (const entry of prepared) {
      const canvas = composeSourceFrame(entry.frame, entry.scale.factor, entry.feetCenter, entry.scale.feet, geometry);
      frames.push({
        view: entry.frame.view,
        file: await toFile(canvas, `${entry.frame.file.name.replace(/\.[^.]+$/, '') || entry.frame.view}.png`),
        width: canvasWidth,
        height: canvasHeight,
        meta: {
          mode: 'source',
          reference: options.reference,
          neck: entry.scale.neck,
          feet: entry.scale.feet,
          feetCenter: Math.round(entry.feetCenter * 100) / 100,
          scale: Math.round(entry.scale.factor * 100000) / 100000,
          source: entry.frame.file.name,
          outline,
        },
      });
    }

    return {
      frames,
      canvasWidth,
      canvasHeight,
      anchorX,
      anchorY,
      designHeight,
      mode: 'source',
      reference: options.reference,
    };
  }

  /**
   * Проверяет готовые кадры и берёт геометрию из файлов.
   *
   * Файлы не перерисовываются: CLI-пайплайн уже собрал общий холст, контур и
   * масштаб. Здесь только проверка размера и видимой массы.
   */
  async normalizePrepared(files: readonly StandeeFrameSourceFile[]): Promise<StandeeNormalizationResult> {
    if (files.length === 0) throw new Error('Не выбраны кадры');
    const loaded = await Promise.all(files.map((entry) => loadFrame(entry.view, entry.file, false)));
    const prepared = preparedCanvasOf(loaded);
    const frames = loaded.map((frame) => ({
      view: frame.view,
      file: frame.file,
      width: frame.width,
      height: frame.height,
      meta: {
        mode: 'prepared',
        source: frame.file.name,
      },
    }));

    return {
      frames,
      canvasWidth: prepared.width,
      canvasHeight: prepared.height,
      anchorX: prepared.anchorX,
      anchorY: prepared.anchorY,
      designHeight: prepared.designHeight,
      mode: 'prepared',
      reference: null,
    };
  }
}

/** Общий экземпляр для админки. */
export const standeeFrameNormalizer = new StandeeFrameNormalizer();

/** Порядок видов из нормализатора: проверка полноты набора. */
export function missingStandeeViews(files: readonly StandeeFrameSourceFile[]): SceneStandeeView[] {
  const present = new Set(files.map((entry) => entry.view));

  return STANDEE_VIEWS.filter((view) => !present.has(view));
}
