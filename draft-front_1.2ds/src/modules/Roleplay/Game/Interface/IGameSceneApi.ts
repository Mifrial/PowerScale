import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { CopyGameSceneData } from '@/modules/Roleplay/Game/Dto/Scene/CopyGameSceneData';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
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
import type { GameSceneFolder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolder';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Контракт транспорта игровой сцены `game.scene*`. */
export interface IGameSceneApi {
  listScenes(gameId: number, signal?: AbortSignal): Promise<{ gameId: number; scenes: GameSceneSummary[] }>;
  getSceneFolders(gameId: number, signal?: AbortSignal): Promise<GameSceneFolderListResult>;
  saveSceneFolders(gameId: number, folders: GameSceneFolder[], signal?: AbortSignal): Promise<void>;
  moveSceneToFolder(
    gameId: number,
    data: MoveGameSceneToFolderData,
    signal?: AbortSignal,
  ): Promise<{ sceneId: number; folderCode: string }>;
  getGeometry(sceneId: number, signal?: AbortSignal): Promise<GameSceneGeometry>;
  getState(sceneId: number, signal?: AbortSignal): Promise<GameSceneState>;
  getFog(sceneId: number, observerPieceId?: number | null, signal?: AbortSignal): Promise<GameSceneFogState>;
  setFogOptions(
    data: SetGameSceneFogOptionsData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; fogEnabled: boolean; fogUnknownZone: boolean }>;
  resetFog(
    sceneId: number,
    signal?: AbortSignal,
  ): Promise<{ sceneId: number; fogEnabled: boolean; fogUnknownZone: boolean }>;
  getPieces(sceneId: number, ids?: number[], signal?: AbortSignal): Promise<GameScenePieces>;
  getRoster(sceneId: number, signal?: AbortSignal): Promise<GameSceneRoster>;
  copy(data: CopyGameSceneData, signal?: AbortSignal): Promise<GameSceneGeometry>;
  save(data: SaveGameSceneData, signal?: AbortSignal): Promise<{ geometryVersion: number }>;
  setPhase(
    data: SetGameScenePhaseData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; status: GameScenePhase }>;
  setGridOptions(
    data: SetGameSceneGridOptionsData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; showGrid: boolean; snapToGrid: boolean }>;
  setPolicy(
    data: SetGameScenePolicyData,
    signal?: AbortSignal,
  ): Promise<{ stateVersion: number; battlegroundPolicy: string }>;
  setCurrent(sceneId: number, signal?: AbortSignal): Promise<{ sceneId: number; isCurrent: boolean }>;
  setRoster(data: SetGameSceneRosterData, signal?: AbortSignal): Promise<{ stateVersion: number; roster: GamePiece[] }>;
  addPiece(data: AddGameScenePieceData, signal?: AbortSignal): Promise<{ piece: GamePiece; stateVersion: number }>;
  movePiece(data: MoveGameScenePieceData, signal?: AbortSignal): Promise<{ piece: GamePiece }>;
  setPieceVisibility(data: SetGameScenePieceVisibilityData, signal?: AbortSignal): Promise<{ piece: GamePiece }>;
  removePiece(data: RemoveGameScenePieceData, signal?: AbortSignal): Promise<{ stateVersion: number }>;
}
