import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { resetRegisteredApis } from '@/modules/Core/Engine/init';
import { mockStandeeApi, resetMockStandeeApi } from '@/modules/Roleplay/Standee/Mock/mockStandeeApi';
import { registerStandeeApi } from '@/modules/Roleplay/Standee/init';
import { useStandeeAdminStore } from '@/modules/Roleplay/Standee/Store/standeeAdmin';

describe('useStandeeAdminStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    resetRegisteredApis();
    resetMockStandeeApi();
    registerStandeeApi(mockStandeeApi);
  });

  it('загружает страницу и карточку', async () => {
    const store = useStandeeAdminStore();

    await store.fetchPage({ q: 'дракон', limit: 20, offset: 0 });
    expect(store.total).toBe(1);
    expect(store.packs[0]?.code).toBe('dragonborn');

    await store.fetchPack(1);
    expect(store.current?.title).toBe('Драконид');
  });

  it('создаёт, меняет геометрию и кадр', async () => {
    const store = useStandeeAdminStore();
    const created = await store.createPack({ code: 'warrior', title: 'Воин' });

    expect(created.isActive).toBe(false);
    expect(store.total).toBe(1);

    const updated = await store.updatePack(created.id, { title: 'Воин-мечник', sortOrder: 5 });
    expect(updated.title).toBe('Воин-мечник');
    expect(store.current?.title).toBe('Воин-мечник');

    const withFrame = await store.replaceFrame(created.id, 'front', {
      filePublicId: 'new-front',
      meta: { mode: 'prepared' },
    });
    expect(withFrame.views.front?.publicId).toBe('new-front');
    expect(withFrame.missingViews).not.toContain('front');
  });

  it('снимает с выбора и отключает набор', async () => {
    const store = useStandeeAdminStore();
    await store.fetchPack(1);

    await store.setListed(1, false);
    expect(store.current?.isListed).toBe(false);

    await store.disable(1);
    expect(store.current?.isActive).toBe(false);
    expect(store.current?.isListed).toBe(false);
  });
});
