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
import { mockGetScene } from '@/modules/Roleplay/Scene/Mock/mockGetScene';

const scenes = new Map<number, GameSceneGeometry>();
const pieces = new Map<number, GamePiece[]>();
/** Дерево папок сцен по игре: мок хранит те же контракты, что game_scene_folder. */
const sceneFoldersByGame = new Map<number, GameSceneFolder[]>();
/** Стартовые папки демо-игры. */
const demoSceneFolders: GameSceneFolder[] = [
  { code: 'city', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: 'mdi-city' },
  { code: 'dungeon', name: 'Подземелье', description: '', parentCode: '', sortOrder: 1, icon: 'mdi-cave' },
];
const PHASE_TRANSITIONS: Record<GameScenePhase, GameScenePhase[]> = {
  draft: ['preparing'],
  preparing: ['draft', 'active'],
  active: ['finished'],
  finished: ['preparing'],
};
let nextSceneId = 900;
let nextBoardId = 9000;
let nextElementId = 9500;
let nextPieceId = 8000;

function sceneOf(sceneId: number): GameSceneGeometry {
  const scene = scenes.get(sceneId);
  if (scene === undefined) throw new GameApiError('GAME_NOT_FOUND', 'Сцена не найдена');

  return scene;
}

function piecesOf(sceneId: number): GamePiece[] {
  return pieces.get(sceneId) ?? [];
}

/** Папки сцен игры; демо-дерево появляется при первом чтении. */
function foldersOfGame(gameId: number): GameSceneFolder[] {
  if (!sceneFoldersByGame.has(gameId)) {
    sceneFoldersByGame.set(
      gameId,
      demoSceneFolders.map((folder) => ({ ...folder })),
    );
  }

  return sceneFoldersByGame.get(gameId) ?? [];
}

function conflict(scene: GameSceneGeometry): never {
  throw new GameApiError('GAME_CONFLICT', 'Версия сцены устарела', {
    currentGeometryVersion: scene.geometryVersion,
    currentStateVersion: scene.stateVersion,
  });
}

function actorOf(piece: GamePiece): string | null {
  return piece.actorKind === null || piece.actorId === null ? null : `${piece.actorKind}:${piece.actorId}`;
}

/** Mock-транспорт игровой сцены: копия локации, фазы, состав и фигуры. */
export const mockGameSceneApi: IGameSceneApi = {
  async listScenes(gameId: number): Promise<{ gameId: number; scenes: GameSceneSummary[] }> {
    const scenesOfGame: GameSceneSummary[] = [];
    for (const scene of scenes.values()) {
      if (scene.gameId !== gameId) continue;
      scenesOfGame.push({
        id: scene.id,
        gameId: scene.gameId,
        sourceLocationId: scene.sourceLocationId,
        sourceVersion: scene.sourceVersion,
        name: scene.name,
        folderCode: scene.folderCode,
        description: scene.description,
        resolution: scene.resolution,
        schemaVersion: scene.schemaVersion,
        lighting: scene.lighting,
        weather: scene.weather,
        allowBlockedPlacement: scene.allowBlockedPlacement,
        status: scene.status,
        battlegroundPolicy: scene.battlegroundPolicy,
        isCurrent: scene.isCurrent,
        isEnabled: scene.isEnabled,
        showGrid: scene.showGrid,
        snapToGrid: scene.snapToGrid,
        fogEnabled: scene.fogEnabled,
        fogUnknownZone: scene.fogUnknownZone,
        geometryVersion: scene.geometryVersion,
        stateVersion: scene.stateVersion,
        createdAt: scene.createdAt,
        updatedAt: scene.updatedAt,
      });
    }

    return { gameId, scenes: scenesOfGame };
  },

  async getSceneFolders(gameId: number): Promise<GameSceneFolderListResult> {
    return { folders: foldersOfGame(gameId).map((folder) => ({ ...folder })) };
  },

  async saveSceneFolders(gameId: number, folders: GameSceneFolder[]): Promise<void> {
    const known = new Set(folders.map((folder) => folder.code));
    sceneFoldersByGame.set(
      gameId,
      folders.map((folder) => ({ ...folder })),
    );
    for (const scene of scenes.values()) {
      if (scene.gameId === gameId && scene.folderCode !== '' && !known.has(scene.folderCode)) {
        scene.folderCode = '';
      }
    }
  },

  async moveSceneToFolder(
    gameId: number,
    data: MoveGameSceneToFolderData,
  ): Promise<{ sceneId: number; folderCode: string }> {
    if (data.folderCode !== '' && !foldersOfGame(gameId).some((folder) => folder.code === data.folderCode)) {
      throw new GameApiError('INVALID_PARAMS', 'Папка не найдена');
    }
    const scene = sceneOf(data.sceneId);
    if (scene.gameId !== gameId) throw new GameApiError('GAME_NOT_FOUND', 'Сцена не найдена');
    scene.folderCode = data.folderCode;

    return { sceneId: scene.id, folderCode: scene.folderCode };
  },

  async getGeometry(sceneId: number): Promise<GameSceneGeometry> {
    return structuredClone(sceneOf(sceneId));
  },

  async getState(sceneId: number): Promise<GameSceneState> {
    const scene = sceneOf(sceneId);

    return {
      sceneId: scene.id,
      gameId: scene.gameId,
      status: scene.status,
      stateVersion: scene.stateVersion,
      geometryVersion: scene.geometryVersion,
      isCurrent: scene.isCurrent,
      isEnabled: scene.isEnabled,
      fogEnabled: scene.fogEnabled,
      fogUnknownZone: scene.fogUnknownZone,
      canEdit: scene.canEdit,
    };
  },

  async getFog(sceneId: number, observerPieceId?: number | null): Promise<GameSceneFogState> {
    const scene = sceneOf(sceneId);

    return {
      sceneId,
      enabled: scene.fogEnabled === true,
      unknownZone: scene.fogUnknownZone !== false,
      geometryVersion: scene.geometryVersion,
      isMaster: scene.canEdit,
      boards: [],
      memories: [],
      visiblePieceIds: piecesOf(sceneId)
        .filter((piece) => observerPieceId === undefined || observerPieceId === null || piece.id === observerPieceId || scene.canEdit !== true)
        .map((piece) => piece.id),
    };
  },

  async setFogOptions(
    data: SetGameSceneFogOptionsData,
  ): Promise<{ stateVersion: number; fogEnabled: boolean; fogUnknownZone: boolean }> {
    const scene = sceneOf(data.sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);
    scene.fogEnabled = data.fogEnabled;
    scene.fogUnknownZone = data.fogUnknownZone;
    scene.stateVersion += 1;

    return {
      stateVersion: scene.stateVersion,
      fogEnabled: data.fogEnabled,
      fogUnknownZone: data.fogUnknownZone,
    };
  },

  async resetFog(sceneId: number): Promise<{ sceneId: number; fogEnabled: boolean; fogUnknownZone: boolean }> {
    const scene = sceneOf(sceneId);

    return {
      sceneId,
      fogEnabled: scene.fogEnabled === true,
      fogUnknownZone: scene.fogUnknownZone !== false,
    };
  },

  async getPieces(sceneId: number, ids?: number[]): Promise<GameScenePieces> {
    sceneOf(sceneId);
    const wanted = ids === undefined ? null : new Set(ids);

    return {
      sceneId,
      pieces: piecesOf(sceneId)
        .filter((piece) => wanted === null || wanted.has(piece.id))
        .map((piece) => structuredClone(piece)),
    };
  },

  async getRoster(sceneId: number): Promise<GameSceneRoster> {
    sceneOf(sceneId);

    return {
      sceneId,
      roster: piecesOf(sceneId)
        .filter((piece) => piece.pieceKind === 'character' || piece.pieceKind === 'npc')
        .map((piece) => structuredClone(piece)),
    };
  },

  async copy(data: CopyGameSceneData): Promise<GameSceneGeometry> {
    const source = mockGetScene(data.locationId);
    const sceneId = nextSceneId++;
    const boardMap = new Map<number, number>();
    const boards = source.boards.map((board) => {
      const id = nextBoardId++;
      boardMap.set(board.id, id);

      return { ...structuredClone(board), id };
    });
    const elements = source.elements.map((element) => ({
      ...structuredClone(element),
      id: nextElementId++,
      boardId: boardMap.get(element.boardId) ?? element.boardId,
      targetBoardId: element.targetBoardId === null ? null : (boardMap.get(element.targetBoardId) ?? null),
    }));
    const enclosures = source.enclosures.map((enclosure) => ({
      ...structuredClone(enclosure),
      id: nextElementId++,
      parentBoardId: boardMap.get(enclosure.parentBoardId) ?? enclosure.parentBoardId,
      childBoardId: boardMap.get(enclosure.childBoardId) ?? enclosure.childBoardId,
    }));
    const now = Math.floor(Date.now() / 1000);
    const scene: GameSceneGeometry = {
      id: sceneId,
      gameId: data.gameId,
      sourceLocationId: source.id,
      sourceVersion: source.version,
      name: data.name?.trim() || source.name,
      folderCode: '',
      description: source.description,
      resolution: source.resolution,
      schemaVersion: source.schemaVersion,
      lighting: source.lighting,
      weather: source.weather,
      allowBlockedPlacement: false,
      status: 'draft',
      battlegroundPolicy: 'freeform',
      isCurrent: false,
      isEnabled: true,
      showGrid: true,
      snapToGrid: true,
      geometryVersion: 1,
      stateVersion: 1,
      createdAt: now,
      updatedAt: now,
      canEdit: true,
      boards,
      elements,
      enclosures,
    };
    scenes.set(sceneId, scene);
    pieces.set(sceneId, []);

    return structuredClone(scene);
  },

  async save(data: SaveGameSceneData): Promise<{ geometryVersion: number }> {
    const scene = sceneOf(data.sceneId);
    if (scene.geometryVersion !== data.expectedGeometryVersion) conflict(scene);

    const boardMap = new Map<number, number>();
    const boards = data.scene.boards.map((board) => {
      const id = board.id > 0 ? board.id : nextBoardId++;
      boardMap.set(board.id, id);

      return {
        id,
        name: board.name,
        sortOrder: board.sortOrder,
        baseFile: null,
        boundWidth: board.boundWidth,
        boundHeight: board.boundHeight,
        occupancyCell: board.occupancyCell,
        zQuantum: board.zQuantum,
        gridStep: board.gridStep,
      };
    });
    const elements = data.scene.elements.map((element) => ({
      id: element.id > 0 ? element.id : nextElementId++,
      boardId: boardMap.get(element.boardId) ?? element.boardId,
      kind: element.kind,
      shape: element.shape,
      props: element.props,
      sortOrder: element.sortOrder,
      targetBoardId: element.targetBoardId === null ? null : (boardMap.get(element.targetBoardId) ?? null),
      asset: null,
    }));
    const enclosures = data.scene.enclosures.map((enclosure) => ({
      id: enclosure.id > 0 ? enclosure.id : nextElementId++,
      parentBoardId: boardMap.get(enclosure.parentBoardId) ?? enclosure.parentBoardId,
      childBoardId: boardMap.get(enclosure.childBoardId) ?? enclosure.childBoardId,
      footprint: enclosure.footprint,
      elevation: enclosure.elevation,
      label: enclosure.label,
      sortOrder: enclosure.sortOrder,
    }));
    scene.name = data.scene.name;
    scene.description = data.scene.description;
    scene.resolution = data.scene.resolution;
    scene.schemaVersion = data.scene.schemaVersion;
    scene.lighting = data.scene.lighting;
    scene.weather = data.scene.weather;
    scene.boards = boards;
    scene.elements = elements;
    scene.enclosures = enclosures;
    scene.geometryVersion += 1;
    scene.updatedAt = Math.floor(Date.now() / 1000);

    return { geometryVersion: scene.geometryVersion };
  },

  async setPhase(data: SetGameScenePhaseData): Promise<{ stateVersion: number; status: GameScenePhase }> {
    const scene = sceneOf(data.sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);
    if (!PHASE_TRANSITIONS[scene.status].includes(data.phase)) {
      throw new GameApiError('GAME_INVALID', 'Такой переход фазы недопустим');
    }

    scene.status = data.phase;
    scene.stateVersion += 1;

    return { stateVersion: scene.stateVersion, status: scene.status };
  },

  async setGridOptions(
    data: SetGameSceneGridOptionsData,
  ): Promise<{ stateVersion: number; showGrid: boolean; snapToGrid: boolean }> {
    const scene = sceneOf(data.sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);

    scene.showGrid = data.showGrid;
    scene.snapToGrid = data.snapToGrid;
    scene.stateVersion += 1;

    return { stateVersion: scene.stateVersion, showGrid: scene.showGrid, snapToGrid: scene.snapToGrid };
  },

  async setPolicy(data: SetGameScenePolicyData): Promise<{ stateVersion: number; battlegroundPolicy: string }> {
    const scene = sceneOf(data.sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);
    if (data.policy !== 'freeform' && data.policy !== 'assisted') {
      throw new GameApiError('GAME_INVALID', 'Такая политика сцены недопустима');
    }

    scene.battlegroundPolicy = data.policy;
    scene.stateVersion += 1;

    return { stateVersion: scene.stateVersion, battlegroundPolicy: scene.battlegroundPolicy };
  },

  async setCurrent(sceneId: number): Promise<{ sceneId: number; isCurrent: boolean }> {
    const scene = sceneOf(sceneId);
    for (const other of scenes.values()) {
      if (other.gameId === scene.gameId) other.isCurrent = false;
    }

    scene.isCurrent = true;

    return { sceneId, isCurrent: true };
  },

  async setRoster(data: SetGameSceneRosterData): Promise<{ stateVersion: number; roster: GamePiece[] }> {
    const scene = sceneOf(data.sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);

    const current = piecesOf(data.sceneId);
    const byActor = new Map<string, GamePiece>();
    for (const piece of current) {
      const key = actorOf(piece);
      if (key !== null) byActor.set(key, piece);
    }

    const kept = new Set<string>();
    for (const entry of data.roster) {
      const key = `${entry.kind}:${entry.id}`;
      kept.add(key);
      if (byActor.has(key)) continue;

      const piece: GamePiece = {
        id: nextPieceId++,
        pieceKind: entry.kind,
        actorKind: entry.kind,
        actorId: entry.id,
        rosterId: entry.id,
        objectTemplateId: null,
        label: entry.kind === 'npc' ? `NPC #${entry.id}` : '',
        boardId: null,
        x: 0,
        y: 0,
        surfaceLevel: 0,
        facing: 0,
        radius: 16,
        clearanceRadius: 8,
        height: null,
        tint: null,
        isPlaced: false,
        isHidden: false,
        controlMode: 'master',
        version: 1,
        canMove: true,
      };
      current.push(piece);
      byActor.set(key, piece);
    }

    const roster = current.filter((piece) => {
      const key = actorOf(piece);

      return key === null || kept.has(key);
    });
    pieces.set(data.sceneId, roster);
    scene.stateVersion += 1;

    return structuredClone({
      stateVersion: scene.stateVersion,
      roster: roster.filter((piece) => piece.pieceKind === 'character' || piece.pieceKind === 'npc'),
    });
  },

  async addPiece(data: AddGameScenePieceData): Promise<{ piece: GamePiece; stateVersion: number }> {
    const scene = sceneOf(data.sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);

    const piece: GamePiece = {
      id: nextPieceId++,
      pieceKind: data.pieceKind,
      actorKind: data.pieceKind === 'npc' ? 'npc' : null,
      actorId: data.pieceKind === 'npc' ? (data.npcId ?? null) : null,
      rosterId: data.pieceKind === 'npc' ? (data.npcId ?? null) : null,
      objectTemplateId: null,
      label: data.label?.trim() ?? '',
      boardId: null,
      x: 0,
      y: 0,
      surfaceLevel: 0,
      facing: 0,
      radius: 16,
      clearanceRadius: 8,
      height: null,
      tint: null,
      isPlaced: false,
      isHidden: false,
      controlMode: 'master',
      version: 1,
      canMove: true,
    };
    piecesOf(data.sceneId).push(piece);
    scene.stateVersion += 1;

    return { piece: structuredClone(piece), stateVersion: scene.stateVersion };
  },

  async movePiece(data: MoveGameScenePieceData): Promise<{ piece: GamePiece }> {
    const piece = findPiece(data.pieceId);
    const scene = sceneOf(sceneOfNumber(piece));
    if (scene.battlegroundPolicy === 'assisted' && scene.status === 'active' && data.override !== true) {
      throw new GameApiError('GAME_INVALID', 'В проверяемой сцене фигуру двигают по правилам');
    }
    if (piece.version !== data.expectedPieceVersion) {
      throw new GameApiError('GAME_CONFLICT', 'Версия фигуры устарела', {
        currentPieceVersion: piece.version,
      });
    }

    piece.boardId = data.boardId;
    // Сервер хранит целые координаты сцены; mock повторяет этот контракт.
    piece.x = Math.round(data.x);
    piece.y = Math.round(data.y);
    if (data.facing !== undefined) piece.facing = Math.round(data.facing);
    if (data.surfaceLevel !== undefined) piece.surfaceLevel = Math.round(data.surfaceLevel);
    piece.isPlaced = true;
    piece.version += 1;

    return { piece: structuredClone(piece) };
  },

  async setPieceVisibility(data: SetGameScenePieceVisibilityData): Promise<{ piece: GamePiece }> {
    const piece = findPiece(data.pieceId);
    if (piece.version !== data.expectedPieceVersion) {
      throw new GameApiError('GAME_CONFLICT', 'Версия фигуры устарела', {
        currentPieceVersion: piece.version,
      });
    }

    piece.isHidden = data.isHidden;
    piece.version += 1;

    return { piece: structuredClone(piece) };
  },

  async removePiece(data: RemoveGameScenePieceData): Promise<{ stateVersion: number }> {
    const piece = findPiece(data.pieceId);
    const sceneId = sceneOfNumber(piece);
    const scene = sceneOf(sceneId);
    if (scene.stateVersion !== data.expectedStateVersion) conflict(scene);

    const list = piecesOf(sceneId);
    const index = list.findIndex((item) => item.id === data.pieceId);
    if (index < 0) throw new GameApiError('GAME_NOT_FOUND', 'Фигура не найдена');

    list.splice(index, 1);
    pieces.set(sceneId, list);
    scene.stateVersion += 1;

    return { stateVersion: scene.stateVersion };
  },
};

function sceneOfNumber(piece: GamePiece): number {
  for (const [sceneId, list] of pieces.entries()) {
    if (list.some((item) => item.id === piece.id)) return sceneId;
  }

  throw new GameApiError('GAME_NOT_FOUND', 'Сцена фигуры не найдена');
}

function findPiece(pieceId: number): GamePiece {
  for (const list of pieces.values()) {
    const found = list.find((piece) => piece.id === pieceId);
    if (found !== undefined) return found;
  }

  throw new GameApiError('GAME_NOT_FOUND', 'Фигура не найдена');
}
