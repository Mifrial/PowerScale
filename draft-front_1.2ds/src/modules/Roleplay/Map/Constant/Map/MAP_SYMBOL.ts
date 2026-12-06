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
 * Передний гребень горы: доля высоты спрайта над подножием.
 *
 * У горы под ущельем бывает нарисован передний склон. Его надо перерисовать
 * после деревьев, стоящих в ущелье, иначе ствол дерева ложится поверх гребня.
 */
export const MAP_SYMBOL_FRONT_DEPTH = 0.15;

/** Полосы глубины: тело горы, дерево в ущелье, передний гребень, дерево перед горой. */
export const MAP_SYMBOL_DEPTH_BANDS = {
  middle: 0.01,
  skirt: 0.02,
  front: 0.03,
} as const;

/** Доля высоты переднего гребня: `meta.frontDepth` важнее значения по умолчанию. */
export function mapSymbolFrontDepth(meta: MapSymbolMeta): number {
  const value = Number(meta.frontDepth);

  return Number.isFinite(value) && value > 0 && value < 1 ? value : MAP_SYMBOL_FRONT_DEPTH;
}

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
