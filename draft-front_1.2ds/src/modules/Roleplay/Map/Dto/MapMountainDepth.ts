import type { MapGroundLine } from '@/modules/Roleplay/Map/Dto/MapGroundLine';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';

/**
 * Гора для общего порядка по глубине.
 *
 * Подножие задаёт, где дерево стоит перед скалой, альфа спрайта — где оно
 * стоит на склоне, а окно ущелья — где его крона должна остаться видимой
 * между телом горы и передним гребнем.
 */
export interface MapMountainDepth {
  /** Штамп-гора: по нему проверяется непрозрачность спрайта. */
  symbol: MapSymbol;
  /** Y основания штампа. */
  anchorY: number;
  /** Нижний контур спрайта. */
  ground: MapGroundLine;
  /** Окно ущелья в мировых координатах; null — окна нет. */
  window: MapPoint[] | null;
}
