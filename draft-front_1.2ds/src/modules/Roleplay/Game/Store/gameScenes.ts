import { defineStore } from 'pinia';
import { ref } from 'vue';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { CopyGameSceneData } from '@/modules/Roleplay/Game/Dto/Scene/CopyGameSceneData';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameMovementResolution } from '@/modules/Roleplay/Game/Dto/GameMovementResolution';
import type { GameSceneChange } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChange';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameSceneFogState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFogState';
import type { SetGameSceneFogOptionsData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameSceneFogOptionsData';
import type { GameSceneState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneState';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { MoveGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/MoveGameScenePieceData';
import type { RemoveGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/RemoveGameScenePieceData';
import type { SaveGameSceneData } from '@/modules/Roleplay/Game/Dto/Scene/SaveGameSceneData';
import type { SetGameSceneGridOptionsData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameSceneGridOptionsData';
import type { SetGameScenePhaseData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameScenePhaseData';
import type { SetGameScenePolicyData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameScenePolicyData';
import type { SetGameScenePieceVisibilityData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameScenePieceVisibilityData';
import type { SetGameSceneRosterData } from '@/modules/Roleplay/Game/Dto/Scene/SetGameSceneRosterData';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import { getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { GameSceneGridSnapService } from '@/modules/Roleplay/Game/Service/GameSceneGridSnapService';

const gridSnap = new GameSceneGridSnapService();

/** Текущая игровая сцена: геометрия, фаза, фигуры и состав. */
export const useGameScenesStore = defineStore('gameScenes', () => {
  const sceneId = ref<number | null>(null);
  const geometry = ref<GameSceneGeometry | null>(null);
  const state = ref<GameSceneState | null>(null);
  const pieces = ref<Record<number, GamePiece>>({});
  const roster = ref<GamePiece[]>([]);
  const fog = ref<GameSceneFogState | null>(null);
  const fogObserverPieceId = ref<number | null>(null);
  const scenes = ref<GameSceneSummary[]>([]);
  const loading = ref(false);
  const error = ref<string | null>(null);

  /**
   * Загружает сцену и туман под выбранным наблюдателем ведущего.
   *
   * @param id Id сцены.
   * @param observerPieceId Фигура-наблюдатель ведущего или null — НПС по умолчанию.
   * @param signal Отмена запроса.
   */
  async function load(id: number, observerPieceId: number | null = null, signal?: AbortSignal): Promise<void> {
    loading.value = true;
    error.value = null;
    fogObserverPieceId.value = observerPieceId;
    try {
      const [loadedState, loadedGeometry] = await Promise.all([
        getGameSceneApi().getState(id, signal),
        getGameSceneApi().getGeometry(id, signal),
      ]);
      sceneId.value = id;
      state.value = loadedState;
      geometry.value = loadedGeometry;
      const [loadedPieces, loadedRoster, loadedFog] = await Promise.all([
        getGameSceneApi().getPieces(id, undefined, signal),
        getGameSceneApi().getRoster(id, signal),
        getGameSceneApi().getFog(id, fogObserverPieceId.value, signal),
      ]);
      pieces.value = Object.fromEntries(loadedPieces.pieces.map((piece) => [piece.id, piece]));
      roster.value = loadedRoster.roster;
      fog.value = loadedFog;
    } catch (exception) {
      if (exception instanceof DOMException && exception.name === 'AbortError') return;
      error.value = 'Не удалось загрузить сцену';
    } finally {
      loading.value = false;
    }
  }

  async function fetchScenes(gameId: number, signal?: AbortSignal): Promise<GameSceneSummary[]> {
    scenes.value = (await getGameSceneApi().listScenes(gameId, signal)).scenes;

    return scenes.value;
  }

  async function fetchGeometry(id: number, signal?: AbortSignal): Promise<void> {
    geometry.value = await getGameSceneApi().getGeometry(id, signal);
    sceneId.value = id;
  }

  async function fetchState(id: number, signal?: AbortSignal): Promise<void> {
    state.value = await getGameSceneApi().getState(id, signal);
    sceneId.value = id;
  }

  async function fetchPieces(id: number, ids?: number[], signal?: AbortSignal): Promise<void> {
    const result = await getGameSceneApi().getPieces(id, ids, signal);
    const next = ids === undefined ? {} : { ...pieces.value };
    for (const piece of result.pieces) {
      if (next[piece.id] === undefined || piece.version >= next[piece.id].version) {
        next[piece.id] = piece;
      }
    }
    pieces.value = next;
  }

  async function fetchRoster(id: number, signal?: AbortSignal): Promise<void> {
    roster.value = (await getGameSceneApi().getRoster(id, signal)).roster;
  }

  async function fetchFog(
    id: number,
    observerPieceId?: number | null,
    signal?: AbortSignal,
  ): Promise<void> {
    if (observerPieceId !== undefined) {
      fogObserverPieceId.value = observerPieceId;
    }
    fog.value = await getGameSceneApi().getFog(id, fogObserverPieceId.value, signal);
  }

  async function setFogOptions(data: SetGameSceneFogOptionsData): Promise<void> {
    const result = await getGameSceneApi().setFogOptions(data);
    if (state.value?.sceneId === data.sceneId) {
      state.value.stateVersion = result.stateVersion;
      state.value.fogEnabled = result.fogEnabled;
      state.value.fogUnknownZone = result.fogUnknownZone;
    }
    if (geometry.value?.id === data.sceneId) {
      geometry.value.stateVersion = result.stateVersion;
      geometry.value.fogEnabled = result.fogEnabled;
      geometry.value.fogUnknownZone = result.fogUnknownZone;
    }
    await fetchFog(data.sceneId);
  }

  async function resetFog(id: number): Promise<void> {
    await getGameSceneApi().resetFog(id);
    await fetchFog(id);
  }

  async function copy(data: CopyGameSceneData): Promise<GameSceneGeometry> {
    const created = await getGameSceneApi().copy(data);
    sceneId.value = created.id;
    geometry.value = created;
    state.value = {
      sceneId: created.id,
      gameId: created.gameId,
      status: created.status,
      stateVersion: created.stateVersion,
      geometryVersion: created.geometryVersion,
      isCurrent: created.isCurrent,
      isEnabled: created.isEnabled,
      canEdit: created.canEdit,
    };
    pieces.value = {};
    roster.value = [];
    fog.value = null;

    return created;
  }

  async function saveGeometry(data: SaveGameSceneData): Promise<number> {
    const result = await getGameSceneApi().save(data);
    if (geometry.value?.id === data.sceneId) geometry.value.geometryVersion = result.geometryVersion;
    if (state.value?.sceneId === data.sceneId) state.value.geometryVersion = result.geometryVersion;

    return result.geometryVersion;
  }

  async function setPhase(data: SetGameScenePhaseData): Promise<void> {
    const result = await getGameSceneApi().setPhase(data);
    if (state.value?.sceneId === data.sceneId) {
      state.value.status = result.status;
      state.value.stateVersion = result.stateVersion;
    }
    if (geometry.value?.id === data.sceneId) {
      geometry.value.status = result.status;
      geometry.value.stateVersion = result.stateVersion;
    }
  }

  async function setGridOptions(data: SetGameSceneGridOptionsData): Promise<void> {
    const result = await getGameSceneApi().setGridOptions(data);
    if (geometry.value?.id === data.sceneId) {
      geometry.value.showGrid = result.showGrid;
      geometry.value.snapToGrid = result.snapToGrid;
      geometry.value.stateVersion = result.stateVersion;
    }
    if (state.value?.sceneId === data.sceneId) state.value.stateVersion = result.stateVersion;
  }

  async function setPolicy(data: SetGameScenePolicyData): Promise<void> {
    const result = await getGameSceneApi().setPolicy(data);
    if (geometry.value?.id === data.sceneId) {
      geometry.value.battlegroundPolicy = result.battlegroundPolicy;
      geometry.value.stateVersion = result.stateVersion;
    }
    if (state.value?.sceneId === data.sceneId) state.value.stateVersion = result.stateVersion;
  }

  async function setCurrent(id: number): Promise<void> {
    const result = await getGameSceneApi().setCurrent(id);
    if (state.value?.sceneId === result.sceneId) state.value.isCurrent = result.isCurrent;
    if (geometry.value?.id === result.sceneId) geometry.value.isCurrent = result.isCurrent;
  }

  async function setRoster(data: SetGameSceneRosterData): Promise<void> {
    const result = await getGameSceneApi().setRoster(data);
    const returned = new Set(result.roster.map((piece) => piece.id));
    // Снятые участники удалены на сервере: локальные фигуры не должны остаться
    // призраками до следующей загрузки.
    const removedIds = Object.values(pieces.value)
      .filter((piece) => piece.actorKind !== null && !returned.has(piece.id))
      .map((piece) => piece.id);
    if (removedIds.length > 0) applyRemoved(removedIds);
    roster.value = result.roster;
    for (const piece of result.roster) applyPiecePatch(piece);
    if (state.value?.sceneId === data.sceneId) state.value.stateVersion = result.stateVersion;
    if (geometry.value?.id === data.sceneId) geometry.value.stateVersion = result.stateVersion;
  }

  async function addPiece(data: AddGameScenePieceData): Promise<GamePiece> {
    const result = await getGameSceneApi().addPiece(data);
    applyPiecePatch(result.piece);
    if (state.value?.sceneId === data.sceneId) state.value.stateVersion = result.stateVersion;
    if (geometry.value?.id === data.sceneId) geometry.value.stateVersion = result.stateVersion;

    return result.piece;
  }

  async function movePiece(data: MoveGameScenePieceData, options: { snapToGrid?: boolean } = {}): Promise<GamePiece> {
    const board = geometry.value?.boards.find((item) => item.id === data.boardId);
    const [x, y] = gridSnap.snap(board, options.snapToGrid !== false && geometry.value?.snapToGrid === true, [
      data.x,
      data.y,
    ]);
    const result = await getGameSceneApi().movePiece({ ...data, x, y });
    applyPiecePatch(result.piece);

    return result.piece;
  }

  async function setVisibility(data: SetGameScenePieceVisibilityData): Promise<GamePiece> {
    const result = await getGameSceneApi().setPieceVisibility(data);
    applyPiecePatch(result.piece);

    return result.piece;
  }

  async function removePiece(data: RemoveGameScenePieceData): Promise<void> {
    const result = await getGameSceneApi().removePiece(data);
    applyRemoved([data.pieceId]);
    if (state.value !== null) state.value.stateVersion = result.stateVersion;
    if (geometry.value !== null) geometry.value.stateVersion = result.stateVersion;
  }

  function applyPiecePatch(piece: GamePiece): void {
    const current = pieces.value[piece.id];
    if (current !== undefined && piece.version < current.version) return;
    pieces.value = { ...pieces.value, [piece.id]: piece };
    const rosterIndex = roster.value.findIndex((item) => item.id === piece.id);
    if (rosterIndex >= 0) roster.value[rosterIndex] = piece;
  }

  /** Локально двигает фигуру по итогу шага: карта не ждёт перечитывания. */
  function applyMovementPiece(piece: GameMovementResolution['piece']): void {
    const current = pieces.value[piece.id];
    if (current === undefined || piece.version < current.version) return;
    applyPiecePatch({
      ...current,
      boardId: piece.boardId,
      x: piece.x ?? current.x,
      y: piece.y ?? current.y,
      surfaceLevel: piece.surfaceLevel,
      facing: piece.facing,
      isPlaced: piece.isPlaced,
      version: piece.version,
    });
  }

  function applyRemoved(ids: readonly number[]): void {
    const next = { ...pieces.value };
    for (const id of ids) delete next[id];
    pieces.value = next;
    roster.value = roster.value.filter((piece) => !ids.includes(piece.id));
  }

  async function applyChanged(change: GameSceneChange, signal?: AbortSignal): Promise<void> {
    if (sceneId.value !== change.sceneId) return;

    if (state.value !== null) {
      state.value.stateVersion = change.stateVersion;
      state.value.geometryVersion = change.geometryVersion;
      state.value.status = change.phase;
    }
    if (geometry.value !== null) {
      geometry.value.stateVersion = change.stateVersion;
      geometry.value.geometryVersion = change.geometryVersion;
      geometry.value.status = change.phase;
    }

    applyRemoved(change.changed.removed);
    if (change.changed.pieces.length > 0) await fetchPieces(change.sceneId, change.changed.pieces, signal);
    if (change.changed.geometry) await fetchGeometry(change.sceneId, signal);
    if (change.changed.policy) await fetchGeometry(change.sceneId, signal);
    if (change.changed.phase || change.changed.current) await fetchState(change.sceneId, signal);
    if (change.changed.roster) await fetchRoster(change.sceneId, signal);
    if (change.changed.fog) {
      await fetchFog(change.sceneId, undefined, signal);
      if (fog.value?.isMaster !== true && !change.changed.pieces.length) {
        await fetchPieces(change.sceneId, undefined, signal);
      }
    }
  }

  function clear(): void {
    sceneId.value = null;
    geometry.value = null;
    state.value = null;
    pieces.value = {};
    roster.value = [];
    fog.value = null;
    fogObserverPieceId.value = null;
    scenes.value = [];
    error.value = null;
  }

  function phaseOf(): GameScenePhase | null {
    return state.value?.status ?? null;
  }

  return {
    sceneId,
    geometry,
    state,
    pieces,
    roster,
    fog,
    scenes,
    loading,
    error,
    load,
    fetchScenes,
    fetchGeometry,
    fetchState,
    fetchPieces,
    fetchRoster,
    fetchFog,
    setFogOptions,
    resetFog,
    copy,
    saveGeometry,
    setPhase,
    setPolicy,
    setGridOptions,
    setCurrent,
    setRoster,
    addPiece,
    movePiece,
    setVisibility,
    removePiece,
    applyPiecePatch,
    applyMovementPiece,
    applyRemoved,
    applyChanged,
    clear,
    phaseOf,
  };
});
