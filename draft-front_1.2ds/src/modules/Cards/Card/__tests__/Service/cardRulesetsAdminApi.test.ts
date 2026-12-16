import { describe, it, expect, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { CardRulesetsAdminApi } from '@/modules/Cards/Card/Service/CardRulesetsAdminApi';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

const record = structuredClone(rulesetManifests[0]) as RuleSetRecord;

function engineWith(response: ActionResponse<RuleSetRecord>): Engine {
  return { runAction: vi.fn().mockResolvedValue(response) } as unknown as Engine;
}

describe('CardRulesetsAdminApi', () => {
  it('извлекает data для getList/get/create/update/setActive', async () => {
    const engine = engineWith({ success: true, data: record });
    const api = new CardRulesetsAdminApi(engine);
    const signal = new AbortController().signal;

    const listEngine = {
      runAction: vi.fn().mockResolvedValue({ success: true, data: [record] }),
    } as unknown as Engine;
    expect(await new CardRulesetsAdminApi(listEngine).getList(signal)).toEqual([record]);
    expect(listEngine.runAction).toHaveBeenCalledWith('cardRuleset.getList', undefined, signal);
    expect((await api.get(1)).id).toBe(record.id);
    expect((await api.create(record.manifest)).code).toBe(record.code);
    expect((await api.update(1, record.manifest)).id).toBe(record.id);
    expect((await api.setActive(1, false)).id).toBe(record.id);
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardRuleset.update',
      { id: 1, manifest: record.manifest },
      undefined,
    );
    expect(engine.runAction).toHaveBeenCalledWith('cardRuleset.setActive', { id: 1, active: false }, undefined);
  });

  it('бросает ActionFailure с code/message/details и не глотает ошибки', async () => {
    const details = { kind: 'field', code: 'elite', typeCode: 'fighter' };
    const engine = engineWith({
      success: false,
      data: null,
      error: { code: 'CARD_RULESET_CONFLICT', message: 'Нельзя удалить', details },
    });
    const api = new CardRulesetsAdminApi(engine);
    const error = await api.update(1, record.manifest).catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ActionFailure);
    expect((error as ActionFailure).code).toBe('CARD_RULESET_CONFLICT');
    expect((error as ActionFailure).message).toBe('Нельзя удалить');
    expect((error as ActionFailure).details).toBe(details);

    const nullEngine = engineWith({ success: true, data: null });
    await expect(new CardRulesetsAdminApi(nullEngine).get(1)).rejects.toMatchObject({
      name: 'ActionFailure',
      code: 'INTERNAL',
    });
  });
});
