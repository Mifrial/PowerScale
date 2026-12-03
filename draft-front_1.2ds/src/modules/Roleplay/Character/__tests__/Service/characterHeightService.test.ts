import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RaceHeight } from '@/modules/Roleplay/Rule/Dto/Race/RaceHeight';
import { CharacterHeightService } from '@/modules/Roleplay/Character/Service/CharacterHeightService';

const rules: Rule[] = [
  {
    id: 1,
    code: 'human',
    type: 'species',
    name: 'Человек',
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec: {
      parent_race_code: null,
      abilities: [],
      height: height(7, 9, 11),
    },
  },
  {
    id: 2,
    code: 'kogir',
    type: 'race',
    name: 'Когир',
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec: {
      parent_race_code: 'human',
      cost_os: 0,
      characteristics: [],
      abilities: [],
      height: height(8, 10, 12),
    },
  },
  {
    id: 3,
    code: 'alierets',
    type: 'race',
    name: 'Алиерц',
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec: {
      parent_race_code: 'human',
      cost_os: 0,
      characteristics: [],
      abilities: [],
    },
  },
  {
    id: 4,
    code: 'old-race',
    type: 'race',
    name: 'Старая раса',
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec: {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
    },
  },
];

function height(min: number, avg: number, max: number): RaceHeight {
  return {
    min: { base: min, size: -3 },
    avg: { base: avg, size: -3 },
    max: { base: max, size: -3 },
  };
}

describe('CharacterHeightService', () => {
  const service = new CharacterHeightService();

  it('наследует диапазон вида', () => {
    const range = service.range(rules, 'alierets');

    expect(range.min).toEqual({ base: 7, size: -3 });
    expect(range.avg).toEqual({ base: 9, size: -3 });
    expect(range.max).toEqual({ base: 11, size: -3 });
  });

  it('переопределяет диапазон расой', () => {
    expect(service.range(rules, 'kogir').avg).toEqual({ base: 10, size: -3 });
  });

  it('без выбора берёт среднее и прижимает выход за границы', () => {
    expect(service.resolve(rules, 'alierets', null)).toEqual({ base: 9, size: -3 });
    expect(service.resolve(rules, 'alierets', { base: 3, size: -3 })).toEqual({ base: 7, size: -3 });
    expect(service.resolve(rules, 'alierets', { base: 20, size: -3 })).toEqual({ base: 11, size: -3 });
  });

  it('без диапазона даёт человеческое среднее', () => {
    expect(service.resolve(rules, 'old-race', null)).toEqual({ base: 9, size: -3 });
  });

  it('переводит рост в сантиметры без промежуточного округления', () => {
    expect(service.toCentimeters({ base: 7, size: -3 })).toBe(131);
    expect(service.toCentimeters({ base: 9, size: -3 })).toBe(168);
    expect(service.toCentimeters({ base: 10, size: -3 })).toBe(187);
    expect(service.toCentimeters({ base: 11, size: -3 })).toBe(206);
    expect(service.toCentimeters({ base: 36, size: -5 })).toBe(168);
  });
});
