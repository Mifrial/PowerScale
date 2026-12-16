import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

let records: RuleSetRecord[] = structuredClone(rulesetManifests);

export const rulesetStore = {
  getAll(): RuleSetRecord[] {
    return structuredClone(records);
  },

  getActive(): RuleSetRecord[] {
    return structuredClone(records.filter((record) => record.active));
  },

  getByCode(code: string): RuleSetRecord | null {
    const record = records.find((entry) => entry.code === code);

    return record ? structuredClone(record) : null;
  },

  mutate(mutator: (draft: RuleSetRecord[]) => RuleSetRecord[]): void {
    records = structuredClone(mutator(structuredClone(records)));
  },

  reset(): void {
    records = structuredClone(rulesetManifests);
  },
};

export function resetMockRulesets(): void {
  rulesetStore.reset();
}
