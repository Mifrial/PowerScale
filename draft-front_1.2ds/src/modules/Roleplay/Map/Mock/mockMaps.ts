import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapFindPageQuery } from '@/modules/Roleplay/Map/Dto/MapFindPageQuery';
import type { MapFolder } from '@/modules/Roleplay/Map/Dto/MapFolder';
import type { MapLibrariesQuery } from '@/modules/Roleplay/Map/Dto/MapLibrariesQuery';
import type { MapLibrary } from '@/modules/Roleplay/Map/Dto/MapLibrary';
import type { MapLibraryCatalogItem } from '@/modules/Roleplay/Map/Dto/MapLibraryCatalogItem';
import type { MapLibraryPage } from '@/modules/Roleplay/Map/Dto/MapLibraryPage';
import type { MapLibraryQuery } from '@/modules/Roleplay/Map/Dto/MapLibraryQuery';
import type { MapLibraryView } from '@/modules/Roleplay/Map/Dto/MapLibraryView';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';
import type { MapPage } from '@/modules/Roleplay/Map/Dto/MapPage';
import type { MapRoute } from '@/modules/Roleplay/Map/Dto/MapRoute';
import type { MapSaveResult } from '@/modules/Roleplay/Map/Dto/MapSaveResult';
import type { MapSnapshot } from '@/modules/Roleplay/Map/Dto/MapSnapshot';
import type { SaveMapData } from '@/modules/Roleplay/Map/Dto/SaveMapData';
import type { SaveMapLibraryData } from '@/modules/Roleplay/Map/Dto/SaveMapLibraryData';
import type { RouteMapData } from '@/modules/Roleplay/Map/Dto/RouteMapData';
import { MapApiError } from '@/modules/Roleplay/Map/Service/MapApiError';
import { MapRouteGrid } from '@/modules/Roleplay/Map/Service/MapRouteGrid';
import { mapGeometryService } from '@/modules/Roleplay/Map/Service/Instance/mapGeometryService';

const CURRENT_USER_ID = 1;

let nextId = 100;

const nowSeconds = (): number => Math.floor(Date.now() / 1000);

const libraries: MapLibrary[] = [
  {
    ownerId: CURRENT_USER_ID,
    name: 'Библиотека карт',
    description: 'Демонстрационная библиотека.',
    visibility: 'public',
    isOwner: true,
    canEdit: true,
    createdAt: nowSeconds() - 864000,
    updatedAt: nowSeconds() - 3600,
  },
];

const folders: MapFolder[] = [
  {
    code: 'cities',
    name: 'Города',
    description: '',
    parentCode: '',
    sortOrder: 0,
    icon: 'mdi-city',
    visibility: 'public',
  },
  {
    code: 'dungeons',
    name: 'Подземелья',
    description: '',
    parentCode: '',
    sortOrder: 1,
    icon: 'mdi-cave',
    visibility: 'private',
    count: 0,
  },
];

const maps: MapDetail[] = [
  {
    id: 1,
    ownerId: CURRENT_USER_ID,
    name: 'Аустан',
    description: 'Город на перекрёстке трактов. Демонстрационная карта.',
    visibility: 'public',
    folderCode: 'cities',
    fillOpacity: 55,
    isArchived: false,
    version: 3,
    updatedBy: CURRENT_USER_ID,
    createdAt: nowSeconds() - 864000,
    updatedAt: nowSeconds() - 3600,
    canEdit: true,
    variants: [
      {
        id: 1,
        label: 'До войны',
        fromMinutes: null,
        sortOrder: 0,
        baseFile: { publicId: 'demo-austan', width: 1200, height: 900 },
        millimetersPerPixel: 1900,
        isDefault: true,
      },
    ],
    nodes: [
      {
        id: 1,
        name: 'Базар',
        shortInfo: 'Шумный базар в центре города.',
        publicInfo: 'Здесь торгуют всем, что привозят с трактов.',
        gmInfo: 'Под базаром есть старый подвал контрабандистов.',
        linkedMapId: null,
        linkedMap: null,
        icon: 'mdi-storefront-outline',
        placements: [{ variantId: 1, x: 300, y: 320, isPresent: true, labelOverride: '' }],
      },
      {
        id: 2,
        name: 'Ратуша',
        shortInfo: 'Каменное здание городского совета.',
        publicInfo: 'Совет собирается по праздникам.',
        gmInfo: 'Архив совета хранит карты старых границ.',
        linkedMapId: null,
        linkedMap: null,
        icon: 'mdi-bank-outline',
        placements: [{ variantId: 1, x: 620, y: 260, isPresent: true, labelOverride: '' }],
      },
      {
        id: 3,
        name: 'Северные ворота',
        shortInfo: 'Ворота на тракт к перевалу.',
        publicInfo: 'Стража проверяет всех, кто входит в город.',
        gmInfo: 'Ночью ворота закрыты, но у стражи есть цена.',
        linkedMapId: null,
        linkedMap: null,
        icon: 'mdi-gate',
        placements: [{ variantId: 1, x: 880, y: 520, isPresent: true, labelOverride: '' }],
      },
      {
        id: 4,
        name: 'Склады',
        shortInfo: 'Пакгаузы купеческих домов.',
        publicInfo: 'Часть складов арендует гильдия.',
        gmInfo: 'В одном из складов спрятан груз без хозяина.',
        linkedMapId: null,
        linkedMap: null,
        icon: 'mdi-package-variant-closed',
        placements: [{ variantId: 1, x: 240, y: 620, isPresent: true, labelOverride: '' }],
      },
      {
        id: 5,
        name: 'Южный тракт',
        shortInfo: 'Дорога к портовым деревням.',
        publicInfo: 'По тракту идут караваны.',
        gmInfo: 'Караваны часто пропадают на третьем перегоне.',
        linkedMapId: 2,
        linkedMap: null,
        icon: 'mdi-road-variant',
        placements: [{ variantId: 1, x: 1050, y: 700, isPresent: true, labelOverride: '' }],
      },
      {
        id: 6,
        name: '',
        shortInfo: '',
        publicInfo: '',
        gmInfo: '',
        linkedMapId: null,
        linkedMap: null,
        icon: '',
        placements: [{ variantId: 1, x: 480, y: 380, isPresent: true, labelOverride: '' }],
      },
      {
        id: 7,
        name: '',
        shortInfo: '',
        publicInfo: '',
        gmInfo: '',
        linkedMapId: null,
        linkedMap: null,
        icon: '',
        placements: [{ variantId: 1, x: 700, y: 600, isPresent: true, labelOverride: '' }],
      },
    ],
    groups: [],
    areas: [
      {
        id: 1,
        layer: 'surface',
        color: '#c9b79c',
        stroke: '#857a67',
        strokeWidth: 2,
        decor: {},
        speed: 8000,
        label: 'Базарная площадь',
        nodeId: 1,
        groupId: null,
        sortOrder: 0,
        shapes: [
          {
            variantId: 1,
            path: [
              [250, 270],
              [350, 270],
              [350, 370],
              [250, 370],
            ],
            handles: [],
            isPresent: true,
          },
        ],
      },
      {
        id: 2,
        layer: 'object',
        color: '#9e9e9e',
        stroke: '#6a6a6a',
        strokeWidth: 2,
        decor: {},
        speed: 0,
        label: 'Ратуша',
        nodeId: 2,
        groupId: null,
        sortOrder: 0,
        shapes: [
          {
            variantId: 1,
            path: [
              [570, 220],
              [670, 220],
              [670, 300],
              [570, 300],
            ],
            handles: [],
            isPresent: true,
          },
        ],
      },
      {
        id: 3,
        layer: 'object',
        color: '#616161',
        stroke: '#3d3d3d',
        strokeWidth: 3,
        decor: {},
        speed: 0,
        label: 'Городская стена',
        nodeId: null,
        groupId: null,
        sortOrder: 1,
        shapes: [
          {
            variantId: 1,
            path: [
              [900, 200],
              [940, 200],
              [940, 800],
              [900, 800],
            ],
            handles: [],
            isPresent: true,
          },
        ],
      },
    ],
    lines: [
      {
        id: 1,
        variantId: 1,
        color: '#3f6f8f',
        speed: 400,
        points: [
          [0, 480],
          [400, 500],
          [800, 470],
          [1200, 510],
        ],
        widths: [28, 34, 30, 24],
        handles: [
          { in: [0, 0], out: [120, 0] },
          { in: [-120, 10], out: [120, -10] },
          { in: [-120, -10], out: [120, 10] },
          { in: [-120, 0], out: [0, 0] },
        ],
        segments: [{ speed: 1000, color: '#b7a98a' }],
        colorBlend: 16,
        decor: {
          depth: 45,
          depthWidth: 85,
          flow: {
            enabled: true,
            speed: 30,
            density: 45,
            opacity: 16,
            color: '#ffffff',
            direction: 1,
            seed: 7,
          },
        },
        label: 'Река',
        isPresent: true,
        sortOrder: 0,
      },
    ],
    symbols: [],
  },
];

function requireMap(mapId: number): MapDetail {
  const map = maps.find((candidate) => candidate.id === mapId);
  if (!map) {
    throw new MapApiError('MAP_NOT_FOUND', 'Карта не найдена');
  }

  return map;
}

function next(): number {
  nextId += 1;

  return nextId;
}

function touch(map: MapDetail): void {
  map.version += 1;
  map.updatedBy = CURRENT_USER_ID;
  map.updatedAt = nowSeconds();
}

function mapVariants(map: MapDetail, snapshot: MapSnapshot): void {
  const variantMap = new Map<number, number>();
  map.variants = snapshot.variants.map((variant) => {
    const id = variant.id > 0 ? variant.id : next();
    variantMap.set(variant.id, id);
    const existing = map.variants.find((candidate) => candidate.id === variant.id);

    return {
      id,
      label: variant.label,
      fromMinutes: variant.fromMinutes,
      sortOrder: variant.sortOrder,
      baseFile: existing?.baseFile ?? null,
      millimetersPerPixel: variant.millimetersPerPixel,
      isDefault: variant.isDefault,
    };
  });

  const nodeMap = new Map<number, number>();
  map.nodes = snapshot.nodes.map((node) => {
    const id = node.id > 0 ? node.id : next();
    nodeMap.set(node.id, id);

    return {
      ...node,
      id,
      placements: node.placements.map((placement) => ({
        ...placement,
        variantId: variantMap.get(placement.variantId) ?? placement.variantId,
      })),
    };
  });

  const groupMap = new Map<number, number>();
  map.groups = snapshot.groups.map((group) => {
    const id = group.id > 0 ? group.id : next();
    groupMap.set(group.id, id);

    return { ...group, id };
  });

  map.areas = snapshot.areas.map((area) => ({
    ...area,
    id: area.id > 0 ? area.id : next(),
    nodeId: area.nodeId === null ? null : (nodeMap.get(area.nodeId) ?? null),
    groupId: area.groupId === null ? null : (groupMap.get(area.groupId) ?? null),
    shapes: area.shapes.map((shape) => ({
      ...shape,
      variantId: variantMap.get(shape.variantId) ?? shape.variantId,
    })),
  }));

  map.lines = snapshot.lines.map((line) => ({
    ...line,
    id: line.id > 0 ? line.id : next(),
    variantId: variantMap.get(line.variantId) ?? line.variantId,
  }));

  map.name = snapshot.name.trim();
  map.description = snapshot.description.trim();
  map.visibility = snapshot.visibility;
  map.fillOpacity = snapshot.fillOpacity;
}

export async function mockFindMapPage(query: MapFindPageQuery): Promise<MapPage> {
  const ownerId = query.ownerId ?? CURRENT_USER_ID;
  const search = (query.q ?? '').trim().toLowerCase();
  const items = maps
    .filter((map) => map.isArchived === (query.isArchived ?? false))
    .filter((map) => map.ownerId === ownerId)
    .filter((map) => (ownerId === CURRENT_USER_ID ? true : map.visibility === 'public'))
    .filter((map) => (query.folderCode === undefined ? true : (map.folderCode ?? '') === query.folderCode))
    .filter((map) => (search === '' ? true : map.name.toLowerCase().includes(search)))
    .sort((left, right) => right.updatedAt - left.updatedAt);

  return structuredClone({
    items: items.slice(query.offset, query.offset + query.limit),
    total: items.length,
  });
}

export async function mockGetMapLibrary(query: MapLibraryQuery): Promise<MapLibraryView> {
  const ownerId = query.ownerId ?? CURRENT_USER_ID;
  const library = libraries.find((item) => item.ownerId === ownerId);
  if (!library) {
    throw new MapApiError('MAP_NOT_FOUND', 'Библиотека карт не найдена');
  }
  if (ownerId !== CURRENT_USER_ID && library.visibility !== 'public') {
    throw new MapApiError('MAP_DENIED', 'Библиотека карт закрыта');
  }

  const search = (query.q ?? '').trim().toLowerCase();
  const isArchived = query.isArchived === true;
  const visibleFolders = ownerId === CURRENT_USER_ID ? folders : publicFolderChain(folders);
  const counts: Record<string, number> = {};
  for (const map of maps) {
    if (map.ownerId !== ownerId || map.isArchived !== isArchived) continue;
    if (ownerId !== CURRENT_USER_ID && map.visibility !== 'public') continue;
    const code = map.folderCode ?? '';
    if (ownerId !== CURRENT_USER_ID && code !== '' && !visibleFolders.some((folder) => folder.code === code)) {
      continue;
    }
    if (search !== '' && !map.name.toLowerCase().includes(search)) continue;
    counts[code] = (counts[code] ?? 0) + 1;
  }

  return structuredClone({
    library: { ...library, isOwner: ownerId === CURRENT_USER_ID, canEdit: ownerId === CURRENT_USER_ID },
    folders: visibleFolders.map((folder) => ({ ...folder, count: counts[folder.code] ?? 0 })),
    totalMaps: Object.values(counts).reduce((sum, count) => sum + count, 0),
  });
}

export async function mockSaveMapLibrary(data: SaveMapLibraryData): Promise<MapLibrary> {
  let library = libraries.find((item) => item.ownerId === CURRENT_USER_ID);
  if (!library) {
    library = {
      ownerId: CURRENT_USER_ID,
      name: data.name,
      description: data.description,
      visibility: data.visibility,
      isOwner: true,
      canEdit: true,
      createdAt: nowSeconds(),
      updatedAt: nowSeconds(),
    };
    libraries.push(library);
  }
  library.name = data.name;
  library.description = data.description;
  library.visibility = data.visibility;
  library.updatedAt = nowSeconds();

  return structuredClone(library);
}

export async function mockFindMapLibraries(query: MapLibrariesQuery): Promise<MapLibraryPage> {
  const search = (query.q ?? '').trim().toLowerCase();
  const items: MapLibraryCatalogItem[] = libraries
    .filter((library) => library.visibility === 'public')
    .filter((library) => (search === '' ? true : library.name.toLowerCase().includes(search)))
    .map((library) => ({
      ownerId: library.ownerId,
      name: library.name,
      description: library.description,
      ownerName: library.ownerId === CURRENT_USER_ID ? 'Вы' : `Пользователь #${library.ownerId}`,
      mapCount: maps.filter((map) => map.ownerId === library.ownerId && map.visibility === 'public' && !map.isArchived)
        .length,
      updatedAt: library.updatedAt,
    }))
    .sort((left, right) => right.updatedAt - left.updatedAt);

  return structuredClone({
    items: items.slice(query.offset, query.offset + query.limit),
    total: items.length,
  });
}

export async function mockSaveMapFolders(nextFolders: MapFolder[]): Promise<void> {
  const nextCodes = new Set(nextFolders.map((folder) => folder.code));
  folders.splice(0, folders.length, ...structuredClone(nextFolders));
  for (const map of maps) {
    if ((map.folderCode ?? '') !== '' && !nextCodes.has(map.folderCode)) {
      map.folderCode = '';
    }
  }
}

export async function mockMoveMapToFolder(id: number, folderCode: string): Promise<void> {
  const map = requireMap(id);
  if (folderCode !== '' && !folders.some((folder) => folder.code === folderCode)) {
    throw new MapApiError('MAP_INVALID', 'Папка не найдена');
  }
  map.folderCode = folderCode;
}

/**
 * Оставляет папки с публичной цепочкой предков.
 */
function publicFolderChain(source: readonly MapFolder[]): MapFolder[] {
  const visible = new Set<string>(['']);
  let changed = true;
  while (changed) {
    changed = false;
    for (const folder of source) {
      if (folder.visibility !== 'public' || visible.has(folder.code)) continue;
      if (visible.has(folder.parentCode)) {
        visible.add(folder.code);
        changed = true;
      }
    }
  }

  return source.filter((folder) => visible.has(folder.code));
}

export async function mockGetMap(id: number): Promise<MapDetail> {
  return withLinks(requireMap(id));
}

/** Цель ссылки, видимая текущему пользователю, или null. */
function visibleLinkTarget(mapId: number): MapLinkTarget | null {
  const target = maps.find((candidate) => candidate.id === mapId);
  if (!target) return null;
  if (target.ownerId !== CURRENT_USER_ID && target.visibility !== 'public') return null;

  return { id: target.id, name: target.name, isArchived: target.isArchived };
}

/** Копия карты с разрешёнными ссылками узлов, как это делает сервер. */
function withLinks(map: MapDetail): MapDetail {
  const copy = structuredClone(map);
  for (const node of copy.nodes) {
    node.linkedMap = node.linkedMapId === null ? null : visibleLinkTarget(node.linkedMapId);
  }

  return copy;
}

export async function mockSaveMap(data: SaveMapData): Promise<MapSaveResult> {
  if (data.id === undefined) {
    const map: MapDetail = {
      id: next(),
      ownerId: CURRENT_USER_ID,
      name: data.map.name,
      description: data.map.description,
      visibility: data.map.visibility,
      folderCode: data.folderCode ?? '',
      fillOpacity: data.map.fillOpacity,
      isArchived: false,
      version: 1,
      updatedBy: CURRENT_USER_ID,
      createdAt: nowSeconds(),
      updatedAt: nowSeconds(),
      canEdit: true,
      variants: [],
      nodes: [],
      areas: [],
      groups: [],
      lines: [],
      symbols: [],
    };
    mapVariants(map, data.map);
    maps.push(map);

    return { ...withLinks(map), warnings: [] };
  }

  const map = requireMap(data.id);
  if (!data.force && data.expectedVersion !== map.version) {
    throw new MapApiError('MAP_VERSION_CONFLICT', 'Карту изменили с момента загрузки', {
      currentVersion: map.version,
      updatedAt: map.updatedAt,
      updatedBy: map.updatedBy,
    });
  }

  mapVariants(map, data.map);
  touch(map);

  return { ...withLinks(map), warnings: [] };
}

export async function mockArchiveMap(id: number): Promise<void> {
  const map = requireMap(id);
  map.isArchived = true;
  touch(map);
}

export async function mockRouteMap(data: RouteMapData): Promise<MapRoute> {
  const map = requireMap(data.mapId);
  const variant = map.variants.find((candidate) => candidate.id === data.variantId);
  if (!variant) {
    throw new MapApiError('MAP_NOT_FOUND', 'Вариант карты не найден');
  }
  try {
    const field = new MapRouteGrid(mapGeometryService).build(map, variant);

    return new MapRouteGrid(mapGeometryService).findRoute(
      field,
      [data.fromX, data.fromY],
      [data.toX, data.toY],
      variant.millimetersPerPixel,
    );
  } catch {
    throw new MapApiError('MAP_NO_ROUTE', 'Между точками нет проходимого маршрута');
  }
}
