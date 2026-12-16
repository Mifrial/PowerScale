import { describe, it, expect, beforeEach } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { mockCardSetApi, resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { mockCardDeckApi, resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import type { CardDeckEntryInput } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryInput';

const heroFields = {
  hp: 18,
  attack_base: 2,
  mana_max: 6,
  leadership_max: 5,
  abilities: '<p>Поднимает Стены.</p>',
  xp: '<p>0</p>',
};

beforeEach(() => {
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

describe('mockCardDeckApi', () => {
  it('публичные списки active-only, фильтры владельца и пагинация; detail с проекциями', async () => {
    const page = await mockCardDeckApi.findDecks({});
    expect(page.total).toBe(2);
    expect(page.items.map((deck) => deck.ruleset)).toEqual(['dki', 'duel']);
    expect((await mockCardDeckApi.findDecks({ q: 'некроманта' })).items).toHaveLength(1);
    expect((await mockCardDeckApi.findDecks({ ruleset: 'duel' })).items).toHaveLength(1);
    expect((await mockCardDeckApi.findDecks({ mode: 'commander' })).items).toHaveLength(1);
    expect((await mockCardDeckApi.findDecks({ ownerId: 2 })).items).toHaveLength(1);
    expect((await mockCardDeckApi.findDecks({ ownerId: 1 })).items).toHaveLength(1);
    const paged = await mockCardDeckApi.findDecks({ limit: 1, offset: 1 });
    expect(paged.items).toHaveLength(1);
    expect(paged.total).toBe(2);

    const detail = await mockCardDeckApi.getDeck(1);
    expect(Object.keys(detail.deck)).toEqual([
      'id',
      'ownerId',
      'ruleset',
      'mode',
      'name',
      'active',
      'createdAt',
      'updatedAt',
    ]);
    expect(detail.entries.map((entry) => entry.definitionId)).toEqual([1, 2, 3]);
    expect(Object.keys(detail.entries[0] ?? {})).toEqual([
      'deckId',
      'definitionId',
      'count',
      'definition',
      'setName',
      'setActive',
    ]);
    expect(detail.entries[0]?.setName).toBe('DKI: базовый набор');
    expect(detail.entries[0]?.setActive).toBe(true);
    expect(detail.entries[0]?.definition.active).toBe(true);
    await expect(mockCardDeckApi.getDeck(999)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('владение, переименование, мягкое удаление, id не переиспользуется и проверка типа', async () => {
    await expect(mockCardDeckApi.updateDeck({ id: 2, name: 'Чужая' })).rejects.toMatchObject({
      code: 'CARD_DECK_DENIED',
    });
    await expect(mockCardDeckApi.deactivateDeck(2)).rejects.toMatchObject({ code: 'CARD_DECK_DENIED' });
    const updated = await mockCardDeckApi.updateDeck({ id: 1, name: '  Новая  ' });
    expect(updated.name).toBe('Новая');
    expect(updated.ruleset).toBe('dki');
    expect(updated.mode).toBe('commander');

    await mockCardDeckApi.deactivateDeck(1);
    await expect(mockCardDeckApi.getDeck(1)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    await expect(mockCardDeckApi.updateDeck({ id: 1, name: 'Нельзя' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
    });
    await expect(mockCardDeckApi.deactivateDeck(1)).resolves.toBeUndefined();
    expect((await mockCardDeckApi.findDecks({})).total).toBe(1);

    const created = await mockCardDeckApi.createDeck({ ruleset: ' dki ', mode: 'commander', name: 'Новая' });
    expect(created.id).toBeGreaterThan(2);
    expect(created.ownerId).toBe(1);
    expect(created.ruleset).toBe('dki');
    await expect(mockCardDeckApi.createDeck({ ruleset: 'missing', mode: 'x', name: 'X' })).rejects.toMatchObject({
      code: 'CARD_NOT_FOUND',
    });
    await expect(mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'missing', name: 'X' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'mode' },
    });
    await expect(mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'commander', name: '  ' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'name' },
    });

    rulesetStore.mutate((records) =>
      records.map((record) => (record.code === 'dki' ? { ...record, active: false } : record)),
    );
    await expect(mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'commander', name: 'X' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'ruleset' },
    });
    await mockCardDeckApi.updateDeck({ id: created.id, name: 'Только имя' });
    const detail = await mockCardDeckApi.getDeck(created.id);
    expect(detail.deck.name).toBe('Только имя');

    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'dki') return record;
        const manifest = structuredClone(record.manifest);
        const commander = manifest.modes.find((mode) => mode.code === 'commander');
        if (commander) commander.active = false;

        return { ...record, active: true, manifest };
      }),
    );
    await expect(mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'commander', name: 'X' })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'mode' },
    });
  });

  it('состав: [] и {}; multi-наборы, дубли, count, одна система и две системы', async () => {
    await expect(mockCardDeckApi.updateDeckEntries({ id: 1, entries: [] })).resolves.toMatchObject({ entries: [] });
    await expect(
      mockCardDeckApi.updateDeckEntries({ id: 1, entries: {} as unknown as CardDeckEntryInput[] }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries' } });

    const secondSet = await mockCardSetApi.createSet({ ruleset: 'dki', name: 'DKI 2' });
    const secondCard = await mockCardSetApi.createCard({
      setId: secondSet.id,
      form: 'typed',
      types: ['hero'],
      name: 'Герой 2',
      fields: heroFields,
      imageId: null,
    });
    const multi = await mockCardDeckApi.updateDeckEntries({
      id: 1,
      entries: [
        { definitionId: 1, count: 2 },
        { definitionId: secondCard.id, count: 3 },
      ],
    });
    expect(multi.entries).toHaveLength(2);
    expect(multi.entries[1]?.setName).toBe('DKI 2');
    expect(multi.entries[1]?.count).toBe(3);

    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: 1,
        entries: [
          { definitionId: 1, count: 1 },
          { definitionId: 1, count: 2 },
        ],
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.1.definitionId' } });
    for (const count of [0, -1, 1.5, 2147483648]) {
      await expect(
        mockCardDeckApi.updateDeckEntries({ id: 1, entries: [{ definitionId: 1, count }] }),
      ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.0.count' } });
    }
    await expect(
      mockCardDeckApi.updateDeckEntries({ id: 1, entries: [{ definitionId: 5, count: 1 }] }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.0.definitionId' } });
    await expect(
      mockCardDeckApi.updateDeckEntries({ id: 1, entries: [{ definitionId: 999, count: 1 }] }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.0.definitionId' } });

    const duelDeck = await mockCardDeckApi.createDeck({ ruleset: 'duel', mode: 'arena', name: 'Дуэль' });
    const duelDetail = await mockCardDeckApi.updateDeckEntries({
      id: duelDeck.id,
      entries: [{ definitionId: 5, count: 2 }],
    });
    expect(duelDetail.entries[0]?.definition.ruleset).toBe('duel');
    expect((await mockCardDeckApi.getDeck(2)).entries[0]?.definitionId).toBe(5);
  });

  it('stale-карта и набор: сохранение с тем же count/удаление разрешены, изменение/повтор запрещены', async () => {
    await mockCardDeckApi.updateDeckEntries({
      id: 1,
      entries: [
        { definitionId: 1, count: 2 },
        { definitionId: 2, count: 3 },
      ],
    });
    await mockCardSetApi.deactivateCard(2);
    const detail = await mockCardDeckApi.getDeck(1);
    expect(detail.entries[1]?.definition.active).toBe(false);
    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: 1,
        entries: [
          { definitionId: 1, count: 2 },
          { definitionId: 2, count: 3 },
        ],
      }),
    ).resolves.toMatchObject({ deck: { id: 1 } });
    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: 1,
        entries: [
          { definitionId: 1, count: 2 },
          { definitionId: 2, count: 4 },
        ],
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.1.count' } });
    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: 1,
        entries: [
          { definitionId: 1, count: 5 },
          { definitionId: 2, count: 3 },
        ],
      }),
    ).resolves.toMatchObject({
      entries: [
        { definitionId: 1, count: 5 },
        { definitionId: 2, count: 3 },
      ],
    });
    await mockCardDeckApi.updateDeckEntries({ id: 1, entries: [{ definitionId: 1, count: 5 }] });
    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: 1,
        entries: [
          { definitionId: 1, count: 5 },
          { definitionId: 2, count: 3 },
        ],
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.1.definitionId' } });

    const secondSet = await mockCardSetApi.createSet({ ruleset: 'dki', name: 'DKI 2' });
    const card = await mockCardSetApi.createCard({
      setId: secondSet.id,
      form: 'typed',
      types: ['hero'],
      name: 'Герой 2',
      fields: heroFields,
      imageId: null,
    });
    const deck = await mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'commander', name: 'С набором' });
    await mockCardDeckApi.updateDeckEntries({ id: deck.id, entries: [{ definitionId: card.id, count: 2 }] });
    await mockCardSetApi.deactivateSet(secondSet.id);
    const setDetail = await mockCardDeckApi.getDeck(deck.id);
    expect(setDetail.entries[0]?.setActive).toBe(false);
    await expect(
      mockCardDeckApi.updateDeckEntries({ id: deck.id, entries: [{ definitionId: card.id, count: 2 }] }),
    ).resolves.toMatchObject({ deck: { id: deck.id } });
    await expect(
      mockCardDeckApi.updateDeckEntries({ id: deck.id, entries: [{ definitionId: card.id, count: 3 }] }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.0.count' } });
    await mockCardDeckApi.updateDeckEntries({ id: deck.id, entries: [] });
    await expect(
      mockCardDeckApi.updateDeckEntries({ id: deck.id, entries: [{ definitionId: card.id, count: 2 }] }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'entries.0.definitionId' } });
  });

  it('выключенная система/режим: только полный no-op, переименование разрешено', async () => {
    const deck = await mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'commander', name: 'Колода' });
    await mockCardDeckApi.updateDeckEntries({
      id: deck.id,
      entries: [
        { definitionId: 1, count: 2 },
        { definitionId: 2, count: 1 },
      ],
    });
    rulesetStore.mutate((records) =>
      records.map((record) => (record.code === 'dki' ? { ...record, active: false } : record)),
    );
    expect((await mockCardDeckApi.getDeck(deck.id)).deck.id).toBe(deck.id);
    expect((await mockCardDeckApi.updateDeck({ id: deck.id, name: 'Новое' })).name).toBe('Новое');
    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: deck.id,
        entries: [
          { definitionId: 2, count: 1 },
          { definitionId: 1, count: 2 },
        ],
      }),
    ).resolves.toMatchObject({ deck: { name: 'Новое' } });
    for (const entries of [
      [],
      [
        { definitionId: 1, count: 3 },
        { definitionId: 2, count: 1 },
      ],
      [
        { definitionId: 1, count: 2 },
        { definitionId: 2, count: 1 },
        { definitionId: 3, count: 1 },
      ],
    ]) {
      await expect(mockCardDeckApi.updateDeckEntries({ id: deck.id, entries })).rejects.toMatchObject({
        code: 'CARD_INVALID',
        details: { field: 'ruleset' },
      });
    }

    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'dki') return record;
        const manifest = structuredClone(record.manifest);
        const commander = manifest.modes.find((mode) => mode.code === 'commander');
        if (commander) commander.active = false;

        return { ...record, active: true, manifest };
      }),
    );
    await expect(
      mockCardDeckApi.updateDeckEntries({
        id: deck.id,
        entries: [
          { definitionId: 1, count: 2 },
          { definitionId: 2, count: 1 },
        ],
      }),
    ).resolves.toMatchObject({ deck: { id: deck.id } });
    await expect(mockCardDeckApi.updateDeckEntries({ id: deck.id, entries: [] })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'mode' },
    });
  });

  it('resetMockCardSetApi сбрасывает общий стор наборов для деки', async () => {
    const set = await mockCardSetApi.createSet({ ruleset: 'dki', name: 'Временный' });
    expect(set.id).toBeGreaterThan(2);
    resetMockCardSetApi();
    expect((await mockCardSetApi.findSets({})).total).toBe(2);
  });
});
