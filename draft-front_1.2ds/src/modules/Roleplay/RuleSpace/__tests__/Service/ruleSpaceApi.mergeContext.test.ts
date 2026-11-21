import { describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { RuleSpaceMergeContext } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeContext';
import { RuleSpaceApi } from '@/modules/Roleplay/RuleSpace/Service/RuleSpaceApi';

function apiWithRun(runAction: ReturnType<typeof vi.fn>): RuleSpaceApi {
  return new RuleSpaceApi({ runAction } as unknown as Engine);
}

const context: RuleSpaceMergeContext = {
  base: { revision: 1, rules: [], sections: [] },
  source: { revision: 2, rules: [], sections: [] },
  target: { revision: 1, rules: [], sections: [] },
  inheritedFromSpaceId: 4,
  inheritedRevision: 1,
  mergeBaseRevision: 1,
  sourceRevision: 2,
};

describe('RuleSpaceApi merge context', () => {
  it('читает getMergeContext и возвращает срезы', async () => {
    const runAction = vi.fn().mockResolvedValue({ success: true, data: context });
    const api = apiWithRun(runAction);

    await expect(api.getMergeContext(9)).resolves.toEqual(context);
    expect(runAction).toHaveBeenCalledWith('ruleSpace.getMergeContext', { spaceId: 9 }, undefined);
  });

  it('записывает базу с оптимистической проверкой', async () => {
    const runAction = vi.fn().mockResolvedValue({ success: true, data: { mergeBaseRevision: 2 } });
    const api = apiWithRun(runAction);

    await expect(api.setMergeBase(9, 2, 1)).resolves.toEqual({ mergeBaseRevision: 2 });
    expect(runAction).toHaveBeenCalledWith(
      'ruleSpace.setMergeBase',
      {
        spaceId: 9,
        revision: 2,
        expectedMergeBase: 1,
      },
      undefined,
    );
  });

  it('превращает отказ в ActionFailure', async () => {
    const api = apiWithRun(
      vi.fn().mockResolvedValue({
        success: false,
        data: null,
        error: { code: 'RULESPACE_INVALID', message: 'Не наследник' },
      }),
    );

    await expect(api.getMergeContext(9)).rejects.toMatchObject({ code: 'RULESPACE_INVALID', message: 'Не наследник' });
  });
});
