import { beforeEach, describe, expect, it } from 'vitest';
import { mockBestiaryApi, resetMockBestiaryApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryApi';
import { mockLogin } from '@/modules/Core/Auth/Mock/mockAuth';

beforeEach(async () => {
  await mockLogin('ivan_p', 'test');
  resetMockBestiaryApi();
});

describe('mockBestiaryApi', () => {
  it('создаёт существо из расы и хранит choices', async () => {
    const creature = await mockBestiaryApi.create({
      name: 'Волк',
      scope: 'personal',
      choices: { raceCode: 'wolf' },
      baseRaceCode: 'wolf',
      spaceId: 3,
      revision: 2,
    });

    expect(creature.baseRaceCode).toBe('wolf');
    expect(creature.version.choices).toEqual({ raceCode: 'wolf' });
    expect(creature.sourceCreatureId).toBeNull();
  });

  it('копия существа наследует choices и lineage', async () => {
    const copy = await mockBestiaryApi.create({
      name: 'Вожак',
      scope: 'personal',
      choices: {},
      sourceCreatureId: 2,
    });

    expect(copy.sourceCreatureId).toBe(2);
    expect(copy.version.choices).toHaveProperty('abilities');
    expect(copy.baseRaceCode).toBe('wolf');
  });

  it('публикация создаёт новую запись и не меняет исходник', async () => {
    const source = await mockBestiaryApi.get(1);
    const copy = await mockBestiaryApi.publish(1, 'personal');

    expect(copy.id).not.toBe(source.id);
    expect(copy.scope).toBe('personal');
    expect(copy.sourceCreatureId).toBe(source.id);
    expect((await mockBestiaryApi.get(1)).id).toBe(source.id);
  });

  it('чужую личную часть не видит даже пользователь с bypass', async () => {
    await mockLogin('admin', 'test');

    await expect(mockBestiaryApi.get(1)).rejects.toMatchObject({ code: 'BESTIARY_DENIED' });
  });

  it('теги пишутся, фильтруются и правятся', async () => {
    const created = await mockBestiaryApi.create({
      name: 'Волк-охотник',
      scope: 'personal',
      choices: {},
      tags: ['Волк', ' Охотник ', 'волк'],
    });

    expect(created.tags).toEqual([
      { code: 'волк', label: 'Волк' },
      { code: 'охотник', label: 'Охотник' },
    ]);
    const found = await mockBestiaryApi.findPage({ scope: 'personal', tags: ['волк'] });
    expect(found.items.map((creature) => creature.id)).toContain(created.id);
    expect((await mockBestiaryApi.findPage({ scope: 'personal', tags: ['нет'] })).items).toEqual([]);

    const updated = await mockBestiaryApi.update(created.id, 1, created.version.choices, ['Охотник']);
    expect(updated.tags).toEqual([{ code: 'охотник', label: 'Охотник' }]);
    expect((await mockBestiaryApi.findPage({ scope: 'personal', tags: ['волк'] })).items).not.toContain(updated);
  });

  it('правка переименовывает существо по имени из choices, как у NPC', async () => {
    const created = await mockBestiaryApi.create({
      name: 'Волк',
      scope: 'personal',
      choices: {},
    });

    const updated = await mockBestiaryApi.update(created.id, 1, { name: 'Волк-охотник' });

    expect(updated.name).toBe('Волк-охотник');
    expect(updated.version.spaceId).toBe(created.version.spaceId);
    expect(updated.version.rulesRevision).toBe(created.version.rulesRevision);
  });

  it('общую запись может править только bypass', async () => {
    await expect(mockBestiaryApi.update(2, 1, { abilities: [] })).rejects.toMatchObject({
      code: 'BESTIARY_DENIED',
    });

    await mockLogin('admin', 'test');
    const updated = await mockBestiaryApi.update(2, 1, { abilities: [] });
    expect(updated.actualVersion).toBe(2);
  });
});
