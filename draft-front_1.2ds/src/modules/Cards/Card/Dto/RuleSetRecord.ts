import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';

export interface RuleSetRecord {
  id: number;
  code: string;
  active: boolean;
  manifest: RuleSetManifest;
}
