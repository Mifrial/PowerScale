import type { GameWorldMapDetail } from '@/modules/Roleplay/Game/Dto/GameWorldMapDetail';
import type { GameWorldMapList } from '@/modules/Roleplay/Game/Dto/GameWorldMapList';
import type { GameWorldMapVisibility } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';

/** Правка строки набора карт. */
export interface UpdateGameWorldMapData {
  visibility?: GameWorldMapVisibility;
  isCurrent?: boolean;
}

/** Контракт транспорта набора карт игры `game.worldMap*`. */
export interface IGameMapApi {
  list(gameId: number, signal?: AbortSignal): Promise<GameWorldMapList>;
  get(gameId: number, worldMapId: number, variantId?: number, signal?: AbortSignal): Promise<GameWorldMapDetail>;
  add(gameId: number, mapId: number, signal?: AbortSignal): Promise<GameWorldMapList>;
  remove(gameId: number, worldMapId: number, signal?: AbortSignal): Promise<GameWorldMapList>;
  update(
    gameId: number,
    worldMapId: number,
    data: UpdateGameWorldMapData,
    signal?: AbortSignal,
  ): Promise<GameWorldMapList>;
  getFolders(gameId: number, signal?: AbortSignal): Promise<GameFolder[]>;
  saveFolders(gameId: number, folders: GameFolder[], signal?: AbortSignal): Promise<void>;
  moveToFolder(gameId: number, worldMapId: number, folderCode: string, signal?: AbortSignal): Promise<void>;
}
