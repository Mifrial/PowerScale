import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';

/** Правка внешнего вида поселения-штампа. */
export interface MapSettlementSymbolEdit {
  /** Ассет из библиотеки. */
  assetId: number;
  /** Высота спрайта в мире, px. */
  height: number;
  /** Поворот, градусы. */
  rotation: number;
  /** Зеркало. */
  mirror: MapSymbolMirror;
  /** Сбросить старый непроходимый контур. */
  clearFootprint: boolean;
}
