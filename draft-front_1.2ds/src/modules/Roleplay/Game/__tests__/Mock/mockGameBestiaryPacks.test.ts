import { beforeEach, describe, expect, it } from 'vitest';
import {
  attachBestiaryPack,
  detachBestiaryPack,
  getBestiaryPacks,
  resetMockGameBestiaryPacks,
} from '@/modules/Roleplay/Game/Mock/mockGameBestiaryPacks';

describe('mockGameBestiaryPacks: подключение наборов', () => {
  beforeEach(() => {
    resetMockGameBestiaryPacks();
  });

  it('подключённая строка несёт данные вариации и набора', async () => {
    const entry = await attachBestiaryPack(7, 10);

    expect(entry).toMatchObject({
      gameId: 7,
      id: 10,
      packId: 1,
      packName: 'Разбойники',
      packScope: 'shared',
      spaceCode: 'SRD',
      revision: 2,
    });
    expect(await attachBestiaryPack(7, 10)).toEqual(entry);
    expect(await getBestiaryPacks(7)).toHaveLength(1);
  });

  it('другая вариация того же набора остаётся отдельной строкой мока', async () => {
    const first = await attachBestiaryPack(7, 10);
    const second = await attachBestiaryPack(7, 11);

    expect(second.packId).toBe(first.packId);
    expect(second.revision).toBe(3);
    expect(second.id).not.toBe(first.id);
  });

  it('отключение удаляет только нужную вариацию', async () => {
    await attachBestiaryPack(7, 10);
    await attachBestiaryPack(7, 11);

    await detachBestiaryPack(7, 10);

    expect((await getBestiaryPacks(7)).map((item) => item.id)).toEqual([11]);
    expect(await getBestiaryPacks(8)).toEqual([]);
  });
});
