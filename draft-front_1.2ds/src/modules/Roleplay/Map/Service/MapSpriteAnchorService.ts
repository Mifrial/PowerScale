import type { MapSpriteAnchor } from '@/modules/Roleplay/Map/Dto/MapSpriteAnchor';

/** Порог альфы, ниже которого пиксель считается прозрачной бахромой. */
const BOTTOM_ALPHA = 8;

/** Порог для поиска ствола: мягкая тень и бахрома не должны сдвигать якорь. */
const BASE_ALPHA = 64;

/** Сколько нижних строк считаем основанием ствола. */
const BASE_ROWS = 6;

/** Сколько столбцов нижнего контура запоминаем: больше не нужно для глубины. */
const GROUND_SAMPLES = 33;

/**
 * Якорь по альфа-каналу: нижнее поле и центр ствола.
 *
 * Спрайты после подготовки обрезаны, но библиотека может получить картинку с
 * прозрачным полем снизу. Если рисовать её «низ картинки в точку», дерево
 * повисает над своей тенью, а сортировка по Y начинает врать. Поэтому тень и
 * основание ствола считаются по видимым пикселям, а не по прямоугольнику файла.
 *
 * @param data RGBA-пиксели.
 * @param width Ширина.
 * @param height Высота.
 *
 * @returns Якорь; для пустой картинки — по центру.
 */
export function spriteAnchorFromAlpha(data: Uint8ClampedArray, width: number, height: number): MapSpriteAnchor {
  const fallback: MapSpriteAnchor = {
    width,
    height,
    bottomInset: 0,
    baseX: width / 2,
    ground: [],
  };
  if (width <= 0 || height <= 0 || data.length < width * height * 4) return fallback;

  let last = -1;
  for (let y = height - 1; y >= 0 && last < 0; y -= 1) {
    for (let x = 0; x < width; x += 1) {
      if (data[(y * width + x) * 4 + 3] > BOTTOM_ALPHA) {
        last = y;
        break;
      }
    }
  }
  if (last < 0) return fallback;

  const base = baseCenter(data, width, last, BASE_ALPHA) ?? baseCenter(data, width, last, BOTTOM_ALPHA);

  return {
    width,
    height,
    bottomInset: height - 1 - last,
    baseX: base ?? width / 2,
    ground: groundProfile(data, width, height),
  };
}

/**
 * Нижний контур по альфе: для каждого столбца — последняя видимая строка.
 *
 * Скала накрывает лес не по одной точке основания: её подножие изгибается, и
 * дерево, стоящее чуть ниже этого изгиба, должно оказаться перед скалой.
 *
 * @param data RGBA-пиксели.
 * @param width Ширина.
 * @param height Высота.
 *
 * @returns Доли высоты от верха, 0–1; пусто — видимых пикселей нет.
 */
function groundProfile(data: Uint8ClampedArray, width: number, height: number): number[] {
  const bottom = new Array<number>(width).fill(-1);
  for (let y = height - 1; y >= 0; y -= 1) {
    for (let x = 0; x < width; x += 1) {
      if (bottom[x] < 0 && data[(y * width + x) * 4 + 3] > BOTTOM_ALPHA) bottom[x] = y;
    }
  }

  const samples = Math.min(GROUND_SAMPLES, width);
  const profile: number[] = [];
  for (let index = 0; index < samples; index += 1) {
    const share = samples > 1 ? index / (samples - 1) : 0.5;
    const column = Math.round(share * (width - 1));
    if (bottom[column] >= 0) profile.push((bottom[column] + 1) / height);
  }

  return profile;
}

/** Центр непрозрачной полосы в нижних строках спрайта. */
function baseCenter(data: Uint8ClampedArray, width: number, last: number, threshold: number): number | null {
  let minX = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  const first = Math.max(0, last - BASE_ROWS + 1);
  for (let y = first; y <= last; y += 1) {
    for (let x = 0; x < width; x += 1) {
      if (data[(y * width + x) * 4 + 3] > threshold) {
        if (x < minX) minX = x;
        if (x > maxX) maxX = x;
      }
    }
  }

  return maxX < minX ? null : (minX + maxX) / 2;
}

/** Что нужно пэйнтерам от измерения: якорь по картинке. */
export interface IMapSpriteAnchors {
  of(publicId: string | null, image: HTMLImageElement): MapSpriteAnchor;
}

/**
 * Измеряет якоря один раз на адрес картинки.
 *
 * Скан альфы 512×512 стоит доли миллисекунды, но делается только при первом
 * показе спрайта. Кэш живёт вместе с библиотекой; при замене файла адрес
 * меняется, поэтому старый якорь не переиспользуется.
 */
export class MapSpriteAnchorService implements IMapSpriteAnchors {
  private readonly cache = new Map<string, MapSpriteAnchor>();

  private canvas: HTMLCanvasElement | null = null;

  of(publicId: string | null, image: HTMLImageElement): MapSpriteAnchor {
    const width = image.naturalWidth;
    const height = image.naturalHeight;
    const key = publicId ?? `${image.src}|${width}x${height}`;
    const cached = this.cache.get(key);
    if (cached !== undefined) return cached;

    const anchor = this.measure(image, width, height);
    this.cache.set(key, anchor);

    return anchor;
  }

  /** Сбрасывает кэш: после смены библиотеки адреса могут переиспользоваться. */
  clear(): void {
    this.cache.clear();
  }

  /** Считает якорь по пикселям; при любой ошибке — безопасный центр. */
  private measure(image: HTMLImageElement, width: number, height: number): MapSpriteAnchor {
    const fallback: MapSpriteAnchor = { width, height, bottomInset: 0, baseX: width / 2 };
    if (width <= 0 || height <= 0) return fallback;

    try {
      const canvas = this.canvas ?? document.createElement('canvas');
      this.canvas = canvas;
      canvas.width = width;
      canvas.height = height;
      const context = canvas.getContext('2d', { willReadFrequently: true });
      if (context === null) return fallback;
      context.clearRect(0, 0, width, height);
      context.drawImage(image, 0, 0);

      return spriteAnchorFromAlpha(context.getImageData(0, 0, width, height).data, width, height);
    } catch {
      // Кросс-доменная картинка или отозванный blob: рисуем как раньше.
      return fallback;
    }
  }
}
