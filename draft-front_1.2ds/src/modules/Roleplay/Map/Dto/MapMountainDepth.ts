import type { MapGroundLine } from '@/modules/Roleplay/Map/Dto/MapGroundLine';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';

/**
 * Гора для общего порядка по глубине.
 *
 * Подножие задаёт, где дерево стоит перед скалой, альфа спрайта — где оно
 * стоит на склоне, основание — зону у подошвы, где деревьев нет вовсе, а
 * передний план — зону, где деревья рисуются поверх скалы.
 */
export interface MapMountainDepth {
  /** Штамп-гора: по нему проверяется непрозрачность спрайта. */
  symbol: MapSymbol;
  /** Y основания штампа. */
  anchorY: number;
  /** Нижний контур спрайта. */
  ground: MapGroundLine;
  /** Зона без деревьев в мировых координатах; null — зона не задана. */
  base: MapPoint[] | null;
  /** Передний план в мировых координатах; null — зона не задана. */
  front: MapPoint[] | null;
}
