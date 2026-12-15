import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameSceneState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneState';
import { useGameScenePlay } from '@/modules/Roleplay/Game/Composables/useGameScenePlay';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';

const SCENE_ID = 7;
const TURN_KEY = 'character:100' as CombatEntityKey;

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 3,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: 10,
    rosterId: 100,
    objectTemplateId: null,
    label: '',
    boardId: 42,
    x: 100,
    y: 120,
    surfaceLevel: 0,
    facing: 0,
    radius: 1,
    clearanceRadius: 1,
    height: null,
    tint: null,
    isPlaced: true,
    isHidden: false,
    controlMode: null,
    version: 1,
    canMove: true,
    ...overrides,
  };
}

function geometry(): GameSceneGeometry {
  return {
    id: SCENE_ID,
    gameId: 1,
    sourceLocationId: null,
    sourceVersion: null,
    name: 'Поле',
    folderCode: '',
    description: '',
    resolution: 64,
    schemaVersion: 1,
    lighting: 'day',
    weather: 'none',
    allowBlockedPlacement: false,
    status: 'active',
    battlegroundPolicy: 'freeform',
    isCurrent: true,
    isEnabled: true,
    showGrid: true,
    snapToGrid: true,
    geometryVersion: 1,
    stateVersion: 1,
    createdAt: 1,
    updatedAt: 2,
    canEdit: false,
    boards: [],
    elements: [],
    enclosures: [],
  };
}

function sceneState(overrides: Partial<GameSceneState> = {}): GameSceneState {
  return {
    sceneId: SCENE_ID,
    gameId: 1,
    status: 'active',
    stateVersion: 1,
    geometryVersion: 1,
    isCurrent: true,
    isEnabled: true,
    canEdit: false,
    ...overrides,
  };
}

interface SetupOverrides {
  pieces?: GamePiece[];
  state?: GameSceneState;
  sceneGeometry?: GameSceneGeometry | null;
  loading?: boolean;
}

function setup(overrides: SetupOverrides = {}) {
  const store = useGameScenesStore();
  store.loading = overrides.loading ?? false;
  store.state = overrides.state ?? sceneState();
  store.geometry = overrides.sceneGeometry === undefined ? geometry() : overrides.sceneGeometry;
  const pieces = overrides.pieces ?? [];
  store.pieces = Object.fromEntries(pieces.map((item) => [item.id, item]));

  return { store, play: useGameScenePlay({ gameId: 1, sceneId: SCENE_ID }) };
}

beforeEach(() => {
  setActivePinia(createPinia());
});

describe('useGameScenePlay: loaded', () => {
  it('готов, когда сцена и фигуры загружены', () => {
    const { play } = setup();

    expect(play.loaded.value).toBe(true);
  });

  it('пустая сцена — тоже загруженная сцена', () => {
    const { play } = setup({ pieces: [] });

    expect(play.loaded.value).toBe(true);
  });

  it('ждёт окончания загрузки', () => {
    const { play } = setup({ loading: true });

    expect(play.loaded.value).toBe(false);
  });

  it('не считает загруженной чужую сцену', () => {
    const { play } = setup({ state: sceneState({ sceneId: SCENE_ID + 1 }) });

    expect(play.loaded.value).toBe(false);
  });

  it('без геометрии не готов', () => {
    const { play } = setup({ sceneGeometry: null });

    expect(play.loaded.value).toBe(false);
  });
});

describe('useGameScenePlay: focusTurn', () => {
  it('показывает этаж управляемой фигуры и выдаёт управление', () => {
    const { play } = setup({ pieces: [piece({ canMove: true })] });

    expect(play.focusTurn(TURN_KEY)).toBe(true);
    expect(play.activeBoardId.value).toBe(42);
    expect(play.selectedPiece.value?.id).toBe(3);
  });

  it('показывает этаж неуправляемой фигуры, но не выбирает её', () => {
    const { play } = setup({ pieces: [piece({ canMove: false })] });

    expect(play.focusTurn(TURN_KEY)).toBe(true);
    expect(play.activeBoardId.value).toBe(42);
    expect(play.selectedPiece.value).toBeNull();
  });

  it('не показывает скрытую от игрока фигуру', () => {
    const { play } = setup({ pieces: [piece({ isHidden: true })] });

    expect(play.focusTurn(TURN_KEY)).toBe(false);
    expect(play.activeBoardId.value).toBeNull();
  });

  it('ведущему скрытая фигура доступна', () => {
    const { play } = setup({
      pieces: [piece({ isHidden: true })],
      state: sceneState({ canEdit: true }),
    });

    expect(play.focusTurn(TURN_KEY)).toBe(true);
    expect(play.activeBoardId.value).toBe(42);
  });

  it('не фокусирует неразмещённую фигуру', () => {
    const { play } = setup({ pieces: [piece({ isPlaced: false })] });

    expect(play.focusTurn(TURN_KEY)).toBe(false);
    expect(play.activeBoardId.value).toBeNull();
  });

  it('не фокусирует фигуру без поля', () => {
    const { play } = setup({ pieces: [piece({ boardId: null })] });

    expect(play.focusTurn(TURN_KEY)).toBe(false);
    expect(play.activeBoardId.value).toBeNull();
  });

  it('не реагирует на пустой или чужой ключ', () => {
    const { play } = setup({ pieces: [piece()] });

    expect(play.focusTurn(null)).toBe(false);
    expect(play.focusTurn('npc:100' as CombatEntityKey)).toBe(false);
    expect(play.activeBoardId.value).toBeNull();
    expect(play.selectedPiece.value).toBeNull();
  });
});
