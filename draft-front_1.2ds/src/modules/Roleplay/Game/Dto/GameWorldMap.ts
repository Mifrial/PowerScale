import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';

/** Видимость карты набора: всем игрокам или только ведущему. */
export type GameWorldMapVisibility = 'all' | 'gm';

/** Строка набора карт игры. */
export interface GameWorldMap {
  id: number;
  mapId: number;
  visibility: GameWorldMapVisibility;
  isCurrent: boolean;
  sortOrder: number;
  /** Папка набора или '' для корня. */
  folderCode: string;
  /** Краткая карта; null — авторская карта удалена. */
  map: MapSummary | null;
  isBroken: boolean;
}
