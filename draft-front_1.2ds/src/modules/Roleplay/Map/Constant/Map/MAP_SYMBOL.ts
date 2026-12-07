import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';

/** Мировая высота штампа, если ассет не задал свою, px. */
export const MAP_SYMBOL_DEFAULT_SIZE = 120;

/** Пределы масштаба штампа, %. */
export const MAP_SYMBOL_SCALE = { min: 10, max: 800 } as const;

/** Коллекция библиотеки, из которой берутся штампы. */
export const MAP_SYMBOL_COLLECTION = {
  module: 'Roleplay/Map',
  code: 'symbols',
  title: 'Символы карт',
} as const;

/** Кисть штампов: шаг между отпечатками в долях высоты спрайта. */
export const MAP_SYMBOL_BRUSH = {
  spacing: 60,
  spacingMin: 15,
  spacingMax: 200,
} as const;

/**
 * Кисти-наборы: каждый клик ставит случайный вариант выбранной группы.
 *
 * Группа шире вида: одиночные горы и горные массивы — один вид, но кистью они
 * смешиваться не должны, поэтому ассет может задать `meta.brush` с названием
 * своей группы.
 */
export const MAP_SYMBOL_BRUSH_GROUPS: { group: string; title: string }[] = [
  { group: 'tree', title: 'Деревья' },
  { group: 'rock', title: 'Камни' },
  { group: 'mountain', title: 'Горы' },
  { group: 'mountain-range', title: 'Горные массивы' },
];

/** Подписи зеркала для панели. */
export const MAP_SYMBOL_MIRROR_OPTIONS: { value: MapSymbolMirror; title: string }[] = [
  { value: 'none', title: 'Нет' },
  { value: 'x', title: '⇆' },
  { value: 'y', title: '⇅' },
];

/** Быстрые углы поворота, градусы. */
export const MAP_SYMBOL_ROTATION_STEPS = [0, 90, 180, 270] as const;

/**
 * Сдвиг глубины относительно основания горы.
 *
 * Дерево перед горой рисуется чуть ниже её основания, дерево за горой — чуть
 * выше: так порядок не зависит от дробных пикселей и совпадений Y.
 */
export const MAP_SYMBOL_DEPTH_BANDS = {
  /** Дерево за горой, на её склоне. */
  behind: 0.01,
  /** Дерево перед горой. */
  front: 0.01,
  /** Дерево в переднем плане горы: рисуется поверх скалы. */
  over: 0.02,
} as const;

/** Альфа, начиная с которой пиксель горы считается плотным. */
export const MAP_SYMBOL_SOLID_ALPHA = 16;

/** Цвета контуров штампа: основание, передний план горы, земля и тень. */
export const MAP_SYMBOL_ZONE_COLORS = {
  base: { stroke: '#ff9800', fill: 'rgba(255, 152, 0, 0.12)' },
  front: { stroke: '#42a5f5', fill: 'rgba(66, 165, 245, 0.12)' },
  trampled: { stroke: '#00e5ff', fill: 'rgba(0, 229, 255, 0.14)' },
  shadow: { stroke: '#ff4081', fill: 'rgba(255, 64, 129, 0.14)' },
} as const;

/** Тень под штампом. */
export const MAP_SYMBOL_SHADOW = {
  /** Радиус по X в долях ширины. */
  radiusX: 0.34,
  /** Радиус по Y в долях ширины. */
  radiusY: 0.1,
  /**
   * Смещение вправо в долях ширины: свет сверху-слева, тень ложится
   * вправо-вниз.
   *
   * Используется засевом; у штампов тень остаётся по центру основания.
   */
  offsetX: 0.02,
  /**
   * Смещение вниз, px мира.
   *
   * Большой сдвиг отрывал тень у узких спрайтов — у кипариса радиус по Y
   * меньше пикселя, и между стволом и тенью появлялся просвет.
   */
  offsetY: 0.5,
  /**
   * Плотность у открытого края.
   *
   * В чаще отдельной тени нет: глубину дают заливка области и плотность крон.
   */
  alpha: 0.26,
  /**
   * Тень по нарисованному контуру.
   *
   * Форма задана рукой: силуэт города для тени не годится, потому что башни
   * выше стен. Край мягкий, но плотная часть повторяет контур.
   */
  patch: {
    /** Цвет тени: тёплый тёмный, ложится и на грунт, и на траву. */
    color: '#241a12',
    /** Плотность плотной части, 0–1. */
    alpha: 0.26,
    /** Ширина мягкого края наружу, px локальных координат. */
    fade: 7,
    /** Слоёв мягкого края: больше — плавнее. */
    steps: 5,
    /** Предел разрешения кэша: тень мягкая, лишние пиксели не нужны. */
    maxPixelRatio: 3,
    /** Сколько готовых патчей держать в памяти. */
    cacheLimit: 12,
  },
} as const;

/**
 * Виды, у которых тень по умолчанию рисует движок.
 *
 * Горам эллипс не нужен: у них запечённое подножие и собственная опора, а
 * контактная тень читается как случайное пятно под скалой.
 */
const ENGINE_SHADOW_KINDS = new Set(['tree', 'rock']);

/** Мировая высота штампа при масштабе 100 %. */
export function mapSymbolSizeOf(meta: MapSymbolMeta): number {
  const size = Number(meta.size);

  return Number.isFinite(size) && size > 0 ? size : MAP_SYMBOL_DEFAULT_SIZE;
}

/** Эффективное зеркало: значение штампа важнее зашитого в ассет. */
export function mapSymbolMirrorOf(mirror: MapSymbolMirror, meta: MapSymbolMeta): MapSymbolMirror {
  if (mirror !== 'none') return mirror;
  const assetMirror = meta.mirror;

  return assetMirror === 'x' || assetMirror === 'y' ? assetMirror : 'none';
}

/** Группа кисти: `meta.brush` важнее вида, если задана. */
export function mapSymbolBrushOf(meta: MapSymbolMeta): string {
  const brush = meta.brush;

  return typeof brush === 'string' && brush !== '' ? brush : String(meta.kind ?? '');
}

/** Рисовать ли контактную тень: у поселений она уже запечена в спрайт. */
export function mapSymbolHasShadow(meta: MapSymbolMeta): boolean {
  if (typeof meta.shadow === 'boolean') return meta.shadow;

  return typeof meta.kind === 'string' && ENGINE_SHADOW_KINDS.has(meta.kind);
}
