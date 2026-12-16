import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';

export interface ICardGuidesApi {
  getSections(ruleset: string, signal?: AbortSignal): Promise<CardGuideSection[]>;
}
