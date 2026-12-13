import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { resetRegisteredApis } from '@/modules/Core/Engine/init';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import type { IStandeeApi } from '@/modules/Roleplay/Standee/Interface/IStandeeApi';
import { registerStandeeApi } from '@/modules/Roleplay/Standee/init';
import { useStandeeCatalogStore } from '@/modules/Roleplay/Standee/Store/standeeCatalog';

/** Набор с полной геометрией и одним кадром — для проверок стора. */
const packOf = (overrides: Partial<StandeePack> = {}): StandeePack => ({
  id: 1,
  code: 'dragonborn',
  title: 'Драконид',
  sortOrder: 0,
  isActive: true,
  isListed: true,
  geometry: {
    canvasWidth: 208,
    canvasHeight: 200,
    anchorX: 104,
    anchorY: 192,
    designHeight: 180,
    offsetX: 0,
    offsetY: 0,
    scale: 1,
  },
  views: {
    front: {
      view: 'front',
      assetId: 1,
      publicId: 'front-id',
      previewPublicId: null,
      width: 208,
      height: 200,
      offsetX: null,
      offsetY: null,
      scale: null,
      meta: null,
    },
  },
  previewPublicId: 'front-id',
  missingViews: [],
  isBroken: false,
  revision: 'rev-1',
  ...overrides,
});

describe('useStandeeCatalogStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    resetRegisteredApis();
  });

  it('загружает наборы и отдаёт их по коду', async () => {
    registerStandeeApi({ list: async () => [packOf()] } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    await store.load();

    expect(store.isLoaded).toBe(true);
    expect(store.error).toBeNull();
    expect(store.byCode.get('dragonborn')?.title).toBe('Драконид');
    expect(store.byCode.get('unknown')).toBeUndefined();
  });

  it('снятый с выбора набор остаётся в каталоге для сцены', async () => {
    registerStandeeApi({ list: async () => [packOf({ isListed: false })] } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    await store.load();

    expect(store.listed).toHaveLength(0);
    expect(store.byCode.get('dragonborn')).toBeDefined();
  });

  it('ensureLoaded не повторяет запрос после успеха', async () => {
    const list = vi.fn(async () => [packOf()]);
    registerStandeeApi({ list } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    await store.ensureLoaded();
    await store.ensureLoaded();

    expect(list).toHaveBeenCalledTimes(1);
  });

  it('дедуплицирует одновременные вызовы', async () => {
    let resolveList: (packs: StandeePack[]) => void = () => undefined;
    const list = vi.fn(
      () =>
        new Promise<StandeePack[]>((resolve) => {
          resolveList = resolve;
        }),
    );
    registerStandeeApi({ list } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    const first = store.ensureLoaded();
    const second = store.ensureLoaded();
    expect(list).toHaveBeenCalledTimes(1);

    resolveList([packOf()]);
    await Promise.all([first, second]);
    expect(store.isLoaded).toBe(true);
  });

  it('не подменяет каталог при неизменившейся ревизии', async () => {
    const list = vi.fn(async () => [packOf()]);
    registerStandeeApi({ list } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    await store.load();
    const loaded = store.packs;
    await store.load();

    expect(store.packs).toBe(loaded);
    expect(list).toHaveBeenCalledTimes(2);
  });

  it('применяет новый каталог при смене ревизии', async () => {
    const list = vi
      .fn<() => Promise<StandeePack[]>>()
      .mockResolvedValueOnce([packOf()])
      .mockResolvedValueOnce([packOf({ revision: 'rev-2', title: 'Драконид новый' })]);
    registerStandeeApi({ list } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    await store.load();
    await store.load();

    expect(store.revision).toContain('rev-2');
    expect(store.byCode.get('dragonborn')?.title).toBe('Драконид новый');
  });

  it('сохраняет ошибку загрузки и не повторяет запрос сам', async () => {
    const list = vi
      .fn<() => Promise<StandeePack[]>>()
      .mockRejectedValueOnce(new Error('boom'))
      .mockResolvedValueOnce([packOf()]);
    registerStandeeApi({ list } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();

    await store.ensureLoaded();
    expect(store.error).toBe('boom');
    expect(store.isLoaded).toBe(false);

    await store.ensureLoaded();
    expect(list).toHaveBeenCalledTimes(1);

    await store.load();
    expect(store.error).toBeNull();
    expect(store.isLoaded).toBe(true);
  });
});
