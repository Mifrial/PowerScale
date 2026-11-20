import { describe, expect, it } from 'vitest';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import { gameNpcs, translateNpcs } from '@/modules/Roleplay/Game/Mock/mockGameNpcs';

function translatableNpc(): GameNpc {
  const source = gameNpcs.find((npc) => npc.id === 2);
  if (!source?.version) throw new Error('Нет фикстуры с листом');
  const version = cloneData(source.version);
  version.rulesRevision = 11;
  version.spaceCode = 'actual';
  version.abilities = version.abilities.filter((ability) => ability.ruleCode !== 'night-vision');

  return {
    id: 100_000,
    gameId: 1,
    name: 'Массовый перевод',
    shortDescription: '',
    fullDescription: null,
    tags: [],
    version,
    actualVersion: 1,
    status: 'active',
    proposedBy: null,
    visibility: [],
    updatedAt: '',
  };
}

describe('mockGameNpcs.translateNpcs', () => {
  it('сдвигает курсор, считает short page последней и переводит пригодную строку', async () => {
    const temp = translatableNpc();
    gameNpcs.push(temp);
    try {
      const first = await translateNpcs(1, 0, 2);
      expect(first.processed).toBe(2);
      expect(first.done).toBe(false);
      expect(first.nextCursorNpcId).toBeGreaterThan(0);
      expect(first.total).toBeGreaterThanOrEqual(5);

      const rest = await translateNpcs(1, 0, 100);
      expect(rest.done).toBe(true);
      expect(rest.translated).toBeGreaterThanOrEqual(1);
      expect(rest.unchanged).toBeGreaterThanOrEqual(1);
      expect(rest.changed).toBeGreaterThanOrEqual(1);
      expect(rest.processed).toBe(rest.translated + rest.unchanged + rest.changed);
      expect(rest.skipped).toEqual(
        expect.arrayContaining([expect.objectContaining({ name: 'Капитан Ворон', reason: 'content_changed' })]),
      );
      expect(temp.version?.rulesRevision).toBe(12);
      expect(temp.version?.spaceCode).toBe('actual');
      expect(temp.actualVersion).toBe(2);
    } finally {
      const index = gameNpcs.indexOf(temp);
      if (index >= 0) gameNpcs.splice(index, 1);
    }
  });
});
