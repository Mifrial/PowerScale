import { beforeEach, describe, expect, it } from 'vitest';
import { mockBestiaryPackApi, resetMockBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryPackApi';

describe('mockBestiaryPackApi.findPackPage', () => {
  beforeEach(() => {
    resetMockBestiaryPackApi();
  });

  it('ищет подстроку в имени и коде без учёта регистра', async () => {
    const byName = await mockBestiaryPackApi.findPackPage({ scope: 'shared', query: 'разбой' });
    const byCode = await mockBestiaryPackApi.findPackPage({ scope: 'shared', query: 'BAND' });

    expect(byName.items.map((pack) => pack.id)).toEqual([1]);
    expect(byCode.items.map((pack) => pack.id)).toEqual([1]);
  });

  it('пустой поиск отдаёт все активные паки области', async () => {
    const result = await mockBestiaryPackApi.findPackPage({ scope: 'shared' });

    expect(result.items.map((pack) => pack.id)).toEqual([1]);
  });
});
