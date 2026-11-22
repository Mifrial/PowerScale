import { beforeEach, describe, expect, it } from 'vitest';
import { mockBestiaryPackApi, resetMockBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryPackApi';

describe('mockBestiaryPackApi.findVariationCandidates', () => {
  beforeEach(() => {
    resetMockBestiaryPackApi();
  });

  it('отдаёт только существа пары мир/ревизия и без уже добавленных', async () => {
    const revisionTwo = await mockBestiaryPackApi.findVariationCandidates({ variationId: 10 });
    expect(revisionTwo.items.map((creature) => creature.id)).toEqual([3]);

    const revisionThree = await mockBestiaryPackApi.findVariationCandidates({ variationId: 11 });
    expect(revisionThree.items.map((creature) => creature.id)).toEqual([4]);
  });

  it('учитывает поиск по имени', async () => {
    const result = await mockBestiaryPackApi.findVariationCandidates({ variationId: 10, query: 'Медведь' });

    expect(result.items.map((creature) => creature.name)).toEqual(['Медведь']);
  });
});
