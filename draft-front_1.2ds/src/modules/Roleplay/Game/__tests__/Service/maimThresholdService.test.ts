import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { MaimThresholdService } from '@/modules/Roleplay/Game/Service/MaimThresholdService';

function rule(code: string, type: Rule['type'], spec: Record<string, unknown>): Rule {
  return {
    id: null,
    code,
    type,
    name: code,
    description: '',
    spaceId: 1,
    keywordIds: [],
    spec: spec as unknown as Rule['spec'],
    mechanics: [],
    createdAt: 1767225600,
  };
}

function maimRule(thresholds?: Record<string, number>): Rule {
  return rule('maim', 'state', {
    value_type: 'number',
    aggregation: 'independent',
    maim: true,
    ...(thresholds ? { maim_thresholds: thresholds } : {}),
  });
}

function recoveryRule(permanent = true, blockLevel = 1): Rule {
  return rule('recovery', 'ability', {
    type: 'trait',
    zones: { os: { kind: 'array', levels_cost: [1] } },
    grants: [
      {
        level: blockLevel,
        grants: [
          {
            type: 'injury_threshold_adjust',
            threshold: 'permanent_fives',
            amount: 1,
            permanent,
          },
        ],
      },
    ],
    parameters: [],
    requirements: [],
    parent_ability_code: null,
  });
}

describe('MaimThresholdService', () => {
  it('без поля — умолчания, явные пороги читаются', () => {
    const service = new MaimThresholdService();

    expect(service.base([maimRule()]).permanent_fives).toBe(1);
    expect(service.base([maimRule({ permanent_fives: 2 })]).permanent_fives).toBe(2);
    expect(service.base([maimRule({ lethal_sixes: 4 })]).lethal_sixes).toBe(4);
    expect(service.base([]).permanent_fives).toBe(1);
  });

  it('купленная карточка сдвигает порог', () => {
    const service = new MaimThresholdService();
    const thresholds = service.resolve([maimRule(), recoveryRule()], {
      abilities: [{ ruleCode: 'recovery', level: 1 }],
      raceRuleCode: null,
    });

    expect(thresholds.permanent_fives).toBe(2);
    expect(thresholds.permanent_sixes).toBe(2);
  });

  it('автоматическая расовая карточка учитывается без покупки', () => {
    const service = new MaimThresholdService();
    const race = rule('feador', 'race', {
      parent_race_code: 'aedo',
      abilities: [{ ability_code: 'recovery', automatic: true }],
    });
    const thresholds = service.resolve([maimRule(), recoveryRule(), race], {
      abilities: [],
      raceRuleCode: 'feador',
    });

    expect(thresholds.permanent_fives).toBe(2);
  });

  it('грант нижнего блока без permanent не действует на верхнем уровне', () => {
    const service = new MaimThresholdService();
    const thresholds = service.resolve([maimRule(), recoveryRule(false, 1)], {
      abilities: [{ ruleCode: 'recovery', level: 2 }],
      raceRuleCode: null,
    });

    expect(thresholds.permanent_fives).toBe(1);
  });

  it('сдвиги двух карточек складываются', () => {
    const service = new MaimThresholdService();
    const second = { ...recoveryRule(), code: 'recovery-2' } as Rule;
    const thresholds = service.resolve([maimRule(), recoveryRule(), second], {
      abilities: [
        { ruleCode: 'recovery', level: 1 },
        { ruleCode: 'recovery-2', level: 1 },
      ],
      raceRuleCode: null,
    });

    expect(thresholds.permanent_fives).toBe(3);
  });
});
