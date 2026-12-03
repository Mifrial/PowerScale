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

/** Подписи зеркала для панели. */
export const MAP_SYMBOL_MIRROR_OPTIONS: { value: MapSymbolMirror; title: string }[] = [
  { value: 'none', title: 'Нет' },
  { value: 'x', title: '⇆' },
  { value: 'y', title: '⇅' },
];

/** Быстрые углы поворота, градусы. */
export const MAP_SYMBOL_ROTATION_STEPS = [0, 90, 180, 270] as const;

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

/** Виды, у которых тень по умолчанию рисует движок. */
const ENGINE_SHADOW_KINDS = new Set(['tree', 'rock', 'mountain']);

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

/** Рисовать ли контактную тень: у поселений она уже запечена в спрайт. */
export function mapSymbolHasShadow(meta: MapSymbolMeta): boolean {
  if (typeof meta.shadow === 'boolean') return meta.shadow;

  return typeof meta.kind === 'string' && ENGINE_SHADOW_KINDS.has(meta.kind);
}
