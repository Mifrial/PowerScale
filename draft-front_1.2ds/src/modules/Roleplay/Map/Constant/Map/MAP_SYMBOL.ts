import type { MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';

/** Мировая высота штампа, если ассет не задал свою, px. */
export const MAP_SYMBOL_DEFAULT_SIZE = 120;

/** Пределы масштаба штампа, %. */
export const MAP_SYMBOL_SCALE = { min: 10, max: 800 } as const;

/** Тень под штампом. */
export const MAP_SYMBOL_SHADOW = {
  /** Радиус по X в долях ширины. */
  radiusX: 0.34,
  /** Радиус по Y в долях ширины. */
  radiusY: 0.09,
  /** Смещение вниз, px мира. */
  offsetY: 2,
  /** Плотность. */
  alpha: 0.18,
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
