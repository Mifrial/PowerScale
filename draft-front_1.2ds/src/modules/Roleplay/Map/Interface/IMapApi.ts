import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapFindPageQuery } from '@/modules/Roleplay/Map/Dto/MapFindPageQuery';
import type { MapFolder } from '@/modules/Roleplay/Map/Dto/MapFolder';
import type { MapLibrariesQuery } from '@/modules/Roleplay/Map/Dto/MapLibrariesQuery';
import type { MapLibrary } from '@/modules/Roleplay/Map/Dto/MapLibrary';
import type { MapLibraryPage } from '@/modules/Roleplay/Map/Dto/MapLibraryPage';
import type { MapLibraryQuery } from '@/modules/Roleplay/Map/Dto/MapLibraryQuery';
import type { MapLibraryView } from '@/modules/Roleplay/Map/Dto/MapLibraryView';
import type { MapPage } from '@/modules/Roleplay/Map/Dto/MapPage';
import type { MapRoute } from '@/modules/Roleplay/Map/Dto/MapRoute';
import type { MapSaveResult } from '@/modules/Roleplay/Map/Dto/MapSaveResult';
import type { SaveMapData } from '@/modules/Roleplay/Map/Dto/SaveMapData';
import type { SaveMapLibraryData } from '@/modules/Roleplay/Map/Dto/SaveMapLibraryData';
import type { RouteMapData } from '@/modules/Roleplay/Map/Dto/RouteMapData';

/**
 * Контракт транспорта карт `map.*`.
 *
 * Запись — только публикацией полного снимка; промежуточных мутаций нет.
 */
export interface IMapApi {
  findPage(query: MapFindPageQuery, signal?: AbortSignal): Promise<MapPage>;
  get(id: number, signal?: AbortSignal): Promise<MapDetail>;
  save(data: SaveMapData, signal?: AbortSignal): Promise<MapSaveResult>;
  archive(id: number, signal?: AbortSignal): Promise<void>;
  route(data: RouteMapData, signal?: AbortSignal): Promise<MapRoute>;
  getLibrary(query: MapLibraryQuery, signal?: AbortSignal): Promise<MapLibraryView>;
  saveLibrary(data: SaveMapLibraryData, signal?: AbortSignal): Promise<MapLibrary>;
  findLibraries(query: MapLibrariesQuery, signal?: AbortSignal): Promise<MapLibraryPage>;
  saveFolders(folders: MapFolder[], signal?: AbortSignal): Promise<void>;
  moveToFolder(id: number, folderCode: string, signal?: AbortSignal): Promise<void>;
}
