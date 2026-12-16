import { describe, it, expect, vi, beforeEach } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import { CardDeckApi } from '@/modules/Cards/CardDeck/Service/CardDeckApi';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';
import { mockCardDeckApi, resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';

const deck: CardDeck = {
  id: 1,
  ownerId: 1,
  ruleset: 'dki',
  mode: 'commander',
  name: 'Колода',
  active: true,
  createdAt: 1,
  updatedAt: 1,
};

function engineWith<T>(response: ActionResponse<T>): Engine {
  return {
    runAction: vi.fn().mockResolvedValue(response),
  } as unknown as Engine;
}

beforeEach(() => {
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

describe('CardDeckApi', () => {
  it('вызывает экшены и возвращает data только при success && data !== null', async () => {
    const engine = engineWith<unknown>({ success: true, data: deck });
    const api = new CardDeckApi(engine);
    await expect(api.findDecks({ q: 'x' })).resolves.toEqual(deck);
    expect(engine.runAction).toHaveBeenCalledWith('cardDeck.findPage', { q: 'x' }, undefined);
    await expect(api.getDeck(1)).resolves.toEqual(deck);
    expect(engine.runAction).toHaveBeenCalledWith('cardDeck.get', { id: 1 }, undefined);
    await expect(api.createDeck({ ruleset: 'dki', mode: 'commander', name: 'Колода' })).resolves.toEqual(deck);
    await expect(api.updateDeck({ id: 1, name: 'Новое' })).resolves.toEqual(deck);
    expect(engine.runAction).toHaveBeenCalledWith('cardDeck.update', { id: 1, name: 'Новое' }, undefined);
    const detailEngine = engineWith<CardDeckDetail>({
      success: true,
      data: { deck, entries: [] },
    });
    const detailApi = new CardDeckApi(detailEngine);
    await expect(detailApi.updateDeckEntries({ id: 1, entries: [{ definitionId: 1, count: 2 }] })).resolves.toEqual({
      deck,
      entries: [],
    });
    expect(detailEngine.runAction).toHaveBeenCalledWith(
      'cardDeck.updateEntries',
      { id: 1, entries: [{ definitionId: 1, count: 2 }] },
      undefined,
    );

    const candidatesEngine = engineWith<CardDefinitionPage>({
      success: true,
      data: { items: [], total: 0 },
    });
    const candidatesApi = new CardDeckApi(candidatesEngine);
    const candidatesQuery = { ruleset: 'dki', mode: 'instant', sectionCode: 'hero' };
    await expect(candidatesApi.findCandidates(candidatesQuery)).resolves.toEqual({ items: [], total: 0 });
    expect(candidatesEngine.runAction).toHaveBeenCalledWith('cardDeck.findCandidates', candidatesQuery, undefined);

    const nullEngine = engineWith<CardDeckDetail>({ success: true, data: null });
    await expect(new CardDeckApi(nullEngine).getDeck(1)).rejects.toMatchObject({ code: 'INTERNAL' });
  });

  it('deactivate допускает data:null, ошибки сохраняют code/message/details', async () => {
    const ok = engineWith<null>({ success: true, data: null });
    const api = new CardDeckApi(ok);
    await expect(api.deactivateDeck(7)).resolves.toBeUndefined();
    expect(ok.runAction).toHaveBeenCalledWith('cardDeck.deactivate', { id: 7 }, undefined);

    const failed = engineWith<CardDeck>({
      success: false,
      data: null,
      error: { code: 'CARD_DECK_DENIED', message: 'Чужая', details: { field: 'id' } },
    });
    const error = await new CardDeckApi(failed).updateDeck({ id: 1, name: 'x' }).catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ActionFailure);
    expect((error as ActionFailure).code).toBe('CARD_DECK_DENIED');
    expect((error as ActionFailure).message).toBe('Чужая');
    expect((error as ActionFailure).details).toEqual({ field: 'id' });
  });

  it('мок возвращает независимые structuredClone', async () => {
    const first = await mockCardDeckApi.getDeck(1);
    first.deck.name = 'Изменено';
    first.entries[0].count = 999;
    const second = await mockCardDeckApi.getDeck(1);
    expect(second.deck.name).toBe('Колода Некроманта');
    expect(second.entries[0].count).toBe(1);
    const created = await mockCardDeckApi.createDeck({ ruleset: 'dki', mode: 'commander', name: 'Новая' });
    created.name = 'Изменено';
    const page = await mockCardDeckApi.findDecks({ q: 'Новая' });
    expect(page.items[0]?.name).toBe('Новая');
  });
});
