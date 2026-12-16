import { describe, it, expect } from 'vitest';
import { ruleValidationService } from '@/modules/Roleplay/Rule/Service/Instance/ruleValidationService';
import { abilitySpecService } from '@/modules/Roleplay/Rule/Service/Instance/abilitySpecService';
import { itemSpecService } from '@/modules/Roleplay/Rule/Service/Instance/itemSpecService';
import { raceSpecService } from '@/modules/Roleplay/Rule/Service/Instance/raceSpecService';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const baseRule = (id: number | null, code: string, type: Rule['type'], spec?: any): Rule => ({
  mechanics: [],
  id,
  code,
  type,
  name: code,
  description: '',
  spaceId: 1,
  spec,
  createdAt: 1767225600,
});

describe('validateRuleReferences', () => {
  it('passes for a fully consistent pool', () => {
    const rules: Rule[] = [
      baseRule(null, 'strength', 'characteristic'),
      baseRule(null, 'slashing', 'damage_type'),
      baseRule(null, 'rule-6-and-1', 'simple'),
      baseRule(null, 'sword', 'item', {
        special_rule_codes: ['rule-6-and-1'],
        weapon: {
          weapon_profiles: [
            {
              type: 'strike',
              distance: {
                min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                max: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              },
              damage: {
                formula: { type: 'characteristic', characteristic_code: 'strength', modifier: 0 },
                damage_type_code: 'slashing',
              },
              penetration: { type: 'characteristic', characteristic_code: 'strength', modifier: 0 },
            },
          ],
        },
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('reports missing characteristic code in item formula', () => {
    const rules: Rule[] = [
      baseRule(null, 'slashing', 'damage_type'),
      baseRule(null, 'sword', 'item', {
        weapon: {
          weapon_profiles: [
            {
              type: 'strike',
              distance: {
                min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                max: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              },
              damage: {
                formula: { type: 'characteristic', characteristic_code: 'strength', modifier: 0 },
                damage_type_code: 'slashing',
              },
              penetration: { type: 'fixed', value: 1 },
            },
          ],
        },
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ ruleCode: 'sword', refCode: 'strength', expectedType: 'characteristic' });
  });

  it('reports type mismatch when item references a characteristic as damage_type', () => {
    const rules: Rule[] = [
      baseRule(null, 'strength', 'characteristic'),
      baseRule(null, 'sword', 'item', {
        weapon: {
          weapon_profiles: [
            {
              type: 'strike',
              distance: {
                min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                max: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              },
              damage: { formula: { type: 'fixed', value: 2 }, damage_type_code: 'strength' },
              penetration: { type: 'fixed', value: 1 },
            },
          ],
        },
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'strength', expectedType: 'damage_type' });
  });

  it('validates ability references: requirements, grants, action costs', () => {
    const rules: Rule[] = [
      baseRule(null, 'melee-fighting', 'ability'),
      baseRule(null, 'action-points', 'resource', { is_dimensional: true, initial_value: 3 }),
      baseRule(null, 'strength', 'characteristic'),
      baseRule(null, 'double-strike', 'ability', {
        requirements: [
          { level: 1, requirements: [{ type: 'has_ability', ability_code: 'melee-fighting', min_level: 1 }] },
        ],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'characteristic_modify',
                characteristic_code: 'strength',
                amount: { type: 'fixed', value: 1 },
                permanent: true,
              },
            ],
          },
        ],
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('validates item_recorded_spell references', () => {
    const rules: Rule[] = [
      baseRule(null, 'maw', 'item'),
      baseRule(null, 'recorded-maw', 'ability', {
        type: 'trait',
        grants: [
          {
            level: 1,
            grants: [{ type: 'item_recorded_spell', item_code: 'maw', spell_code: 'missing-spell', permanent: true }],
          },
        ],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors.some((error) => error.refCode === 'missing-spell' && error.expectedType === 'ability')).toBe(true);
  });

  it('reports missing resource in ability action cost', () => {
    const rules: Rule[] = [
      baseRule(null, 'double-strike', 'ability', {
        requirements: [],
        grants: [],
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'action-points', expectedType: 'resource' });
  });

  it('checks the state reference of a state_absent requirement', () => {
    const rules: Rule[] = [
      baseRule(null, 'dragon-blood', 'ability', {
        requirements: [{ level: 1, requirements: [{ type: 'state_absent', state_code: 'lineage-cooldown' }] }],
        grants: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'lineage-cooldown', expectedType: 'state' });
  });

  it('checks ability_level formula inside a level grant', () => {
    const rules: Rule[] = [
      baseRule(null, 'melee-fighting', 'ability'),
      baseRule(null, 'strength', 'characteristic'),
      baseRule(null, 'melee-mastery', 'ability', {
        requirements: [],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'characteristic_modify',
                characteristic_code: 'strength',
                amount: { type: 'ability_level', ability_code: 'melee-fighting', multiplier: 1, offset: 0 },
              },
            ],
          },
        ],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('validates resistance grant: damage_type and source refs', () => {
    const rules: Rule[] = [
      baseRule(null, 'magic', 'damage_type'),
      baseRule(null, 'innate', 'source'),
      baseRule(null, 'magic-resistance', 'ability', {
        requirements: [],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'resistance',
                damage_type_code: 'magic',
                value: { base: 2, size: 0 },
                source_code: 'innate',
              },
            ],
          },
        ],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);

    const bad = [
      baseRule(null, 'magic-resistance', 'ability', {
        requirements: [],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'resistance',
                damage_type_code: 'missing-dt',
                value: { base: 2, size: 0 },
                source_code: 'missing-source',
              },
            ],
          },
        ],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(bad, []);
    expect(errors.some((e) => e.refCode === 'missing-dt' && e.expectedType === 'damage_type')).toBe(true);
    expect(errors.some((e) => e.refCode === 'missing-source' && e.expectedType === 'source')).toBe(true);
  });

  it('validates keyword references against provided keywords', () => {
    const rules: Rule[] = [
      baseRule(null, 'melee-fighting', 'ability', {
        requirements: [
          { level: 1, requirements: [{ type: 'has_ability_keyword', keyword_code: 'combat', min_count: 1 }] },
        ],
        grants: [],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [{ code: 'combat', name: 'Боевое' }])).toEqual([]);
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'combat', expectedType: 'keyword' });
  });

  it('validates level-based requirements references', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: true, initial_value: { base: 3, size: 0 } }),
      baseRule(null, 'melee-fighting', 'ability', {
        requirements: [
          {
            level: 2,
            requirements: [{ type: 'resource_limit', resource_code: 'action-points', min: { base: 2, size: 0 } }],
          },
        ],
        grants: [],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);

    const bad = [
      baseRule(null, 'melee-fighting', 'ability', {
        requirements: [
          {
            level: 2,
            requirements: [{ type: 'resource_limit', resource_code: 'missing-resource', min: { base: 2, size: 0 } }],
          },
        ],
        grants: [],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(bad, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing-resource', expectedType: 'resource' });
  });

  it('validates characteristic formula string references', () => {
    const rules: Rule[] = [
      baseRule(null, 'memory', 'characteristic'),
      baseRule(null, 'reasoning', 'characteristic'),
      baseRule(null, 'intellect', 'characteristic', { formula: 'min(memory, reasoning)' }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);

    const bad = [
      baseRule(null, 'memory', 'characteristic'),
      baseRule(null, 'intellect', 'characteristic', { formula: 'min(memory, dexterity)' }),
    ];
    const errors = ruleValidationService.validateRuleReferences(bad, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'dexterity', expectedType: 'characteristic' });
  });

  it('validates race references: parent species, characteristics, abilities', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', { parent_race_code: null, abilities: [] }),
      baseRule(null, 'strength', 'characteristic'),
      baseRule(null, 'keen-hearing', 'ability'),
      baseRule(null, 'elf', 'race', {
        parent_race_code: 'elves',
        cost_os: 8,
        characteristics: [{ characteristic_code: 'strength', mode: 'fixed', base: { base: 3, size: 0 } }],
        abilities: [{ ability_code: 'keen-hearing', automatic: true }],
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('reports race parent referencing a race instead of a species', () => {
    const rules: Rule[] = [
      baseRule(null, 'human', 'race'),
      baseRule(null, 'elf', 'race', {
        parent_race_code: 'human',
        cost_os: 8,
        characteristics: [],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'human', expectedType: 'species' });
  });

  it('reports missing characteristic in race characteristics', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [{ characteristic_code: 'missing-stat', mode: 'fixed', base: { base: 3, size: 0 } }],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing-stat', expectedType: 'characteristic' });
  });

  it('validates species references: parent species and abilities', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', { parent_race_code: null, abilities: [] }),
      baseRule(null, 'keen-hearing', 'ability'),
      // Локальная абстрактная фикстура, не код каталога.
      baseRule(null, 'forest-elves', 'species', {
        parent_race_code: 'elves',
        abilities: [{ ability_code: 'keen-hearing', automatic: true }],
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('validates ability zone keys reference point rules', () => {
    const rules: Rule[] = [
      baseRule(null, 'os', 'points'),
      baseRule(null, 'keen-hearing', 'ability', {
        zones: { os: { kind: 'automatic' } },
        requirements: [],
        grants: [],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('reports a missing point rule for a zone key', () => {
    const rules: Rule[] = [
      baseRule(null, 'keen-hearing', 'ability', {
        zones: { missing: { kind: 'automatic' } },
        requirements: [],
        grants: [],
        action_components: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing', expectedType: 'points' });
  });

  it('passes for a state with valid characteristic and decay refs', () => {
    const rules: Rule[] = [
      baseRule(null, 'strength', 'characteristic'),
      baseRule(null, 'weakness', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        effects: [
          { type: 'characteristic_modify', characteristic_code: 'strength', amount: -3 },
          {
            type: 'damage_over_time',
            damage: { kind: 'value' },
            decay: { kind: 'characteristic', characteristic_code: 'strength' },
          },
        ],
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('reports missing suppressed state ref and passes for a live one', () => {
    const live: Rule[] = [
      baseRule(null, 'unstable', 'state', { value_type: 'number', aggregation: 'sum' }),
      baseRule(null, 'lying', 'state', {
        value_type: 'flag',
        aggregation: 'sum',
        suppressed_state_codes: ['unstable'],
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(live, [])).toEqual([]);

    const broken: Rule[] = [
      baseRule(null, 'lying', 'state', {
        value_type: 'flag',
        aggregation: 'sum',
        suppressed_state_codes: ['missing'],
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(broken, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing', expectedType: 'state' });
  });

  it('validates increase check link and outcome state refs', () => {
    const live: Rule[] = [
      baseRule(null, 'lying', 'state', { value_type: 'flag', aggregation: 'max' }),
      baseRule(null, 'check-unstable', 'check', {
        difficulty_input: { kind: 'from_state', state_code: 'unstable' },
        outcomes: [{ max_rating: 0, state_rule_code: 'lying' }],
      }),
      baseRule(null, 'unstable', 'state', {
        value_type: 'number',
        aggregation: 'sum',
        increase_check_code: 'check-unstable',
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(live, [])).toEqual([]);

    const broken: Rule[] = [
      baseRule(null, 'unstable', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        increase_check_code: 'missing',
      }),
      baseRule(null, 'check-unstable', 'check', {
        difficulty_input: { kind: 'ask' },
        outcomes: [{ max_rating: 0, state_rule_code: 'missing' }],
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(broken, []);
    expect(errors.some((error) => error.refCode === 'missing' && error.expectedType === 'check')).toBe(true);
    expect(errors.some((error) => error.refCode === 'missing' && error.expectedType === 'state')).toBe(true);
  });

  it('reports missing characteristic ref in a check-based decay', () => {
    const rules: Rule[] = [
      baseRule(null, 'poison', 'state', {
        value_type: 'flag',
        aggregation: 'independent',
        effects: [
          {
            type: 'damage_over_time',
            damage: { kind: 'fixed', amount: 3 },
            decay: { kind: 'check', characteristic_code: 'missing-check' },
          },
        ],
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing-check', expectedType: 'characteristic' });
  });

  it('passes for a consistent poison rule', () => {
    const rules: Rule[] = [
      baseRule(null, 'poison-1', 'damage_type'),
      baseRule(null, 'poison-x', 'poison', {
        damage_type_code: 'poison-1',
        default_strength: { base: 3, size: 1 },
        default_periodicity: { kind: 'literal', value: 2, step: 'turn' },
        default_decay: { kind: 'fixed', value: 1 },
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });

  it('reports missing damage_type ref in a poison rule', () => {
    const rules: Rule[] = [
      baseRule(null, 'poison-x', 'poison', {
        damage_type_code: 'missing-dt',
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing-dt', expectedType: 'damage_type' });
  });

  it('reports missing characteristic ref in poison decay', () => {
    const rules: Rule[] = [
      baseRule(null, 'poison-1', 'damage_type'),
      baseRule(null, 'poison-x', 'poison', {
        damage_type_code: 'poison-1',
        default_decay: { kind: 'check', characteristic_code: 'missing-char' },
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors.some((e) => e.refCode === 'missing-char')).toBe(true);
  });

  it('reports missing characteristic ref in state effects', () => {
    const rules: Rule[] = [
      baseRule(null, 'stunned', 'state', {
        value_type: 'number',
        aggregation: 'sum',
        effects: [{ type: 'characteristic_modify', characteristic_code: 'missing-char', amount: -3 }],
      }),
    ];
    const errors = ruleValidationService.validateRuleReferences(rules, []);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ refCode: 'missing-char', expectedType: 'characteristic' });
  });
});

describe('resolveAbilityTypeFromTags', () => {
  it('maps keyword combinations to ability types by precedence', () => {
    expect(abilitySpecService.resolveTypeFromKeywords(['trait'])).toBe('trait');
    expect(abilitySpecService.resolveTypeFromKeywords(['feature'])).toBe('feature');
    expect(abilitySpecService.resolveTypeFromKeywords(['skill'])).toBe('skill');
    expect(abilitySpecService.resolveTypeFromKeywords(['skill', 'action'])).toBe('action');
    expect(abilitySpecService.resolveTypeFromKeywords(['skill', 'action', 'process'])).toBe('process');
    expect(abilitySpecService.resolveTypeFromKeywords(['skill', 'magic', 'action', 'spell'])).toBe('spell');
  });

  it('prefers most specific type when multiple distinctive keywords present', () => {
    expect(abilitySpecService.resolveTypeFromKeywords(['action', 'spell'])).toBe('spell');
    expect(abilitySpecService.resolveTypeFromKeywords(['process', 'action'])).toBe('process');
    expect(abilitySpecService.resolveTypeFromKeywords(['action', 'trait'])).toBe('action');
  });

  it('returns null for unrelated keywords or empty set', () => {
    expect(abilitySpecService.resolveTypeFromKeywords([])).toBeNull();
    expect(abilitySpecService.resolveTypeFromKeywords(['combat', 'utility'])).toBeNull();
  });
});

describe('validateAbilityStructure', () => {
  const keywords = [
    { id: 1, code: 'skill', name: 'Навык' },
    { id: 2, code: 'action', name: 'Действие' },
    { id: 3, code: 'process', name: 'Процесс' },
    { id: 4, code: 'spell', name: 'Заклинание' },
  ];

  it('requires an action point cost for action type', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'strike', 'ability', {
        type: 'action',
        action_components: [],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ ruleCode: 'strike' });
    expect(errors[0].message).toContain('1 ОД');
  });

  it('passes action type with an action point cost', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'strike', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateAbilityStructure(rules, keywords)).toEqual([]);
  });

  it('принимает эффект сцены из справочника', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'bolt', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        vfx: [{ effect_id: 'lightning-strike', on: 'cast', anchor: 'target', scale: 1.5 }],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];

    expect(ruleValidationService.validateAbilityStructure(rules, keywords)).toEqual([]);
  });

  it('предупреждает о неизвестном эффекте сцены и плохих числах', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'bolt', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        vfx: [{ effect_id: 'fireball', on: 'hit', anchor: 'targets', scale: 0, delay: -1 }],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const messages = ruleValidationService.validateAbilityStructure(rules, keywords).map((error) => error.message);

    expect(messages.some((message) => message.includes('неизвестный id «fireball»'))).toBe(true);
    expect(messages.some((message) => message.includes('размер должен быть положительным'))).toBe(true);
    expect(messages.some((message) => message.includes('задержка не может быть отрицательной'))).toBe(true);
  });

  it('принимает сопутствующее действие с ОД и apply_state', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'lineage', 'state'),
      baseRule(null, 'lineage-cooldown', 'state'),
      baseRule(null, 'dragon-blood', 'ability', {
        type: 'action',
        concomitant: true,
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 2 }],
        action_effects: [
          {
            type: 'apply_state',
            state_code: 'lineage',
            parameter_map: { duration: 'n' },
            choices: { codes: 'x' },
          },
          { type: 'apply_state', state_code: 'lineage-cooldown', parameter_map: { duration: 't' } },
        ],
        requirements: [{ level: 1, requirements: [{ type: 'state_absent', state_code: 'lineage-cooldown' }] }],
        grants: [],
        parent_ability_code: null,
      }),
    ];

    expect(ruleValidationService.validateAbilityStructure(rules, keywords)).toEqual([]);
  });

  it('отклоняет сопутствующее действие без apply_state, с нулевой ценой и другим ресурсом', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'dragon-blood', 'ability', {
        type: 'action',
        concomitant: true,
        action_components: [
          { type: 'resource', resource_code: 'action-points', amount: 0 },
          { type: 'resource', resource_code: 'mana', amount: 1 },
        ],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const messages = ruleValidationService.validateAbilityStructure(rules, keywords).map((error) => error.message);

    expect(messages.some((message) => message.includes('хотя бы один эффект apply_state'))).toBe(true);
    expect(messages.some((message) => message.includes('целым числом ≥ 1 или N ходов'))).toBe(true);
    expect(messages.some((message) => message.includes('других ресурсных компонентов'))).toBe(true);
  });

  it('принимает цену сопутствующего действия в ходах', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'lineage', 'state'),
      baseRule(null, 'dragon-blood', 'ability', {
        type: 'action',
        concomitant: true,
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: { type: 'turn', count: 1 } }],
        action_effects: [{ type: 'apply_state', state_code: 'lineage' }],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];

    expect(ruleValidationService.validateAbilityStructure(rules, keywords)).toEqual([]);
  });

  it('concomitant допустим только у действия', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'lineage', 'state'),
      baseRule(null, 'bolt', 'ability', {
        type: 'spell',
        concomitant: true,
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
        },
        hit_resolution: { type: 'none' },
        action_effects: [{ type: 'apply_state', state_code: 'lineage' }],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const messages = ruleValidationService.validateAbilityStructure(rules, keywords).map((error) => error.message);

    expect(messages.some((message) => message.includes('сопутствующее действие доступно только'))).toBe(true);
  });

  it('проверяет карты параметров apply_state и требование state_absent', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'lineage', 'state'),
      baseRule(null, 'dragon-blood', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        action_effects: [
          {
            type: 'apply_state',
            state_code: 'lineage',
            parameter_map: { '': 'n', ' duration ': 'n', duration: 'n' },
            choices: { codes: '' },
          },
        ],
        requirements: [{ level: 1, requirements: [{ type: 'state_absent', state_code: '' }] }],
        grants: [],
        parent_ability_code: null,
      }),
    ];
    const messages = ruleValidationService.validateAbilityStructure(rules, keywords).map((error) => error.message);

    expect(messages.some((message) => message.includes('параметры состояния — ключи и значения'))).toBe(true);
    expect(messages.some((message) => message.includes('параметры состояния — ключи повторяются'))).toBe(true);
    expect(messages.some((message) => message.includes('выбор кодов — ключи и значения'))).toBe(true);
    expect(messages.some((message) => message.includes('требование state_absent должно указывать состояние'))).toBe(
      true,
    );
  });

  it('принимает гранты родословной и проверяет коды и числа', () => {
    const valid: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'dragon-blood', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 2 }],
        grants: [
          {
            level: 1,
            grants: [
              { type: 'lineage_access', codes: ['lineage-resistance', 'lineage-defense'] },
              {
                type: 'lineage_modify',
                x: 2,
                n: 2,
                t: 6000,
                codes: ['lineage-magic'],
              },
              { type: 'lineage_modify', x_add: 1, n_factor: 2 },
            ],
          },
        ],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const invalid: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'dragon-blood', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 2 }],
        grants: [
          {
            level: 1,
            grants: [
              { type: 'lineage_access', codes: ['', 'lineage-defense', 'lineage-defense'] },
              { type: 'lineage_modify', x: 0, n: 0, t: -1, codes: ['lineage-magic', 'lineage-magic'] },
              { type: 'lineage_modify', x: 2, x_add: 1 },
              { type: 'lineage_modify', n: 2, n_factor: 2 },
              { type: 'lineage_modify', x_add: -1, n_factor: 0 },
            ],
          },
        ],
        requirements: [],
        parent_ability_code: null,
      }),
    ];

    expect(ruleValidationService.validateAbilityStructure(valid, keywords)).toEqual([]);
    const messages = ruleValidationService.validateAbilityStructure(invalid, keywords).map((error) => error.message);
    expect(messages.some((message) => message.includes('lineage_access: коды не могут быть пустыми'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_access: коды повторяются'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: x должен быть ≥ 1'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: n должен быть ≥ 1'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: t должен быть ≥ 0'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: x_add должен быть ≥ 0'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: n_factor должен быть ≥ 1'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: x и x_add'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: n и n_factor'))).toBe(true);
    expect(messages.some((message) => message.includes('lineage_modify: коды повторяются'))).toBe(true);
  });

  it('проверяет скидку на покупку групп', () => {
    const group = (code: string): Rule => baseRule(null, code, 'ability', { type: 'group', selectLimit: 1 });
    const discountCard = (code: string, grants: unknown[]): Rule =>
      baseRule(null, code, 'ability', {
        type: 'trait',
        zones: { os: { kind: 'array', levels_cost: [2] } },
        grants: [{ level: 1, grants }],
        requirements: [],
        parent_ability_code: null,
      });

    const valid: Rule[] = [
      group('hearing'),
      group('vision'),
      group('appearance'),
      discountCard('great-selection', [
        {
          type: 'purchase_discount',
          group_codes: ['hearing', 'vision', 'appearance'],
          positive_only: true,
          fraction: 0.5,
        },
      ]),
    ];
    expect(ruleValidationService.validateAbilityStructure(valid, keywords)).toEqual([]);

    const invalid: Rule[] = [
      group('hearing'),
      baseRule(null, 'not-group', 'ability', {
        type: 'trait',
        zones: {},
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
      discountCard('bad-discount', [
        {
          type: 'purchase_discount',
          group_codes: ['', 'hearing', 'hearing', 'missing', 'not-group'],
          positive_only: 'yes',
          fraction: 1.5,
        },
        { type: 'purchase_discount', group_codes: [], positive_only: true, fraction: 0 },
      ]),
    ];
    const messages = ruleValidationService.validateAbilityStructure(invalid, keywords).map((error) => error.message);
    expect(messages.some((message) => message.includes('укажите хотя бы одну группу'))).toBe(true);
    expect(messages.some((message) => message.includes('коды групп не могут быть пустыми'))).toBe(true);
    expect(messages.some((message) => message.includes('коды групп повторяются'))).toBe(true);
    expect(messages.some((message) => message.includes('группа «missing» не найдена'))).toBe(true);
    expect(messages.some((message) => message.includes('«not-group» не является группой'))).toBe(true);
    expect(messages.some((message) => message.includes('positive_only должен быть boolean'))).toBe(true);
    expect(messages.some((message) => message.includes('доля должна быть числом в диапазоне (0, 1]'))).toBe(true);
  });

  it('принимает поля маневра, траты жетона и мощи источника как общие', () => {
    const rules: Rule[] = [
      baseRule(null, 'skill', 'ability', {
        type: 'skill',
        maneuver: {
          trigger: 'strike',
          window: 'after_defense_before_check',
          attack: 'auto_fail',
          check: { attacker: [], target: [] },
          outcome: { on_target_passed: 'may_ignore', on_target_failed: [] },
        },
        token_spend: { resource_code: 'concentration', check: 'check-hit', bonus: { target: 'accuracy', amount: 1 } },
        spell_source_power: { scope: { kind: 'any' }, amount: { type: 'ability_level', ability_code: 'skill' } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];

    const messages = ruleValidationService.validateAbilityStructure(rules, keywords).map((error) => error.message);
    expect(messages.filter((message) => message.includes('не относится к типу способности'))).toEqual([]);
  });

  it('принимает reaction и support у действия и отвергает неизвестное поле', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'support-in-combat', 'ability', {
        type: 'action',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        reaction: { trigger: 'strike', window: 'before_defense', performer: 'third_party' },
        support: { sides: ['attacker'], advantage: 1 },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
      baseRule(null, 'junk', 'ability', {
        type: 'skill',
        totally_unknown_field: true,
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];

    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    const unsupported = errors.filter((error) => error.message.includes('не относится к типу способности'));
    expect(unsupported.map((error) => error.ruleCode)).toEqual(['junk']);
    expect(unsupported[0].message).toContain('totally_unknown_field');
  });

  it('отклоняет размерную пару у scalar-параметра', () => {
    const rules: Rule[] = [
      baseRule(null, 'innate-strength', 'ability', {
        type: 'trait',
        parameters: [
          {
            code: 'x',
            label: 'X',
            kind: 'scalar',
            resolution: 'purchase',
            default: { base: 0, size: 0 },
          },
        ],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((error) => error.message.includes('kind scalar'))).toBe(true);
  });

  it('allows a one-step self-looping process and rejects an empty one', () => {
    const empty = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'movement', 'ability', {
          type: 'process',
          action_components: [],
          process: { steps: [], transition: { mode: 'chain', max_shift: 1 } },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(empty.some((e) => e.message.includes('хотя бы один шаг'))).toBe(true);

    const selfLoop = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'movement', 'ability', {
          type: 'process',
          action_components: [],
          process: {
            steps: [
              {
                code: 'run',
                name: 'Бег',
                description: '',
                interruption: { mode: 'normal' },
                costs: [{ resource_code: 'action-points', amount: 1 }],
              },
            ],
            start_step_code: 'run',
            transition: { mode: 'custom', edges: [{ from: 'run', to: 'run' }] },
          },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(selfLoop.some((e) => e.message.includes('хотя бы один шаг'))).toBe(false);
  });

  it('validates process steps have action point cost and existing start step', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'movement', 'ability', {
        type: 'process',
        action_components: [],
        process: {
          steps: [
            {
              code: 'walk',
              name: 'Ходьба',
              description: '',
              interruption: { mode: 'normal' },
              costs: [{ resource_code: 'action-points', amount: 1 }],
            },
            {
              code: 'run',
              name: 'Бег',
              description: '',
              interruption: { mode: 'normal' },
              costs: [{ resource_code: 'action-points', amount: 1 }],
            },
          ],
          start_step_code: 'missing',
          transition: { mode: 'chain', max_shift: 1 },
        },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('«missing» не существует'))).toBe(true);
    expect(errors.some((e) => e.message.includes('1 ОД'))).toBe(false);
  });

  it('flags a process step without an action point cost', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      baseRule(null, 'movement', 'ability', {
        type: 'process',
        action_components: [],
        process: {
          steps: [
            { code: 'walk', name: 'Ходьба', description: '', interruption: { mode: 'normal' }, costs: [] },
            {
              code: 'run',
              name: 'Бег',
              description: '',
              interruption: { mode: 'normal' },
              costs: [{ resource_code: 'action-points', amount: 1 }],
            },
          ],
          transition: { mode: 'chain', max_shift: 1 },
        },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('требует минимум 1 ОД'))).toBe(true);
  });

  it('validates custom transition edges reference existing steps', () => {
    const rules: Rule[] = [
      baseRule(null, 'movement', 'ability', {
        type: 'process',
        action_components: [],
        process: {
          steps: [
            {
              code: 'walk',
              name: 'Ходьба',
              description: '',
              interruption: { mode: 'normal' },
              costs: [{ resource_code: 'action-points', amount: 1 }],
            },
            {
              code: 'run',
              name: 'Бег',
              description: '',
              interruption: { mode: 'normal' },
              costs: [{ resource_code: 'action-points', amount: 1 }],
            },
          ],
          transition: { mode: 'custom', edges: [{ from: 'walk', to: 'sprint' }] },
        },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('шаг «sprint» не существует'))).toBe(true);
  });

  it('requires power, control, hit_resolution and validates material item for a spell', () => {
    const rules: Rule[] = [
      baseRule(null, 'ash', 'item'),
      baseRule(null, 'fire-bolt', 'ability', {
        type: 'spell',
        action_components: [
          { type: 'resource', resource_code: 'action-points', amount: 1, label: 'Сотворение' },
          { type: 'material', mode: 'consume', item_code: 'ash' },
          { type: 'material', mode: 'consume', item_code: 'missing-item' },
        ],
        spell: { duration: { type: 'instant' } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('мощь'))).toBe(true);
    expect(errors.some((e) => e.message.includes('контроль'))).toBe(true);
    expect(errors.some((e) => e.message.includes('hit_resolution'))).toBe(true);
    expect(errors.some((e) => e.message.includes('отсутствующий предмет «missing-item»'))).toBe(true);
    expect(errors.some((e) => e.message.includes('отсутствующий предмет «ash»'))).toBe(false);
  });

  it('требует resisted_by_magic у целевого заклинания', () => {
    const rules: Rule[] = [
      baseRule(null, 'bolt', 'ability', {
        type: 'spell',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
          targeting: 'entity',
        },
        hit_resolution: { type: 'auto', rating: 2 },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('resisted_by_magic: true'))).toBe(true);
  });

  it('принимает целевое заклинание с resisted_by_magic', () => {
    const rules: Rule[] = [
      baseRule(null, 'bolt', 'ability', {
        type: 'spell',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
          targeting: 'entity',
          resisted_by_magic: true,
        },
        hit_resolution: { type: 'auto', rating: 2 },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('resisted_by_magic'))).toBe(false);
  });

  it('принимает площадное заклинание с конусом от мощи', () => {
    const rules: Rule[] = [
      baseRule(null, 'breath', 'ability', {
        type: 'spell',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 3 }],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
          targeting: 'area',
          area: { shape: 'cone', size: { from: 'power' } },
        },
        hit_resolution: { type: 'auto', rating: 1 },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('area'))).toBe(false);
  });

  it('требует форму площади при targeting area', () => {
    const rules: Rule[] = [
      baseRule(null, 'breath', 'ability', {
        type: 'spell',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 3 }],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
          targeting: 'area',
        },
        hit_resolution: { type: 'auto', rating: 1 },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('форму area'))).toBe(true);
  });

  it('flags a material item whose code matches a keyword but has no item rule', () => {
    const rules: Rule[] = [
      baseRule(null, 'fire-bolt', 'ability', {
        type: 'spell',
        action_components: [
          { type: 'resource', resource_code: 'action-points', amount: 1, label: 'Сотворение' },
          { type: 'material', mode: 'consume', item_code: 'skill' },
        ],
        spell: { duration: { type: 'instant' } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('отсутствующий предмет «skill»'))).toBe(true);
  });

  it('validates material by tags against existing keywords', () => {
    const rules: Rule[] = [
      baseRule(null, 'fire-bolt', 'ability', {
        type: 'spell',
        action_components: [
          { type: 'resource', resource_code: 'action-points', amount: 1, label: 'Сотворение' },
          { type: 'material', mode: 'use', keyword_codes: ['skill'] },
          { type: 'material', mode: 'use', keyword_codes: ['missing-tag'] },
        ],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
        },
        hit_resolution: { type: 'none' },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const structure = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(structure.some((e) => e.message.includes('предмет или набор признаков'))).toBe(false);

    const refErrors = ruleValidationService.validateRuleReferences(rules, keywords);
    expect(refErrors.some((e) => e.refCode === 'missing-tag' && e.expectedType === 'keyword')).toBe(true);
    expect(refErrors.some((e) => e.refCode === 'skill')).toBe(false);
  });

  it('flags a material component with no target or both targets', () => {
    const rules: Rule[] = [
      baseRule(null, 'ash', 'item'),
      baseRule(null, 'fire-bolt', 'ability', {
        type: 'spell',
        action_components: [
          { type: 'resource', resource_code: 'action-points', amount: 1, label: 'Сотворение' },
          { type: 'material', mode: 'consume' },
          { type: 'material', mode: 'consume', item_code: 'ash', keyword_codes: ['skill'] },
        ],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
        },
        hit_resolution: { type: 'none' },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.filter((e) => e.message.includes('предмет или набор признаков'))).toHaveLength(2);
  });

  it('accepts both consume and use modes for a material component', () => {
    const rules: Rule[] = [
      baseRule(null, 'ash', 'item'),
      baseRule(null, 'fire-bolt', 'ability', {
        type: 'spell',
        action_components: [
          { type: 'resource', resource_code: 'action-points', amount: 1, label: 'Сотворение' },
          { type: 'material', mode: 'consume', item_code: 'ash' },
          { type: 'material', mode: 'use', keyword_codes: ['skill'] },
        ],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
        },
        hit_resolution: { type: 'none' },
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    expect(ruleValidationService.validateAbilityStructure(rules, keywords)).toEqual([]);
  });

  it('strike_upgrade требует группу и целые режимы', () => {
    const broken: Rule[] = [
      baseRule(null, 'smertonosnye-udary', 'ability', {
        type: 'skill',
        zones: { or: { kind: 'array', levels_cost: [1] } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
        strike_upgrade: { exclusive_group: '', modes: [] },
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(broken, keywords);
    expect(errors.some((error) => error.message.includes('группу взаимоисключения'))).toBe(true);
    expect(errors.some((error) => error.message.includes('хотя бы один режим'))).toBe(true);
    const ok: Rule[] = [
      baseRule(null, 'smertonosnye-udary', 'ability', {
        type: 'skill',
        zones: { or: { kind: 'array', levels_cost: [1] } },
        grants: [],
        requirements: [],
        parent_ability_code: 'khirurgiya',
        strike_upgrade: {
          exclusive_group: 'smertonosnye-udary',
          requires_physiology: true,
          modes: [
            { code: 'cripple', label: 'Калечить', injury_check_advantage: -1 },
            { code: 'spare', label: 'Щадить', injury_check_advantage: 1 },
          ],
        },
      }),
    ];
    expect(ruleValidationService.validateAbilityStructure(ok, keywords)).toEqual([]);
  });

  it('strike_maneuver и maneuver_boost проверяют пороги и эффекты', () => {
    const broken: Rule[] = [
      baseRule(null, 'razbit-zaschitu', 'ability', {
        type: 'action',
        zones: { or: { kind: 'array', levels_cost: [2] } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
        strike_maneuver: {
          min_success: 0,
          min_weapon_mastery: 0,
          effects: [{ kind: 'state', state: '', amount: 0 }],
        },
      }),
      baseRule(null, 'vskryt-slabost', 'ability', {
        type: 'skill',
        zones: { or: { kind: 'array', levels_cost: [2] } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
        maneuver_boost: {
          maneuvers: [],
          min_success: 0,
          min_weapon_mastery: 0,
          replaces: [{ kind: 'state', state: '' }],
          effects: [],
        },
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(broken, keywords);
    expect(errors.some((error) => error.message.includes('порог РУ манёвра'))).toBe(true);
    expect(errors.some((error) => error.message.includes('значение эффекта'))).toBe(true);
    expect(errors.some((error) => error.message.includes('требует хотя бы один манёвр'))).toBe(true);
    expect(errors.some((error) => error.message.includes('эффект требует состояние'))).toBe(true);

    const ok: Rule[] = [
      baseRule(null, 'razbit-zaschitu', 'ability', {
        type: 'action',
        zones: { or: { kind: 'array', levels_cost: [2] } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
        strike_maneuver: {
          min_success: 3,
          min_weapon_mastery: 3,
          effects: [{ kind: 'state', state: 'unstable', amount: 1 }],
        },
      }),
      baseRule(null, 'vskryt-slabost', 'ability', {
        type: 'skill',
        zones: { or: { kind: 'array', levels_cost: [2] } },
        grants: [],
        requirements: [],
        parent_ability_code: null,
        maneuver_boost: {
          maneuvers: ['razbit-zaschitu'],
          min_success: 4,
          min_weapon_mastery: 5,
          replaces: [{ kind: 'state', state: 'unstable' }],
          effects: [{ kind: 'state', state: 'unstable', amount: 2 }],
        },
      }),
    ];
    expect(ruleValidationService.validateAbilityStructure(ok, keywords)).toEqual([]);
  });

  it('rejects leftover cast difficulty and allows apply_state on a spell', () => {
    const rules: Rule[] = [
      baseRule(null, 'haste', 'state'),
      baseRule(null, 'fire-bolt', 'ability', {
        type: 'spell',
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1, label: 'Сотворение' }],
        spell: {
          power: { base: 3, size: 0 },
          control: { base: 3, size: -1 },
          duration: { type: 'instant' },
          difficulty: { base: 3, size: 0 },
        },
        hit_resolution: { type: 'none' },
        action_effects: [{ type: 'apply_state', state_code: 'haste' }],
        grants: [],
        requirements: [],
        parent_ability_code: null,
      }),
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('не является свойством заклинания'))).toBe(true);
    expect(errors.some((e) => e.message.includes('временные эффекты'))).toBe(false);
    expect(errors.some((e) => e.message.includes('отсутствующее состояние'))).toBe(false);
  });

  it('requires action_cost only on refreshable duration', () => {
    const missingCost = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'bolt', 'ability', {
          type: 'spell',
          action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
          spell: {
            power: { base: 3, size: 0 },
            control: { base: 3, size: -1 },
            duration: { type: 'refreshable' },
          },
          hit_resolution: { type: 'none' },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(missingCost.some((e) => e.message.includes('стоимость ОД'))).toBe(true);

    const lingeringOd = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'ward', 'ability', {
          type: 'spell',
          action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
          spell: {
            power: { base: 3, size: 0 },
            control: { base: 3, size: -1 },
            duration: { type: 'lingering', action_cost: 1 },
          },
          hit_resolution: { type: 'none' },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(lingeringOd.some((e) => e.message.includes('не тратит ОД'))).toBe(true);
  });

  it('allows action_cost on sustained duration', () => {
    const errors = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'ward', 'ability', {
          type: 'spell',
          action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
          spell: {
            power: { base: 3, size: 0 },
            control: { base: 3, size: -1 },
            duration: {
              type: 'sustained',
              power: { type: 'parameter', parameter_code: 'x' },
              action_cost: 0,
            },
          },
          parameters: [
            {
              code: 'x',
              label: 'X',
              kind: 'dimensional',
              resolution: 'activation',
              default: { base: 3, size: 0 },
              min: { base: 3, size: -1 },
            },
          ],
          hit_resolution: { type: 'none' },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(errors.some((e) => e.message.includes('не тратит ОД'))).toBe(false);
  });

  it('allows action_effects on trait and feature', () => {
    for (const type of ['trait', 'feature'] as const) {
      const errors = ruleValidationService.validateAbilityStructure(
        [
          baseRule(null, type, 'ability', {
            type,
            zones: {},
            requirements: [],
            grants: [],
            action_effects: [
              {
                type: 'current_action_check_modifier',
                check_codes: ['check-hit'],
                delta: -1,
                source_code: 'claws',
                min_occupy_hands: 1,
              },
            ],
            parent_ability_code: null,
          }),
        ],
        keywords,
      );
      expect(
        errors.some((e) => e.message.includes('временные эффекты')),
        type,
      ).toBe(false);
    }
  });

  it('allows emergency interruption without effects and a single-step process', () => {
    const errors = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'trance', 'ability', {
          type: 'process',
          zones: {},
          requirements: [],
          grants: [],
          process: {
            steps: [
              {
                code: 'deep',
                name: 'Глубокое отрешение',
                description: '',
                costs: [],
                interruption: { mode: 'emergency' },
              },
            ],
            start_step_code: 'deep',
            transition: { mode: 'chain', max_shift: 1, direction: 'both' },
          },
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(errors.some((e) => e.message.includes('требует эффект'))).toBe(false);
  });

  it('rejects spell control below 3↓ and accepts the minimum', () => {
    const below = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'bolt', 'ability', {
          type: 'spell',
          action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
          spell: {
            power: { base: 3, size: 0 },
            control: { base: 0, size: 0 },
            duration: { type: 'instant' },
          },
          hit_resolution: { type: 'none' },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(below.some((e) => e.message.includes('не может быть меньше 3↓'))).toBe(true);

    const minimum = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'bolt', 'ability', {
          type: 'spell',
          action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
          spell: {
            power: { base: 3, size: 0 },
            control: { base: 3, size: -1 },
            duration: { type: 'instant' },
          },
          hit_resolution: { type: 'none' },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(minimum.some((e) => e.message.includes('не может быть меньше 3↓'))).toBe(false);
  });

  it('allows damage without experience steps and keyword', () => {
    const errors = ruleValidationService.validateAbilityStructure(
      [
        baseRule(null, 'fire', 'damage_type'),
        baseRule(null, 'flame', 'ability', {
          type: 'spell',
          action_components: [{ type: 'resource', resource_code: 'action-points', amount: 1 }],
          spell: {
            power: { base: 3, size: 0 },
            control: { base: 3, size: -1 },
            duration: { type: 'instant' },
            damage: {
              damage_type_code: 'fire',
              experience_keyword_code: '',
              power_modify_steps: [],
            },
          },
          hit_resolution: { type: 'none' },
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
      ],
      keywords,
    );
    expect(errors.some((e) => e.message.includes('ступени'))).toBe(false);
    expect(errors.some((e) => e.message.includes('keyword опыта'))).toBe(false);
  });

  it('derives type from keywords when spec.type is absent', () => {
    const rules: Rule[] = [
      baseRule(null, 'action-points', 'resource', { is_dimensional: false, auto_add: true }),
      {
        ...baseRule(null, 'strike', 'ability', {
          action_components: [],
          grants: [],
          requirements: [],
          parent_ability_code: null,
        }),
        keywordIds: [1, 2],
      },
    ];
    const errors = ruleValidationService.validateAbilityStructure(rules, keywords);
    expect(errors.some((e) => e.message.includes('1 ОД'))).toBe(true);
  });
});

describe('stripUnsupportedAbilitySpecForType', () => {
  const draft = {
    type: undefined,
    zones: {},
    requirements: [{ level: 1, requirements: [] }],
    grants: [],
    action_components: [{ type: 'resource' as const, resource_code: 'action-points', amount: 1 }],
    process: { steps: [], transition: { mode: 'chain' as const, max_shift: 1 } },
    spell: {
      power: { base: 3, size: 0 },
      control: { base: 3, size: -1 },
      duration: { type: 'instant' as const },
    },
    parent_ability_code: null,
  };

  it('keeps action_components only for action', () => {
    const out = abilitySpecService.stripUnsupported({ ...draft }, 'action') as any;
    expect(out.type).toBe('action');
    expect(out.action_components).toHaveLength(1);
    expect(out.process).toBeUndefined();
    expect(out.spell).toBeUndefined();
  });

  it('keeps process only for process and clears action_components', () => {
    const out = abilitySpecService.stripUnsupported({ ...draft }, 'process') as any;
    expect(out.type).toBe('process');
    expect(out.process).toBeDefined();
    expect(out.action_components).toBeUndefined();
    expect(out.spell).toBeUndefined();
  });

  it('keeps spell and action_components for spell', () => {
    const out = abilitySpecService.stripUnsupported({ ...draft }, 'spell') as any;
    expect(out.type).toBe('spell');
    expect(out.spell).toBeDefined();
    expect(out.action_components).toHaveLength(1);
    expect(out.process).toBeUndefined();
  });

  it('drops action_components for skill, but keeps action_effects', () => {
    const extra = {
      ...draft,
      action_effects: [{ type: 'apply_state' as const, state_code: 'haste' }],
    };
    const out = abilitySpecService.stripUnsupported({ ...extra }, 'skill') as any;
    expect(out.type).toBe('skill');
    expect(out.action_components).toBeUndefined();
    expect(out.process).toBeUndefined();
    expect(out.spell).toBeUndefined();
    expect(out.action_effects).toEqual([{ type: 'apply_state', state_code: 'haste' }]);
  });

  it('keeps shared fields (zones, requirements, grants) always', () => {
    const out = abilitySpecService.stripUnsupported({ ...draft }, 'skill') as any;
    expect(out.zones).toEqual({});
    expect(out.requirements).toHaveLength(1);
    expect(out.grants).toEqual([]);
    expect(out.parent_ability_code).toBeNull();
  });

  it('keeps action_effects on spell and operations on action', () => {
    const extra = {
      ...draft,
      action_effects: [{ type: 'apply_state' as const, state_code: 'haste' }],
      operations: [{ type: 'turn' as const, maxDegrees: 90 }],
    };
    const spellOut = abilitySpecService.stripUnsupported({ ...extra }, 'spell') as any;
    expect(spellOut.action_effects).toEqual([{ type: 'apply_state', state_code: 'haste' }]);
    expect(spellOut.operations).toEqual([{ type: 'turn', maxDegrees: 90 }]);

    const actionOut = abilitySpecService.stripUnsupported({ ...extra }, 'action') as any;
    expect(actionOut.operations).toEqual([{ type: 'turn', maxDegrees: 90 }]);
    expect(actionOut.spell).toBeUndefined();
  });
});

describe('stripUnsupportedItemSpecBySubtypes', () => {
  const draft = {
    category: 'equipment' as const,
    cost_gm: 100,
    weight: { base: 1, size: 0 },
    special_rule_codes: [],
    innate: false,
    weapon: { min_strength: null, weapon_profiles: [] },
    armor: { defense_slots: [], resistance_slots: [], characteristic_limits: [] },
    shield: {
      min_strength: null,
    },
  };

  it('keeps only blocks of active subtypes', () => {
    const out = itemSpecService.stripUnsupported({ ...draft }, ['weapon', 'shield']) as any;
    expect(out.weapon).toBeDefined();
    expect(out.shield).toBeDefined();
    expect(out.armor).toBeUndefined();
  });

  it('keeps shared fields always', () => {
    const out = itemSpecService.stripUnsupported({ ...draft }, []) as any;
    expect(out.category).toBe('equipment');
    expect(out.cost_gm).toBe(100);
    expect(out.weapon).toBeUndefined();
    expect(out.armor).toBeUndefined();
    expect(out.shield).toBeUndefined();
  });
});

describe('validateRaceStructure', () => {
  it('passes for a well-formed race', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [
          { characteristic_code: 'dexterity', mode: 'fixed', base: { base: 4, size: 0 } },
          {
            characteristic_code: 'strength',
            mode: 'purchased',
            base: { base: 3, size: 0 },
            purchase: [
              { cost: 1, value: { base: 4, size: 0 } },
              { cost: 3, value: { base: 5, size: 0 } },
            ],
          },
        ],
        abilities: [{ ability_code: 'keen-hearing', automatic: true }],
      }),
    ];
    expect(ruleValidationService.validateRaceStructure(rules)).toEqual([]);
  });

  it('flags non-integer cost_os', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8.5,
        characteristics: [],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('cost_os'))).toBe(true);
  });

  it('flags duplicate characteristic codes', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [
          { characteristic_code: 'dexterity', mode: 'fixed', base: { base: 4, size: 0 } },
          { characteristic_code: 'dexterity', mode: 'fixed', base: { base: 5, size: 0 } },
        ],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('«dexterity» указана несколько раз'))).toBe(true);
  });

  it('flags empty characteristic code', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [{ characteristic_code: '', mode: 'fixed', base: { base: 3, size: 0 } }],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('не указан код'))).toBe(true);
  });

  it('flags purchase level with cost < 1 and duplicate costs', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [
          {
            characteristic_code: 'strength',
            mode: 'purchased',
            base: { base: 3, size: 0 },
            purchase: [
              { cost: 0, value: { base: 4, size: 0 } },
              { cost: 2, value: { base: 5, size: 0 } },
              { cost: 2, value: { base: 5, size: 0 } },
            ],
          },
        ],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('стоимость должна быть ≥ 1'))).toBe(true);
    expect(errors.some((e) => e.message.includes('стоимость 2 указана несколько раз'))).toBe(true);
  });

  it('не флагает дубль способности «бесплатно + доступна покупка» (automatic true/false)', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [],
        abilities: [
          { ability_code: 'keen-hearing', automatic: true },
          { ability_code: 'keen-hearing', automatic: false },
        ],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('«keen-hearing» указана несколько раз'))).toBe(false);
  });

  it('флагает настоящий дубль способности (одинаковый automatic)', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [],
        abilities: [
          { ability_code: 'keen-hearing', automatic: false },
          { ability_code: 'keen-hearing', automatic: false },
        ],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('«keen-hearing» указана несколько раз'))).toBe(true);
  });

  it('flags characteristic base and purchase level value outside 3–5', () => {
    const rules: Rule[] = [
      baseRule(null, 'elf', 'race', {
        parent_race_code: null,
        cost_os: 8,
        characteristics: [
          { characteristic_code: 'dexterity', mode: 'fixed', base: { base: 6, size: 0 } },
          {
            characteristic_code: 'strength',
            mode: 'purchased',
            base: { base: 2, size: 0 },
            purchase: [
              { cost: 1, value: { base: 4, size: 0 } },
              { cost: 3, value: { base: 7, size: 0 } },
            ],
          },
        ],
        abilities: [],
      }),
    ];
    const errors = ruleValidationService.validateRaceStructure(rules);
    expect(errors.some((e) => e.message.includes('«dexterity»: база вне диапазона'))).toBe(true);
    expect(errors.some((e) => e.message.includes('«strength»: база вне диапазона'))).toBe(true);
    expect(errors.some((e) => e.message.includes('«strength»: база значения вне диапазона'))).toBe(true);
  });
});

describe('validateSpeciesStructure', () => {
  it('passes for a well-formed species', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', {
        parent_race_code: null,
        abilities: [{ ability_code: 'keen-hearing', automatic: true }],
      }),
    ];
    expect(ruleValidationService.validateSpeciesStructure(rules)).toEqual([]);
  });

  it('не флагает дубль способности вида «бесплатно + доступна покупка» (automatic true/false)', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', {
        parent_race_code: null,
        abilities: [
          { ability_code: 'keen-hearing', automatic: true },
          { ability_code: 'keen-hearing', automatic: false },
        ],
      }),
    ];
    const errors = ruleValidationService.validateSpeciesStructure(rules);
    expect(errors.some((e) => e.message.includes('«keen-hearing» указана несколько раз'))).toBe(false);
  });

  it('флагает настоящий дубль способности вида (одинаковый automatic)', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', {
        parent_race_code: null,
        abilities: [
          { ability_code: 'keen-hearing', automatic: false },
          { ability_code: 'keen-hearing', automatic: false },
        ],
      }),
    ];
    const errors = ruleValidationService.validateSpeciesStructure(rules);
    expect(errors.some((e) => e.message.includes('«keen-hearing» указана несколько раз'))).toBe(true);
  });

  it('flags empty ability code', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', {
        parent_race_code: null,
        abilities: [{ ability_code: '', automatic: false }],
      }),
    ];
    const errors = ruleValidationService.validateSpeciesStructure(rules);
    expect(errors.some((e) => e.message.includes('не указан код'))).toBe(true);
  });
});

describe('findSpeciesCycle', () => {
  it('returns null for an acyclic chain', () => {
    const rules: Rule[] = [
      baseRule(null, 'a', 'species', { parent_race_code: null, abilities: [] }),
      baseRule(null, 'b', 'species', { parent_race_code: 'a', abilities: [] }),
      baseRule(null, 'c', 'species', { parent_race_code: 'b', abilities: [] }),
    ];
    expect(ruleValidationService.findSpeciesCycle(rules)).toBeNull();
  });

  it('detects a two-node cycle', () => {
    const rules: Rule[] = [
      baseRule(null, 'a', 'species', { parent_race_code: 'b', abilities: [] }),
      baseRule(null, 'b', 'species', { parent_race_code: 'a', abilities: [] }),
    ];
    expect(ruleValidationService.findSpeciesCycle(rules)).toContain('a');
    expect(ruleValidationService.findSpeciesCycle(rules)).toContain('b');
  });

  it('detects a longer cycle', () => {
    const rules: Rule[] = [
      baseRule(null, 'a', 'species', { parent_race_code: 'c', abilities: [] }),
      baseRule(null, 'b', 'species', { parent_race_code: 'a', abilities: [] }),
      baseRule(null, 'c', 'species', { parent_race_code: 'b', abilities: [] }),
    ];
    expect(ruleValidationService.findSpeciesCycle(rules)).toBeTruthy();
  });

  it('ignores races in the chain', () => {
    const rules: Rule[] = [
      baseRule(null, 'a', 'species', { parent_race_code: null, abilities: [] }),
      baseRule(null, 'b', 'species', { parent_race_code: 'a', abilities: [] }),
      baseRule(null, 'elf', 'race', { parent_race_code: 'b', cost_os: 8, characteristics: [], abilities: [] }),
    ];
    expect(ruleValidationService.findSpeciesCycle(rules)).toBeNull();
  });
});

describe('collectInheritedAbilities', () => {
  it('collects abilities from the whole ancestor chain', () => {
    const rules: Rule[] = [
      baseRule(null, 'elves', 'species', {
        parent_race_code: null,
        abilities: [{ ability_code: 'keen-hearing', automatic: true }],
      }),
      baseRule(null, 'forest-elves', 'species', {
        parent_race_code: 'elves',
        abilities: [{ ability_code: 'night-vision', automatic: false }],
      }),
      baseRule(null, 'elf', 'race', {
        parent_race_code: 'forest-elves',
        cost_os: 8,
        characteristics: [],
        abilities: [],
      }),
    ];
    const byCode = new Map(rules.map((r) => [r.code, r]));
    const inherited = raceSpecService.collectInheritedAbilities('forest-elves', byCode);
    expect(inherited).toHaveLength(2);
    expect(inherited[0]).toMatchObject({ ability_code: 'night-vision', fromName: 'forest-elves' });
    expect(inherited[1]).toMatchObject({ ability_code: 'keen-hearing', fromName: 'elves' });
  });

  it('returns empty when no parent is set', () => {
    const rules: Rule[] = [
      baseRule(null, 'human', 'race', { parent_race_code: null, cost_os: 0, characteristics: [], abilities: [] }),
    ];
    const byCode = new Map(rules.map((r) => [r.code, r]));
    expect(raceSpecService.collectInheritedAbilities(null, byCode)).toEqual([]);
  });

  it('stops at a cycle instead of looping forever', () => {
    const rules: Rule[] = [
      baseRule(null, 'a', 'species', { parent_race_code: 'b', abilities: [{ ability_code: 'x', automatic: true }] }),
      baseRule(null, 'b', 'species', { parent_race_code: 'a', abilities: [] }),
    ];
    const byCode = new Map(rules.map((r) => [r.code, r]));
    const inherited = raceSpecService.collectInheritedAbilities('a', byCode);
    expect(inherited.length).toBeLessThanOrEqual(1);
  });
});

describe('validateRuleCodeFormat', () => {
  it('пропускает латинские коды с дефисом, подчёркиванием и цифрами', () => {
    const rules: Rule[] = [
      baseRule(null, 'lavash', 'item'),
      baseRule(null, 'rule-6-and-1', 'simple'),
      baseRule(null, 'vtoraya_faza', 'item'),
    ];
    expect(ruleValidationService.validateRuleCodeFormat(rules)).toEqual([]);
  });

  it('режет кириллицу, пробелы и недопустимые символы', () => {
    const rules: Rule[] = [
      baseRule(null, 'лаваш', 'item'),
      baseRule(null, 'double strike', 'simple'),
      baseRule(null, 'kristall-4↑', 'item'),
    ];
    const errors = ruleValidationService.validateRuleCodeFormat(rules);
    expect(errors.map((e) => e.ruleCode)).toEqual(['лаваш', 'double strike', 'kristall-4↑']);
  });
});

describe('validateCheckStructure', () => {
  it('ломается на цикле parent_check_code', () => {
    const rules: Rule[] = [
      baseRule(null, 'check-a', 'check', {
        type: 'check',
        parent_check_code: 'check-b',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
      }),
      baseRule(null, 'check-b', 'check', {
        type: 'check',
        parent_check_code: 'check-a',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
      }),
    ];
    const errors = ruleValidationService.validateCheckStructure(rules);
    expect(errors.length).toBeGreaterThan(0);
    expect(errors.some((error) => error.message.includes('цикл'))).toBe(true);
  });

  it('ломается на неизвестном правиле броска', () => {
    const rules: Rule[] = [
      baseRule(null, 'check-simple', 'check', {
        type: 'check',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
        attached_rule_codes: ['no-such-rule'],
      }),
    ];
    const errors = ruleValidationService.validateCheckStructure(rules);
    expect(errors.some((error) => error.message.includes('не найдено'))).toBe(true);
  });

  it('ломается на неизвестном правиле последствий провала', () => {
    const rules: Rule[] = [
      baseRule(null, 'check-simple', 'check', {
        type: 'check',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
        failure_rule_codes: ['no-such-rule'],
      }),
    ];
    const errors = ruleValidationService.validateCheckStructure(rules);
    expect(errors.some((error) => error.message.includes('не найдено'))).toBe(true);
  });

  it('принимает известное правило последствий провала', () => {
    const rules: Rule[] = [
      baseRule(null, 'spell-deviation', 'simple'),
      baseRule(null, 'check-simple', 'check', {
        type: 'check',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
        failure_rule_codes: ['spell-deviation'],
      }),
    ];
    expect(ruleValidationService.validateCheckStructure(rules)).toEqual([]);
  });
});

describe('validateRuleReferences check', () => {
  it('резолвит parent, характеристику и состояние', () => {
    const rules: Rule[] = [
      baseRule(null, 'willpower', 'characteristic'),
      baseRule(null, 'exhaustion', 'state', { value_type: 'dimensional', aggregation: 'max' }),
      baseRule(null, 'check-simple', 'check', {
        type: 'check',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
      }),
      baseRule(null, 'check-exhaustion', 'check', {
        type: 'check',
        parent_check_code: 'check-simple',
        characteristic_code: 'willpower',
        difficulty_input: { kind: 'from_state', state_code: 'exhaustion' },
        allowed_modes: 'solo',
      }),
    ];
    expect(ruleValidationService.validateRuleReferences(rules, [])).toEqual([]);
  });
});

describe('validateDamageTypeStructure', () => {
  it('требует спеку type damage_type', () => {
    const errors = ruleValidationService.validateDamageTypeStructure([baseRule(null, 'cold', 'damage_type')]);
    expect(errors[0]?.message).toContain('type damage_type');
  });

  it('требует родительный и дательный', () => {
    const errors = ruleValidationService.validateDamageTypeStructure([
      baseRule(null, 'cold', 'damage_type', {
        type: 'damage_type',
        forms: { genitive: '  ', dative: '' },
        attached_rule_codes: [],
      }),
    ]);
    expect(errors[0]?.message).toContain('родительный и дательный');
  });
});

describe('validateCatalog', () => {
  it('собирает проблему ссылки и не блокирует чужое правило', () => {
    const effective: Rule[] = [
      baseRule(null, 'ok', 'simple'),
      baseRule(null, 'sword', 'item', {
        special_rule_codes: ['missing-simple'],
      }),
    ];
    const result = ruleValidationService.validateCatalog(effective, []);
    expect(result.items.some((item) => item.ruleCode === 'sword' && item.message.includes('missing-simple'))).toBe(
      true,
    );
    expect(ruleValidationService.blockingMessagesForRule(result, 'ok')).toEqual([]);
    expect(ruleValidationService.blockingMessagesForRule(result, 'sword')[0]).toContain('missing-simple');
  });

  it('требует спеку и тип у способности', () => {
    const noSpec = ruleValidationService.validateAbilityStructure([baseRule(null, 'skill', 'ability')], []);
    expect(noSpec[0]?.message).toContain('спеку');
    const noType = ruleValidationService.validateAbilityStructure(
      [baseRule(null, 'skill', 'ability', { zones: {}, grants: [], requirements: [] })],
      [],
    );
    expect(noType[0]?.message).toContain('тип');
  });
});

describe('validateAgeStructure', () => {
  it('требует ступени с именами', () => {
    const empty = ruleValidationService.validateAgeStructure([baseRule(null, 'age', 'age', { type: 'age', ages: [] })]);
    expect(empty[0]?.message).toContain('хотя бы одну ступень');
    const unnamed = ruleValidationService.validateAgeStructure([
      baseRule(null, 'age', 'age', { type: 'age', ages: [{ name: '  ', ol: 0, featureLimit: 0, effects: [] }] }),
    ]);
    expect(unnamed[0]?.message).toContain('имя');
  });
});

describe('validateLanguageStructure', () => {
  it('сток не может висеть на изучаемом языке', () => {
    const errors = ruleValidationService.validateLanguageStructure([
      baseRule(null, 'rados', 'language', {
        type: 'language',
        role: 'language',
        parent_code: null,
        script_codes: [],
      }),
      baseRule(null, 'bad-stock', 'language', {
        type: 'language',
        role: 'stock',
        parent_code: 'rados',
        script_codes: [],
      }),
    ]);
    expect(errors.some((error) => error.ruleCode === 'bad-stock')).toBe(true);
  });
});

describe('language parent cycle', () => {
  it('detects a two-node cycle', () => {
    const rules: Rule[] = [
      baseRule(null, 'a', 'language', { type: 'language', role: 'stock', parent_code: 'b', script_codes: [] }),
      baseRule(null, 'b', 'language', { type: 'language', role: 'stock', parent_code: 'a', script_codes: [] }),
    ];
    const result = ruleValidationService.validateCatalog(rules, []);
    expect(result.spaceErrors.some((message) => message.includes('языков'))).toBe(true);
  });
});

describe('damage scope groups', () => {
  it('отклоняет неизвестную группу у эффекта, объявленную принимает', () => {
    const rules: Rule[] = [
      baseRule(null, 'poison-1', 'damage_type', {
        type: 'damage_type',
        forms: { genitive: 'яда', dative: 'яду' },
        groups: ['poison'],
      }),
      baseRule(null, 'scoped-grant', 'ability', {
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
                characteristic_code: 'endurance',
                source_code: 'innate',
                amount: { type: 'fixed', value: 1 },
                permanent: true,
                damage_type_groups: ['poison'],
              },
            ],
          },
        ],
      }),
      baseRule(null, 'scoped-effect', 'state', {
        value_type: 'number',
        aggregation: 'sum',
        effects: [
          {
            type: 'characteristic_modify',
            characteristic_code: 'endurance',
            amount: 1,
            damage_type_groups: ['curse'],
          },
        ],
      }),
    ];

    expect(ruleValidationService.validateDamageScopeGroups(rules)).toEqual([
      expect.objectContaining({ ruleCode: 'scoped-effect', message: 'эффект: группа урона «curse» не объявлена' }),
    ]);
  });
});

describe('scoped characteristic_modify', () => {
  it('отклоняет check_codes вместе с damage-скоупом', () => {
    const rules: Rule[] = [
      baseRule(null, 'combined-grant', 'ability', {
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
                characteristic_code: 'endurance',
                source_code: 'innate',
                amount: { type: 'fixed', value: 1 },
                permanent: true,
                check_codes: ['check-will'],
                damage_type_codes: ['poison'],
              },
            ],
          },
        ],
      }),
      baseRule(null, 'combined-effect', 'state', {
        value_type: 'number',
        aggregation: 'sum',
        effects: [
          {
            type: 'characteristic_modify',
            characteristic_code: 'endurance',
            amount: 1,
            check_codes: ['check-will'],
            damage_type_groups: ['poison'],
          },
        ],
      }),
    ];

    expect(ruleValidationService.validateScopedCharacteristicModify(rules)).toEqual([
      expect.objectContaining({
        ruleCode: 'combined-grant',
        message: 'грант.characteristic_modify: check_codes и damage-скоуп несовместимы',
      }),
      expect.objectContaining({
        ruleCode: 'combined-effect',
        message: 'эффект.characteristic_modify: check_codes и damage-скоуп несовместимы',
      }),
    ]);
  });

  it('отклоняет check_keywords вместе с damage-скоупом', () => {
    const rules: Rule[] = [
      baseRule(null, 'keyword-effect', 'state', {
        value_type: 'number',
        aggregation: 'sum',
        effects: [
          {
            type: 'characteristic_modify',
            characteristic_code: 'endurance',
            amount: 1,
            check_keywords: ['pain'],
            damage_type_groups: ['poison'],
          },
        ],
      }),
    ];

    expect(ruleValidationService.validateScopedCharacteristicModify(rules)).toEqual([
      expect.objectContaining({
        ruleCode: 'keyword-effect',
        message: 'эффект.characteristic_modify: check_keywords и damage-скоуп несовместимы',
      }),
    ]);
  });
});

describe('formula validation', () => {
  it('отклоняет старый формат дистанции, а не падает на нём', () => {
    const rules: Rule[] = [
      baseRule(null, 'old-bow', 'item', {
        weapon: {
          weapon_profiles: [
            {
              type: 'shoot',
              distance: { type: 'fixed', value: 0 },
              falloff: { base: 5, size: 0 },
              damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: null },
              penetration: { type: 'fixed', value: 0 },
              accuracy: { base: 3, size: 0 },
            },
          ],
        },
      }),
    ];
    const messages = ruleValidationService
      .validateCatalog(rules, [])
      .items.map((item) => item.message)
      .join('\n');
    expect(messages).toContain('distance {min,max}');
  });

  it('отклоняет нулевой делитель и нескалярную формулу в скалярном поле', () => {
    const rules: Rule[] = [
      baseRule(null, 'training', 'ability', {
        type: 'skill',
        requirements: [],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'characteristic_modify',
                characteristic_code: 'strength',
                amount: { type: 'parameter_floor_div', parameter_code: 'strength', divisor: 0 },
                source_code: 'training',
              },
              {
                type: 'sense_modify',
                sense_code: 'vision',
                amount: { type: 'characteristic', characteristic_code: 'strength', modifier: 0 },
                source_code: 'training',
              },
            ],
          },
        ],
        action_components: [],
        parent_ability_code: null,
        parameters: [{ code: 'strength', label: 'Сила', kind: 'scalar', resolution: 'purchase', default: 0 }],
      }),
    ];
    const messages = ruleValidationService
      .validateCatalog(rules, [])
      .items.map((item) => item.message)
      .join('\n');
    expect(messages).toContain('делитель');
    expect(messages).toContain('нескалярную');
  });

  it('отклоняет размерный parameter, повторный to_scalar и чужую формулу сопротивления', () => {
    const rules: Rule[] = [
      baseRule(null, 'training', 'ability', {
        type: 'skill',
        requirements: [],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'resistance',
                damage_type_code: 'fire',
                value: { type: 'fixed', value: 1 },
                source_code: 'training',
              },
              {
                type: 'magic_study',
                scope: 'spell',
                max_cost: {
                  type: 'to_scalar',
                  value: {
                    type: 'to_scalar',
                    value: { type: 'characteristic', characteristic_code: 'intellect', modifier: 0 },
                  },
                },
              },
            ],
          },
        ],
        action_components: [],
        parent_ability_code: null,
        parameters: [],
      }),
      baseRule(null, 'bow', 'item', {
        weapon: {
          weapon_profiles: [
            {
              type: 'shoot',
              distance: {
                min: { type: 'ipari', value: { type: 'parameter', parameter_code: 'x' } },
                max: { type: 'ipari', value: { type: 'fixed', value: 0 } },
              },
              damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: null },
              penetration: { type: 'fixed', value: 0 },
              accuracy: { base: 3, size: 0 },
            },
          ],
        },
      }),
    ];
    const messages = ruleValidationService
      .validateCatalog(rules, [])
      .items.map((item) => item.message)
      .join('\n');
    expect(messages).toContain('скалярный параметр');
    expect(messages).toContain('повторный to_scalar');
    expect(messages).toContain('размерный параметр');
  });

  it('отклоняет затухание, которое runtime не считает', () => {
    const rules: Rule[] = [
      baseRule(null, 'poison-a', 'poison', {
        type: 'poison',
        default_decay: { kind: 'check', characteristic_code: 'strength' },
      }),
    ];
    const messages = ruleValidationService
      .validateCatalog(rules, [])
      .items.map((item) => item.message)
      .join('\n');
    expect(messages).toContain('затухание');
  });
});

describe('ethnicity parent cycle', () => {
  it('detects a two-node cycle', () => {
    const empty = { race_codes: [] as string[], language_codes: [] as string[], usages: [] };
    const rules: Rule[] = [
      baseRule(null, 'a', 'ethnicity', { type: 'ethnicity', role: 'stock', parent_code: 'b', ...empty }),
      baseRule(null, 'b', 'ethnicity', { type: 'ethnicity', role: 'stock', parent_code: 'a', ...empty }),
    ];
    const result = ruleValidationService.validateCatalog(rules, []);
    expect(result.spaceErrors.some((message) => message.includes('народностей'))).toBe(true);
  });
});

describe('validateSenseStructure', () => {
  it('требует статус и точную неотрицательную дальность', () => {
    const errors = ruleValidationService.validateSenseStructure([
      baseRule(null, 'vision', 'sense', {
        type: 'sense',
        status: 'precise',
        radius: { base: 30, size: 0 },
        reveals: ['terrain', 'creatures', 'objects'],
        coverage: { shape: 'sector', angle: 180 },
      }),
      baseRule(null, 'missing-sense', 'sense'),
      baseRule(null, 'negative-sense', 'sense', {
        type: 'sense',
        status: 'absent',
        radius: { base: -1, size: 0 },
        reveals: ['objects'],
        coverage: { shape: 'circle', angle: 360 },
      }),
    ]);

    expect(errors).toHaveLength(2);
    expect(errors.some((error) => error.ruleCode === 'missing-sense')).toBe(true);
    expect(errors.some((error) => error.ruleCode === 'negative-sense')).toBe(true);
  });
});

describe('validateStateStructure set', () => {
  it('set допустим только у number', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'trance', 'state', { value_type: 'flag', aggregation: 'set' }),
    ]);

    expect(errors.some((error) => error.message.includes('агрегация set только для number'))).toBe(true);
  });

  it('set у number проходит', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'trance', 'state', { value_type: 'number', aggregation: 'set', value_min: 0, value_max: 3 }),
    ]);

    expect(errors).toEqual([]);
  });
});

describe('validateStateStructure', () => {
  it('принимает каталог effects_by_code и параметр code', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [
          { code: 'codes', type: 'code', max_choices: 2, default: [] },
          { code: 'duration', type: 'duration', default: 2 },
        ],
        effects_by_code: {
          'lineage-resistance': [
            {
              type: 'resistance',
              damage_type_code: 'magic-damage',
              value: { base: 3, size: 0 },
              source_code: 'lineage',
            },
          ],
          'lineage-defense': [
            {
              type: 'defense',
              value: { base: 4, size: 0 },
              durability: null,
              source_code: 'lineage',
            },
          ],
          'lineage-strength': [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 }],
        },
      }),
    ]);

    expect(errors).toEqual([]);
  });

  it('отклоняет code-параметр без каталога и каталог без code-параметра', () => {
    const withoutCatalog = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [{ code: 'codes', type: 'code', max_choices: 2 }],
      }),
    ]);
    const withoutParameter = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        effects_by_code: {
          'lineage-strength': [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 }],
        },
      }),
    ]);

    expect(
      withoutCatalog.some((error) => error.message.includes('требует непустой effects_by_code или ticks_by_code')),
    ).toBe(true);
    expect(withoutParameter.some((error) => error.message.includes('требует параметр типа code'))).toBe(true);
  });

  it('принимает ticks_by_code и отклоняет чужие типы и пустые коды', () => {
    const valid = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [{ code: 'codes', type: 'code', max_choices: 3, default: [] }],
        ticks_by_code: {
          'lineage-energy': [
            {
              type: 'state_remove',
              target_state_code: 'exhaustion',
              amount: { type: 'fixed', value: 1 },
            },
          ],
        },
      }),
      baseRule(null, 'exhaustion', 'state', { value_type: 'number', aggregation: 'sum' }),
    ]);
    expect(valid).toEqual([]);

    const invalid = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [{ code: 'codes', type: 'code', max_choices: 3, default: [] }],
        ticks_by_code: {
          '': [{ type: 'state_remove', target_state_code: 'exhaustion', amount: { type: 'fixed', value: 1 } }],
          broken: [{ type: 'state_add', target_state_code: 'exhaustion', amount: { type: 'fixed', value: 1 } }],
        },
      }),
    ]);
    const messages = invalid.map((error) => error.message);

    expect(messages.some((message) => message.includes('тик каталога без кода'))).toBe(true);
    expect(messages.some((message) => message.includes('поддерживается только state_remove'))).toBe(true);
  });

  it('проверяет max_choices, default и единственность code-параметра', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [
          { code: 'codes', type: 'code', max_choices: 0, default: ['a'] },
          { code: 'other', type: 'code', max_choices: 1, default: ['a', 'a'] },
          { code: 'bandage', type: 'int', max_choices: 2 },
        ],
        effects_by_code: {
          a: [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 }],
        },
      }),
    ]);
    const messages = errors.map((error) => error.message);

    expect(messages.some((message) => message.includes('max_choices должен быть целым ≥ 1'))).toBe(true);
    expect(messages.some((message) => message.includes('только один параметр типа code'))).toBe(true);
    expect(messages.some((message) => message.includes('default содержит повторы'))).toBe(true);
    expect(messages.some((message) => message.includes('max_choices только для типа code'))).toBe(true);
  });

  it('проверяет default: тип, длина и пустые строки', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [
          { code: 'codes', type: 'code', max_choices: 1, default: ['a', 'b'] },
          { code: 'again', type: 'code', max_choices: 2, default: ['a', ''] },
        ],
        effects_by_code: {
          a: [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 }],
          b: [{ type: 'characteristic_modify', characteristic_code: 'dexterity', amount: 3 }],
        },
      }),
    ]);
    const messages = errors.map((error) => error.message);

    expect(messages.some((message) => message.includes('default длиннее max_choices'))).toBe(true);
    expect(messages.some((message) => message.includes('default должен быть массивом непустых строк'))).toBe(true);
  });

  it('проверяет записи каталога теми же правилами, что effects', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [{ code: 'codes', type: 'code', max_choices: 2 }],
        effects_by_code: {
          '': [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 }],
          empty: [],
          dot: [{ type: 'damage_over_time', damage: { kind: 'value' } }],
          modify: [{ type: 'state_modify', target_state_code: 'lineage', target: 'value', operation: 'add' }],
        },
      }),
    ]);
    const messages = errors.map((error) => error.message);

    expect(messages.some((message) => message.includes('эффект каталога без кода'))).toBe(true);
    expect(messages.some((message) => message.includes('каталог «empty»: нужен непустой список'))).toBe(true);
    expect(
      messages.some((message) => message.includes('каталог «dot»: damage_over_time задаётся только в тиках')),
    ).toBe(true);
    expect(
      messages.some((message) => message.includes('каталог «modify»: state_modify цели value требует формулу value')),
    ).toBe(true);
  });

  it('проверяет resistance и defense в effects и каталоге', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'lineage', 'state', {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [{ code: 'codes', type: 'code', max_choices: 2 }],
        effects: [
          { type: 'resistance', damage_type_code: ' ', value: { base: 3, size: 0 }, source_code: '' },
          { type: 'defense', value: { base: 4, size: 0 }, durability: -1, source_code: '' },
        ],
        effects_by_code: {
          bad: [{ type: 'defense', value: { base: 4, size: 0 }, durability: 1.5, source_code: 'lineage' }],
        },
      }),
    ]);
    const messages = errors.map((error) => error.message);

    expect(messages.some((message) => message.includes('resistance без типа урона'))).toBe(true);
    expect(messages.some((message) => message.includes('resistance без источника'))).toBe(true);
    expect(messages.some((message) => message.includes('defense без источника'))).toBe(true);
    expect(messages.some((message) => message.includes('durability должен быть null или целым ≥ 0'))).toBe(true);
    expect(
      messages.some((message) => message.includes('каталог «bad»: defense: durability должен быть null или целым ≥ 0')),
    ).toBe(true);
  });

  it('отклоняет старые флаги и damage_over_time в effects', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'burning', 'state', {
        value_type: 'number',
        aggregation: 'sum',
        burning: true,
        effects: [{ type: 'damage_over_time', damage: { kind: 'value' }, damage_type_code: 'fire' }],
      }),
    ]);

    expect(errors.some((error) => error.message.includes('устаревшее поле «burning»'))).toBe(true);
    expect(errors.some((error) => error.message.includes('damage_over_time задаётся только в тиках'))).toBe(true);
  });

  it('требует объявленный параметр у parameter_check и один DOT', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'poison', 'state', {
        value_type: 'flag',
        aggregation: 'independent',
        ticks: [
          {
            type: 'parameter_check',
            check_code: 'check-x',
            parameter: 'strength',
            on_success: 'add_rating',
            clamp_max: 3,
          },
          { type: 'damage_over_time', damage: { kind: 'parameter', parameter: 'strength' } },
          { type: 'damage_over_time', damage: { kind: 'fixed', amount: 1 } },
        ],
      }),
    ]);

    expect(errors.some((error) => error.message.includes('не объявлен'))).toBe(true);
    expect(errors.some((error) => error.message.includes('только один damage_over_time'))).toBe(true);
  });

  it('проверяет параметры: duration, дубли и required вместе с default', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'poison', 'state', {
        value_type: 'flag',
        aggregation: 'independent',
        parameters: [
          { code: 'duration', type: 'int', default: 1 },
          { code: 'strength', type: 'int', default: 0 },
          { code: 'strength', type: 'int' },
          { code: 'value', type: 'int', default: 0 },
        ],
      }),
    ]);

    expect(errors.some((error) => error.message.includes('код «duration» обязан иметь тип duration'))).toBe(true);
    expect(errors.some((error) => error.message.includes('объявлен дважды'))).toBe(true);
    expect(errors.some((error) => error.message.includes('код «value» зарезервирован'))).toBe(true);
  });

  it('принимает канон: параметры, тики и state_modify', () => {
    const errors = ruleValidationService.validateStateStructure([
      baseRule(null, 'wound', 'state', {
        value_type: 'number',
        aggregation: 'independent',
        parameters: [{ code: 'bandage', type: 'int', default: 0, min: 0 }],
        ticks: [
          {
            type: 'state_add',
            target_state_code: 'blood-loss',
            amount: { type: 'subtract', items: [{ type: 'state_field', field: 'value' }] },
          },
        ],
        effects: [
          {
            type: 'state_modify',
            target_state_code: 'blood-loss',
            target: 'value',
            operation: 'add',
            value: { type: 'fixed', value: 1 },
          },
        ],
      }),
      baseRule(null, 'blood-loss', 'state', { value_type: 'number', aggregation: 'sum' }),
    ]);

    expect(errors).toEqual([]);
  });
});

describe('validateCheckStructure: пул и роли', () => {
  it('свой пул несовместим с характеристикой', () => {
    const rules: Rule[] = [
      baseRule(null, 'willpower', 'characteristic'),
      baseRule(null, 'check-pool', 'check', {
        type: 'check',
        characteristic_code: 'willpower',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
        roll_pool: { dice_count: 2, die_faces: 6 },
      }),
    ];
    const errors = ruleValidationService.validateCheckStructure(rules);
    expect(errors.some((error) => error.message.includes('только без характеристики'))).toBe(true);
  });

  it('один код не может иметь две роли упадка', () => {
    const rules: Rule[] = [
      baseRule(null, 'check-exhaustion', 'check', {
        type: 'check',
        difficulty_input: { kind: 'ask' },
        allowed_modes: 'both',
        outcomes: [
          { rating: -1, state_rule_code: 'weakness', role: 'weakness' },
          { rating: -2, state_rule_code: 'weakness', role: 'disabled' },
        ],
      }),
    ];
    const errors = ruleValidationService.validateCheckStructure(rules);
    expect(errors.some((error) => error.message.includes('разные роли упадка'))).toBe(true);
  });
});
