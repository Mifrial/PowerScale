import type { MapGroundLine } from '@/modules/Roleplay/Map/Dto/MapGroundLine';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';

/**
 * Гора для общего порядка по глубине.
 *
 * Подножие задаёт, где дерево стоит перед скалой, а альфа спрайта — где оно
 * стоит на её склоне и потому должно уйти за скалу.
 */
export interface MapMountainDepth {
  /** Штамп-гора: по нему проверяется непрозрачность спрайта. */
  symbol: MapSymbol;
  /** Y основания штампа. */
  anchorY: number;
  /** Нижний контур спрайта. */
  ground: MapGroundLine;
}
