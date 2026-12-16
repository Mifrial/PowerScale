import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { IGameSceneApi } from '@/modules/Roleplay/Game/Interface/IGameSceneApi';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneFogState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFogState';
import { useGameScenePlay } from '@/modules/Roleplay/Game/Composables/useGameScenePlay';
import { registerGameSceneApi } from '@/modules/Roleplay/Game/init';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';

const SCENE_ID = 7;

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 6,
    pieceKind: 'npc',
    actorKind: 'npc',
    actorId: 6,
    rosterId: null,
    objectTemplateId: null,
    label: 'Даконь',
    boardId: 42,
    x: 100,
    y: 120,
    surfaceLevel: 0,
    facing: 189,
    radius: 32,
    clearanceRadius: 32,
    height: 88,
    tint: null,
    isPlaced: true,
    isHidden: false,
    controlMode: null,
    version: 1,
    canMove: false,
    ...overrides,
  };
}

function fogState(): GameSceneFogState {
  return {
    sceneId: SCENE_ID,
    enabled: true,
    unknownZone: true,
    geometryVersion: 1,
    isMaster: true,
    boards: [],
    memories: [],
    visiblePieceIds: [6],
  };
}

function registerApi(observerCalls: (number | null | undefined)[]): void {
  const api = {
    getState: async () => ({
      sceneId: SCENE_ID,
      gameId: 1,
      status: 'active',
      stateVersion: 1,
      geometryVersion: 1,
      isCurrent: true,
      isEnabled: true,
      fogEnabled: true,
      fogUnknownZone: true,
      canEdit: true,
    }),
    getGeometry: async () => ({
      id: SCENE_ID,
      gameId: 1,
      sourceLocationId: null,
      sourceVersion: null,
      name: 'Зал',
      folderCode: '',
      description: '',
      resolution: 64,
      schemaVersion: 1,
      lighting: 'day',
      weather: 'none',
      allowBlockedPlacement: false,
      status: 'active',
      battlegroundPolicy: 'assisted',
      isCurrent: true,
      isEnabled: true,
      showGrid: true,
      snapToGrid: true,
      geometryVersion: 1,
      stateVersion: 1,
      createdAt: 1,
      updatedAt: 2,
      canEdit: true,
      boards: [],
      elements: [],
      enclosures: [],
    }),
    getFog: async (_sceneId: number, observerPieceId?: number | null) => {
      observerCalls.push(observerPieceId);

      return fogState();
    },
    getPieces: async () => ({ sceneId: SCENE_ID, pieces: [piece()] }),
    getRoster: async () => ({
      sceneId: SCENE_ID,
      roster: [
        {
          kind: 'npc',
          id: 6,
          pieceKind: 'npc',
          label: 'Даконь',
          boardId: 42,
          x: 100,
          y: 120,
          isPlaced: true,
          canMove: false,
        },
      ],
    }),
  } as unknown as IGameSceneApi;
  registerGameSceneApi(api);
}

beforeEach(() => {
  setActivePinia(createPinia());
  localStorage.clear();
});

describe('useGameScenePlay: наблюдатель тумана', () => {
  it('после перечитывания сцены сохраняет выбранную фигуру наблюдателем', async () => {
    localStorage.setItem('gameScene.fogMasterSeeAll', '0');
    const observerCalls: (number | null | undefined)[] = [];
    registerApi(observerCalls);
    const store = useGameScenesStore();
    const play = useGameScenePlay({ gameId: 1, sceneId: SCENE_ID });

    await play.reload();
    expect(observerCalls.at(-1) ?? null).toBeNull();

    play.onPieceSelected(store.pieces[6]!);
    await Promise.resolve();
    const beforeReload = observerCalls.length;
    await play.reload();

    expect(observerCalls.slice(beforeReload)).toEqual([6]);
    expect(play.selectedPiece.value?.id).toBe(6);
  });
});
