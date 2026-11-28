import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { CharacterOverviewService } from '@/modules/Roleplay/Character/Service/Overview/CharacterOverviewService';

const dim = (base: number, size = 0) => ({ base, size });

const base = (id: number | null, code: string, type: Rule['type'], name: string, spec?: Rule['spec']): Rule => ({
  id,
  code,
  type,
  name,
  description: '',
  spaceId: 1,
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
  spec,
});

const armorRule = base(null, 'wood-armor-item', 'item', 'Деревянный доспех', {
  category: 'equipment',
  cost_gm: null,
  weight: null,
  innate: true,
  special_rule_codes: [],
  armor: {
    defense_slots: [{ defense: dim(10), durability: 4, source_code: 'armor', protects_internal: false }],
    resistance_slots: [],
    characteristic_limits: [],
  },
});

const reinforcementRule = base(null, 'magic-reinforcement', 'ability', 'Магическое укрепление', {
  type: 'spell',
  zones: {},
  requirements: [],
  grants: [],
  parent_ability_code: null,
  action_components: [],
  spell: {
    power: dim(4, -1),
    control: dim(0),
    duration: { type: 'sustained', power: dim(4, -1) },
    targeting: 'self',
    effects: [
      {
        type: 'defense',
        source_code: 'magic-reinforcement',
        target_item_code: 'wood-armor-item',
        value: { from: 'sustain_power' },
      },
    ],
  },
});

const resistanceRule = base(null, 'magic-resistance', 'ability', 'Сопротивление магии', {
  type: 'trait',
  zones: { os: { kind: 'parameter', per_unit: 2, parameter_code: 'x' } },
  requirements: [],
  parent_ability_code: null,
  parameters: [
    {
      code: 'x',
      kind: 'scalar',
      label: 'X',
      default: 1,
      min: 0,
      max: 10,
      resolution: 'purchase',
    },
  ],
  grants: [
    {
      level: 1,
      grants: [
        {
          type: 'resistance',
          value: { type: 'parameter', per_unit: 1, parameter_code: 'x' },
          source_code: 'innate',
          damage_type_code: 'arcane',
        },
      ],
    },
  ],
});

function versionWith(overrides: Partial<CharacterVersion> = {}): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 5,
    raceRuleCode: null,
    characteristics: [],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 0 },
    money: 0,
    ageYears: null,
    inventory: [],
    states: [],
    senses: [],
    ...overrides,
  };
}

const service = new CharacterOverviewService();

describe('CharacterOverviewService: защита', () => {
  it('прибавка заклинания увеличивает слот доспеха, а не добавляет отдельную плитку', () => {
    const overview = service.build(
      versionWith({
        inventory: [{ id: 4, ruleCode: 'wood-armor-item', quantity: 1, equipped: true, modifierRuleCodes: [] }],
        runtimeDefense: [
          {
            sourceCode: 'magic-reinforcement',
            targetItemCode: 'wood-armor-item',
            value: dim(4),
          },
        ],
      }),
      [armorRule, reinforcementRule],
    );

    expect(overview.defense?.armor).toHaveLength(1);
    expect(overview.defense?.armor[0].lines[0].value).toBe(14);
    expect(overview.defense?.armor[0].lines[0].durability).toBe(4);
    expect(overview.defense?.armor[0].runtimeBonuses).toEqual([
      {
        valueLabel: '4',
        sourceCode: 'magic-reinforcement',
        sourceLabel: 'Магическое укрепление',
      },
    ]);
    expect(overview.defense?.constantDefense).toBe(14);
  });

  it('сопротивления одного источника не дублируются: остаётся сильнейшее', () => {
    const overview = service.build(
      versionWith({
        abilities: [
          { ruleCode: 'magic-resistance', level: 1, parameters: { x: dim(4) } },
          { ruleCode: 'magic-resistance', level: 1, parameters: { x: dim(1) } },
        ],
      }),
      [resistanceRule],
    );

    expect(overview.defense?.resistances).toHaveLength(1);
    expect(overview.defense?.resistances?.[0].value).toBe(4);
    expect(overview.defense?.resistances?.[0].durability).toBeNull();
    expect(overview.defense?.resistances?.[0].sourceLabel).toBe('Сопротивление магии');
  });
});
