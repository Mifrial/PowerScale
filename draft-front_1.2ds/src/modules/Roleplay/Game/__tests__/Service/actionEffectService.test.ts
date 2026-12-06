import { describe, expect, it } from 'vitest';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { actionEffectService } from '@/modules/Roleplay/Game/Service/Instance/actionEffectService';

const sourceRuleCode = 'rule-fast-strike';

describe('ActionEffectService', () => {
  it('resolves a dimensional current attack characteristic modifier by attack component and hit', () => {
    const rule = {
      id: null,
      code: 'razmashistyy-udar',
      type: 'ability',
      name: 'Размашистый удар',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 2,
            scope: { components: ['strike'], hit_count: 1 },
          },
        ],
      },
    } as Rule;

    expect(actionEffectService.currentAttackActionCharacteristicModifier(rule, 'strike')).toBe(2);
    expect(actionEffectService.currentAttackActionCharacteristicModifier(rule, 'shoot')).toBe(0);
    expect(
      actionEffectService.applyCurrentAttackActionCharacteristicModifier(rule, 'strike', { base: 5, size: 0 }),
    ).toEqual({ base: 4, size: 1 });
  });

  it('добавляет силу ребёнка при руках и типе урона', () => {
    const parent = {
      id: null,
      code: 'parent-sweep',
      type: 'ability',
      name: 'Размах',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 2,
            scope: { components: ['strike'], hit_count: 1 },
          },
        ],
      },
    } as Rule;
    const child = {
      id: null,
      code: 'child-power',
      type: 'ability',
      name: 'Мощь',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'skill',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: 'parent-sweep',
        action_effects: [
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 1,
            scope: { components: ['strike'], hit_count: 1 },
            min_occupy_hands: 2,
            damage_type_codes: ['slashing', 'blunt'],
          },
        ],
      },
    } as Rule;
    const extra = actionEffectService.childActionEffects('parent-sweep', ['child-power'], [parent, child]);

    expect(
      actionEffectService.currentAttackActionCharacteristicModifier(parent, 'strike', 1, {
        occupyHands: 1,
        damageTypeCode: 'slashing',
        extraEffects: extra,
      }),
    ).toBe(2);
    expect(
      actionEffectService.currentAttackActionCharacteristicModifier(parent, 'strike', 1, {
        occupyHands: 2,
        damageTypeCode: 'piercing',
        extraEffects: extra,
      }),
    ).toBe(2);
    expect(
      actionEffectService.currentAttackActionCharacteristicModifier(parent, 'strike', 1, {
        occupyHands: 2,
        damageTypeCode: 'slashing',
        extraEffects: extra,
      }),
    ).toBe(3);
    expect(actionEffectService.childActionEffects('parent-sweep', [], [parent, child])).toEqual([]);

    const actor = {
      abilities: [{ ruleCode: 'child-power', level: 1 }],
      inventory: [{ id: 1, ruleCode: 'staff', quantity: 1, equipped: true, occupyHands: 2 }],
    };
    const staff = {
      id: null,
      code: 'staff',
      type: 'item',
      name: 'staff',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        category: 'equipment',
        cost_gm: 1,
        weight: null,
        special_rule_codes: [],
        occupy_hands: { min: 1, max: 2 },
        weapon: { min_strength: null, weapon_profiles: [] },
      },
    } as Rule;
    expect(
      actionEffectService.describeForLaunch(
        parent,
        actor,
        { itemRuleCode: 'staff', profileType: 'strike', damageTypeCode: 'slashing' },
        [parent, child, staff],
      ),
    ).toEqual([
      '+2 к силе текущего удара (действие)',
      '+1 к силе текущего удара, если оружие в 2+ руках (рубящего урона, дробящего урона) (Мощь)',
      '+2 к силе удара (удержание)',
    ]);
    expect(
      actionEffectService.effectsChatSuffix(
        parent,
        actor,
        { itemRuleCode: 'staff', profileType: 'strike', damageTypeCode: 'slashing' },
        [parent, child, staff],
      ),
    ).toBe(
      '\nЭффекты: +2 к силе текущего удара (действие); +1 к силе текущего удара, если оружие в 2+ руках (рубящего урона, дробящего урона) (Мощь); +2 к силе удара (удержание)',
    );
  });

  it('один источник оставляет сильнейший плюс, разные источники суммируются', () => {
    const parent = {
      id: null,
      code: 'parent-sweep',
      type: 'ability',
      name: 'Размах',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 2,
            scope: { components: ['strike'], hit_count: 1 },
            source_code: 'action',
          },
        ],
      },
    } as Rule;
    const child = {
      id: null,
      code: 'child-power',
      type: 'ability',
      name: 'Мощь',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'skill',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: 'parent-sweep',
        action_effects: [
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 3,
            scope: { components: ['strike'], hit_count: 1 },
            min_occupy_hands: 2,
            damage_type_codes: ['slashing', 'blunt'],
            source_code: 'action',
          },
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 1,
            scope: { components: ['strike'], hit_count: 1 },
            source_code: 'other',
          },
        ],
      },
    } as Rule;
    const extra = actionEffectService.childActionEffects('parent-sweep', ['child-power'], [parent, child]);
    const staff = {
      id: null,
      code: 'staff',
      type: 'item',
      name: 'staff',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        category: 'equipment',
        cost_gm: 1,
        weight: null,
        special_rule_codes: [],
        occupy_hands: { min: 1, max: 2 },
        weapon: {
          min_strength: null,
          weapon_profiles: [{ type: 'strike', damage: { damage_type_code: 'slashing' } }],
        },
        block_profile: {
          efficiency: { base: 4, size: 0 },
          defense: { base: 1, size: 0 },
          resistances: [],
        },
      },
    } as unknown as Rule;

    expect(
      actionEffectService.currentAttackActionCharacteristicModifier(parent, 'strike', 1, {
        occupyHands: 2,
        damageTypeCode: 'slashing',
        extraEffects: extra,
      }),
    ).toBe(4);
    expect(
      actionEffectService.describeForLaunch(
        parent,
        {
          abilities: [{ ruleCode: 'child-power', level: 1 }],
          inventory: [{ id: 1, ruleCode: 'staff', quantity: 1, equipped: true, occupyHands: 2 }],
        },
        { itemRuleCode: 'staff', profileType: 'strike', damageTypeCode: 'slashing' },
        [parent, child, staff],
      ),
    ).toEqual([
      '+2 к силе текущего удара (действие)',
      '+3 к силе текущего удара, если оружие в 2+ руках (рубящего урона, дробящего урона) (действие)',
      '+1 к силе текущего удара (other)',
      '+2 к силе удара (удержание)',
    ]);
  });

  it('бонус от РУ схлопывается с действием одного источника', () => {
    const rule = {
      id: null,
      code: 'power-card',
      type: 'ability',
      name: 'Силовой',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [
          {
            type: 'current_action_attack_characteristic_modifier',
            delta: 2,
            scope: { components: ['strike'], hit_count: 1 },
            source_code: 'action',
          },
          {
            type: 'current_action_attack_characteristic_from_success_rating',
            floor_div: 2,
            cap: 3,
            scope: { components: ['strike'], hit_count: 1 },
            source_code: 'action',
          },
        ],
      },
    } as Rule;
    const actor = { inventory: [], abilities: [] };
    const attack = { itemRuleCode: 'sword', profileType: 'strike' as const, damageTypeCode: 'slashing' };

    expect(actionEffectService.currentAttackActionCharacteristicModifier(rule, 'strike')).toBe(2);
    expect(actionEffectService.successRatingAttackCharacteristicModifier(rule, 8, 'strike')).toBe(3);
    expect(
      actionEffectService.currentAttackActionCharacteristicModifierForActor(
        rule,
        'strike',
        actor,
        attack,
        [rule],
        1,
        8,
      ),
    ).toBe(3);
  });

  it('applies next-action cost and consumes the effect on an attack', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode,
        effect: { type: 'next_action_attack_cost', resource_code: 'action-points', delta: 1 },
      },
    ];

    expect(
      actionEffectService.resolveForNextAction(pending, { isAttack: true, component: 'strike', baseCost: 2 }),
    ).toMatchObject({ actionCostDelta: 1, remainingEffects: [] });
  });

  it('adds pending accuracy on the next attack against the same target', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode,
        effect: {
          type: 'next_action_attack_accuracy',
          delta: 1,
          same_target: true,
          targetKey: 'npc:1',
          scope: { components: ['strike'], hit_count: 1 },
        },
      },
    ];

    expect(
      actionEffectService.resolveForNextAction(pending, {
        isAttack: true,
        component: 'strike',
        baseCost: 3,
        targetKeys: ['npc:1'],
      }).accuracyDelta,
    ).toBe(1);
    expect(
      actionEffectService.resolveForNextAction(pending, {
        isAttack: true,
        component: 'strike',
        baseCost: 3,
        targetKeys: ['npc:2'],
      }).accuracyDelta,
    ).toBe(0);
  });

  it('Стремительный: soak от Реакции только при атаке ≤2 ОД и первом ударе', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode: 'stremitelnyy-udar',
        effect: {
          type: 'next_action_attack_dodge_soak_from_reaction',
          max_total_action_cost: 2,
          scope: { components: ['strike'], hit_count: 1 },
        },
      },
    ];
    expect(
      actionEffectService.resolveForNextAction(pending, { isAttack: true, component: 'strike', baseCost: 2 })
        .dodgeSoakFromReaction,
    ).toBe(true);
    expect(
      actionEffectService.resolveForNextAction(pending, { isAttack: true, component: 'strike', baseCost: 3 })
        .dodgeSoakFromReaction,
    ).toBe(false);
    expect(
      actionEffectService.resolveForNextAction(pending, {
        isAttack: true,
        component: 'strike',
        baseCost: 2,
        hitNumber: 2,
      }).dodgeSoakFromReaction,
    ).toBe(false);
  });

  it('resolves current and pending hit disadvantages with the rule source', () => {
    const rule = {
      id: null,
      code: 'sweeping-strike',
      name: 'Размашистый удар',
    } as Rule;
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode: rule.code,
        effect: {
          type: 'after_action_until_resource_spent_check_modifier',
          resource_code: 'action-points',
          amount: 2,
          check_codes: ['check-hit'],
          delta: -2,
        },
      },
    ];

    expect(
      actionEffectService.currentActionCheckModifier(
        {
          ...rule,
          spec: {
            type: 'action',
            zones: {},
            requirements: [],
            grants: [],
            parent_ability_code: null,
            action_components: [],
            action_effects: [{ type: 'current_action_check_modifier', check_codes: ['check-hit'], delta: -2 }],
          },
        },
        'check-hit',
      ),
    ).toBe(-2);
    expect(actionEffectService.checkAdvantageModifiers(pending, 'check-hit')).toEqual([
      { source_code: 'circumstances', source_label: 'Обстоятельства', delta: -2 },
    ]);
    expect(actionEffectService.checkAdvantageModifiers(pending, 'hit')).toEqual([]);
  });

  it('навык уменьшает помеху источника множественной атаки и не трогает прочие атаки', () => {
    const attack = {
      id: null,
      code: 'dual-strike',
      type: 'ability',
      name: 'Обоерукая',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [
          {
            type: 'current_action_check_modifier',
            check_codes: ['check-hit'],
            delta: -1,
            source_code: 'multi_attack',
          },
        ],
      },
    } as Rule;
    const skill = {
      id: null,
      code: 'multi-hand-fight',
      type: 'ability',
      name: 'Бой в нескольких руках',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'skill',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_effects: [
          {
            type: 'current_action_check_modifier',
            check_codes: ['check-hit'],
            delta: 1,
            source_code: 'multi_attack',
          },
        ],
      },
    } as Rule;
    const plain = {
      ...attack,
      code: 'plain-strike',
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [{ type: 'current_action_check_modifier', check_codes: ['check-hit'], delta: -2 }],
      },
    } as Rule;
    const actor = { abilities: [{ ruleCode: 'multi-hand-fight', level: 1 }] };

    expect(
      actionEffectService.currentActionCheckModifiersForActor(attack, actor, [attack, skill], 'check-hit'),
    ).toEqual([
      { source_code: 'multi_attack', source_label: 'множественная атака', delta: -1 },
      { source_code: 'multi_attack', source_label: 'множественная атака', delta: 1 },
    ]);
    expect(actionEffectService.currentActionCheckModifiersForActor(plain, actor, [plain, skill], 'check-hit')).toEqual([
      { source_code: 'circumstances', source_label: 'Обстоятельства', delta: -2 },
    ]);
    expect(
      actionEffectService.currentActionCheckModifiersForActor(attack, { abilities: [] }, [attack, skill], 'check-hit'),
    ).toEqual([{ source_code: 'multi_attack', source_label: 'множественная атака', delta: -1 }]);
    expect(
      actionEffectService.currentActionCheckModifiersForActor(
        { ...attack, spec: { ...attack.spec, action_effects: [] } } as Rule,
        actor,
        [attack, skill],
        'check-hit',
        [{ source_code: 'multi_attack', source_label: 'множественная атака', delta: -2 }],
      ),
    ).toEqual([
      { source_code: 'multi_attack', source_label: 'множественная атака', delta: -2 },
      { source_code: 'multi_attack', source_label: 'множественная атака', delta: 1 },
    ]);
  });

  it('собирает пассивную помеху когтей по занятым рукам и автоматическим чертам', () => {
    const claws = {
      id: null,
      code: 'natural-claws',
      type: 'ability',
      name: 'Когти',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'trait',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_effects: [
          {
            type: 'current_action_check_modifier',
            check_codes: ['check-hit'],
            delta: -1,
            source_code: 'claws',
            min_occupy_hands: 1,
          },
        ],
      },
    } as Rule;
    const hidden = {
      ...claws,
      code: 'hidden-claws',
      name: 'Скрывающиеся когти',
      spec: {
        ...claws.spec,
        action_effects: [
          {
            type: 'current_action_check_modifier',
            check_codes: ['check-hit'],
            delta: 1,
            source_code: 'claws',
            min_occupy_hands: 1,
          },
        ],
      },
    } as Rule;
    const race = {
      id: null,
      code: 'arghat',
      type: 'race',
      name: 'Аргхат',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        parent_race_code: null,
        abilities: [{ ability_code: 'natural-claws', automatic: true }],
      },
    } as Rule;
    const actor = { abilities: [{ ruleCode: 'natural-claws', level: 1 }], raceRuleCode: 'arghat' };
    const both = { abilities: [...actor.abilities, { ruleCode: 'hidden-claws', level: 1 }], raceRuleCode: 'arghat' };

    expect(
      actionEffectService.passiveCheckModifiersForActor(actor, [claws, hidden, race], 'check-hit', { occupyHands: 0 }),
    ).toEqual([]);
    expect(
      actionEffectService.passiveCheckModifiersForActor(actor, [claws, hidden, race], 'check-hit', { occupyHands: 1 }),
    ).toEqual([{ source_code: 'claws', source_label: 'Когти', delta: -1 }]);
    expect(
      actionEffectService.passiveCheckModifiersForActor(
        { abilities: [{ ruleCode: 'hidden-claws', level: 1 }], raceRuleCode: null },
        [claws, hidden],
        'check-hit',
        { occupyHands: 1 },
      ),
    ).toEqual([]);
    expect(
      actionEffectService.passiveCheckModifiersForActor(both, [claws, hidden, race], 'check-hit', { occupyHands: 1 }),
    ).toEqual([
      { source_code: 'claws', source_label: 'Когти', delta: -1 },
      { source_code: 'claws', source_label: 'Когти', delta: 1 },
    ]);
  });

  it('считает бонус Силы урона от РУ с потолком', () => {
    const rule = {
      id: null,
      code: 'power-strike',
      type: 'ability',
      name: 'Силовой',
      description: '',
      spaceId: 1,
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
      spec: {
        type: 'action',
        zones: {},
        requirements: [],
        grants: [],
        parent_ability_code: null,
        action_components: [],
        action_effects: [
          {
            type: 'current_action_attack_characteristic_from_success_rating',
            floor_div: 2,
            cap: 3,
            scope: { components: ['strike'], hit_count: 1 },
          },
        ],
      },
    } as Rule;

    expect(actionEffectService.successRatingAttackCharacteristicModifier(rule, 5, 'strike')).toBe(2);
    expect(actionEffectService.successRatingAttackCharacteristicModifier(rule, 8, 'strike')).toBe(3);
    expect(actionEffectService.successRatingAttackCharacteristicModifier(rule, 1, 'strike')).toBe(0);
  });

  it('consumes a duration effect by spending its resource', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode,
        effect: {
          type: 'after_action_until_resource_spent_check_modifier',
          resource_code: 'action-points',
          amount: 2,
          check_codes: ['check-hit'],
          delta: -1,
        },
      },
    ];

    const remaining = actionEffectService.consumeResource(pending, 'action-points', 1);
    expect(remaining[0]?.effect).toMatchObject({ amount: 1 });
    expect(actionEffectService.consumeResource(remaining, 'action-points', 1)).toEqual([]);
  });

  it('не-атака снимает снимок прошлого удара и оставляет налог 6 и 1', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode: 'tochnyy-udar',
        effect: {
          type: 'last_strike_snapshot',
          kind: 'other',
          hits: [{ targetKey: 'character:1', attackSr: 5 }],
        },
      },
      {
        sourceRuleCode: 'riskovannyy-udar',
        effect: {
          type: 'after_action_until_resource_spent_check_modifier',
          resource_code: 'action-points',
          amount: 2,
          check_codes: ['check-hit'],
          delta: -2,
          source_code: 'action',
          applies_to: 'attacker_hit',
        },
      },
    ];

    expect(
      actionEffectService.afterDeclaredAction(
        pending,
        1,
        { isAttack: false, component: 'strike', baseCost: 1 },
        'action-points',
      ),
    ).toEqual([
      {
        sourceRuleCode: 'riskovannyy-udar',
        effect: expect.objectContaining({ type: 'after_action_until_resource_spent_check_modifier', amount: 1 }),
      },
    ]);
    expect(
      actionEffectService.resolveForNextAction(pending, { isAttack: true, component: 'strike', baseCost: 3 })
        .remainingEffects,
    ).toHaveLength(2);
  });

  it('трата ОД не-атакой снимает надбавку следующего удара', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode,
        effect: { type: 'next_action_attack_cost', resource_code: 'action-points', delta: 1 },
      },
    ];

    expect(
      actionEffectService.afterDeclaredAction(
        pending,
        2,
        { isAttack: false, component: 'strike', baseCost: 2 },
        'action-points',
      ),
    ).toEqual([]);
  });

  it('точность текущего удара суммируется по strike', () => {
    const rule = {
      spec: {
        type: 'action',
        action_effects: [
          {
            type: 'current_action_attack_accuracy',
            delta: 1,
            scope: { components: ['strike'], hit_count: 1 },
          },
        ],
      },
    } as Rule;

    expect(actionEffectService.currentAttackAccuracy(rule, 'strike')).toBe(1);
    expect(actionEffectService.currentAttackAccuracy(rule, 'throw')).toBe(0);
  });

  it('разрешает бонус межструктурных энергопереходов только для допустимой стоимости каста', () => {
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode: 'interstructure-energy-transfer',
        effect: {
          type: 'next_spell_cast_difficulty',
          delta: -1,
          source_code: 'training',
          max_total_action_cost: 3,
        },
      },
    ];

    expect(actionEffectService.resolveForSpellCast(pending, 3)).toEqual({
      difficultyDelta: -1,
      remainingEffects: [],
    });
    expect(actionEffectService.resolveForSpellCast(pending, 4)).toEqual({
      difficultyDelta: 0,
      remainingEffects: [],
    });
  });

  it('показывает действующую помеху процесса в эффектах запуска атаки', () => {
    const rules = [
      {
        id: null,
        code: 'check-hit',
        type: 'check',
        name: 'Попадание',
        description: '',
        spaceId: 1,
        mechanics: [],
        createdAt: 1767225600,
        spec: { type: 'check', hit_check: true },
      },
      {
        id: null,
        code: 'series',
        type: 'ability',
        name: 'Серия ударов',
        description: '',
        spaceId: 1,
        mechanics: [],
        createdAt: 1767225600,
        spec: { type: 'process', process: { steps: [] } },
      },
    ] as unknown as Rule[];
    const pending: PendingActionEffect[] = [
      {
        sourceRuleCode: 'series',
        effect: {
          type: 'after_action_until_resource_spent_check_modifier',
          delta: -1,
          amount: 1,
          check_codes: ['check-hit'],
          resource_code: 'action-points',
        },
      },
    ];

    expect(actionEffectService.pendingLaunchLines(pending, rules)).toEqual([
      'Серия ударов: 1 помехи к проверкам на попадание до траты 1 ОД (обстоятельства)',
    ]);
  });
});
