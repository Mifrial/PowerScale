import { describe, expect, it } from 'vitest';
import {
  gameNpcs,
  fetchNpcs,
  createNpc,
  proposeNpc,
  updateNpc,
  moderateNpc,
  deleteNpc,
  fetchNpc,
  fetchNpcList,
  setNpcTagColors,
} from '@/modules/Roleplay/Game/Mock/mockGameNpcs';
import { gameDetails } from '@/modules/Roleplay/Game/Mock/mockGames';
import { users as realUsers } from '@/modules/Core/User/Mock/mockUsers';
import { fetchRevision, fetchSpaceByCode } from '@/modules/Roleplay/RuleSpace/Mock/mockSpaces';
import { keywords as mockKeywords } from '@/modules/Roleplay/Keyword/Mock/mockKeywords';
import { characterMigrationService } from '@/modules/Roleplay/Character/init';
import type { CreateNpcData } from '@/modules/Roleplay/Game/Dto/CreateNpcData';
import type { UpdateNpcData } from '@/modules/Roleplay/Game/Dto/UpdateNpcData';

const gameIds = new Set(gameDetails.map((detail) => detail.game.id));
const userIds = new Set(realUsers.map((user) => user.id));

function makeData(name: string): CreateNpcData {
  return {
    name,
    shortDescription: 'Краткое описание',
    fullDescription: null,
    tags: ['торговец'],
    visibility: [{ audience: 'all', sections: ['shortDescription'] }],
  };
}

describe('mockGameNpcs: согласованность фикстур', () => {
  it('gameId и proposedBy существуют в моках', () => {
    for (const npc of gameNpcs) {
      expect(gameIds.has(npc.gameId), `gameId ${npc.gameId}`).toBe(true);
      if (npc.proposedBy) expect(userIds.has(npc.proposedBy.userId)).toBe(true);
    }
  });

  it('fetchNpcs возвращает НПС только нужной игры', async () => {
    const game1 = await fetchNpcs(1);
    expect(game1.every((npc) => npc.gameId === 1)).toBe(true);
    expect(game1.length).toBeGreaterThan(0);
  });
});

describe('mockGameNpcs: создание, предложение, модерация', () => {
  it('createNpc создаёт активного НПС', async () => {
    const npc = await createNpc(1, makeData('Трактирщик'));
    expect(npc.status).toBe('active');
    expect(npc.proposedBy).toBeNull();
    expect(npc.visibility).toEqual([{ audience: 'all', sections: ['shortDescription'] }]);
    expect(npc.tags.map((tag) => tag.label)).toEqual(['торговец']);
  });

  it('updateNpc меняет теги', async () => {
    const created = await createNpc(1, makeData('С тегами'));
    const staleData: UpdateNpcData = {
      expectedNpcActualVersion: created.actualVersion - 1,
      name: 'С устаревшим токеном',
      shortDescription: null,
      fullDescription: null,
      tags: ['устарело'],
      visibility: [{ audience: 'all' as const, sections: ['shortDescription'] }],
      version: null,
    };
    await expect(updateNpc(created.id, staleData)).rejects.toThrow('НПС изменился');
    const updated = await updateNpc(created.id, {
      expectedNpcActualVersion: created.actualVersion,
      name: 'С новыми тегами',
      shortDescription: null,
      fullDescription: null,
      tags: ['наёмник', 'антагонист'],
      visibility: [{ audience: 'all', sections: ['shortDescription'] }],
      version: null,
    });
    expect(updated.tags.map((tag) => tag.label)).toEqual(['наёмник', 'антагонист']);
  });

  it('proposeNpc создаёт предложение от текущего пользователя', async () => {
    const npc = await proposeNpc(1, makeData('Загадочный незнакомец'));
    expect(npc.status).toBe('proposed');
    expect(npc.proposedBy?.userId).toBe(1);
  });

  it('updateNpc меняет поля и видимость', async () => {
    const created = await createNpc(1, makeData('До правки'));
    const updated = await updateNpc(created.id, {
      expectedNpcActualVersion: created.actualVersion,
      name: 'После правки',
      shortDescription: 'Новое описание',
      fullDescription: null,
      tags: [],
      visibility: [],
      version: null,
    });
    expect(updated.name).toBe('После правки');

    expect(updated.visibility).toEqual([]);
  });

  it('updateNpc сохраняет полный лист (version) round-trip', async () => {
    const created = await createNpc(1, makeData('С листом'));
    const version = {
      name: 'Трактирщик Бородач',
      shortDescription: 'Кратко',
      fullDescription: 'Полно',
      spaceCode: 'actual',
      rulesRevision: 12,
      raceRuleCode: null,
      characteristics: [],
      resources: [],
      abilities: [],
      points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: null },
      money: 0,
      ageYears: null,
      inventory: [],
      states: [],
      senses: [],
    };
    const updated = await updateNpc(created.id, {
      expectedNpcActualVersion: created.actualVersion,
      name: version.name,
      shortDescription: version.shortDescription,
      fullDescription: version.fullDescription,
      tags: [],
      visibility: [{ audience: 'all', sections: ['shortDescription'] }],
      version,
    });
    expect(updated.version).toEqual(version);
    expect(updated.name).toBe('Трактирщик Бородач');
  });

  it('фикстура Ворона (игра 1) на ревизии 6 — перевод пишет лист на ревизию игры', async () => {
    const npc = (await fetchNpcs(1)).find((entry) => entry.id === 2);
    expect(npc?.version?.rulesRevision).toBe(6);
    expect(npc?.version?.abilities.some((ability) => ability.ruleCode === 'night-vision')).toBe(true);
    const game = gameDetails.find((detail) => detail.game.id === 1)!.game;
    const oldSpace = await fetchSpaceByCode(npc!.version!.spaceCode);
    const oldRevision = await fetchRevision(oldSpace.id, npc!.version!.rulesRevision);
    const newRevision = await fetchRevision(game.spaceId, game.rulesRevision);
    const snapshot = structuredClone(npc!.version);
    try {
      const migrated = characterMigrationService.migrate({
        version: npc!.version!,
        oldRules: oldRevision.rules,
        oldSpaceId: oldSpace.id,
        newRules: newRevision.rules,
        newSpaceId: game.spaceId,
        newSpaceCode: game.spaceCode,
        newRevision: game.rulesRevision,
        effectiveLimits: { osTotal: null, orTotal: null, moneyBudget: null },
        keywords: mockKeywords,
      });
      expect(migrated.version.rulesRevision).toBe(game.rulesRevision);
      expect(migrated.version.abilities.some((ability) => ability.ruleCode === 'rule-26')).toBe(false);
      const updated = await updateNpc(2, {
        expectedNpcActualVersion: npc!.actualVersion,
        name: migrated.version.name,
        shortDescription: migrated.version.shortDescription,
        fullDescription: migrated.version.fullDescription,
        tags: npc!.tags.map((tag) => tag.label),
        visibility: npc!.visibility,
        version: migrated.version,
      });
      expect(updated.version?.rulesRevision).toBe(game.rulesRevision);
    } finally {
      await updateNpc(2, {
        expectedNpcActualVersion: (await fetchNpcs(1)).find((entry) => entry.id === 2)!.actualVersion,
        name: npc!.name,
        shortDescription: npc!.shortDescription,
        fullDescription: npc!.fullDescription,
        tags: npc!.tags.map((tag) => tag.label),
        visibility: npc!.visibility,
        version: snapshot,
      });
    }
  });

  it('approve предложения делает НПС активным', async () => {
    const proposed = await proposeNpc(1, makeData('На модерацию'));
    const moderated = await moderateNpc(proposed.id, 'approve');
    expect(moderated.status).toBe('active');
    expect(moderated.proposedBy).toBeNull();
  });

  it('reject предложения удаляет НПС', async () => {
    const proposed = await proposeNpc(1, makeData('Отклонённый'));
    await moderateNpc(proposed.id, 'reject');
    const list = await fetchNpcs(1);
    expect(list.some((npc) => npc.id === proposed.id)).toBe(false);
  });

  it('deleteNpc удаляет активного НПС', async () => {
    const created = await createNpc(1, makeData('На удаление'));
    await deleteNpc(created.id);
    const list = await fetchNpcs(1);
    expect(list.some((npc) => npc.id === created.id)).toBe(false);
  });
});

describe('mockGameNpcs: цвета и фильтрация тегов', () => {
  it('fetchNpcList отдаёт подсказки объектами и фильтрует по коду', async () => {
    const all = await fetchNpcList({ gameId: 1, withFacets: true });
    expect(all.facets?.tags.length).toBeGreaterThan(0);
    for (const tag of all.facets?.tags ?? []) {
      expect(tag.code).toBeTruthy();
      expect(tag.label).toBeTruthy();
      expect(tag.color).toMatch(/^#[0-9A-F]{6}$/);
    }
    const filtered = await fetchNpcList({ gameId: 1, tags: ['торговец'] });
    expect(filtered.items.length).toBeGreaterThan(0);
    expect(filtered.items.every((npc) => npc.tags.some((tag) => tag.code === 'торговец'))).toBe(true);
  });

  it('setNpcTagColors меняет цвет тега у всех NPC игры', async () => {
    const before = await fetchNpcList({ gameId: 1, withFacets: true });
    const original = before.facets?.tags.find((tag) => tag.code === 'информатор');
    expect(original).toBeDefined();

    try {
      await setNpcTagColors(1, [{ code: 'информатор', color: '#ABCDEF' }]);
      const after = await fetchNpcList({ gameId: 1 });
      const withTag = after.items.filter((npc) => npc.tags.some((tag) => tag.code === 'информатор'));
      expect(withTag.length).toBeGreaterThan(1);
      expect(withTag.every((npc) => npc.tags.find((tag) => tag.code === 'информатор')?.color === '#ABCDEF')).toBe(true);
      const detail = await fetchNpc(1, 1);
      expect(detail.tags.find((tag) => tag.code === 'торговец')?.color).toBe('#42B883');
    } finally {
      if (original) await setNpcTagColors(1, [{ code: original.code, color: original.color }]);
    }
  });
});
