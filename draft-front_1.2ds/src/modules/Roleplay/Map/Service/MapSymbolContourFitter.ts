import type { MapHandle } from '@/modules/Roleplay/Map/Dto/MapHandle';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { MAP_SYMBOL_CONTOUR } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL_CONTOUR';

/** Готовый контур штампа: вершины и ручки Безье. */
export interface MapFittedContour {
  path: MapPoint[];
  handles: MapHandle[];
}

/** Что нужно фитеру от спрайта. */
export interface MapContourFitOptions {
  /** Высота спрайта при масштабе 100 %, px. */
  size: number;
  /** Прозрачные строки под видимым основанием, px. */
  bottomInset: number;
  /** Расширение силуэта; пусто — общее для контура основания. */
  margin?: number;
}

/** Гармоники радиального профиля. */
interface RadialProfile {
  centerX: number;
  centerY: number;
  /** Средний радиус. */
  mean: number;
  /** Коэффициенты косинусов и синусов по гармоникам, начиная с первой. */
  cos: number[];
  sin: number[];
}

/**
 * Строит гладкий контур по альфа-маске спрайта.
 *
 * Силуэт читается лучами из центра масс: для поселений он звёздчатый, а
 * низкие гармоники убирают зубцы крыш и башен. Готовые вершины получают
 * касательные ручки, поэтому земля выходит мягкой, а не многоугольником.
 */
export class MapSymbolContourFitter {
  /**
   * @param alpha Альфа-маска, по байту на пиксель.
   * @param width Ширина картинки.
   * @param height Высота картинки.
   * @param options Размер спрайта в мире.
   *
   * @returns Контур или null, если силуэт пуст.
   */
  fit(alpha: Uint8Array, width: number, height: number, options: MapContourFitOptions): MapFittedContour | null {
    if (width <= 0 || height <= 0 || options.size <= 0) return null;
    if (alpha.length < width * height) return null;
    const profile = this.profile(alpha, width, height);
    if (profile === null) return null;

    const count = Math.max(3, MAP_SYMBOL_CONTOUR.anchors);
    const points: MapPoint[] = [];
    for (let index = 0; index < count; index += 1) {
      const angle = (index / count) * Math.PI * 2;
      points.push(this.pointAt(profile, angle, width, height, options));
    }
    const handles = points.map((_, index) => this.handleAt(points, index));

    return { path: points, handles };
  }

  /** Радиальный профиль силуэта: центр, средний радиус и младшие гармоники. */
  private profile(alpha: Uint8Array, width: number, height: number): RadialProfile | null {
    const threshold = MAP_SYMBOL_CONTOUR.alpha;
    let sumX = 0;
    let sumY = 0;
    let count = 0;
    for (let y = 0; y < height; y += 1) {
      for (let x = 0; x < width; x += 1) {
        if (alpha[y * width + x] <= threshold) continue;
        sumX += x;
        sumY += y;
        count += 1;
      }
    }
    if (count < MAP_SYMBOL_CONTOUR.minOpaque) return null;

    const centerX = sumX / count;
    const centerY = sumY / count;
    const rays = Math.max(MAP_SYMBOL_CONTOUR.rays, MAP_SYMBOL_CONTOUR.anchors * 4);
    const radii: number[] = [];
    for (let index = 0; index < rays; index += 1) {
      const angle = (index / rays) * Math.PI * 2;
      radii.push(this.radiusAt(alpha, width, height, centerX, centerY, angle));
    }

    const mean = radii.reduce((total, value) => total + value, 0) / radii.length;
    if (mean < MAP_SYMBOL_CONTOUR.minRadius) return null;

    const cos: number[] = [];
    const sin: number[] = [];
    for (let harmonic = 1; harmonic <= MAP_SYMBOL_CONTOUR.harmonics; harmonic += 1) {
      let cosSum = 0;
      let sinSum = 0;
      for (let index = 0; index < radii.length; index += 1) {
        const angle = (index / radii.length) * Math.PI * 2;
        cosSum += radii[index] * Math.cos(harmonic * angle);
        sinSum += radii[index] * Math.sin(harmonic * angle);
      }
      cos.push((cosSum / radii.length) * 2);
      sin.push((sinSum / radii.length) * 2);
    }

    return { centerX, centerY, mean, cos, sin };
  }

  /** Последний непрозрачный пиксель на луче из центра. */
  private radiusAt(
    alpha: Uint8Array,
    width: number,
    height: number,
    centerX: number,
    centerY: number,
    angle: number,
  ): number {
    const threshold = MAP_SYMBOL_CONTOUR.alpha;
    const stepX = Math.cos(angle);
    const stepY = Math.sin(angle);
    const limit = Math.hypot(width, height);
    let last = 0;
    for (let radius = 1; radius <= limit; radius += 1) {
      const x = Math.round(centerX + stepX * radius);
      const y = Math.round(centerY + stepY * radius);
      if (x < 0 || y < 0 || x >= width || y >= height) break;
      if (alpha[y * width + x] > threshold) last = radius;
    }

    return last;
  }

  /** Точка контура в локальных координатах штампа. */
  private pointAt(
    profile: RadialProfile,
    angle: number,
    width: number,
    height: number,
    options: MapContourFitOptions,
  ): MapPoint {
    const radius =
      Math.max(MAP_SYMBOL_CONTOUR.minRadius, this.radiusOf(profile, angle)) *
      (options.margin ?? MAP_SYMBOL_CONTOUR.margin);
    const x = profile.centerX + Math.cos(angle) * radius;
    const y = profile.centerY + Math.sin(angle) * radius;

    return this.local(x, y, width, height, options);
  }

  /** Гладкие ручки вершины по касательной к радиальному профилю. */
  private handleAt(points: MapPoint[], index: number): MapHandle {
    const count = points.length;
    const point = points[index];
    const previous = points[(index - 1 + count) % count];
    const next = points[(index + 1) % count];
    const tangent: MapPoint = [next[0] - previous[0], next[1] - previous[1]];
    const length = Math.hypot(tangent[0], tangent[1]);
    if (length < 1e-6) return { in: [0, 0], out: [0, 0] };
    const chord = Math.hypot(next[0] - point[0], next[1] - point[1]);
    const share = chord * MAP_SYMBOL_CONTOUR.handleShare;
    const directionX = tangent[0] / length;
    const directionY = tangent[1] / length;

    return {
      in: [roundTenth(-directionX * share), roundTenth(-directionY * share)],
      out: [roundTenth(directionX * share), roundTenth(directionY * share)],
    };
  }

  /** Радиус сглаженного профиля в угле. */
  private radiusOf(profile: RadialProfile, angle: number): number {
    let radius = profile.mean;
    for (let harmonic = 1; harmonic <= profile.cos.length; harmonic += 1) {
      radius +=
        profile.cos[harmonic - 1] * Math.cos(harmonic * angle) + profile.sin[harmonic - 1] * Math.sin(harmonic * angle);
    }

    return radius;
  }

  /** Пиксель картинки → локальная точка штампа. */
  private local(x: number, y: number, width: number, height: number, options: MapContourFitOptions): MapPoint {
    const scale = options.size / height;
    const ratio = width / height;

    return [
      roundTenth((x / width - 0.5) * options.size * ratio),
      roundTenth((y / height - 1) * options.size + options.bottomInset * scale),
    ];
  }
}

/** Округление до 0.1 px: та же точность, что у контура в данных. */
function roundTenth(value: number): number {
  return Math.round(value * 10) / 10;
}
