import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';

export interface ICardRulesetsAdminApi {
  getList(signal?: AbortSignal): Promise<RuleSetRecord[]>;
  get(id: number, signal?: AbortSignal): Promise<RuleSetRecord>;
  create(manifest: RuleSetManifest, signal?: AbortSignal): Promise<RuleSetRecord>;
  update(id: number, manifest: RuleSetManifest, signal?: AbortSignal): Promise<RuleSetRecord>;
  setActive(id: number, active: boolean, signal?: AbortSignal): Promise<RuleSetRecord>;
}
