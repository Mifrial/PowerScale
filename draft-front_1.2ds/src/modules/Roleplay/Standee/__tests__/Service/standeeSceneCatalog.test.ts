import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { resetRegisteredApis } from '@/modules/Core/Engine/init';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import type { IStandeeApi } from '@/modules/Roleplay/Standee/Interface/IStandeeApi';
import { registerStandeeApi } from '@/modules/Roleplay/Standee/init';
import { StandeeSceneCatalog } from '@/modules/Roleplay/Standee/Service/StandeeSceneCatalog';
import { useStandeeCatalogStore } from '@/modules/Roleplay/Standee/Store/standeeCatalog';

const packOf = (): StandeePack => ({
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
    offsetX: 2,
    offsetY: -1,
    scale: 110,
  },
  views: {
    front: {
      view: 'front',
      assetId: 1,
      publicId: 'front-id',
      previewPublicId: null,
      width: 208,
      height: 200,
      offsetX: 5,
      offsetY: null,
      scale: 150,
      meta: null,
    },
    back: {
      view: 'back',
      assetId: 2,
      publicId: null,
      previewPublicId: null,
      width: null,
      height: null,
      offsetX: null,
      offsetY: null,
      scale: null,
      meta: null,
    },
  },
  previewPublicId: 'front-id',
  missingViews: ['back'],
  isBroken: false,
  revision: 'rev-1',
});

describe('StandeeSceneCatalog', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    resetRegisteredApis();
  });

  it('переводит набор каталога в форму сцены', async () => {
    registerStandeeApi({ list: async () => [packOf()] } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();
    await store.ensureLoaded();
    const catalog = new StandeeSceneCatalog();

    const pack = catalog.pack('dragonborn');

    expect(pack?.code).toBe('dragonborn');
    expect(pack?.revision).toBe('rev-1');
    expect(pack?.geometry).toEqual({ ...packOf().geometry, scale: 1.1 });
    expect(pack?.views.front).toEqual({ publicId: 'front-id', offsetX: 5, offsetY: null, scale: 1.5 });
    expect(pack?.views.back).toBeUndefined();
  });

  it('не отдаёт кадр без файла и неизвестный набор', async () => {
    registerStandeeApi({ list: async () => [packOf()] } as unknown as IStandeeApi);
    const store = useStandeeCatalogStore();
    await store.ensureLoaded();
    const catalog = new StandeeSceneCatalog();

    expect(catalog.pack('unknown')).toBeNull();
  });

  it('prepare ждёт единственную загрузку каталога', async () => {
    const list = async (): Promise<StandeePack[]> => [packOf()];
    registerStandeeApi({ list } as unknown as IStandeeApi);
    const catalog = new StandeeSceneCatalog();

    await catalog.prepare();

    expect(useStandeeCatalogStore().isLoaded).toBe(true);
  });
});
