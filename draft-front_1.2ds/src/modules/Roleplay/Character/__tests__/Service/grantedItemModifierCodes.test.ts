import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { raceSpecService } from '@/modules/Roleplay/Rule/init';
import { GrantedItemService } from '@/modules/Roleplay/Character/Service/GrantedItemService';

function baseRule(code: string, type: Rule['type'], spec?: Rule['spec']): Rule {
  return {
    id: null,
    code,
    type,
    name: code,
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 1767225600,
    spec,
  };
}

const grantRule = baseRule('sharp-eye', 'ability', {
  type: 'skill',
  zones: { or: { kind: 'array', levels_cost: [1] } },
  requirements: [],
  parent_ability_code: null,
  grants: [
    {
      level: 1,
      grants: [{ type: 'item_modification', item_code: 'sword', modifier_code: 'sharp' }],
    },
  ],
} as unknown as Rule['spec']);

describe('GrantedItemService: кэш modifierCodes', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('обходит гранты один раз на набор способностей', () => {
    const service = new GrantedItemService();
    const rules = [grantRule];
    const build = { abilities: [{ ruleCode: 'sharp-eye', level: 1 }], raceRuleCode: null };
    const automatic = vi.spyOn(raceSpecService, 'automaticAbilities');

    expect(service.modifierCodes(build, 'sword', rules)).toEqual(['sharp']);
    expect(service.modifierCodes(build, 'shield', rules)).toEqual([]);
    expect(automatic).toHaveBeenCalledTimes(1);

    expect(
      service.modifierCodes({ abilities: [{ ruleCode: 'sharp-eye', level: 1 }], raceRuleCode: null }, 'sword', rules),
    ).toEqual(['sharp']);
    expect(automatic).toHaveBeenCalledTimes(2);
  });
});
