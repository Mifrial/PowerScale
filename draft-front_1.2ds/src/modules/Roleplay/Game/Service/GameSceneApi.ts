import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { CopyGameSceneData } from '@/modules/Roleplay/Game/Dto/Scene/CopyGameSceneData';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneFolder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolder';
import type { GameSceneFolderListResult } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolderListResult';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameScenePieces } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePieces';
import type { GameSceneRoster } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRoster';
import type { GameSceneState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneState';
import type { GameSceneFogState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFogState';
import type { SetGameSceneFogOptionsData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameSceneFogOptionsData';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { MoveGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/MoveGameScenePieceData';
import type { MoveGameSceneToFolderData } from '@/modules/Roleplay/Game/Dto/Scene/MoveGameSceneToFolderData';
import type { RemoveGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/RemoveGameScenePieceData';
import type { SaveGameSceneData } from '@/modules/Roleplay/Game/Dto/Scene/SaveGameSceneData';
import type { SetGameSceneGridOptionsData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameSceneGridOptionsData';
import type { SetGameScenePhaseData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameScenePhaseData';
import type { SetGameScenePolicyData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameScenePolicyData';
import type { SetGameScenePieceVisibilityData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameScenePieceVisibilityData';
import type { SetGameSceneRosterData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameSceneRosterData';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { IGameSceneApi } from '@/modules/Roleplay/Game/Interface/IGameSceneApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

/** HTTP-клиент игровой сцены. */
export class GameSceneApi implements IGameSceneApi {
  constructor(private readonly engine: Engine) {}

  async listScenes(gameId: number, signal?: AbortSignal): Promise<{ gameId: number; scenes: GameSceneSummary[] }> {
    return this.requireData<{ gameId: number; scenes: GameSceneSummary[] }>('game.sceneList', { gameId }, signal);
  }

  async getSceneFolders(gameId: number, signal?: AbortSignal): Promise<GameSceneFolderListResult> {
    return this.requireData<GameSceneFolderListResult>('game.getSceneFolders', { gameId }, signal);
  }

  async saveSceneFolders(gameId: number, folders: GameSceneFolder[], signal?: AbortSignal): Promise<void> {
    await this.requireData<unknown>('game.saveSceneFolders', { gameId, folders }, signal);
  }

  async moveSceneToFolder(
    gameId: number,
    data: MoveGameSceneToFolderData,
    signal?: AbortSignal,
  ): Promise<{ sceneId: number; folderCode: string }> {
    return this.requireData<{ sceneId: number; folderCode: string }>(
      'game.moveSceneToFolder',
      { gameId, sceneId: data.sceneId, folderCode: data.folderCode },
      signal,
    );
  }

  async getGeometry(sceneId: number, signal?: AbortSignal): Promise<GameSceneGeometry> {
    return this.requireData<GameSceneGeometry>('game.sceneGetGeometry', { sceneId }, signal);
  }

  async getState(sceneId: number, signal?: AbortSignal): Promise<GameSceneState> {
    return this.requireData<GameSceneState>('game.sceneGetState', { sceneId }, signal);
  }

  async getFog(
    sceneId: number,
    observerPieceId?: number | null,
    signal?: AbortSignal,
  ): Promise<GameSceneFogState> {
    const payload: Record<string, unknown> = { sceneId };
    if (observerPieceId !== undefined && observerPieceId !== null) {
      payload.observerPieceId = observerPieceId;
    }

    return this.requireData<GameSceneFogState>('game.sceneGetFog', payload, signal);
  }

  async setFogOptions(
    data: SetGameSceneFogOptionsData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; fogEnabled: boolean; fogUnknownZone: boolean }> {
    return this.requireData<{ stateVersion: number; fogEnabled: boolean; fogUnknownZone: boolean }>(
      'game.sceneSetFogOptions',
      {
        sceneId: data.sceneId,
        expectedStateVersion: data.expectedStateVersion,
        fogEnabled: data.fogEnabled,
        fogUnknownZone: data.fogUnknownZone,
      },
      signal,
    );
  }

  async resetFog(
    sceneId: number,
    signal?: AbortSignal,
  ): Promise<{ sceneId: number; fogEnabled: boolean; fogUnknownZone: boolean }> {
    return this.requireData<{ sceneId: number; fogEnabled: boolean; fogUnknownZone: boolean }>(
      'game.sceneResetFog',
      { sceneId },
      signal,
    );
  }

  async getPieces(sceneId: number, ids?: number[], signal?: AbortSignal): Promise<GameScenePieces> {
    const payload: Record<string, unknown> = { sceneId };
    if (ids !== undefined) payload.ids = ids;

    return this.requireData<GameScenePieces>('game.sceneGetPieces', payload, signal);
  }

  async getRoster(sceneId: number, signal?: AbortSignal): Promise<GameSceneRoster> {
    return this.requireData<GameSceneRoster>('game.sceneGetRoster', { sceneId }, signal);
  }

  async copy(data: CopyGameSceneData, signal?: AbortSignal): Promise<GameSceneGeometry> {
    const payload: Record<string, unknown> = { gameId: data.gameId, locationId: data.locationId };
    if (data.name !== undefined) payload.name = data.name;

    return this.requireData<GameSceneGeometry>('game.sceneCopy', payload, signal);
  }

  async save(data: SaveGameSceneData, signal?: AbortSignal): Promise<{ geometryVersion: number }> {
    return this.requireData<{ geometryVersion: number }>(
      'game.sceneSave',
      {
        sceneId: data.sceneId,
        expectedGeometryVersion: data.expectedGeometryVersion,
        scene: data.scene,
      },
      signal,
    );
  }

  async setPhase(
    data: SetGameScenePhaseData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; status: GameScenePhase }> {
    return this.requireData<{ stateVersion: number; status: GameScenePhase }>(
      'game.sceneSetPhase',
      {
        sceneId: data.sceneId,
        expectedStateVersion: data.expectedStateVersion,
        phase: data.phase,
      },
      signal,
    );
  }

  async setGridOptions(
    data: SetGameSceneGridOptionsData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; showGrid: boolean; snapToGrid: boolean }> {
    return this.requireData<{ stateVersion: number; showGrid: boolean; snapToGrid: boolean }>(
      'game.sceneSetGridOptions',
      {
        sceneId: data.sceneId,
        expectedStateVersion: data.expectedStateVersion,
        showGrid: data.showGrid,
        snapToGrid: data.snapToGrid,
      },
      signal,
    );
  }

  async setPolicy(
    data: SetGameScenePolicyData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; battlegroundPolicy: string }> {
    return this.requireData<{ stateVersion: number; battlegroundPolicy: string }>(
      'game.sceneSetPolicy',
      {
        sceneId: data.sceneId,
        expectedStateVersion: data.expectedStateVersion,
        policy: data.policy,
      },
      signal,
    );
  }

  async setCurrent(sceneId: number, signal?: AbortSignal): Promise<{ sceneId: number; isCurrent: boolean }> {
    return this.requireData<{ sceneId: number; isCurrent: boolean }>('game.sceneSetCurrent', { sceneId }, signal);
  }

  async setRoster(
    data: SetGameSceneRosterData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; roster: GamePiece[] }> {
    return this.requireData<{ stateVersion: number; roster: GamePiece[] }>(
      'game.sceneSetRoster',
      {
        sceneId: data.sceneId,
        expectedStateVersion: data.expectedStateVersion,
        roster: data.roster,
      },
      signal,
    );
  }

  async addPiece(
    data: AddGameScenePieceData,
    signal?: AbortSignal,
  ): Promise<{ piece: GamePiece; stateVersion: number }> {
    const payload: Record<string, unknown> = {
      sceneId: data.sceneId,
      expectedStateVersion: data.expectedStateVersion,
      pieceKind: data.pieceKind,
    };
    if (data.npcId !== undefined) payload.npcId = data.npcId;
    if (data.label !== undefined) payload.label = data.label;

    return this.requireData<{ piece: GamePiece; stateVersion: number }>('game.sceneAddPiece', payload, signal);
  }

  async movePiece(data: MoveGameScenePieceData, signal?: AbortSignal): Promise<{ piece: GamePiece }> {
    // Холст отдаёт точку в масштабе экрана с дробной частью, а `sceneMovePiece`
    // принимает целые координаты сцены: округляем один раз на границе API.
    const payload: Record<string, unknown> = {
      pieceId: data.pieceId,
      expectedPieceVersion: data.expectedPieceVersion,
      boardId: data.boardId,
      x: Math.round(data.x),
      y: Math.round(data.y),
    };
    if (data.facing !== undefined) payload.facing = Math.round(data.facing);
    if (data.surfaceLevel !== undefined) payload.surfaceLevel = Math.round(data.surfaceLevel);
    if (data.override === true) payload.override = true;
    if (data.comment !== undefined) payload.comment = data.comment;

    return this.requireData<{ piece: GamePiece }>('game.sceneMovePiece', payload, signal);
  }

  async setPieceVisibility(data: SetGameScenePieceVisibilityData, signal?: AbortSignal): Promise<{ piece: GamePiece }> {
    return this.requireData<{ piece: GamePiece }>(
      'game.sceneSetPieceVisibility',
      {
        pieceId: data.pieceId,
        expectedPieceVersion: data.expectedPieceVersion,
        isHidden: data.isHidden,
      },
      signal,
    );
  }

  async removePiece(data: RemoveGameScenePieceData, signal?: AbortSignal): Promise<{ stateVersion: number }> {
    return this.requireData<{ stateVersion: number }>(
      'game.sceneRemovePiece',
      { pieceId: data.pieceId, expectedStateVersion: data.expectedStateVersion },
      signal,
    );
  }

  private async requireData<T>(action: string, payload: unknown, signal?: AbortSignal): Promise<T> {
    const response = await this.engine.runAction<T>(action, payload, signal);
    if (response.error) {
      throw GameApiError.fromActionError(response.error);
    }

    if (response.data === null || response.data === undefined) {
      throw new GameApiError('GAME_EMPTY_RESPONSE', 'Сервер не вернул данные сцены');
    }

    return response.data;
  }
}
