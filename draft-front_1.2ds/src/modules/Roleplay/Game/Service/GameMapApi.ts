import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { GameWorldMapDetail } from '@/modules/Roleplay/Game/Dto/GameWorldMapDetail';
import type { GameWorldMapList } from '@/modules/Roleplay/Game/Dto/GameWorldMapList';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import type { IGameMapApi, UpdateGameWorldMapData } from '@/modules/Roleplay/Game/Interface/IGameMapApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

/** HTTP-клиент набора карт игры. */
export class GameMapApi implements IGameMapApi {
  constructor(private readonly engine: Engine) {}

  async list(gameId: number, signal?: AbortSignal): Promise<GameWorldMapList> {
    return this.requireData<GameWorldMapList>('game.worldMapList', { gameId }, signal);
  }

  async get(
    gameId: number,
    worldMapId: number,
    variantId?: number,
    signal?: AbortSignal,
  ): Promise<GameWorldMapDetail> {
    const payload: Record<string, unknown> = { gameId, worldMapId };
    if (variantId !== undefined) payload.variantId = variantId;

    return this.requireData<GameWorldMapDetail>('game.worldMapGet', payload, signal);
  }

  async add(gameId: number, mapId: number, signal?: AbortSignal): Promise<GameWorldMapList> {
    return this.requireData<GameWorldMapList>('game.worldMapAdd', { gameId, mapId }, signal);
  }

  async remove(gameId: number, worldMapId: number, signal?: AbortSignal): Promise<GameWorldMapList> {
    return this.requireData<GameWorldMapList>('game.worldMapRemove', { gameId, worldMapId }, signal);
  }

  async update(
    gameId: number,
    worldMapId: number,
    data: UpdateGameWorldMapData,
    signal?: AbortSignal,
  ): Promise<GameWorldMapList> {
    const payload: Record<string, unknown> = { gameId, worldMapId };
    if (data.visibility !== undefined) payload.visibility = data.visibility;
    if (data.isCurrent !== undefined) payload.isCurrent = data.isCurrent;

    return this.requireData<GameWorldMapList>('game.worldMapUpdate', payload, signal);
  }

  async getFolders(gameId: number, signal?: AbortSignal): Promise<GameFolder[]> {
    const data = await this.requireData<{ folders: GameFolder[] }>('game.getMapFolders', { gameId }, signal);

    return data.folders;
  }

  async saveFolders(gameId: number, folders: GameFolder[], signal?: AbortSignal): Promise<void> {
    await this.requireData<Record<string, never>>('game.saveMapFolders', { gameId, folders }, signal);
  }

  async moveToFolder(
    gameId: number,
    worldMapId: number,
    folderCode: string,
    signal?: AbortSignal,
  ): Promise<void> {
    await this.requireData<Record<string, unknown>>(
      'game.moveMapToFolder',
      { gameId, worldMapId, folderCode },
      signal,
    );
  }

  private async requireData<T>(action: string, payload: unknown, signal?: AbortSignal): Promise<T> {
    const response = await this.engine.runAction<T>(action, payload, signal);
    if (response.error) {
      throw GameApiError.fromActionError(response.error);
    }

    if (response.data === null || response.data === undefined) {
      throw new GameApiError('GAME_EMPTY_RESPONSE', 'Сервер не вернул набор карт игры');
    }

    return response.data;
  }
}
