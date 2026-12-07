import { ref } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useGameMapPanel } from '@/modules/Roleplay/Game/Composables/useGameMapPanel';
import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { GameWorldMapDetail } from '@/modules/Roleplay/Game/Dto/GameWorldMapDetail';
import type { IGameMapApi } from '@/modules/Roleplay/Game/Interface/IGameMapApi';
import { registerGameMapApi } from '@/modules/Roleplay/Game/init';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';

const flushPromises = (): Promise<void> => new Promise((resolve) => setTimeout(resolve, 0));

function row(id: number, mapId: number, patch: Partial<GameWorldMap> = {}): GameWorldMap {
  return {
    id,
    mapId,
    visibility: 'all',
    isCurrent: false,
    sortOrder: id,
    folderCode: '',
    map: {
      id: mapId,
      ownerId: 1,
      name: `Map ${mapId}`,
      description: '',
      visibility: 'private',
      folderCode: '',
      fillOpacity: 50,
      isArchived: false,
      version: 1,
      updatedBy: 1,
      createdAt: 0,
      updatedAt: 0,
    },
    isBroken: false,
    ...patch,
  };
}

function detailOf(mapId: number): MapDetail {
  return {
    id: mapId,
    canEdit: false,
    variants: [
      {
        id: 100 + mapId,
        label: 'Default',
        fromMinutes: 0,
        sortOrder: 0,
        baseFile: null,
        millimetersPerPixel: 1,
        isDefault: true,
      },
      {
        id: 200 + mapId,
        label: 'Epoch',
        fromMinutes: 0,
        sortOrder: 1,
        baseFile: null,
        millimetersPerPixel: 1,
        isDefault: false,
      },
    ],
    nodes: [],
    areas: [],
    groups: [],
    lines: [],
    symbols: [],
  } as unknown as MapDetail;
}

afterEach(() => {
  registerGameMapApi({
    list: vi.fn(),
    get: vi.fn(),
    add: vi.fn(),
    remove: vi.fn(),
    update: vi.fn(),
    getFolders: vi.fn(),
    saveFolders: vi.fn(),
    moveToFolder: vi.fn(),
  });
});

describe('useGameMapPanel', () => {
  it('грузит список и открывает текущую карту с её вариантом по умолчанию', async () => {
    const current = row(2, 12, { isCurrent: true });
    const api: IGameMapApi = {
      list: vi.fn(async () => ({ maps: [row(1, 11), current], canManage: false })),
      get: vi.fn(async (_gameId, _rowId): Promise<GameWorldMapDetail> => ({
        row: current,
        map: detailOf(12),
      })),
      add: vi.fn(),
      remove: vi.fn(),
      update: vi.fn(),
      getFolders: vi.fn(),
      saveFolders: vi.fn(),
      moveToFolder: vi.fn(),
    };
    registerGameMapApi(api);

    const panel = useGameMapPanel(ref(5), ref(true));
    await flushPromises();

    expect(panel.maps.value.map((item) => item.id)).toEqual([1, 2]);
    expect(panel.viewing.value?.id).toBe(2);
    expect(panel.variantId.value).toBe(112);
    expect(panel.canManage.value).toBe(false);
  });

  it('открывает карту по авторскому id и не выходит за набор', async () => {
    const first = row(1, 11);
    const second = row(2, 12, { isCurrent: true });
    const api: IGameMapApi = {
      list: vi.fn(async () => ({ maps: [first, second], canManage: false })),
      get: vi.fn(async (_gameId, rowId): Promise<GameWorldMapDetail> => ({
        row: rowId === 1 ? first : second,
        map: detailOf(rowId === 1 ? 11 : 12),
      })),
      add: vi.fn(),
      remove: vi.fn(),
      update: vi.fn(),
      getFolders: vi.fn(),
      saveFolders: vi.fn(),
      moveToFolder: vi.fn(),
    };
    registerGameMapApi(api);

    const panel = useGameMapPanel(ref(5), ref(true));
    await flushPromises();

    await panel.openByMapId(11);
    expect(panel.viewing.value?.id).toBe(1);

    await panel.openByMapId(999);
    expect(panel.error.value).toBe('Эта карта не входит в игру');
  });
});
