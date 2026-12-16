import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardRulesetsApi } from '@/modules/Cards/Card/Interface/ICardRulesetsApi';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';

export const mockCardRulesetsApi: ICardRulesetsApi = {
  async getRulesets(_signal?: AbortSignal): Promise<RuleSetRecord[]> {
    return rulesetStore.getActive();
  },

  async getRulesetByCode(code: string, _signal?: AbortSignal): Promise<RuleSetRecord> {
    const record = rulesetStore.getByCode(code);
    if (!record) {
      throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
    }

    return record;
  },
};
