import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { IMapApi } from '@/modules/Roleplay/Map/Interface/IMapApi';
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
import { MapApiError } from '@/modules/Roleplay/Map/Service/MapApiError';

/**
 * HTTP-клиент карт: каталог, снимок, публикация, архив, маршрут и библиотека.
 */
export class MapApi implements IMapApi {
  constructor(private readonly engine: Engine) {}

  async findPage(query: MapFindPageQuery, signal?: AbortSignal): Promise<MapPage> {
    const payload: Record<string, unknown> = { limit: query.limit, offset: query.offset };
    if (query.q !== undefined) payload.q = query.q;
    if (query.ownerId !== undefined) payload.ownerId = query.ownerId;
    if (query.folderCode !== undefined) payload.folderCode = query.folderCode;
    if (query.isArchived !== undefined) payload.isArchived = query.isArchived;

    return this.requireData<MapPage>('map.findPage', payload, signal);
  }

  async get(id: number, signal?: AbortSignal): Promise<MapDetail> {
    return this.requireData<MapDetail>('map.get', { id }, signal);
  }

  async save(data: SaveMapData, signal?: AbortSignal): Promise<MapSaveResult> {
    const payload: Record<string, unknown> = { map: data.map };
    if (data.id !== undefined) payload.id = data.id;
    if (data.expectedVersion !== undefined) payload.expectedVersion = data.expectedVersion;
    if (data.force !== undefined) payload.force = data.force;
    if (data.folderCode !== undefined) payload.folderCode = data.folderCode;

    return this.requireData<MapSaveResult>('map.save', payload, signal);
  }

  async archive(id: number, signal?: AbortSignal): Promise<void> {
    await this.requireSuccess('map.archive', { id }, signal);
  }

  async route(data: RouteMapData, signal?: AbortSignal): Promise<MapRoute> {
    return this.requireData<MapRoute>('map.route', { ...data }, signal);
  }

  async getLibrary(query: MapLibraryQuery, signal?: AbortSignal): Promise<MapLibraryView> {
    const payload: Record<string, unknown> = {};
    if (query.ownerId !== undefined) payload.ownerId = query.ownerId;
    if (query.q !== undefined) payload.q = query.q;
    if (query.isArchived !== undefined) payload.isArchived = query.isArchived;

    return this.requireData<MapLibraryView>('map.getLibrary', payload, signal);
  }

  async saveLibrary(data: SaveMapLibraryData, signal?: AbortSignal): Promise<MapLibrary> {
    return this.requireData<MapLibrary>(
      'map.saveLibrary',
      { name: data.name, description: data.description, visibility: data.visibility },
      signal,
    );
  }

  async findLibraries(query: MapLibrariesQuery, signal?: AbortSignal): Promise<MapLibraryPage> {
    const payload: Record<string, unknown> = { limit: query.limit, offset: query.offset };
    if (query.q !== undefined) payload.q = query.q;

    return this.requireData<MapLibraryPage>('map.findLibraries', payload, signal);
  }

  async saveFolders(folders: MapFolder[], signal?: AbortSignal): Promise<void> {
    await this.requireSuccess('map.saveFolders', { folders }, signal);
  }

  async moveToFolder(id: number, folderCode: string, signal?: AbortSignal): Promise<void> {
    await this.requireSuccess('map.moveToFolder', { id, folderCode }, signal);
  }

  private async requireData<T>(action: string, payload: unknown, signal?: AbortSignal): Promise<T> {
    const response = await this.engine.runAction<T>(action, payload, signal);
    if (response.error) {
      throw MapApiError.fromActionError(response.error);
    }

    if (response.data === null || response.data === undefined) {
      throw new MapApiError('MAP_EMPTY_RESPONSE', 'Сервер не вернул данные карты');
    }

    return response.data;
  }

  private async requireSuccess(action: string, payload: unknown, signal?: AbortSignal): Promise<void> {
    const response = await this.engine.runAction(action, payload, signal);
    if (response.error) {
      throw MapApiError.fromActionError(response.error);
    }
  }
}
