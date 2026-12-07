import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { GameWorldMapDetail } from '@/modules/Roleplay/Game/Dto/GameWorldMapDetail';
import type { GameWorldMapList } from '@/modules/Roleplay/Game/Dto/GameWorldMapList';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import type { IGameMapApi, UpdateGameWorldMapData } from '@/modules/Roleplay/Game/Interface/IGameMapApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import { mockFindMapPage, mockGetMap } from '@/modules/Roleplay/Map/Mock/mockMaps';

/** Наборы карт по игре: мок повторяет контракт `game_map`. */
const sets = new Map<number, GameWorldMap[]>();
const folders = new Map<number, GameFolder[]>();
let seeded = false;
let nextRowId = 700;

function summaryOf(map: MapDetail): MapSummary {
  const { canEdit: _canEdit, variants: _variants, nodes: _nodes, areas: _areas, groups: _groups, ...rest } = map;
  void _canEdit;
  void _variants;
  void _nodes;
  void _areas;
  void _groups;

  return rest;
}

/** Снимок для игры: без правки и без секретов ведущего. */
function gameSnapshot(map: MapDetail): MapDetail {
  return {
    ...structuredClone(map),
    canEdit: false,
    nodes: map.nodes.map((node) => {
      const { gmInfo: _gmInfo, ...rest } = node;
      void _gmInfo;

      return rest;
    }),
  };
}

async function seed(): Promise<void> {
  if (seeded) return;
  seeded = true;
  const page = await mockFindMapPage({ limit: 100, offset: 0, isArchived: false });
  for (const map of page.items.slice(0, 3)) {
    const rows = rowSet(1);
    rows.push({
      id: nextRowId++,
      mapId: map.id,
      visibility: 'all',
      isCurrent: rows.length === 0,
      sortOrder: rows.length,
      folderCode: '',
      map,
      isBroken: false,
    });
  }
}

function rowSet(gameId: number): GameWorldMap[] {
  let rows = sets.get(gameId);
  if (rows === undefined) {
    rows = [];
    sets.set(gameId, rows);
  }

  return rows;
}

function listOf(gameId: number): GameWorldMapList {
  return { maps: structuredClone(rowSet(gameId)), canManage: true };
}

function rowOf(gameId: number, worldMapId: number): GameWorldMap {
  const row = rowSet(gameId).find((candidate) => candidate.id === worldMapId);
  if (row === undefined) {
    throw new GameApiError('GAME_NOT_FOUND', 'Карта игры не найдена');
  }

  return row;
}

/** Mock-транспорт набора карт игры. */
export const mockGameMapApi: IGameMapApi = {
  async list(gameId: number): Promise<GameWorldMapList> {
    await seed();

    return listOf(gameId);
  },

  async get(gameId: number, worldMapId: number, variantId?: number): Promise<GameWorldMapDetail> {
    await seed();
    const row = rowOf(gameId, worldMapId);
    const map = gameSnapshot(await mockGetMap(row.mapId));
    if (variantId !== undefined && !map.variants.some((variant) => variant.id === variantId)) {
      throw new GameApiError('GAME_INVALID', 'Вариант карты не найден');
    }

    return { row: structuredClone(row), map };
  },

  async add(gameId: number, mapId: number): Promise<GameWorldMapList> {
    await seed();
    const rows = rowSet(gameId);
    if (rows.some((row) => row.mapId === mapId)) {
      throw new GameApiError('GAME_INVALID', 'Карта уже добавлена');
    }
    const map = await mockGetMap(mapId);
    rows.push({
      id: nextRowId++,
      mapId,
      visibility: 'all',
      isCurrent: !rows.some((row) => row.isCurrent),
      sortOrder: rows.length,
      folderCode: '',
      map: summaryOf(map),
      isBroken: false,
    });

    return listOf(gameId);
  },

  async remove(gameId: number, worldMapId: number): Promise<GameWorldMapList> {
    await seed();
    const rows = rowSet(gameId);
    const index = rows.findIndex((row) => row.id === worldMapId);
    if (index < 0) {
      throw new GameApiError('GAME_NOT_FOUND', 'Карта игры не найдена');
    }
    const [removed] = rows.splice(index, 1);
    if (removed.isCurrent) {
      const next = rows.find((row) => row.visibility === 'all');
      if (next !== undefined) next.isCurrent = true;
    }

    return listOf(gameId);
  },

  async update(gameId: number, worldMapId: number, data: UpdateGameWorldMapData): Promise<GameWorldMapList> {
    await seed();
    const rows = rowSet(gameId);
    const row = rowOf(gameId, worldMapId);
    const visibility = data.visibility ?? row.visibility;
    const isCurrent = data.isCurrent ?? row.isCurrent;
    if (isCurrent && visibility !== 'all') {
      throw new GameApiError('GAME_INVALID', 'Текущая карта должна быть открыта игрокам');
    }
    if (isCurrent) {
      for (const candidate of rows) candidate.isCurrent = false;
    }
    row.visibility = visibility;
    row.isCurrent = isCurrent;

    return listOf(gameId);
  },

  async getFolders(gameId: number): Promise<GameFolder[]> {
    await seed();

    return structuredClone(folders.get(gameId) ?? []);
  },

  async saveFolders(gameId: number, next: GameFolder[]): Promise<void> {
    await seed();
    folders.set(gameId, structuredClone(next));
  },

  async moveToFolder(gameId: number, worldMapId: number, folderCode: string): Promise<void> {
    await seed();
    rowOf(gameId, worldMapId).folderCode = folderCode;
  },
};
