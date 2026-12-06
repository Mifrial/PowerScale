import type { MapGroundLine } from '@/modules/Roleplay/Map/Dto/MapGroundLine';
import type { MapMountainDepth } from '@/modules/Roleplay/Map/Dto/MapMountainDepth';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import {
  MAP_SYMBOL_DEPTH_BANDS,
  MAP_SYMBOL_SHADOW,
  MAP_SYMBOL_SOLID_ALPHA,
  mapSymbolHasShadow,
  mapSymbolMirrorOf,
  mapSymbolSizeOf,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import { getFileApi } from '@/modules/Core/File/init';
import type { IMapSpriteAnchors } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';
import { MapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';

/** Что нужно рисованию от холста. */
export interface MapSymbolPaintOptions {
  /** Картинка догрузилась: слой пора пересобрать. */
  onImageLoad: () => void;
  /** Штамп, который сейчас тянут: его рисует динамический слой. */
  skipId?: number | null;
}

/** Размер спрайта в мире без поворота. */
export interface MapSymbolSize {
  width: number;
  height: number;
}

/** Рамка спрайта: размер, сдвиг основания и зеркало. */
interface MapSymbolBox extends MapSymbolSize {
  /** Прозрачное поле снизу в мировых единицах: спрайт садится на тень. */
  bottomInset: number;
  /** Сдвиг центра основания от оси штампа. */
  baseShift: number;
  mirror: 'none' | 'x' | 'y';
}

/** Готовая маска подсветки: силуэт спрайта со свечением по краю. */
interface MapSymbolHighlight {
  canvas: HTMLCanvasElement;
  /** Поле под свечение в пикселях маски. */
  pad: number;
  /** Размеры маски без поля: по ним маска растягивается на рамку штампа. */
  sourceWidth: number;
  sourceHeight: number;
}

/** Подсветка штампа при наведении: светлый силуэт и голубой ореол. */
const HOVER_HIGHLIGHT = {
  /** Цвет силуэта: светлый, чтобы объект читался ярче, но не терял краски. */
  tint: '#ffffff',
  /** Свечение по краю силуэта. */
  glow: 'rgba(30, 136, 229, 0.9)',
  /** Доля меньшей стороны спрайта, отводимая под свечение. */
  pad: 0.05,
  /** Плотность силуэта поверх спрайта. */
  alpha: 0.3,
  /** Предел стороны маски: больше не нужно, память дороже точности. */
  maxSide: 512,
  /** Сколько масок держать: каждая — картинка размера спрайта. */
  limit: 32,
} as const;

/** Зеркальные множители штампа. */
function mirrorFactors(symbol: MapSymbol): { x: number; y: number } {
  const mirror = mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta);

  return { x: mirror === 'x' ? -1 : 1, y: mirror === 'y' ? -1 : 1 };
}

/** Локальная точка штампа (100 %) → мировая. */
export function symbolLocalToWorld(symbol: MapSymbol, point: MapPoint): MapPoint {
  const scale = symbol.scale / 100;
  const mirror = mirrorFactors(symbol);
  const radians = (symbol.rotation * Math.PI) / 180;
  const cos = Math.cos(radians);
  const sin = Math.sin(radians);
  const x = point[0] * scale * mirror.x;
  const y = point[1] * scale * mirror.y;

  return [symbol.x + x * cos - y * sin, symbol.y + x * sin + y * cos];
}

/** Мировая точка → локальная точка штампа (100 %). */
export function symbolWorldToLocal(symbol: MapSymbol, point: MapPoint): MapPoint {
  const scale = symbol.scale / 100 || 1;
  const mirror = mirrorFactors(symbol);
  const radians = (symbol.rotation * Math.PI) / 180;
  const cos = Math.cos(radians);
  const sin = Math.sin(radians);
  const dx = point[0] - symbol.x;
  const dy = point[1] - symbol.y;
  const x = dx * cos + dy * sin;
  const y = -dx * sin + dy * cos;

  return [(x / scale) * mirror.x, (y / scale) * mirror.y];
}

/** Точка внутри многоугольника: луч вправо. */
export function pointInFootprint(point: MapPoint, polygon: MapPoint[]): boolean {
  let inside = false;
  for (let index = 0, previous = polygon.length - 1; index < polygon.length; previous = index, index += 1) {
    const [x, y] = polygon[index];
    const [px, py] = polygon[previous];
    if (y > point[1] !== py > point[1] && point[0] < ((px - x) * (point[1] - y)) / (py - y) + x) {
      inside = !inside;
    }
  }

  return inside;
}

/** Сколько столбцов нижней кромки окна запоминаем. */
const WINDOW_ENVELOPE_STEPS = 24;

/**
 * Нижняя кромка окна ущелья: для каждого столбца — самая низкая точка контура.
 *
 * Гребень перерисовывается только под этой линией. Верх окна задаёт, какие
 * деревья стоят в ущелье, но не режет их кроны.
 *
 * @param window Контур окна в локальных координатах.
 *
 * @returns Точки кромки слева направо; пусто — контур вырожден.
 */
function windowEnvelope(window: MapPoint[]): MapPoint[] {
  let minX = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  for (const [x] of window) {
    minX = Math.min(minX, x);
    maxX = Math.max(maxX, x);
  }
  if (!Number.isFinite(minX) || !Number.isFinite(maxX) || maxX - minX < 1e-6) return [];

  const points: MapPoint[] = [];
  for (let index = 0; index <= WINDOW_ENVELOPE_STEPS; index += 1) {
    const x = minX + ((maxX - minX) * index) / WINDOW_ENVELOPE_STEPS;
    let y = Number.NEGATIVE_INFINITY;
    for (let current = 0, previous = window.length - 1; current < window.length; previous = current, current += 1) {
      const [x0, y0] = window[previous];
      const [x1, y1] = window[current];
      if ((x0 <= x && x <= x1) || (x1 <= x && x <= x0)) {
        const value = x1 === x0 ? Math.max(y0, y1) : y0 + ((y1 - y0) * (x - x0)) / (x1 - x0);
        y = Math.max(y, value);
      }
    }
    if (Number.isFinite(y)) points.push([x, y]);
  }

  return points;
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

  /** Маски подсветки по адресу ассета; null — собрать не удалось. */
  private readonly highlights = new Map<string, MapSymbolHighlight | null>();

  constructor(private readonly anchors: IMapSpriteAnchors = new MapSpriteAnchorService()) {}

  /** Рисует штампы от дальних к ближним по Y. */
  paint(context: CanvasRenderingContext2D, symbols: MapSymbol[], options: MapSymbolPaintOptions): void {
    for (const symbol of this.ordered(symbols)) {
      if (options.skipId !== undefined && options.skipId !== null && symbol.id === options.skipId) continue;
      const image = this.imageOf(symbol.assetPublicId, options.onImageLoad);
      if (image === null) continue;
      this.paintSymbol(context, symbol, image);
    }
  }

  /** Рисует один штамп: динамический слой при перетаскивании. */
  paintOne(context: CanvasRenderingContext2D, symbol: MapSymbol, onImageLoad: () => void): void {
    const image = this.imageOf(symbol.assetPublicId, onImageLoad);
    if (image === null) return;
    this.paintSymbol(context, symbol, image);
  }

  /**
   * Подсветка штампа под курсором: полупрозрачный силуэт поверх спрайта.
   *
   * Маска строится по альфа-каналу и кэшируется на ассет, поэтому в кадре
   * остаётся один drawImage. Повторное чтение пикселей не нужно, статичный
   * слой карты тоже не пересобирается.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп под курсором.
   * @param onImageLoad Картинка догрузилась: пора перерисовать кадр.
   */
  paintHover(context: CanvasRenderingContext2D, symbol: MapSymbol, onImageLoad: () => void): void {
    const image = this.imageOf(symbol.assetPublicId, onImageLoad);
    if (image === null) return;
    const box = this.boxOf(symbol, image);
    if (box.width <= 0 || box.height <= 0) return;
    const highlight = this.highlightOf(symbol.assetPublicId, image);
    if (highlight === null) return;

    const padX = (highlight.pad / highlight.sourceWidth) * box.width;
    const padY = (highlight.pad / highlight.sourceHeight) * box.height;
    context.save();
    context.translate(symbol.x, symbol.y);
    this.applyRotation(context, symbol, box.mirror);
    context.globalAlpha = HOVER_HIGHLIGHT.alpha;
    context.drawImage(
      highlight.canvas,
      -box.width / 2 - padX,
      -box.height + box.bottomInset - padY,
      box.width + padX * 2,
      box.height + padY * 2,
    );
    context.restore();
  }

  /**
   * Обводит выбранный штамп.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп.
   * @param lineWidth Толщина линии в мировых единицах.
   */
  paintSelection(context: CanvasRenderingContext2D, symbol: MapSymbol, lineWidth: number): void {
    // Рамку рисуем и до загрузки картинки: пропорции уточнятся после неё.
    const size = this.sizeOf(symbol, this.images.get(symbol.assetPublicId ?? ''));
    context.save();
    context.translate(symbol.x, symbol.y);
    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    context.setLineDash([6 * lineWidth, 4 * lineWidth]);
    context.lineWidth = lineWidth;
    context.strokeStyle = '#ff9800';
    context.strokeRect(-size.width / 2, -size.height, size.width, size.height);
    context.setLineDash([]);
    context.fillStyle = '#ff9800';
    const handle = 4 * lineWidth;
    for (const [x, y] of [
      [-size.width / 2, -size.height],
      [size.width / 2, -size.height],
      [-size.width / 2, 0],
      [size.width / 2, 0],
    ]) {
      context.fillRect(x - handle / 2, y - handle / 2, handle, handle);
    }
    context.beginPath();
    context.arc(0, 0, 4 * lineWidth, 0, Math.PI * 2);
    context.fill();
    context.restore();
  }

  /**
   * Верхний штамп под точкой.
   *
   * Пока картинка не загрузилась, ширина считается равной высоте: все
   * спрайты набора квадратные, а промах на первых кадрах не критичен.
   */
  hitTest(symbols: MapSymbol[], point: MapPoint): MapSymbol | null {
    const ordered = this.ordered(symbols);
    for (let index = ordered.length - 1; index >= 0; index -= 1) {
      const symbol = ordered[index];
      this.imageOf(symbol.assetPublicId, () => {});
      const size = this.sizeOf(symbol, this.images.get(symbol.assetPublicId ?? ''));
      const dx = point[0] - symbol.x;
      const dy = point[1] - symbol.y;
      const radians = (symbol.rotation * Math.PI) / 180;
      const cos = Math.cos(radians);
      const sin = Math.sin(radians);
      // Обратный поворот: точка в системе спрайта, где (0,0) — основание.
      const localX = dx * cos + dy * sin;
      const localY = -dx * sin + dy * cos;
      if (Math.abs(localX) <= size.width / 2 && localY <= 0 && localY >= -size.height) return symbol;
      // Непроходимый контур — часть штампа: по нему тоже выбираем.
      const footprint = symbol.footprint ?? [];
      if (footprint.length >= 3 && pointInFootprint(point, this.footprintWorld(symbol))) return symbol;
    }

    return null;
  }

  /**
   * Рисует непроходимый контур штампа.
   *
   * В просмотре контур прозрачный; редактор показывает его у выбранного
   * штампа и при рисовании.
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп.
   * @param lineWidth Толщина линии в мировых единицах.
   * @param draft Черновик: показать вершины.
   */
  paintFootprint(context: CanvasRenderingContext2D, symbol: MapSymbol, lineWidth: number, draft = false): void {
    const points = this.footprintWorld(symbol);
    if (points.length < 2) return;
    context.save();
    context.beginPath();
    points.forEach((point, index) => {
      if (index === 0) context.moveTo(point[0], point[1]);
      else context.lineTo(point[0], point[1]);
    });
    if (points.length >= 3) context.closePath();
    if (points.length >= 3) {
      context.fillStyle = 'rgba(255, 152, 0, 0.12)';
      context.fill();
    }
    context.setLineDash([6 * lineWidth, 4 * lineWidth]);
    context.lineWidth = lineWidth;
    context.strokeStyle = '#ff9800';
    context.stroke();
    context.setLineDash([]);
    if (draft) {
      context.fillStyle = '#ff9800';
      for (const point of points) {
        context.beginPath();
        context.arc(point[0], point[1], 3 * lineWidth, 0, Math.PI * 2);
        context.fill();
      }
    }
    context.restore();
  }

  /** Контур штампа в мировых координатах. */
  private footprintWorld(symbol: MapSymbol): MapPoint[] {
    return (symbol.footprint ?? []).map((point) => symbolLocalToWorld(symbol, point));
  }

  /** Спрайт по адресу: общий кэш картинок для штампов и засева. */
  image(publicId: string | null, onLoad: () => void): HTMLImageElement | null {
    return this.imageOf(publicId, onLoad);
  }

  /**
   * Подножие штампа в мире.
   *
   * Контур измеряется по альфе картинки и поворачивается вместе со штампом:
   * так общий проход по глубине знает, где основание скалы, а не только где
   * стоит её точка установки.
   *
   * @param symbol Штамп.
   * @param onImageLoad Картинка догрузилась: слой пора пересобрать.
   *
   * @returns Линия подножия или null, если контур не измерен.
   */
  groundLine(symbol: MapSymbol, onImageLoad: () => void): MapGroundLine | null {
    const image = this.imageOf(symbol.assetPublicId, onImageLoad);
    if (image === null) return null;
    const anchor = this.anchors.of(symbol.assetPublicId, image);
    const ground = anchor.ground;
    if (ground === undefined || ground.length < 2 || anchor.height <= 0) return null;

    const height = mapSymbolSizeOf(symbol.assetMeta);
    const width = height * (anchor.width > 0 ? anchor.width / anchor.height : 1);
    const inset = (anchor.bottomInset / anchor.height) * height;
    const points = ground.map((share, index) =>
      symbolLocalToWorld(symbol, [(index / (ground.length - 1) - 0.5) * width, -height + inset + share * height]),
    );
    points.sort((left, right) => left[0] - right[0]);

    return { anchorY: symbol.y, points };
  }

  /**
   * Гора для общего порядка по глубине.
   *
   * @param symbol Штамп-гора.
   * @param onImageLoad Картинка догрузилась: слой пора пересобрать.
   *
   * @returns Подножие и альфа-маска спрайта или null без контура.
   */
  mountainDepth(symbol: MapSymbol, onImageLoad: () => void): MapMountainDepth | null {
    const ground = this.groundLine(symbol, onImageLoad);
    if (ground === null) return null;
    const footprint = symbol.footprint;
    const window =
      footprint === null || footprint === undefined || footprint.length < 3
        ? null
        : footprint.map((point) => symbolLocalToWorld(symbol, point));

    return { symbol, anchorY: symbol.y, ground, window };
  }

  /**
   * Ключ глубины точки с учётом гор.
   *
   * Точка ниже подножия — перед горой, её надо нарисовать поверх. Точка на
   * непрозрачном пикселе спрайта — на склоне горы: её надо спрятать за телом,
   * а если она попала в окно ущелья — поднять между телом и передним гребнем.
   *
   * @param mountains Измеренные горы.
   * @param x Мировой X точки.
   * @param y Мировой Y основания точки.
   *
   * @returns Y для сортировки.
   */
  depthOf(mountains: MapMountainDepth[], x: number, y: number): number {
    let depth = y;
    for (const mountain of mountains) {
      const ground = this.groundYAt(mountain.ground, x);
      if (ground === null) continue;
      // Точка на теле спрайта — дерево стоит на склоне: его место за горой,
      // даже если измеренный контур прошёл ниже настоящего подножия.
      if (this.opaqueAt(mountain.symbol, x, y)) {
        if (mountain.window !== null && pointInFootprint([x, y], mountain.window)) {
          depth = Math.max(depth, mountain.anchorY + MAP_SYMBOL_DEPTH_BANDS.window);
        } else {
          depth = Math.min(depth, mountain.anchorY - MAP_SYMBOL_DEPTH_BANDS.behind);
        }

        continue;
      }

      if (y > ground) depth = Math.max(depth, mountain.anchorY + MAP_SYMBOL_DEPTH_BANDS.front);
    }

    return depth;
  }

  /**
   * Лежит ли мировая точка на непрозрачном пикселе спрайта штампа.
   *
   * Альфа-маска измеряется один раз на ассет. Штамп поворачивается, зеркалится
   * и масштабируется, поэтому точка сначала переводится в его локальные
   * координаты, а уже оттуда — в пиксели картинки.
   *
   * @param symbol Штамп.
   * @param x Мировой X.
   * @param y Мировой Y.
   *
   * @returns true, если точка попадает в тело спрайта.
   */
  opaqueAt(symbol: MapSymbol, x: number, y: number): boolean {
    const image = symbol.assetPublicId === null ? undefined : this.images.get(symbol.assetPublicId);
    if (image === undefined || image.naturalWidth <= 0) return false;
    const anchor = this.anchors.of(symbol.assetPublicId, image);
    const mask = anchor.alpha;
    if (mask === undefined || mask.length < anchor.width * anchor.height) return false;
    if (anchor.width <= 0 || anchor.height <= 0) return false;

    const height = mapSymbolSizeOf(symbol.assetMeta);
    if (height <= 0) return false;
    const width = height * (anchor.width / anchor.height);
    const inset = (anchor.bottomInset / anchor.height) * height;
    const local = symbolWorldToLocal(symbol, [x, y]);
    const column = Math.floor(((local[0] + width / 2) / width) * anchor.width);
    const row = Math.floor(((local[1] + height - inset) / height) * anchor.height);
    if (column < 0 || column >= anchor.width || row < 0 || row >= anchor.height) return false;

    return mask[row * anchor.width + column] > MAP_SYMBOL_SOLID_ALPHA;
  }

  /**
   * Y подножия в мировом X.
   *
   * @param line Линия подножия.
   * @param x Мировой X точки.
   *
   * @returns Y контура или null, если X вне подножия.
   */
  groundYAt(line: MapGroundLine, x: number): number | null {
    const points = line.points;
    if (points.length < 2) return null;
    if (x < points[0][0] || x > points[points.length - 1][0]) return null;
    let left = 0;
    let right = points.length - 1;
    while (right - left > 1) {
      const middle = (left + right) >> 1;
      if (points[middle][0] <= x) left = middle;
      else right = middle;
    }
    const [x0, y0] = points[left];
    const [x1, y1] = points[right];
    if (x1 === x0) return Math.max(y0, y1);

    return y0 + ((x - x0) / (x1 - x0)) * (y1 - y0);
  }

  /** Сбрасывает кэш картинок и масок подсветки. */
  clear(): void {
    this.images.clear();
    this.loading.clear();
    this.broken.clear();
    this.highlights.clear();
  }

  /** Штампы в порядке отрисовки: дальние по Y, затем по порядку вставки. */
  private ordered(symbols: MapSymbol[]): MapSymbol[] {
    return [...symbols].sort((left, right) => left.y - right.y || left.sortOrder - right.sortOrder);
  }

  /** Размеры спрайта; без картинки ширина равна высоте. */
  private sizeOf(symbol: MapSymbol, image: HTMLImageElement | undefined): MapSymbolSize {
    const height = mapSymbolSizeOf(symbol.assetMeta) * (symbol.scale / 100);
    const ratio = image !== undefined && image.naturalHeight > 0 ? image.naturalWidth / image.naturalHeight : 1;

    return { width: height * ratio, height };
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
    const box = this.boxOf(symbol, image);
    if (box.width <= 0 || box.height <= 0) return;

    context.save();
    context.translate(symbol.x, symbol.y);
    if (mapSymbolHasShadow(symbol.assetMeta)) {
      context.fillStyle = `rgba(40, 30, 20, ${MAP_SYMBOL_SHADOW.alpha})`;
      context.beginPath();
      context.ellipse(
        box.mirror === 'x' ? -box.baseShift : box.baseShift,
        MAP_SYMBOL_SHADOW.offsetY,
        box.width * MAP_SYMBOL_SHADOW.radiusX,
        box.width * MAP_SYMBOL_SHADOW.radiusY,
        0,
        0,
        Math.PI * 2,
      );
      context.fill();
    }

    this.applyRotation(context, symbol, box.mirror);
    context.drawImage(image, -box.width / 2, -box.height + box.bottomInset, box.width, box.height);
    context.restore();
  }

  /**
   * Перерисовывает гору поверх деревьев в окне ущелья.
   *
   * Окно — контур штампа: всё, что вне него, рисуется заново и закрывает
   * стволы, а внутри окна остаются кроны. Обрезка — прямоугольник спрайта с
   * дыркой окна (even-odd).
   *
   * @param context Контекст в мировых координатах.
   * @param symbol Штамп-гора с окном.
   * @param onImageLoad Картинка догрузилась: слой пора пересобрать.
   */
  paintSkirt(context: CanvasRenderingContext2D, symbol: MapSymbol, onImageLoad: () => void): void {
    const window = symbol.footprint;
    if (window === null || window === undefined || window.length < 3) return;
    const image = this.imageOf(symbol.assetPublicId, onImageLoad);
    if (image === null) return;
    const anchor = this.anchors.of(symbol.assetPublicId, image);
    const height = mapSymbolSizeOf(symbol.assetMeta);
    if (height <= 0 || anchor.height <= 0) return;
    const width = height * (anchor.width / anchor.height);
    const inset = (anchor.bottomInset / anchor.height) * height;
    const scale = symbol.scale / 100 || 1;
    const envelope = windowEnvelope(window);
    if (envelope.length < 2) return;

    context.save();
    context.translate(symbol.x, symbol.y);
    this.applyRotation(context, symbol, mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta));
    context.scale(scale, scale);
    context.beginPath();
    context.rect(-width / 2, -height + inset, width, height);
    // Дырка — всё, что выше нижней кромки окна: гребень перерисовывается только
    // под ней, а кроны над кромкой остаются целыми.
    context.moveTo(envelope[0][0], -height + inset);
    for (const [x, y] of envelope) context.lineTo(x, y);
    context.lineTo(envelope[envelope.length - 1][0], -height + inset);
    context.closePath();
    context.clip('evenodd');
    context.drawImage(image, -width / 2, -height + inset, width, height);
    context.restore();
  }

  /**
   * Рамка штампа в мире: размер, посадка на тень и зеркало.
   *
   * Общая для спрайта и подсветки: силуэт обязан лечь ровно на картинку,
   * иначе подсветка съезжает при повороте, зеркале и прозрачном поле.
   */
  private boxOf(symbol: MapSymbol, image: HTMLImageElement): MapSymbolBox {
    const size = this.sizeOf(symbol, image);
    const anchor = this.anchors.of(symbol.assetPublicId, image);
    const naturalWidth = anchor.width > 0 ? anchor.width : 1;
    const naturalHeight = anchor.height > 0 ? anchor.height : 1;

    return {
      width: size.width,
      height: size.height,
      bottomInset: (anchor.bottomInset / naturalHeight) * size.height,
      baseShift: (anchor.baseX / naturalWidth - 0.5) * size.width,
      mirror: mapSymbolMirrorOf(symbol.mirror, symbol.assetMeta),
    };
  }

  /** Поворот и зеркало вокруг основания штампа. */
  private applyRotation(context: CanvasRenderingContext2D, symbol: MapSymbol, mirror: MapSymbolBox['mirror']): void {
    if (symbol.rotation !== 0) context.rotate((symbol.rotation * Math.PI) / 180);
    context.scale(mirror === 'x' ? -1 : 1, mirror === 'y' ? -1 : 1);
  }

  /** Маска подсветки по адресу ассета; null — собрать не удалось. */
  private highlightOf(publicId: string | null, image: HTMLImageElement): MapSymbolHighlight | null {
    const key = publicId ?? image.src;
    const cached = this.highlights.get(key);
    if (cached !== undefined) return cached;

    const mask = this.buildHighlight(image);
    this.highlights.set(key, mask);
    if (this.highlights.size > HOVER_HIGHLIGHT.limit) {
      const oldest = this.highlights.keys().next();
      if (!oldest.done) this.highlights.delete(oldest.value);
    }

    return mask;
  }

  /**
   * Собирает маску: белый силуэт по альфе и голубое свечение его края.
   *
   * `source-in` оставляет только непрозрачные пиксели картинки, поэтому форма
   * повторяет спрайт без чтения пикселей — кросс-доменная картинка маску не
   * ломает. Тень того же силуэта даёт мягкий контур.
   */
  private buildHighlight(image: HTMLImageElement): MapSymbolHighlight | null {
    const width = image.naturalWidth;
    const height = image.naturalHeight;
    if (width <= 0 || height <= 0 || typeof document === 'undefined') return null;

    try {
      const ratio = Math.min(1, HOVER_HIGHLIGHT.maxSide / Math.max(width, height));
      const sourceWidth = Math.max(1, Math.round(width * ratio));
      const sourceHeight = Math.max(1, Math.round(height * ratio));
      const silhouette = document.createElement('canvas');
      silhouette.width = sourceWidth;
      silhouette.height = sourceHeight;
      const shape = silhouette.getContext('2d');
      if (shape === null) return null;
      shape.drawImage(image, 0, 0, sourceWidth, sourceHeight);
      shape.globalCompositeOperation = 'source-in';
      shape.fillStyle = HOVER_HIGHLIGHT.tint;
      shape.fillRect(0, 0, sourceWidth, sourceHeight);

      const pad = Math.max(2, Math.round(Math.min(sourceWidth, sourceHeight) * HOVER_HIGHLIGHT.pad));
      const canvas = document.createElement('canvas');
      canvas.width = sourceWidth + pad * 2;
      canvas.height = sourceHeight + pad * 2;
      const context = canvas.getContext('2d');
      if (context === null) return null;
      context.shadowColor = HOVER_HIGHLIGHT.glow;
      context.shadowBlur = pad * 1.6;
      context.drawImage(silhouette, pad, pad);

      return { canvas, pad, sourceWidth, sourceHeight };
    } catch {
      // Нет canvas или картинка недоступна: подсветки не будет, падения тоже.
      return null;
    }
  }
}
