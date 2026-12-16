import { describe, it, expect, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import { CardGuidesApi } from '@/modules/Cards/CardRules/Service/CardGuidesApi';
import { CardGuidesAdminApi } from '@/modules/Cards/CardRules/Service/CardGuidesAdminApi';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';

const section: CardGuideSection = {
  id: 5,
  ruleset: 'dki',
  position: 1,
  title: 'Раздел',
  html: '<p>Текст</p>',
  active: true,
};

function engineWith<T>(response: ActionResponse<T>): Engine {
  return {
    runAction: vi.fn().mockResolvedValue(response),
  } as unknown as Engine;
}

describe('CardGuidesApi и CardGuidesAdminApi', () => {
  it('публичный список вызывает cardGuide.list и возвращает data', async () => {
    const engine = engineWith<CardGuideSection[]>({ success: true, data: [section] });
    const api = new CardGuidesApi(engine);
    const signal = new AbortController().signal;
    await expect(api.getSections('dki', signal)).resolves.toEqual([section]);
    expect(engine.runAction).toHaveBeenCalledWith('cardGuide.list', { ruleset: 'dki' }, signal);
  });

  it('ошибки публичного и админского транспорта сохраняют code/message/details', async () => {
    const details = { field: 'html' };
    const publicApi = new CardGuidesApi(
      engineWith<CardGuideSection[]>({
        success: false,
        data: null,
        error: { code: 'CARD_INVALID', message: 'Плохой HTML', details },
      }),
    );
    const publicError = await publicApi.getSections('dki').catch((caught: unknown) => caught);
    expect(publicError).toBeInstanceOf(ActionFailure);
    expect((publicError as ActionFailure).code).toBe('CARD_INVALID');
    expect((publicError as ActionFailure).message).toBe('Плохой HTML');
    expect((publicError as ActionFailure).details).toBe(details);

    const adminApi = new CardGuidesAdminApi(
      engineWith<CardGuideSection>({
        success: false,
        data: null,
        error: { code: 'AUTH_DENIED', message: 'Нет прав', details: { field: 'title' } },
      }),
    );
    const adminError = await adminApi.update({ id: 5, title: '', html: '<p>x</p>' }).catch((caught: unknown) => caught);
    expect(adminError).toBeInstanceOf(ActionFailure);
    expect((adminError as ActionFailure).code).toBe('AUTH_DENIED');
    expect((adminError as ActionFailure).details).toEqual({ field: 'title' });
  });

  it('админские действия передают точные action и payload', async () => {
    const listEngine = engineWith<CardGuideSection[]>({ success: true, data: [section] });
    const listApi = new CardGuidesAdminApi(listEngine);
    await expect(listApi.getList('dki')).resolves.toEqual([section]);
    expect(listEngine.runAction).toHaveBeenCalledWith('cardGuide.adminList', { ruleset: 'dki' }, undefined);

    const engine = engineWith<unknown>({ success: true, data: section });
    const api = new CardGuidesAdminApi(engine);
    await expect(api.get(5)).resolves.toEqual(section);
    expect(engine.runAction).toHaveBeenCalledWith('cardGuide.get', { id: 5 }, undefined);
    await expect(api.create({ ruleset: 'dki', title: 'Т', html: '<p>x</p>' })).resolves.toEqual(section);
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardGuide.create',
      { ruleset: 'dki', title: 'Т', html: '<p>x</p>' },
      undefined,
    );
    await expect(api.update({ id: 5, title: 'Т', html: '<p>x</p>' })).resolves.toEqual(section);
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardGuide.update',
      { id: 5, title: 'Т', html: '<p>x</p>' },
      undefined,
    );
    await expect(api.setActive(5, false)).resolves.toEqual(section);
    expect(engine.runAction).toHaveBeenCalledWith('cardGuide.setActive', { id: 5, active: false }, undefined);

    const nullEngine = engineWith<CardGuideSection>({ success: true, data: null });
    await expect(new CardGuidesAdminApi(nullEngine).get(5)).rejects.toMatchObject({ code: 'INTERNAL' });
    const badList = engineWith<CardGuideSection[]>({ success: true, data: null });
    await expect(new CardGuidesAdminApi(badList).getList('dki')).rejects.toMatchObject({ code: 'INTERNAL' });
  });

  it('reorder допускает data:null и отдаёт ошибку при неуспехе', async () => {
    const okEngine = engineWith<null>({ success: true, data: null });
    const api = new CardGuidesAdminApi(okEngine);
    await expect(api.reorder('dki', [2, 1])).resolves.toBeUndefined();
    expect(okEngine.runAction).toHaveBeenCalledWith('cardGuide.reorder', { ruleset: 'dki', ids: [2, 1] }, undefined);

    const failed = new CardGuidesAdminApi(
      engineWith<null>({
        success: false,
        data: null,
        error: { code: 'CARD_INVALID', message: 'Порядок неверен', details: { field: 'ids' } },
      }),
    );
    const error = await failed.reorder('dki', [1]).catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ActionFailure);
    expect((error as ActionFailure).code).toBe('CARD_INVALID');
    expect((error as ActionFailure).details).toEqual({ field: 'ids' });
  });
});
