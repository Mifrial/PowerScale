import { describe, expect, it } from 'vitest';
import { AbilityCheckAdvantagesService } from '@/modules/Roleplay/Character/Service/AbilityCheckAdvantagesService';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { CHECK_SPELL_CAST_CODE } from '@/modules/Roleplay/Rule/Constant/Check/CHECK_CODES';

const service = new AbilityCheckAdvantagesService();

function skill(code: string, amount: number, checkCode = CHECK_SPELL_CAST_CODE): Rule {
  return {
    id: 1,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    mechanics: [],
    createdAt: 1,
    spec: {
      type: 'skill',
      zones: {},
      requirements: [],
      grants: [
        {
          level: 1,
          grants: [{ type: 'check_efficiency', amount, check_codes: [checkCode], source_code: 'mastery' }],
        },
      ],
      parent_ability_code: null,
    },
  };
}

function characteristic(code: string, formula?: string): Rule {
  return {
    id: null,
    code,
    type: 'characteristic',
    name: code,
    description: '',
    spaceId: 1,
    mechanics: [],
    createdAt: 1,
    spec: formula ? { type: 'characteristic', formula } : { type: 'characteristic' },
  };
}

function characteristicTrait(code: string, characteristicCode: string, checkCode: string): Rule {
  return {
    id: 1,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    mechanics: [],
    createdAt: 1,
    spec: {
      type: 'trait',
      zones: {},
      requirements: [],
      parent_ability_code: null,
      grants: [
        {
          level: 1,
          grants: [
            {
              type: 'characteristic_modify',
              amount: { type: 'fixed', value: 2 },
              characteristic_code: characteristicCode,
              source_code: 'focus',
              permanent: true,
              check_codes: [checkCode],
            },
          ],
        },
      ],
    },
  };
}

describe('AbilityCheckAdvantagesService.checkCharacteristicModifiersFromAbilities', () => {
  it('разворачивает дельту в операнды формулы и отдаёт её целевой код', () => {
    const rules = [
      characteristic('will'),
      characteristic('fortitude'),
      characteristic('willpower', 'min(will, fortitude)'),
      characteristicTrait('focus-trait', 'will', 'check-will'),
    ];

    expect(
      service.checkCharacteristicModifiersFromAbilities(
        { abilities: [{ ruleCode: 'focus-trait', level: 1 }] },
        rules,
        'check-will',
        'willpower',
      ),
    ).toEqual([
      {
        source_code: 'focus',
        source_label: 'focus-trait',
        delta: 2,
        target_code: 'will',
      },
    ]);
    expect(
      service.checkCharacteristicModifiersFromAbilities(
        { abilities: [{ ruleCode: 'focus-trait', level: 1 }] },
        rules,
        'other-check',
        'willpower',
      ),
    ).toEqual([]);
  });
});

describe('AbilityCheckAdvantagesService.checkEfficiencyDeltasFromAbilities', () => {
  it('грант чужой проверки и нулевой уровень не дают дельту', () => {
    const rules = [skill('element-skill', 1, 'check-intellect')];
    expect(
      service.checkEfficiencyDeltasFromAbilities(
        { abilities: [{ ruleCode: 'element-skill', level: 1 }] },
        rules,
        CHECK_SPELL_CAST_CODE,
      ),
    ).toEqual([]);
    expect(
      service.checkEfficiencyDeltasFromAbilities(
        { abilities: [{ ruleCode: 'element-skill', level: 0 }] },
        rules,
        'check-intellect',
      ),
    ).toEqual([]);
  });

  it('грант +1 и +2 одного источника дают обе дельты', () => {
    const rules = [skill('basic', 1), skill('interaction', 2)];
    expect(
      service.checkEfficiencyDeltasFromAbilities(
        {
          abilities: [
            { ruleCode: 'basic', level: 1 },
            { ruleCode: 'interaction', level: 1 },
          ],
        },
        rules,
        CHECK_SPELL_CAST_CODE,
      ),
    ).toEqual([
      { sourceCode: 'mastery', delta: 1 },
      { sourceCode: 'mastery', delta: 2 },
    ]);
  });
});
