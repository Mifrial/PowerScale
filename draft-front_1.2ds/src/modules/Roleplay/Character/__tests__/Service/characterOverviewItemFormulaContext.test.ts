import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemModifierOperation } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierOperation';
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

/** Модификатор предмета: операции читают характеристики персонажа через контекст формул. */
const modifierRule = (code: string, name: string, operations: ItemModifierOperation[]): Rule =>
  ({
    ...base(null, code, 'item_modifier', name),
    spec: { type_code: 'racial', operations },
  }) as Rule;

const characteristicRules: Rule[] = [
  base(null, 'magic-power', 'characteristic', 'Магия', { type: 'characteristic', group: 'primary' }),
  base(null, 'endurance', 'characteristic', 'Выносливость', { type: 'characteristic', group: 'primary' }),
];

const skinArmorRule = base(null, 'stone-skin', 'item', 'Каменная кожа', {
  category: 'equipment',
  cost_gm: null,
  weight: null,
  innate: true,
  special_rule_codes: [],
  armor: { defense_slots: [], resistance_slots: [], characteristic_limits: [] },
});

const skinLayerModifier = modifierRule('stone-skin-layer', 'Слой каменной кожи', [
  {
    type: 'defense_slot',
    source_code: 'stone-skin-layer',
    durability: 5,
    value: {
      type: 'max',
      items: [
        { type: 'characteristic', characteristic_code: 'magic-power', modifier: 0 },
        { type: 'characteristic', characteristic_code: 'endurance', modifier: 0 },
      ],
    },
  },
]);

const hornsRule = base(null, 'horns', 'item', 'Рога', {
  category: 'equipment',
  cost_gm: null,
  weight: null,
  special_rule_codes: [],
  weapon: {
    min_strength: null,
    weapon_profiles: [
      {
        type: 'strike',
        distance: {
          min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
          max: { type: 'ipari', value: { type: 'dimensional', base: 1, size: 0 } },
        },
        damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'blunt' },
        penetration: { type: 'actionCharacteristic', action: 'strike', characteristic: 'magic-power', modifier: [] },
        action_characteristics: [{ characteristic: 'magic-power', value: { type: 'dimensional', base: 3, size: 0 } }],
        accuracy: dim(4),
        dodge_benefit: -1,
      },
    ],
  },
});

const hornsStrengthModifier = modifierRule('horns-magic-strength', 'Магические рога', [
  {
    type: 'action_strength',
    field: 'penetration',
    delta: 1,
    delta_formula: { type: 'characteristic_size', characteristic_code: 'magic-power' },
  },
]);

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

describe('CharacterOverviewService: характеристики в формулах предмета', () => {
  it('defense_slot с max(characteristic…) даёт слой по характеристикам листа', () => {
    const overview = service.build(
      versionWith({
        characteristics: [
          { ruleCode: 'magic-power', base: dim(4), modifiers: [] },
          { ruleCode: 'endurance', base: dim(3), modifiers: [] },
        ],
        inventory: [
          {
            id: 1,
            ruleCode: 'stone-skin',
            quantity: 1,
            equipped: true,
            modifierRuleCodes: ['stone-skin-layer'],
          },
        ],
      }),
      [...characteristicRules, skinArmorRule, skinLayerModifier],
    );

    expect(overview.defense?.armor).toHaveLength(1);
    expect(overview.defense?.armor[0].lines).toHaveLength(1);
    expect(overview.defense?.armor[0].lines[0].value).toBe(4);
    expect(overview.defense?.armor[0].lines[0].sourceCode).toBe('stone-skin-layer');
  });

  it('action_strength.delta_formula(characteristic_size) на рогах растёт с размером Магии', () => {
    const run = (size: number) =>
      service.build(
        versionWith({
          characteristics: [{ ruleCode: 'magic-power', base: dim(3, size), modifiers: [] }],
          inventory: [
            {
              id: 2,
              ruleCode: 'horns',
              quantity: 1,
              equipped: true,
              modifierRuleCodes: ['horns-magic-strength'],
            },
          ],
        }),
        [...characteristicRules.slice(0, 1), hornsRule, hornsStrengthModifier],
      );

    // База «силы действия» профиля — 3; модификатор добавляет 1 + размер Магии.
    expect(run(0).attacks[0].penetration).toEqual(dim(4));
    expect(run(1).attacks[0].penetration).toEqual(dim(5));
  });

  it('без характеристик в контексте формулы деградируют до 0, но обзор не падает', () => {
    const overview = service.build(
      versionWith({
        characteristics: [],
        inventory: [
          {
            id: 1,
            ruleCode: 'stone-skin',
            quantity: 1,
            equipped: true,
            modifierRuleCodes: ['stone-skin-layer'],
          },
          {
            id: 2,
            ruleCode: 'horns',
            quantity: 1,
            equipped: true,
            modifierRuleCodes: ['horns-magic-strength'],
          },
        ],
      }),
      [...characteristicRules, skinArmorRule, skinLayerModifier, hornsRule, hornsStrengthModifier],
    );

    expect(overview.defense?.armor[0].lines[0].value).toBe(0);
    // Размер отсутствующей Магии — 0: остаётся только статическая дельта.
    expect(overview.attacks[0].penetration).toEqual(dim(4));
  });
});
