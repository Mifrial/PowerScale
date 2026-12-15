import { describe, expect, it } from 'vitest';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import { CharacterBodyService } from '@/modules/Roleplay/Character/Service/CharacterBodyService';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const rule = (code: string, type: Rule['type'], spec: unknown): Rule => ({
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

const build = (raceRuleCode: string | null, abilities: { ruleCode: string; level: number }[] = []): CharacterBuild =>
  ({
    name: 'Hero',
    shortDescription: null,
    fullDescription: null,
    spaceId: 1,
    spaceCode: 'world',
    rulesRevision: 1,
    raceRuleCode,
    characteristicPurchases: [],
    abilities,
    resources: [],
    inventory: [],
    states: [],
    money: 0,
    ageYears: null,
    height: null,
    appearance: null,
    olTotal: 0,
  }) as CharacterBuild;

describe('CharacterBodyService', () => {
  const service = new CharacterBodyService();

  it('без шаблона даёт гуманоидный круг и средний рост', () => {
    const body = service.resolve(build(null), []);

    expect(body.base).toMatchObject({ shape: 'ellipse', width: { base: 1, size: 0 }, depth: { base: 1, size: 0 } });
    expect(body.height).toEqual({ base: 9, size: -3 });
    expect(service.toIpari(body.height)).toBeCloseTo(1.125);
  });

  it('берёт базу шаблона расы', () => {
    const rules = [
      rule('wolf-plan', 'body_plan', {
        items: [],
        base: {
          shape: 'capsule',
          width: { base: 1, size: -1 },
          depth: { base: 1, size: -1 },
          length: { base: 3, size: 0 },
          orientation: 'facing',
        },
      }),
      rule('wolf', 'race', {
        cost_os: 0,
        characteristics: [],
        abilities: [],
        body_plan_code: 'wolf-plan',
      }),
    ];

    const body = service.resolve(build('wolf'), rules);

    expect(body.base.shape).toBe('capsule');
    expect(body.base.length).toEqual({ base: 3, size: 0 });
  });

  it('складывает automatic и купленные base_size_delta', () => {
    const rules = [
      rule('small-base', 'ability', { type: 'trait', base_size_delta: -1 }),
      rule('tiny-base', 'ability', { type: 'trait', base_size_delta: -1 }),
      rule('shvach', 'race', {
        cost_os: 0,
        characteristics: [],
        abilities: [{ ability_code: 'small-base', automatic: true }],
      }),
    ];

    const automatic = service.resolve(build('shvach'), rules);
    expect(automatic.base.width).toEqual({ base: 1, size: -1 });

    const both = service.resolve(build('shvach', [{ ruleCode: 'tiny-base', level: 1 }]), rules);
    expect(both.base.width).toEqual({ base: 1, size: -2 });
  });

  it('сдвигает радиус габарита на размер с округлением вверх', () => {
    expect(service.shiftRadius(32, -1)).toBe(16);
    expect(service.shiftRadius(16, -1)).toBe(8);
    expect(service.shiftRadius(17, -1)).toBe(9);
    expect(service.shiftRadius(1, -1)).toBe(1);
    expect(service.shiftRadius(8, 1)).toBe(16);
  });

  it('не применяет предложенную, но не купленную черту', () => {
    const rules = [
      rule('small-base', 'ability', { type: 'trait', base_size_delta: -1 }),
      rule('shvach', 'race', {
        cost_os: 0,
        characteristics: [],
        abilities: [{ ability_code: 'small-base', automatic: false }],
      }),
    ];

    expect(service.resolve(build('shvach'), rules).base.width).toEqual({ base: 1, size: 0 });
  });
});
