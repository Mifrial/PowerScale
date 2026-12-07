import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';

/** Строка набора и полный снимок карты для просмотра в игре. */
export interface GameWorldMapDetail {
  row: GameWorldMap;
  map: MapDetail;
}
