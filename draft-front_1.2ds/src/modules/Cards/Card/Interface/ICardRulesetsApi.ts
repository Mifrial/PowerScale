import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';

export interface ICardRulesetsApi {
  getRulesets(signal?: AbortSignal): Promise<RuleSetRecord[]>;
  getRulesetByCode(code: string, signal?: AbortSignal): Promise<RuleSetRecord>;
}
