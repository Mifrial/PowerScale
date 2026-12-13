import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import { BodyPlanService } from '@/modules/Roleplay/Rule/Service/Spec/BodyPlanService';
import { racialInnateGearService } from '@/modules/Roleplay/Character/init';

const base = (code: string, type: Rule['type'], spec?: unknown): Rule => ({
  id: null,
  code,
  type,
  name: code,
  description: '',
  spaceId: 1,
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
  spec: spec as Rule['spec'],
});

const dim = (baseValue: number, size = 0) => ({ base: baseValue, size });

const innate = (code: string): Rule =>
  base(code, 'item', {
    category: 'equipment',
    cost_gm: null,
    weight: null,
    innate: true,
    special_rule_codes: [],
    inventory_visible: false,
  } satisfies ItemSpec);

const humanoid = base('humanoid', 'body_plan', {
  items: [
    { item_code: 'skin', quantity: 1 },
    { item_code: 'ruka', quantity: 2 },
    { item_code: 'noga', quantity: 2 },
  ],
});

const rules: Rule[] = [humanoid, innate('skin'), innate('ruka'), innate('noga')];

const service = new BodyPlanService();

describe('BodyPlanService', () => {
  it('по умолчанию применяет гуманоида', () => {
    const race = base('human', 'species', { parent_race_code: null, abilities: [] });
    const plan = service.resolve('human', [...rules, race]);

    expect(plan.planCode).toBe('humanoid');
    expect(plan.donor).toBe('body-plan:humanoid');
    expect(plan.items).toEqual([
      { itemCode: 'skin', quantity: 1 },
      { itemCode: 'ruka', quantity: 2 },
      { itemCode: 'noga', quantity: 2 },
    ]);
    expect(plan.base).toEqual({
      shape: 'ellipse',
      width: { base: 1, size: 0 },
      depth: { base: 1, size: 0 },
      length: null,
      orientation: 'fixed',
      angle: 0,
    });
  });

  it('база шаблона попадает в разрешение', () => {
    const wolfPlan = base('wolf-plan', 'body_plan', {
      items: [],
      base: {
        shape: 'capsule',
        width: dim(1),
        depth: dim(1),
        length: dim(3),
        orientation: 'facing',
      },
    });
    const race = base('wolf', 'race', {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
      body_plan_code: 'wolf-plan',
    });

    const plan = service.resolve('wolf', [...rules, wolfPlan, race]);

    expect(plan.base.shape).toBe('capsule');
    expect(plan.base.length).toEqual({ base: 3, size: 0 });
    expect(plan.base.orientation).toBe('facing');
  });

  it('отклонения вида наследуются, ближайшая раса перекрывает', () => {
    const species = base('human', 'species', {
      parent_race_code: null,
      abilities: [],
      body_item_overrides: [{ item_code: 'ruka', quantity: 4 }],
    });
    const race = base('fourhanded', 'race', {
      parent_race_code: 'human',
      cost_os: 0,
      characteristics: [],
      abilities: [],
      body_item_overrides: [
        { item_code: 'ruka', quantity: 3 },
        { item_code: 'noga', quantity: 0 },
      ],
    });
    const plan = service.resolve('fourhanded', [...rules, species, race]);

    expect(plan.items).toEqual([
      { itemCode: 'skin', quantity: 1 },
      { itemCode: 'ruka', quantity: 3 },
    ]);
  });

  it('явный null отключает шаблон', () => {
    const race = base('legless', 'race', {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
      body_plan_code: null,
    });

    expect(service.resolve('legless', [...rules, race])).toMatchObject({ planCode: null, donor: null, items: [] });
  });

  it('отсутствующий шаблон не выдаёт частей', () => {
    const race = base('alien', 'race', {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
      body_plan_code: 'missing',
    });

    const plan = service.resolve('alien', [...rules, race]);
    expect(plan.planCode).toBe('missing');
    expect(plan.items).toEqual([]);
  });

  it('не-врождённый предмет шаблон не выдаёт', () => {
    const sword = base('sword', 'item', {
      category: 'equipment',
      cost_gm: 10,
      weight: dim(3),
      innate: false,
      special_rule_codes: [],
    });
    const plan = base('sworded', 'body_plan', { items: [{ item_code: 'sword', quantity: 1 }] });
    const race = base('sword-race', 'race', {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
      body_plan_code: 'sworded',
    });

    expect(service.resolve('sword-race', [...rules, sword, plan, race]).items).toEqual([]);
  });
});

describe('RacialInnateGearService: шаблон тела', () => {
  const gear = racialInnateGearService;

  it('выдаёт части и принимает старую строку без дубля', () => {
    const race = base('human', 'species', { parent_race_code: null, abilities: [] });
    const sheet = {
      raceRuleCode: 'human',
      abilities: [],
      inventory: [
        {
          id: 1,
          ruleCode: 'skin',
          quantity: 1,
          equipped: true,
          modifierRuleCodes: ['bark-skin'],
          grantedBy: { ruleCode: 'natural-skin' },
        },
      ],
    };

    const result = gear.applyRacialInnateGear(sheet, [...rules, race]);
    const skins = result.inventory.filter((item) => item.ruleCode === 'skin');

    expect(skins).toHaveLength(1);
    expect(skins[0].grantedBy).toEqual({ ruleCode: 'body-plan:humanoid' });
    expect(skins[0].modifierRuleCodes).toEqual(['bark-skin']);
  });

  it('смена шаблона убирает устаревшую часть', () => {
    const race = base('legless', 'race', {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
      body_item_overrides: [{ item_code: 'noga', quantity: 0 }],
    });
    const sheet = {
      raceRuleCode: 'legless',
      abilities: [],
      inventory: [
        { id: 1, ruleCode: 'noga', quantity: 2, equipped: true, grantedBy: { ruleCode: 'body-plan:humanoid' } },
      ],
    };

    const result = gear.applyRacialInnateGear(sheet, [...rules, race]);

    expect(result.inventory.some((item) => item.ruleCode === 'noga')).toBe(false);
  });
});
