import { describe, it, expect } from 'vitest';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { mockRaceImport } from '@/modules/Roleplay/Rule/Mock/mockRaceImport';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';

const byCode = new Map(ruleCatalog.map((rule) => [rule.code, rule]));

describe('mockGreatSelectionImport (G6)', () => {
  it('карточка great-selection даёт purchase_discount на три группы', () => {
    const rule = byCode.get('great-selection');
    expect(rule?.type).toBe('ability');
    const spec = rule?.spec as AbilitySpec | undefined;
    expect(spec?.type).toBe('trait');
    expect(spec && spec.type !== 'group' ? spec.grants?.[0]?.grants : undefined).toEqual([
      expect.objectContaining({
        type: 'purchase_discount',
        group_codes: ['hearing', 'vision', 'appearance'],
        positive_only: true,
        fraction: 0.5,
        permanent: true,
      }),
    ]);
  });

  it('аргхат получает great-selection автоматически (тестовая ссылка до G7)', () => {
    const arghat = mockRaceImport.find((rule) => rule.code === 'groghaar-arghat');
    const spec = arghat?.spec as RaceSpec | undefined;
    const refs = (spec?.abilities ?? []) as RaceAbilityRef[];

    expect(refs).toEqual(
      expect.arrayContaining([expect.objectContaining({ ability_code: 'great-selection', automatic: true })]),
    );
  });
});
