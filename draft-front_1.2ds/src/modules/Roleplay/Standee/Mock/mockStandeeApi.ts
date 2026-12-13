import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import { STANDEE_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_VIEWS';
import type { StandeeCreateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeCreateRequest';
import type { StandeeFrameWrite } from '@/modules/Roleplay/Standee/Dto/StandeeFrameWrite';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import type { StandeePage } from '@/modules/Roleplay/Standee/Dto/StandeePage';
import type { StandeePageQuery } from '@/modules/Roleplay/Standee/Dto/StandeePageQuery';
import type { StandeeUpdateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeUpdateRequest';
import type { IStandeeApi } from '@/modules/Roleplay/Standee/Interface/IStandeeApi';
import { mockStandeePacks } from '@/modules/Roleplay/Standee/Mock/mockStandeePacks';

let catalog: StandeePack[] = structuredClone(mockStandeePacks);

function refresh(pack: StandeePack): StandeePack {
  const missing = STANDEE_VIEWS.filter((view) => pack.views[view]?.publicId == null);
  const front = pack.views.front;
  pack.missingViews = missing;
  pack.isBroken = missing.length > 0;
  pack.previewPublicId = front?.publicId ?? null;
  pack.revision = `mock:${pack.code}:${Date.now()}:${STANDEE_VIEWS.map((view) => pack.views[view]?.publicId ?? '-').join(',')}`;

  return pack;
}

function findPack(id: number): StandeePack {
  const pack = catalog.find((entry) => entry.id === id);
  if (pack === undefined) throw new Error('Standee is not found');

  return pack;
}

function applyFrame(pack: StandeePack, view: SceneStandeeView, request: StandeeFrameWrite, publicId?: string): void {
  const current = pack.views[view];
  const nextPublicId = publicId ?? current?.publicId ?? null;
  pack.views = {
    ...pack.views,
    [view]: {
      view,
      assetId: request.assetId ?? current?.assetId ?? 0,
      publicId: nextPublicId,
      previewPublicId: current?.previewPublicId ?? null,
      width: current?.width ?? pack.geometry.canvasWidth,
      height: current?.height ?? pack.geometry.canvasHeight,
      offsetX: request.offsetX === undefined ? (current?.offsetX ?? null) : request.offsetX,
      offsetY: request.offsetY === undefined ? (current?.offsetY ?? null) : request.offsetY,
      scale: request.scale === undefined ? (current?.scale ?? null) : request.scale,
      meta: request.meta === undefined ? (current?.meta ?? null) : request.meta,
    },
  };
  refresh(pack);
}

/** Mock-транспорт каталога и админки наборов моделек. */
export const mockStandeeApi: IStandeeApi = {
  async list(): Promise<StandeePack[]> {
    return structuredClone(catalog.filter((pack) => pack.isActive && !pack.isBroken));
  },

  async findPage(query: StandeePageQuery): Promise<StandeePage> {
    const search = query.q?.trim().toLowerCase() ?? '';
    const filtered = catalog.filter((pack) => {
      if (search !== '' && !pack.code.includes(search) && !pack.title.toLowerCase().includes(search)) return false;
      if (query.isActive !== undefined && pack.isActive !== query.isActive) return false;
      if (query.isListed !== undefined && pack.isListed !== query.isListed) return false;

      return true;
    });

    return {
      items: structuredClone(filtered.slice(query.offset, query.offset + query.limit)),
      total: filtered.length,
    };
  },

  async get(id: number): Promise<StandeePack> {
    return structuredClone(findPack(id));
  },

  async create(request: StandeeCreateRequest): Promise<StandeePack> {
    const code = request.code.trim().toLowerCase();
    if (!/^[a-z][a-z0-9-]{0,63}$/.test(code)) throw new Error('Код должен быть латинским slug');
    if (catalog.some((pack) => pack.code === code)) throw new Error('Набор с таким кодом уже есть');
    if (request.title.trim() === '') throw new Error('Название обязательно');

    const nextId = catalog.reduce((maxId, pack) => Math.max(maxId, pack.id), 0) + 1;
    const pack: StandeePack = refresh({
      id: nextId,
      code,
      title: request.title.trim(),
      sortOrder: 0,
      isActive: false,
      isListed: false,
      geometry: {
        canvasWidth: 208,
        canvasHeight: 200,
        anchorX: 104,
        anchorY: 192,
        designHeight: 180,
        offsetX: 0,
        offsetY: 0,
        scale: 100,
      },
      views: {},
      previewPublicId: null,
      missingViews: [...STANDEE_VIEWS],
      isBroken: true,
      revision: '',
    });
    catalog = [...catalog, pack];

    return structuredClone(pack);
  },

  async update(id: number, patch: StandeeUpdateRequest): Promise<StandeePack> {
    const pack = findPack(id);
    if (patch.title !== undefined) pack.title = patch.title.trim();
    if (patch.sortOrder !== undefined) pack.sortOrder = patch.sortOrder;
    if (patch.isActive !== undefined) pack.isActive = patch.isActive;
    if (patch.isListed !== undefined) pack.isListed = patch.isListed;
    if (patch.canvasWidth !== undefined) pack.geometry.canvasWidth = patch.canvasWidth;
    if (patch.canvasHeight !== undefined) pack.geometry.canvasHeight = patch.canvasHeight;
    if (patch.anchorX !== undefined) pack.geometry.anchorX = patch.anchorX;
    if (patch.anchorY !== undefined) pack.geometry.anchorY = patch.anchorY;
    if (patch.designHeight !== undefined) pack.geometry.designHeight = patch.designHeight;
    if (patch.offsetX !== undefined) pack.geometry.offsetX = patch.offsetX;
    if (patch.offsetY !== undefined) pack.geometry.offsetY = patch.offsetY;
    if (patch.scale !== undefined) pack.geometry.scale = patch.scale;
    refresh(pack);

    return structuredClone(pack);
  },

  async setFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { assetId: number },
  ): Promise<StandeePack> {
    const pack = findPack(packId);
    applyFrame(pack, view, request);

    return structuredClone(pack);
  },

  async replaceFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { filePublicId: string },
  ): Promise<StandeePack> {
    const pack = findPack(packId);
    applyFrame(pack, view, request, request.filePublicId);

    return structuredClone(pack);
  },

  async setListed(packId: number, listed: boolean): Promise<StandeePack> {
    const pack = findPack(packId);
    pack.isListed = listed;
    refresh(pack);

    return structuredClone(pack);
  },

  async disable(packId: number): Promise<void> {
    const pack = findPack(packId);
    pack.isActive = false;
    pack.isListed = false;
    refresh(pack);
  },
};

/** Сбрасывает мок-каталог; нужно тестам админки. */
export function resetMockStandeeApi(): void {
  catalog = structuredClone(mockStandeePacks);
}
