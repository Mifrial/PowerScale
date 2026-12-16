import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardGuidesApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesApi';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import { cardGuideStore } from '@/modules/Cards/CardRules/Mock/cardGuideStore';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';

export const mockCardGuidesApi: ICardGuidesApi = {
  async getSections(ruleset: string, _signal?: AbortSignal): Promise<CardGuideSection[]> {
    if (!rulesetStore.getByCode(ruleset.trim())) {
      throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
    }

    return cardGuideStore.getByRuleset(ruleset.trim(), false);
  },
};
