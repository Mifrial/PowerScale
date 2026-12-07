import { beforeEach, describe, expect, it } from 'vitest';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { IAssetApi } from '@/modules/Library/Asset/Interface/IAssetApi';
import type { IFileApi } from '@/modules/Core/File/Interface/IFileApi';
import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { registerFileApi } from '@/modules/Core/File/init';
import { registerAssetApi } from '@/modules/Library/Asset/init';
import { useMapDraft } from '@/modules/Roleplay/Map/Composables/useMapDraft';
import { useMapSymbols } from '@/modules/Roleplay/Map/Composables/useMapSymbols';

const fileApi: IFileApi = {
  upload: () => Promise.reject(new Error('unused')),
  findPage: () => Promise.reject(new Error('unused')),
  findOwnImages: () => Promise.reject(new Error('unused')),
  get: () => Promise.reject(new Error('unused')),
  getViewUrl: (publicId) => `/api/file/${publicId}`,
};

function detail(): MapDetail {
  return {
    id: 1,
    ownerId: 1,
    name: 'Аустан',
    description: '',
    visibility: 'private',
    folderCode: '',
    fillOpacity: 55,
    isArchived: false,
    version: 1,
    updatedBy: 1,
    createdAt: 0,
    updatedAt: 0,
    canEdit: true,
    variants: [
      {
        id: 1,
        label: 'Основная',
        fromMinutes: null,
        sortOrder: 0,
        baseFile: null,
        millimetersPerPixel: 1000,
        isDefault: true,
      },
    ],
    nodes: [],
    areas: [],
    groups: [],
    lines: [],
    symbols: [],
  };
}

function asset(overrides: Partial<AssetItem> = {}): AssetItem {
  return {
    id: 7,
    collectionModule: 'Roleplay/Map',
    collectionCode: 'symbols',
    collectionTitle: 'Символы карт',
    filePublicId: 'pub-tree',
    previewPublicId: null,
    originalName: 'tree.webp',
    name: 'Кипарис',
    meta: { code: 'tree.cypress-01', kind: 'tree', size: 100 },
    width: 512,
    height: 512,
    contentBox: null,
    mime: 'image/webp',
    size: 1000,
    isShared: true,
    ownerId: null,
    isArchived: false,
    createdAt: 0,
    ...overrides,
  };
}

const assetApi: IAssetApi = {
  findPage: (query) =>
    Promise.resolve({
      items: query.scope === 'shared' ? [asset()] : [],
      total: query.scope === 'shared' ? 1 : 0,
    }),
  create: () => Promise.reject(new Error('unused')),
  update: () => Promise.reject(new Error('unused')),
  replaceFile: () => Promise.reject(new Error('unused')),
  archive: () => Promise.reject(new Error('unused')),
};

const mountains: AssetItem[] = [1, 2, 3].map((index) =>
  asset({
    id: 30 + index,
    name: `Гора ${index}`,
    meta: { code: `mountain.peak-0${index}`, kind: 'mountain', size: 120 },
  }),
);
const ridge = asset({
  id: 34,
  name: 'Горный хребет',
  meta: { code: 'mountain.ridge-01', kind: 'mountain', brush: 'mountain-range', size: 100 },
});
const mountainLibrary = [...mountains, ridge];

const mountainApi: IAssetApi = {
  findPage: (query) =>
    Promise.resolve({
      items: query.scope === 'shared' ? mountainLibrary : [],
      total: query.scope === 'shared' ? mountainLibrary.length : 0,
    }),
  create: () => Promise.reject(new Error('unused')),
  update: () => Promise.reject(new Error('unused')),
  replaceFile: () => Promise.reject(new Error('unused')),
  archive: () => Promise.reject(new Error('unused')),
};

/** Библиотека из одного ассета: пишет шаблон и запоминает вызовы `update`. */
function templateApi(
  item: AssetItem,
  onUpdate?: (id: number, name: string, meta?: Record<string, unknown>) => void,
): IAssetApi {
  return {
    findPage: (query) => {
      const matches = query.scope === (item.isShared ? 'shared' : 'personal');

      return Promise.resolve({ items: matches ? [item] : [], total: matches ? 1 : 0 });
    },
    create: () => Promise.reject(new Error('unused')),
    update: (id, name, meta) => {
      onUpdate?.(id, name, meta);

      return Promise.resolve({ ...item, name, meta: meta ?? item.meta });
    },
    replaceFile: () => Promise.reject(new Error('unused')),
    archive: () => Promise.reject(new Error('unused')),
  };
}

function setup(areas: MapArea[] = []) {
  const value = detail();
  value.areas = areas;
  const draft = useMapDraft();
  draft.setBaseline(value);
  const symbols = useMapSymbols({ map: draft.draft, draft });

  return { draft, symbols };
}

describe('useMapSymbols', () => {
  beforeEach(() => {
    registerFileApi(fileApi);
  });

  it('ставит штамп кликом и отменяет жест одним шагом истории', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());

    symbols.onPointerDown([50, 60]);
    symbols.onPointerUp();

    expect(draft.draft.value?.symbols).toHaveLength(1);
    expect(draft.draft.value?.symbols[0]).toMatchObject({ assetId: 7, x: 50, y: 60, scale: 100 });
    expect(draft.canUndo.value).toBe(true);

    draft.undo();
    expect(draft.draft.value?.symbols).toHaveLength(0);
  });

  it('мажет с шагом кисти и не ставит лишних отпечатков', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());

    symbols.onPointerDown([0, 0]);
    symbols.onPointerMove([200, 0]);
    symbols.onPointerUp();

    expect(draft.draft.value?.symbols.map((symbol) => symbol.x)).toEqual([0, 60, 120, 180]);

    draft.undo();
    expect(draft.draft.value?.symbols).toHaveLength(0);
  });

  it('выбирает существующий штамп и переносит его', () => {
    const { draft, symbols } = setup();
    const id = draft.addSymbol({
      assetId: 7,
      assetPublicId: null,
      assetMeta: { code: 'tree.cypress-01', kind: 'tree', size: 100 },
      x: 100,
      y: 100,
      scale: 100,
      rotation: 0,
      mirror: 'none',
    });

    symbols.onPointerDown([100, 50]);
    expect(symbols.selectedId.value).toBe(id);
    expect(symbols.liveSymbol.value?.id).toBe(id);
    symbols.onPointerMove([150, 80]);
    symbols.onPointerUp();

    expect(draft.draft.value?.symbols[0]).toMatchObject({ x: 150, y: 130 });
    expect(symbols.liveSymbol.value).toBeNull();
  });

  it('меняет параметры выбранного штампа и удаляет его', () => {
    const { draft, symbols } = setup();
    const id = draft.addSymbol({
      assetId: 7,
      assetPublicId: null,
      assetMeta: { code: 'tree.cypress-01', kind: 'tree', size: 100 },
      x: 100,
      y: 100,
      scale: 100,
      rotation: 0,
      mirror: 'none',
    });
    symbols.select(id);

    symbols.updateSelected({ scale: 250, rotation: 95 });
    expect(draft.draft.value?.symbols[0]).toMatchObject({ scale: 250, rotation: 95 });

    symbols.removeSelected();
    expect(draft.draft.value?.symbols).toHaveLength(0);
    expect(symbols.selectedId.value).toBeNull();
  });

  it('рассыпает пресет по области и отменяет всю рассыпку', async () => {
    registerAssetApi(assetApi);
    const area: MapArea = {
      id: 10,
      layer: 'surface',
      color: '#6f8f4f',
      decor: {},
      speed: 50,
      label: 'Лес',
      nodeId: null,
      groupId: null,
      sortOrder: 0,
      shapes: [
        {
          variantId: 1,
          path: [
            [0, 0],
            [400, 0],
            [400, 400],
            [0, 400],
          ],
          handles: [],
          isPresent: true,
        },
      ],
    };
    const { draft, symbols } = setup([area]);

    const count = await symbols.scatterArea(area, { preset: 'forest-cypress', density: 20, seed: 1 });

    expect(count).toBeGreaterThan(50);
    expect(draft.draft.value?.symbols).toHaveLength(count);
    expect(draft.draft.value?.symbols.every((symbol) => symbol.assetId === 7)).toBe(true);
    // Рассыпка не крупнее заданного размера и не зеркалит запечённый свет.
    expect(
      draft.draft.value?.symbols.every(
        (symbol) => symbol.scale >= 80 && symbol.scale <= 100 && symbol.mirror === 'none',
      ),
    ).toBe(true);
    expect(symbols.lastScatter.value).toContain(String(count));

    draft.undo();
    expect(draft.draft.value?.symbols).toHaveLength(0);
  });

  it('выбирает штамп в режиме выбора и не ставит второй', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([50, 60]);
    symbols.onPointerUp();
    symbols.select(null);
    const before = draft.draft.value?.symbols.length ?? 0;

    symbols.onPointerDown([50, 60], false, true);
    symbols.onPointerUp();

    expect(symbols.selectedId.value).toBe(draft.draft.value?.symbols[0].id);
    expect(draft.draft.value?.symbols).toHaveLength(before);
  });

  it('кисть-набор ставит случайные варианты группы и не повторяет соседние', async () => {
    registerAssetApi(mountainApi);
    const { draft, symbols } = setup();
    await symbols.load();

    symbols.pickGroup('mountain');
    expect(symbols.brushGroup.value).toBe('mountain');
    expect(symbols.asset.value?.meta?.kind).toBe('mountain');

    for (let index = 0; index < 6; index += 1) {
      symbols.onPointerDown([index * 400, 100]);
      symbols.onPointerUp();
    }

    const placed = draft.draft.value?.symbols ?? [];
    expect(placed).toHaveLength(6);
    expect(placed.every((symbol) => symbol.assetMeta.kind === 'mountain')).toBe(true);
    // Хребет в группу одиночных гор не входит, хотя вид у него тот же.
    expect(placed.every((symbol) => symbol.assetId !== ridge.id)).toBe(true);
    expect(new Set(placed.map((symbol) => symbol.assetId)).size).toBeGreaterThan(1);
    for (let index = 1; index < placed.length; index += 1) {
      expect(placed[index].assetId).not.toBe(placed[index - 1].assetId);
    }

    // Одиночный штамп снимает набор и ставит только себя.
    symbols.pick(asset());
    expect(symbols.brushGroup.value).toBeNull();
  });

  it('меняет высоту штампа в пикселях и рисует контур', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([50, 60]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.setSelectedHeight(150);
    expect(draft.draft.value?.symbols[0].scale).toBe(150);
    symbols.setSelectedHeight(100);

    symbols.beginFootprint();
    expect(symbols.footprintEditing.value).toBe(true);
    symbols.addFootprintPoint([30, 80]);
    symbols.addFootprintPoint([70, 80]);
    symbols.addFootprintPoint([50, 120]);
    expect(symbols.footprintPreview.value).toHaveLength(3);
    symbols.finishFootprint();

    expect(symbols.footprintEditing.value).toBe(false);
    expect(draft.draft.value?.symbols[0].footprint).toEqual([
      [-20, 20],
      [20, 20],
      [0, 60],
    ]);

    symbols.clearFootprint();
    expect(draft.draft.value?.symbols[0].footprint).toBeNull();
  });

  it('ведёт землю и тень отдельными контурами и стартует их с силуэта', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([50, 60]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.beginFootprint();
    symbols.addFootprintPoint([30, 80]);
    symbols.addFootprintPoint([70, 80]);
    symbols.addFootprintPoint([50, 120]);
    symbols.finishFootprint();
    const silhouette = draft.draft.value?.symbols[0].footprint;

    symbols.beginFootprint('trampled');
    expect(symbols.footprintPreview.value).toHaveLength(3);
    symbols.setFootprintPoint(0, [20, 70]);
    symbols.finishFootprint();

    expect(draft.draft.value?.symbols[0].trampledFootprint).toEqual([
      [-30, 10],
      [20, 20],
      [0, 60],
    ]);
    expect(draft.draft.value?.symbols[0].footprint).toEqual(silhouette);

    symbols.beginFootprint('shadow');
    symbols.finishFootprint();

    expect(draft.draft.value?.symbols[0].shadowFootprint).toEqual(silhouette);
  });

  it('тянет вершину, хотя черновик развёрнут в кривую', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 120]);
    symbols.addFootprintPoint([120, 120]);
    symbols.addFootprintPoint([100, 160]);
    // Ручка разворачивает черновик в десятки точек: индекс вершины и индекс
    // точки кривой больше не совпадают.
    symbols.setFootprintHandle(1, 'out', [130, 130]);
    expect(symbols.footprintPreview.value.length).toBeGreaterThan(symbols.footprintAnchors.value.length);

    symbols.setFootprintPoint(0, [70, 110]);

    expect(symbols.footprintAnchors.value[0]).toEqual([70, 110]);
    expect(symbols.footprintAnchors.value[1]).toEqual([120, 120]);
  });

  it('сглаживает черновик по запросу и разгибает его обратно в углы', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 100]);
    symbols.addFootprintPoint([100, 80]);
    symbols.addFootprintPoint([120, 100]);
    symbols.addFootprintPoint([100, 120]);

    // По умолчанию клики дают многоугольник: ручек нет.
    const isCorner = (handle: { point: number[]; in: number[]; out: number[] }): boolean =>
      handle.in[0] === handle.point[0] &&
      handle.in[1] === handle.point[1] &&
      handle.out[0] === handle.point[0] &&
      handle.out[1] === handle.point[1];
    expect(symbols.footprintHandlesWorld.value.every(isCorner)).toBe(true);

    symbols.smoothFootprint();
    const smooth = symbols.footprintHandlesWorld.value;
    expect(smooth.some((handle) => !isCorner(handle))).toBe(true);
    expect(symbols.footprintPreview.value.length).toBeGreaterThan(symbols.footprintAnchors.value.length);

    symbols.cornerFootprint();
    expect(symbols.footprintHandlesWorld.value.every(isCorner)).toBe(true);

    symbols.finishFootprint();
    const handles = draft.draft.value?.symbols[0].footprintHandles ?? [];
    expect(handles).toHaveLength(4);
    expect(handles.every((handle) => handle.in[0] === 0 && handle.in[1] === 0)).toBe(true);
  });

  it('начинает контур с нуля и не добавляет дубль на двойном клике', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 100]);
    symbols.addFootprintPoint([80, 100]);
    expect(symbols.footprintAnchors.value).toHaveLength(1);

    symbols.resetFootprintDraft();
    expect(symbols.footprintAnchors.value).toHaveLength(0);

    symbols.addFootprintPoint([80, 100]);
    symbols.addFootprintPoint([120, 100]);
    symbols.addFootprintPoint([100, 120]);
    symbols.finishFootprint();

    expect(draft.draft.value?.symbols[0].footprint).toEqual([
      [-20, 0],
      [20, 0],
      [0, 20],
    ]);
  });

  it('новый штамп наследует контуры-шаблоны ассета', async () => {
    const footprint: MapPoint[] = [
      [-20, 20],
      [20, 20],
      [0, 60],
    ];
    const front: MapPoint[] = [
      [-30, 10],
      [30, 10],
      [0, 50],
    ];
    const trampled: MapPoint[] = [
      [-40, 15],
      [40, 15],
      [0, 60],
    ];
    const shadow: MapPoint[] = [
      [-35, 20],
      [35, 20],
      [10, 70],
    ];
    const item = asset({
      id: 41,
      name: 'Гора с шаблоном',
      filePublicId: 'pub-mountain',
      isShared: false,
      ownerId: 1,
      meta: {
        code: 'mountain.peak-01',
        kind: 'mountain',
        size: 120,
        footprint,
        front,
        trampledFootprint: trampled,
        shadowFootprint: shadow,
      },
    });
    registerAssetApi(templateApi(item));
    const { draft, symbols } = setup();
    await symbols.load();
    symbols.pick(symbols.items.value[0]);

    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();

    expect(draft.draft.value?.symbols[0].footprint).toEqual(footprint);
    expect(draft.draft.value?.symbols[0].front).toEqual(front);
    expect(draft.draft.value?.symbols[0].trampledFootprint).toEqual(trampled);
    expect(draft.draft.value?.symbols[0].shadowFootprint).toEqual(shadow);
    expect(draft.draft.value?.symbols[0].footprintHandles).toEqual([
      { in: [0, 0], out: [0, 0] },
      { in: [0, 0], out: [0, 0] },
      { in: [0, 0], out: [0, 0] },
    ]);
  });

  it('двигает ручки контура и сохраняет их вместе с вершинами', () => {
    const { draft, symbols } = setup();
    symbols.pick(asset());
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 120]);
    symbols.addFootprintPoint([120, 120]);
    symbols.addFootprintPoint([100, 160]);
    symbols.setFootprintHandle(0, 'out', [80, 100]);
    symbols.finishFootprint();

    const symbol = draft.draft.value?.symbols[0];
    expect(symbol?.footprint).toEqual([
      [-20, 20],
      [20, 20],
      [0, 60],
    ]);
    expect(symbol?.footprintHandles?.[0]).toEqual({ in: [0, 20], out: [0, -20] });
    expect(symbol?.footprintHandles?.[1]).toEqual({ in: [0, 0], out: [0, 0] });
  });

  it('битые контуры-шаблоны не попадают в штамп', async () => {
    const item = asset({
      id: 42,
      filePublicId: 'pub-mountain',
      isShared: false,
      ownerId: 1,
      meta: {
        code: 'mountain.peak-02',
        kind: 'mountain',
        size: 120,
        footprint: [
          [0, 0],
          [10, 10],
        ],
        front: 'nope',
      },
    });
    registerAssetApi(templateApi(item));
    const { draft, symbols } = setup();
    await symbols.load();
    symbols.pick(symbols.items.value[0]);

    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();

    expect(draft.draft.value?.symbols[0].footprint).toBeNull();
    expect(draft.draft.value?.symbols[0].front).toBeNull();
  });

  it('запоминает контуры штампа в шаблоне личного ассета', async () => {
    const calls: { id: number; name: string; meta?: Record<string, unknown> }[] = [];
    const item = asset({
      id: 43,
      name: 'Гора',
      filePublicId: 'pub-mountain',
      isShared: false,
      ownerId: 1,
      meta: { code: 'mountain.peak-01', kind: 'mountain', size: 120 },
    });
    registerAssetApi(templateApi(item, (id, name, meta) => calls.push({ id, name, meta })));
    const { draft, symbols } = setup();
    await symbols.load();
    symbols.pick(symbols.items.value[0]);
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);
    expect(symbols.canSaveTemplate.value).toBe(true);

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 120]);
    symbols.addFootprintPoint([120, 120]);
    symbols.addFootprintPoint([100, 160]);
    symbols.finishFootprint();
    expect(await symbols.saveContourToAsset('base')).toBe(true);

    symbols.beginFootprint('front');
    symbols.addFootprintPoint([70, 110]);
    symbols.addFootprintPoint([130, 110]);
    symbols.addFootprintPoint([100, 150]);
    symbols.finishFootprint();
    expect(await symbols.saveContourToAsset('front')).toBe(true);

    expect(calls).toHaveLength(2);
    expect(calls[0].id).toBe(43);
    expect(calls[0].name).toBe('Гора');
    expect(calls[0].meta).toMatchObject({
      kind: 'mountain',
      size: 120,
      footprint: [
        [-20, 20],
        [20, 20],
        [0, 60],
      ],
    });
    expect(calls[1].meta).toMatchObject({
      footprint: [
        [-20, 20],
        [20, 20],
        [0, 60],
      ],
      front: [
        [-30, 10],
        [30, 10],
        [0, 50],
      ],
    });
    // Кисть сразу видит новый шаблон: обновлённый ассет заменил элемент палитры.
    expect(symbols.items.value[0].meta).toMatchObject({
      front: [
        [-30, 10],
        [30, 10],
        [0, 50],
      ],
    });
  });

  it('сохраняет силуэт, землю и тень одним шаблоном', async () => {
    const calls: { id: number; name: string; meta?: Record<string, unknown> }[] = [];
    const item = asset({
      id: 45,
      name: 'Город',
      filePublicId: 'pub-city',
      isShared: false,
      ownerId: 1,
      meta: { code: 'city.test-01', kind: 'tree', size: 180 },
    });
    registerAssetApi(templateApi(item, (id, name, meta) => calls.push({ id, name, meta })));
    const { draft, symbols } = setup();
    await symbols.load();
    symbols.pick(symbols.items.value[0]);
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);
    symbols.updateSelected({ trampled: true });

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 120]);
    symbols.addFootprintPoint([120, 120]);
    symbols.addFootprintPoint([100, 160]);
    symbols.finishFootprint();
    symbols.beginFootprint('trampled');
    symbols.setFootprintPoint(0, [70, 110]);
    symbols.finishFootprint();
    symbols.beginFootprint('shadow');
    symbols.finishFootprint();

    expect(await symbols.saveSymbolTemplate()).toBe(true);
    expect(calls).toHaveLength(1);
    expect(calls[0].meta).toMatchObject({
      kind: 'tree',
      trampled: true,
      footprint: [
        [-20, 20],
        [20, 20],
        [0, 60],
      ],
      trampledFootprint: [
        [-30, 10],
        [20, 20],
        [0, 60],
      ],
      shadowFootprint: [
        [-20, 20],
        [20, 20],
        [0, 60],
      ],
    });
  });

  it('общий ассет без bypass не перезаписывает шаблон', async () => {
    let updated = false;
    const item = asset({
      id: 44,
      filePublicId: 'pub-mountain',
      isShared: true,
      ownerId: null,
      meta: { code: 'mountain.peak-01', kind: 'mountain', size: 120 },
    });
    registerAssetApi(templateApi(item, () => (updated = true)));
    const { draft, symbols } = setup();
    await symbols.load();
    symbols.pick(symbols.items.value[0]);
    symbols.onPointerDown([100, 100]);
    symbols.onPointerUp();
    symbols.select(draft.draft.value?.symbols[0].id ?? null);

    symbols.beginFootprint();
    symbols.addFootprintPoint([80, 120]);
    symbols.addFootprintPoint([120, 120]);
    symbols.addFootprintPoint([100, 160]);
    symbols.finishFootprint();

    expect(symbols.canSaveTemplate.value).toBe(false);
    expect(await symbols.saveContourToAsset('base')).toBe(false);
    expect(updated).toBe(false);
    expect(symbols.error.value).toContain('права администратора');
  });
});
