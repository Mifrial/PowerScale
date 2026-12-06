import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';
import { CharacterLineageGrantService } from '@/modules/Roleplay/Character/Service/CharacterLineageGrantService';

const service = new CharacterLineageGrantService();

function baseRule(code: string, type: Rule['type'], spec: Rule['spec']): Rule {
  return {
    id: null,
    code,
    type,
    name: code,
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec,
  };
}

function wrapperRule(
  code: string,
  access: string[] | null,
  modify: { x?: number; n?: number; t?: number; x_add?: number; n_factor?: number; codes?: string[] } | null,
): Rule {
  const grants: Grant[] = [];
  if (access) grants.push({ type: 'lineage_access', codes: access });
  if (modify) grants.push({ type: 'lineage_modify', ...modify });
  const spec: AbilitySpec = {
    type: 'trait',
    zones: {},
    requirements: [],
    grants: [{ level: 1, grants }],
    parent_ability_code: null,
  };

  return baseRule(code, 'ability', spec);
}

function raceRule(code: string, parent: string | null, abilities: RaceAbilityRef[]): Rule {
  const spec: RaceSpec = { parent_race_code: parent, cost_os: 0, characteristics: [], abilities };

  return baseRule(code, 'race', spec);
}

function speciesRule(code: string, parent: string | null, abilities: RaceAbilityRef[]): Rule {
  const spec: SpeciesSpec = { parent_race_code: parent, abilities };

  return baseRule(code, 'species', spec);
}

function version(raceRuleCode: string | null, abilities: CharacterVersion['abilities'] = []): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 1,
    raceRuleCode,
    characteristics: [],
    resources: [],
    abilities,
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 0 },
    money: 0,
    ageYears: null,
    inventory: [],
    states: [],
    senses: [],
  };
}

describe('CharacterLineageGrantService', () => {
  it('нет грантов — доступен весь каталог, параметры не переопределены', () => {
    const rules = [raceRule('human', null, [])];

    expect(service.resolve(rules, version('human'))).toEqual({
      codes: null,
      x: null,
      n: null,
      t: null,
      xAdd: null,
      nFactor: null,
    });
  });

  it('объединяет коды нескольких lineage_access без повторов', () => {
    const rules = [
      wrapperRule('access-a', ['lineage-strength', 'lineage-defense'], null),
      wrapperRule('access-b', ['lineage-magic', 'lineage-strength'], null),
    ];
    const result = service.resolve(
      rules,
      version(null, [
        { ruleCode: 'access-a', level: 1 },
        { ruleCode: 'access-b', level: 1 },
      ]),
    );

    expect(result.codes).toEqual(['lineage-strength', 'lineage-defense', 'lineage-magic']);
  });

  it('lineage_modify.codes добавляются к доступным кодам', () => {
    const rules = [wrapperRule('access', ['lineage-strength'], { codes: ['lineage-magic'] })];

    const result = service.resolve(rules, version(null, [{ ruleCode: 'access', level: 1 }]));

    expect(result.codes).toEqual(['lineage-strength', 'lineage-magic']);
  });

  it('переопределяет x/n/t: действует последнее непустое значение', () => {
    const rules = [wrapperRule('step-a', null, { x: 1, n: 2, t: 6000 }), wrapperRule('step-b', null, { x: 2 })];

    const result = service.resolve(
      rules,
      version(null, [
        { ruleCode: 'step-a', level: 1 },
        { ruleCode: 'step-b', level: 1 },
      ]),
    );

    expect(result).toEqual({ codes: null, x: 2, n: 2, t: 6000, xAdd: null, nFactor: null });
  });

  it('автоматическая расовая обёртка задаёт доступ и x/n/t', () => {
    const rules = [
      speciesRule('draconids', null, [
        { ability_code: 'dragon-blood', automatic: true, parameters: { x: { base: 1, size: 0 } } },
      ]),
      wrapperRule('dragon-blood-arghat', ['lineage-strength', 'lineage-magic'], { x: 2, n: 2, t: 6000 }),
      raceRule('arghat', 'draconids', [{ ability_code: 'dragon-blood-arghat', automatic: true }]),
    ];

    const result = service.resolve(rules, version('arghat'));

    expect(result).toEqual({
      codes: ['lineage-strength', 'lineage-magic'],
      x: 2,
      n: 2,
      t: 6000,
      xAdd: null,
      nFactor: null,
    });
  });

  it('учитывает уровень блока и permanent: непостоянный грант живёт только на своём уровне', () => {
    const spec: AbilitySpec = {
      type: 'trait',
      zones: {},
      requirements: [],
      grants: [
        { level: 1, grants: [{ type: 'lineage_modify', x: 1, permanent: false }] },
        { level: 2, grants: [{ type: 'lineage_access', codes: ['lineage-strength'] }] },
      ],
      parent_ability_code: null,
    };
    const rules = [baseRule('leveled', 'ability', spec)];

    const firstLevel = service.resolve(rules, version(null, [{ ruleCode: 'leveled', level: 1 }]));
    expect(firstLevel).toEqual({ codes: null, x: 1, n: null, t: null, xAdd: null, nFactor: null });

    const secondLevel = service.resolve(rules, version(null, [{ ruleCode: 'leveled', level: 2 }]));
    expect(secondLevel).toEqual({ codes: ['lineage-strength'], x: null, n: null, t: null, xAdd: null, nFactor: null });
  });

  it('уже выбранная способность не задваивается расовой автоматикой', () => {
    const rules = [
      wrapperRule('wrapper', ['lineage-strength'], { x: 2 }),
      raceRule('race', null, [{ ability_code: 'wrapper', automatic: true }]),
    ];

    const result = service.resolve(rules, version('race', [{ ruleCode: 'wrapper', level: 1 }]));

    expect(result).toEqual({ codes: ['lineage-strength'], x: 2, n: null, t: null, xAdd: null, nFactor: null });
  });

  it('x_add суммируется, n_factor перемножается', () => {
    const rules = [
      wrapperRule('full-a', null, { x_add: 1 }),
      wrapperRule('full-b', null, { x_add: 1 }),
      wrapperRule('strong-a', null, { n_factor: 2 }),
      wrapperRule('strong-b', null, { n_factor: 2 }),
    ];

    const result = service.resolve(
      rules,
      version(null, [
        { ruleCode: 'full-a', level: 1 },
        { ruleCode: 'full-b', level: 1 },
        { ruleCode: 'strong-a', level: 1 },
        { ruleCode: 'strong-b', level: 1 },
      ]),
    );

    expect(result.xAdd).toBe(2);
    expect(result.nFactor).toBe(4);
    expect(result.codes).toBeNull();
  });
});
