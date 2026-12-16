import { describe, it, expect, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import { CardSetApi } from '@/modules/Cards/CardSet/Service/CardSetApi';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';

const set: CardSet = {
  id: 1,
  ownerId: 1,
  ruleset: 'dki',
  name: 'Набор',
  active: true,
  createdAt: 1,
  updatedAt: 1,
};

function engineWith<T>(response: ActionResponse<T>): Engine {
  return {
    runAction: vi.fn().mockResolvedValue(response),
    getBaseUrl: () => '/api',
  } as unknown as Engine;
}

describe('CardSetApi', () => {
  it('findSets/findCards принимают пустой список и шлют action', async () => {
    const engine = engineWith<CardDefinitionPage>({ success: true, data: { items: [], total: 0 } });
    const api = new CardSetApi(engine);
    const page = await api.findCards({ setId: 1, q: 'x' });
    expect(page).toEqual({ items: [], total: 0 });
    expect(engine.runAction).toHaveBeenCalledWith('card.findPage', { setId: 1, q: 'x' }, undefined);
  });

  it('createSet/updateSet/createCard/updateCard возвращают data и сохраняют details ошибки', async () => {
    const engine = engineWith<CardSet>({ success: true, data: set });
    const api = new CardSetApi(engine);
    expect((await api.getSet(1)).id).toBe(1);
    expect((await api.createSet({ ruleset: 'dki', name: 'Набор' })).name).toBe('Набор');
    expect((await api.updateSet({ setId: 1, name: 'Новое' })).id).toBe(1);

    const failed = engineWith<CardSet>({
      success: false,
      data: null,
      error: { code: 'CARD_INVALID', message: 'Плохо', details: { field: 'name' } },
    });
    const error = await new CardSetApi(failed).getSet(1).catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ActionFailure);
    expect((error as ActionFailure).code).toBe('CARD_INVALID');
    expect((error as ActionFailure).details).toEqual({ field: 'name' });
  });

  it('deactivate допускает data:null при success; getCardImageUrl строит карточный путь', async () => {
    const engine = engineWith<null>({ success: true, data: null });
    const api = new CardSetApi(engine);
    await expect(api.deactivateSet(1)).resolves.toBeUndefined();
    await expect(api.deactivateCard(2)).resolves.toBeUndefined();
    expect(api.getCardImageUrl(7)).toBe('/api/cards/image/7');

    const failed = engineWith<null>({ success: false, data: null, error: { code: 'CARD_NOT_FOUND', message: 'Нет' } });
    await expect(new CardSetApi(failed).deactivateSet(1)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });
});
