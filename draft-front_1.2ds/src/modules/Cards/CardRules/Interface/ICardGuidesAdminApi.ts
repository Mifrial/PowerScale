import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import type { CardGuideSectionCreateRequest } from '@/modules/Cards/CardRules/Dto/CardGuideSectionCreateRequest';
import type { CardGuideSectionUpdateRequest } from '@/modules/Cards/CardRules/Dto/CardGuideSectionUpdateRequest';

export interface ICardGuidesAdminApi {
  getList(ruleset: string, signal?: AbortSignal): Promise<CardGuideSection[]>;
  get(id: number, signal?: AbortSignal): Promise<CardGuideSection>;
  create(request: CardGuideSectionCreateRequest, signal?: AbortSignal): Promise<CardGuideSection>;
  update(request: CardGuideSectionUpdateRequest, signal?: AbortSignal): Promise<CardGuideSection>;
  setActive(id: number, active: boolean, signal?: AbortSignal): Promise<CardGuideSection>;
  reorder(ruleset: string, ids: number[], signal?: AbortSignal): Promise<void>;
}
