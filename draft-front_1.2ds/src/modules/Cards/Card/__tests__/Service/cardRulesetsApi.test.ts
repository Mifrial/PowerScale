import { describe, it, expect, vi } from 'vitest';
import { CardRulesetsApi } from '@/modules/Cards/Card/Service/CardRulesetsApi';
import { mockCardRulesetsApi } from '@/modules/Cards/Card/Mock/mockCardRulesetsApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';

const records: RuleSetRecord[] = [
  {
    id: 1,
    code: 'dki',
    active: true,
    manifest: { code: 'dki', title: 'DKI 1.5', modes: [], types: [], tokenTypes: [] },
  },
];

const engineWith = <T>(response: ActionResponse<T>): Engine =>
  ({
    runAction: vi.fn().mockResolvedValue(response),
  }) as unknown as Engine;

describe('CardRulesetsApi', () => {
  it('возвращает data только при success && Array.isArray(data)', async () => {
    const engine = engineWith({ success: true, data: records });
    const api = new CardRulesetsApi(engine);
    const signal = new AbortController().signal;
    const result = await api.getRulesets(signal);
    expect(result).toBe(records);
    expect(engine.runAction).toHaveBeenCalledWith('card.getRulesets', undefined, signal);
  });

  it('при success:false бросает ActionFailure с code/message/details', async () => {
    const details = { field: 'manifest' };
    const engine = engineWith({
      success: false,
      data: null,
      error: { code: 'CARD_MANIFEST_INVALID', message: 'Манифест неверен', details },
    });
    const api = new CardRulesetsApi(engine);
    const error = await api.getRulesets().catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ActionFailure);
    const failure = error as ActionFailure;
    expect(failure.code).toBe('CARD_MANIFEST_INVALID');
    expect(failure.message).toBe('Манифест неверен');
    expect(failure.details).toBe(details);
  });

  it('при data:null или не-массиве не возвращает тихий пустой список', async () => {
    for (const data of [null, { items: records }] as ActionResponse<RuleSetRecord[]>['data'][]) {
      const engine = engineWith({ success: true, data });
      const api = new CardRulesetsApi(engine);
      await expect(api.getRulesets()).rejects.toMatchObject({
        name: 'ActionFailure',
        code: 'INTERNAL',
        message: 'Не удалось загрузить системы правил',
      });
    }
  });

  it('mock возвращает данные без вызова Engine', async () => {
    resetMockRulesets();
    const spy = vi.spyOn(Engine.prototype, 'runAction');
    const result = await mockCardRulesetsApi.getRulesets();
    expect(result.map((record) => record.code)).toEqual(['dki', 'duel']);
    expect(spy).not.toHaveBeenCalled();
    spy.mockRestore();
  });

  it('getRulesetByCode: транспорт и mock active/inactive/missing', async () => {
    const engine = engineWith({ success: true, data: records[0] ?? null });
    const api = new CardRulesetsApi(engine);
    const signal = new AbortController().signal;
    expect((await api.getRulesetByCode('dki', signal)).code).toBe('dki');
    expect(engine.runAction).toHaveBeenCalledWith('card.getRulesetByCode', { code: 'dki' }, signal);

    resetMockRulesets();
    expect((await mockCardRulesetsApi.getRulesetByCode('duel')).code).toBe('duel');
    await expect(mockCardRulesetsApi.getRulesetByCode('missing')).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });
});
