import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { CharacterOverviewService } from '@/modules/Roleplay/Character/Service/Overview/CharacterOverviewService';
import { mockLineageImport } from '@/modules/Roleplay/Rule/Mock/mockLineageImport';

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

const damageTypeRule = base(null, 'magic-damage', 'damage_type', 'Магический урон');
const strengthRule = base(null, 'strength', 'characteristic', 'Сила', { type: 'characteristic' });
const strengtheningRule = base(null, 'strengthening', 'source', 'Усиление');
const skinRule = base(null, 'skin', 'item', 'Кожа', {
  category: 'equipment',
  cost_gm: null,
  innate: true,
  weight: null,
  inventory_visible: false,
  special_rule_codes: [],
  projectile: false,
  armor: { defense_slots: [], resistance_slots: [], characteristic_limits: [] },
});
const lineageRule = mockLineageImport.find((rule) => rule.code === 'lineage');
if (!lineageRule) throw new Error('mockLineageImport: нет правила lineage');
const rules: Rule[] = [lineageRule, damageTypeRule, strengthRule, strengtheningRule, skinRule];

const skin = { id: 1, ruleCode: 'skin', quantity: 1, equipped: true };

const bloodChargeRule = base(null, 'blood-charge', 'state', 'Заряд крови', {
  value_type: 'number',
  aggregation: 'sum',
  effects: [
    {
      type: 'defense',
      value: dim(1),
      durability: 2,
      source_code: 'blood-charge',
      protects_internal: false,
      per_unit: true,
    },
  ],
});

function versionWith(states: CharacterStateValue[], overrides: Partial<CharacterVersion> = {}): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 5,
    raceRuleCode: null,
    characteristics: [{ ruleCode: 'strength', base: dim(4), modifiers: [] }],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 0 },
    money: 0,
    ageYears: null,
    inventory: [],
    states,
    senses: [],
    ...overrides,
  };
}

const service = new CharacterOverviewService();

describe('CharacterOverviewService: слои состояний', () => {
  it('выбранные коды дают сопротивление магии и слот защиты кожи', () => {
    const overview = service.build(
      versionWith([{ stateRuleCode: 'lineage', parameters: { codes: ['lineage-resistance', 'lineage-defense'] } }], {
        inventory: [skin],
      }),
      rules,
    );

    expect(overview.defense?.resistances).toHaveLength(1);
    expect(overview.defense?.resistances?.[0]).toMatchObject({
      kind: 'resistance',
      value: 3,
      durability: null,
      sourceCode: 'lineage',
      sourceLabel: 'Даргран Блют',
      damageTypeLabel: 'Магический урон',
      damageTypeDative: 'магическому урону',
      damageTypeCode: 'magic-damage',
      protectsInternal: false,
    });

    const stateArmor = overview.defense?.armor.filter((item) => item.itemRuleCode === 'lineage') ?? [];
    expect(stateArmor).toHaveLength(0);
    const skinArmor = overview.defense?.armor.find((item) => item.itemRuleCode === 'skin');
    expect(skinArmor?.lines).toHaveLength(1);
    expect(skinArmor?.lines[0]).toMatchObject({
      kind: 'defense',
      value: 4,
      durability: 10,
      sourceCode: 'strengthening',
      sourceLabel: 'Усиление',
      damageTypeCode: null,
      protectsInternal: false,
    });
    expect(skinArmor?.tiers).toEqual([{ threshold: 10, defense: 4 }]);
    expect(overview.defense?.constantDefense).toBe(4);
  });

  it('без выбранных кодов слоёв нет', () => {
    const overview = service.build(versionWith([{ stateRuleCode: 'lineage', parameters: { codes: [] } }]), rules);

    expect(overview.defense).toBeNull();
  });

  it('один код даёт только свой слой', () => {
    const defenseOnly = service.build(
      versionWith([{ stateRuleCode: 'lineage', parameters: { codes: ['lineage-defense'] } }], {
        inventory: [skin],
      }),
      rules,
    );
    expect(defenseOnly.defense?.resistances).toHaveLength(0);
    expect(defenseOnly.defense?.armor.filter((item) => item.itemRuleCode === 'lineage')).toHaveLength(0);
    expect(defenseOnly.defense?.armor.find((item) => item.itemRuleCode === 'skin')?.lines).toHaveLength(1);

    const resistanceOnly = service.build(
      versionWith([{ stateRuleCode: 'lineage', parameters: { codes: ['lineage-resistance'] } }], {
        inventory: [skin],
      }),
      rules,
    );
    expect(resistanceOnly.defense?.resistances).toHaveLength(1);
    expect(resistanceOnly.defense?.armor.filter((item) => item.itemRuleCode === 'lineage')).toHaveLength(0);
    expect(resistanceOnly.defense?.armor.find((item) => item.itemRuleCode === 'skin')?.lines).toHaveLength(0);
  });

  it('выбранный характеристический баф состояния попадает в обзор, невыбранный — нет', () => {
    const armed = service.build(
      versionWith([{ stateRuleCode: 'lineage', parameters: { codes: ['lineage-strength'] } }]),
      rules,
    );
    const strength = armed.characteristics.find((entry) => entry.ruleCode === 'strength');
    expect(strength?.delta).toBe(3);
    expect(strength?.valueLabel).toBe('4↑');

    const idle = service.build(versionWith([{ stateRuleCode: 'lineage', parameters: { codes: [] } }]), rules);
    const idleStrength = idle.characteristics.find((entry) => entry.ruleCode === 'strength');
    expect(idleStrength?.delta).toBe(0);
    expect(idleStrength?.valueLabel).toBe('4');
  });

  it('per_unit умножает размерный слой на значение состояния и даёт ступень по надёжности', () => {
    const overview = service.build(versionWith([{ stateRuleCode: 'blood-charge', value: 3 }]), [
      ...rules,
      bloodChargeRule,
    ]);

    const line = overview.defense?.armor.find((item) => item.itemRuleCode === 'blood-charge');
    expect(line?.lines[0]).toMatchObject({ value: 3, durability: 2 });
    expect(line?.tiers).toEqual([{ threshold: 2, defense: 3 }]);
    expect(overview.defense?.constantDefense).toBe(3);
  });
});
