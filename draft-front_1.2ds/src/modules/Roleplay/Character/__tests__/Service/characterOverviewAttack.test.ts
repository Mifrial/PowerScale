import { describe, it, expect } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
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

const rules: Rule[] = [
  base(null, 'strength', 'characteristic', 'Сила', { type: 'characteristic', group: 'primary' }),
  base(null, 'alebarda', 'item', 'Алебарда', {
    category: 'equipment',
    cost_gm: 1500,
    weight: { base: 3.5, size: 0 },
    special_rule_codes: [],
    block_profile: { efficiency: dim(4), defense: { base: 5, size: 0 }, resistances: [] },
    weapon: {
      min_strength: dim(3, 2),
      durability: dim(5, 3),
      weapon_profiles: [
        {
          type: 'strike',
          distance: {
            min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
            max: { type: 'ipari', value: { type: 'dimensional', base: 1, size: 0 } },
          },
          damage: {
            formula: {
              type: 'actionCharacteristic',
              action: 'strike',
              characteristic: 'strength',
              modifier: [{ delta: -1, source_code: null, source_label: null }],
            },
            damage_type_code: 'slashing',
          },
          penetration: {
            type: 'actionCharacteristic',
            action: 'strike',
            characteristic: 'strength',
            modifier: [{ delta: -3, source_code: null, source_label: null }],
          },
          accuracy: dim(3),
          dodge_benefit: -1,
        },
      ],
    },
  }),
];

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

describe('CharacterOverviewService: формулы атак', () => {
  it('считает урон/пробитие от ИТОГОВОГО значения Силы (база + модификаторы)', () => {
    // Сила: база {3|0} +2 (тренировка) → итог {5|0} (5). «Сила − 1» → 4, «Сила − 3» → 5↓.
    const version = versionWith({
      characteristics: [
        {
          ruleCode: 'strength',
          base: dim(3),
          modifiers: [{ sourceRuleCode: null, sourceLabel: 'Тренировка', delta: 2, target: 'strength', scope: null }],
        },
      ],
      inventory: [{ id: 1, ruleCode: 'alebarda', quantity: 1, equipped: true }],
    });

    const overview = service.build(version, rules);

    expect(overview.attacks).toHaveLength(1);
    expect(overview.attacks[0].damageLabel).toBe('4 рубящего урона');
    expect(overview.attacks[0].damageFormula).toBe('Сила − 1 (для strike)');
    expect(overview.attacks[0].penetrationLabel).toBe('5↓ пробития');
    expect(overview.attacks[0].reach).toBe(1);
    expect(overview.attacks[0].minDistance).toBe(0);
    expect(overview.attacks[0].falloff).toEqual({ base: 5, size: 0 });
    expect(overview.attacks[0].dodgeBenefit).toBe(-1);
  });

  it('два профиля одного предмета несут разные dodgeBenefit', () => {
    const dual: Rule[] = [
      rules[0]!,
      {
        ...rules[1]!,
        spec: {
          ...(rules[1]!.spec as object),
          category: 'equipment',
          cost_gm: null,
          weight: null,
          special_rule_codes: [],
          block_profile: { efficiency: dim(4), defense: { base: 5, size: 0 }, resistances: [] },
          weapon: {
            min_strength: dim(3, 2),
            durability: dim(5, 3),
            weapon_profiles: [
              {
                type: 'strike',
                distance: {
                  min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                  max: { type: 'ipari', value: { type: 'dimensional', base: 1, size: 0 } },
                },
                damage: {
                  formula: {
                    type: 'actionCharacteristic',
                    action: 'strike',
                    characteristic: 'strength',
                    modifier: [{ delta: -1, source_code: null, source_label: null }],
                  },
                  damage_type_code: 'slashing',
                },
                penetration: { type: 'fixed', value: 0 },
                accuracy: dim(3),
                dodge_benefit: -1,
              },
              {
                type: 'strike',
                distance: {
                  min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                  max: { type: 'ipari', value: { type: 'dimensional', base: 1, size: 0 } },
                },
                damage: {
                  formula: {
                    type: 'actionCharacteristic',
                    action: 'strike',
                    characteristic: 'strength',
                    modifier: [{ delta: -4, source_code: null, source_label: null }],
                  },
                  damage_type_code: 'piercing',
                },
                penetration: { type: 'fixed', value: 0 },
                accuracy: dim(4),
                dodge_benefit: -6,
              },
            ],
          },
        },
      },
    ];
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(4, 1), modifiers: [] }],
      inventory: [{ id: 1, ruleCode: 'alebarda', quantity: 1, equipped: true }],
    });
    const overview = service.build(version, dual);
    expect(overview.attacks.map((attack) => attack.dodgeBenefit)).toEqual([-1, -6]);
  });

  it('две руки на оружии дают +2 к Силе удара', () => {
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(5), modifiers: [] }],
      inventory: [{ id: 1, ruleCode: 'alebarda', quantity: 1, equipped: true, occupyHands: 2 }],
    });
    const twoHand: Rule[] = [
      ...rules.slice(0, 1),
      {
        ...rules[1]!,
        spec: {
          ...(rules[1]!.spec as object),
          category: 'equipment',
          cost_gm: null,
          weight: null,
          special_rule_codes: [],
          occupy_hands: { min: 1, max: 2 },
        },
      },
    ];

    const overview = service.build(version, twoHand);

    expect(overview.attacks[0].damageLabel).toBe('3↑ рубящего урона');
  });

  it('модификатор действия складывается с удержанием и формулой оружия', () => {
    const halfSword: Rule = {
      ...rules[1]!,
      code: 'polutornyy-mech',
      name: 'Полуторный меч',
      spec: {
        ...(rules[1]!.spec as object),
        occupy_hands: { min: 1, max: 2 },
        weapon: {
          ...(rules[1]!.spec as { weapon: object }).weapon,
          weapon_profiles: [
            {
              ...((rules[1]!.spec as { weapon: { weapon_profiles: object[] } }).weapon.weapon_profiles[0] as object),
              damage: {
                formula: {
                  type: 'actionCharacteristic',
                  action: 'strike',
                  characteristic: 'strength',
                  modifier: [{ delta: -2, source_code: null, source_label: null }],
                },
                damage_type_code: 'slashing',
              },
            },
          ],
        },
      },
    } as Rule;
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(3, 2), modifiers: [] }],
      inventory: [{ id: 8, ruleCode: 'polutornyy-mech', quantity: 1, equipped: true, occupyHands: 2 }],
    });

    const base = service.build(version, [rules[0]!, halfSword]);
    const preview = service.attackAtDistance(version, [rules[0]!, halfSword], 'polutornyy-mech', 'strike', 0, 0, 3);

    expect(base.attacks[0].damageLabel).toBe('3↑² рубящего урона');
    expect(preview?.damageLabel).toBe('3↑³ рубящего урона');
  });

  it('без модификаторов база равна итогу (регрессия: не падает)', () => {
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(5), modifiers: [] }],
      inventory: [{ id: 1, ruleCode: 'alebarda', quantity: 1, equipped: true }],
    });

    const overview = service.build(version, rules);

    expect(overview.attacks[0].damageLabel).toBe('4 рубящего урона');
  });

  it('стопка strike quantity 2 даёт два экземпляра оружия', () => {
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(5), modifiers: [] }],
      inventory: [{ id: 7, ruleCode: 'alebarda', quantity: 2, equipped: true }],
    });
    const overview = service.build(version, rules);

    expect(overview.attacks.map((attack) => attack.itemName)).toEqual(['Алебарда 1', 'Алебарда 2']);
    expect(overview.attacks.map((attack) => attack.instanceIndex)).toEqual([0, 1]);
    expect(overview.attacks.every((attack) => attack.inventoryItemId === 7)).toBe(true);
    expect(service.attackAtDistance(version, rules, 'alebarda', 'strike', 0, 0, 0, 1)?.itemName).toBe('Алебарда 2');
  });

  it('экипированный кинжал занимает одну врождённую руку как удар', () => {
    const ruka: Rule = base(null, 'ruka', 'item', 'Рука', {
      category: 'equipment',
      cost_gm: null,
      weight: null,
      innate: true,
      special_rule_codes: [],
      block_profile: { efficiency: dim(5), defense: { base: 1, size: 0 }, resistances: [] },
      weapon: {
        min_strength: dim(3),
        durability: dim(5, 2),
        weapon_profiles: [
          {
            type: 'strike',
            distance: {
              min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } },
            },
            damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'blunt' },
            penetration: { type: 'fixed', value: 0 },
            accuracy: dim(5),
            dodge_benefit: -3,
          },
        ],
      },
    });
    const dagger: Rule = base(null, 'dagger', 'item', 'Кинжал', {
      category: 'equipment',
      cost_gm: 1,
      weight: null,
      special_rule_codes: [],
      weapon: {
        min_strength: dim(3),
        durability: dim(5),
        weapon_profiles: [
          {
            type: 'strike',
            distance: {
              min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } },
            },
            damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'piercing' },
            penetration: { type: 'fixed', value: 0 },
            accuracy: dim(4),
            dodge_benefit: -1,
          },
        ],
      },
    });
    const catalog = [rules[0]!, ruka, dagger];
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(5), modifiers: [] }],
      inventory: [
        { id: 1, ruleCode: 'ruka', quantity: 2, equipped: true },
        { id: 2, ruleCode: 'dagger', quantity: 1, equipped: true, occupyHands: 1 },
      ],
    });
    const overview = service.build(version, catalog);
    const names = overview.attacks.map((attack) => attack.itemName);

    expect(names.filter((name) => name.startsWith('Рука'))).toHaveLength(1);
    expect(names).toContain('Кинжал');
  });

  it('когти не дают второго удара, если рука занята оружием', () => {
    const claws: Rule = base(null, 'claws', 'item', 'Когти', {
      category: 'equipment',
      cost_gm: null,
      weight: null,
      innate: true,
      special_rule_codes: [],
      weapon: {
        min_strength: dim(3),
        durability: dim(5, 2),
        weapon_profiles: [
          {
            type: 'strike',
            distance: {
              min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } },
            },
            damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'cutting' },
            penetration: { type: 'fixed', value: 0 },
            accuracy: dim(4),
            dodge_benefit: -6,
          },
        ],
      },
    });
    const dagger: Rule = base(null, 'dagger', 'item', 'Кинжал', {
      category: 'equipment',
      cost_gm: 1,
      weight: null,
      special_rule_codes: [],
      weapon: {
        min_strength: dim(3),
        durability: dim(5),
        weapon_profiles: [
          {
            type: 'strike',
            distance: {
              min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } },
            },
            damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'piercing' },
            penetration: { type: 'fixed', value: 0 },
            accuracy: dim(4),
            dodge_benefit: -1,
          },
        ],
      },
    });
    const version = versionWith({
      characteristics: [{ ruleCode: 'strength', base: dim(5), modifiers: [] }],
      inventory: [
        { id: 1, ruleCode: 'claws', quantity: 2, equipped: true },
        { id: 2, ruleCode: 'dagger', quantity: 1, equipped: true, occupyHands: 1 },
      ],
    });
    const names = service.build(version, [rules[0]!, claws, dagger]).attacks.map((attack) => attack.itemName);

    expect(names.filter((name) => name.startsWith('Когти'))).toHaveLength(1);
    expect(names).toContain('Кинжал');
  });
});

describe('CharacterOverviewService: потолки экипировки', () => {
  const limitRules: Rule[] = [
    base(null, 'attention', 'characteristic', 'Внимательность', {
      type: 'characteristic',
      group: 'primary',
    }),
    base(null, 'reaction', 'characteristic', 'Реакция', { type: 'characteristic', group: 'primary' }),
    base(null, 'perception', 'characteristic', 'Восприятие', {
      type: 'characteristic',
      formula: 'min(attention, reaction)',
      group: 'primary',
    }),
    base(null, 'klassicheskiy-shchit', 'item', 'Классический щит'),
  ];

  it('limit {3|-1} пишется как 3↓, а не 3; снятие щита убирает потолок и пересчитывает производную', () => {
    const version = versionWith({
      characteristics: [
        { ruleCode: 'attention', base: dim(3), modifiers: [] },
        {
          ruleCode: 'reaction',
          base: dim(3),
          modifiers: [
            {
              sourceRuleCode: 'klassicheskiy-shchit',
              sourceLabel: null,
              delta: 0,
              target: 'reaction',
              scope: null,
              limit: dim(3, -1),
              limitFormula: 'Сила − 3',
            },
          ],
        },
        { ruleCode: 'perception', base: dim(3, -1), modifiers: [] },
      ],
      inventory: [{ id: 1, ruleCode: 'klassicheskiy-shchit', quantity: 1, equipped: true }],
    });
    const equipped = service.build(version, limitRules);
    expect(equipped.characteristics.find((item) => item.ruleCode === 'reaction')?.valueLabel).toBe('3↓');
    expect(equipped.characteristics.find((item) => item.ruleCode === 'perception')?.valueLabel).toBe('3↓');

    const unequipped = service.build(
      { ...version, inventory: [{ id: 1, ruleCode: 'klassicheskiy-shchit', quantity: 1, equipped: false }] },
      limitRules,
    );
    expect(unequipped.characteristics.find((item) => item.ruleCode === 'reaction')?.valueLabel).toBe('3');
    expect(unequipped.characteristics.find((item) => item.ruleCode === 'perception')?.valueLabel).toBe('3');
    expect(
      unequipped.characteristics.find((item) => item.ruleCode === 'reaction')?.modifiers.some((item) => item.limit),
    ).toBe(false);
  });
});

describe('CharacterOverviewService: шаг расы в дистанции', () => {
  it('переводит дистанцию в шагах через шаг расы, а не через 1 ипари', () => {
    const stepRules: Rule[] = [
      base(null, 'race', 'race', 'Раса', {
        parent_race_code: null,
        abilities: [{ ability_code: 'long-step', automatic: true }],
      }),
      base(null, 'long-step', 'ability', 'Длинный шаг', {
        type: 'trait',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        movement_step_size_delta: 1,
      }),
      base(null, 'spear', 'item', 'Копьё', {
        category: 'equipment',
        cost_gm: 1,
        weight: null,
        special_rule_codes: [],
        weapon: {
          min_strength: dim(3),
          durability: dim(5),
          weapon_profiles: [
            {
              type: 'throw',
              distance: { min: { type: 'step', value: { type: 'fixed', value: 1 } }, max: null },
              falloff: { type: 'step', value: { type: 'fixed', value: 2 } },
              damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'piercing' },
              penetration: { type: 'fixed', value: 0 },
              accuracy: dim(3),
            },
          ],
        },
      }),
    ];
    const version = versionWith({
      raceRuleCode: 'race',
      abilities: [],
      inventory: [{ id: 1, ruleCode: 'spear', quantity: 1, equipped: true }],
    });

    const overview = service.build(version, stepRules);

    expect(overview.attacks).toHaveLength(1);
    expect(overview.attacks[0].distanceMinValue).toEqual({ base: 1, size: 1 });
    expect(overview.attacks[0].reach).toBe(2);
    expect(overview.attacks[0].falloff).toEqual({ base: 2, size: 1 });
  });

  it('модификатор состояния подписан источником и именем состояния', () => {
    const stateRules: Rule[] = [
      base(null, 'reaction', 'characteristic', 'Реакция', { type: 'characteristic', group: 'primary' }),
      base(null, 'sharpened-senses', 'state', 'Обострённые чувства', {
        value_type: 'flag',
        aggregation: 'independent',
        effects: [],
      } as Rule['spec']),
    ];
    const version = versionWith({
      characteristics: [
        {
          ruleCode: 'reaction',
          base: dim(3),
          modifiers: [
            { sourceRuleCode: 'sharpened-senses', sourceLabel: null, delta: 3, target: 'reaction', scope: null },
          ],
        },
      ],
    });

    const overview = service.build(version, stateRules);
    const reaction = overview.characteristics.find((item) => item.ruleCode === 'reaction');

    expect(reaction ? new DimensionalNumber(reaction.value).toNumber() : null).toBe(6);
    expect(reaction?.modifiers[0]?.source).toBe('Состояние (Обострённые чувства)');
    expect(reaction?.modifiers[0]?.sourceRole).toBeNull();
  });
});
