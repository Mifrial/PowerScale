import { beforeEach, describe, expect, it } from 'vitest';
import { mockBestiaryPackApi, resetMockBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryPackApi';

describe('mockBestiaryPackApi.moveCreature', () => {
  beforeEach(() => {
    resetMockBestiaryPackApi();
  });

  it('переносит вхождение в конец целевой папки', async () => {
    await mockBestiaryPackApi.setCreature(10, 3, null, 0);

    const moved = await mockBestiaryPackApi.moveCreature(10, 2, null);

    expect(moved.sectionCode).toBeNull();
    expect(moved.sortOrder).toBe(1);
    expect(moved.creatureName).toBe('Волк-мутант');
  });

  it('не трогает вхождение, если папка не изменилась', async () => {
    const same = await mockBestiaryPackApi.moveCreature(10, 2, 'rank-and-file');

    expect(same.sectionCode).toBe('rank-and-file');
    expect(same.sortOrder).toBe(0);
  });

  it('несуществующее вхождение — ошибка', async () => {
    await expect(mockBestiaryPackApi.moveCreature(10, 99, null)).rejects.toMatchObject({
      code: 'BESTIARY_NOT_FOUND',
    });
  });
});
