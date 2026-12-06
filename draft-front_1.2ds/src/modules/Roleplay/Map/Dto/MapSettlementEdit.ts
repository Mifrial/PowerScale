import type { MapNodeEdit } from '@/modules/Roleplay/Map/Dto/MapNodeEdit';
import type { MapSettlementSymbolEdit } from '@/modules/Roleplay/Map/Dto/MapSettlementSymbolEdit';

/** Одна правка поселения: место и его спрайт. */
export interface MapSettlementEdit {
  node: MapNodeEdit;
  symbol: MapSettlementSymbolEdit;
}
