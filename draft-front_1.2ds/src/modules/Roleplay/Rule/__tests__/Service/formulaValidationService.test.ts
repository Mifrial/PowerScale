import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { FormulaValidationService } from '@/modules/Roleplay/Rule/Service/FormulaValidationService';

const service = new FormulaValidationService();

function itemRule(distanceValue: unknown): Rule {
  return {
    id: 1,
    code: 'test-item',
    type: 'item',
    name: 'Тестовый предмет',
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec: {
      weapon: {
        weapon_profiles: [
          {
            distance: { min: { value: distanceValue }, max: null },
            penetration: { type: 'fixed', value: 0 },
          },
        ],
      },
    },
  } as unknown as Rule;
}

describe('FormulaValidationService: dimensional max/min', () => {
  it('пустой items — ошибка', () => {
    const errors = service.validate([itemRule({ type: 'max', items: [] })]);

    expect(errors).toHaveLength(1);
    expect(errors[0]?.message).toMatch(/max.*непустой/);
  });

  it('непустой список размерных узлов допустим', () => {
    const errors = service.validate([
      itemRule({
        type: 'max',
        items: [
          { type: 'fixed', value: 1 },
          { type: 'dimensional', base: 2, size: 0 },
        ],
      }),
    ]);

    expect(errors).toEqual([]);
  });

  it('скалярный узел внутри размерного max/min — ошибка', () => {
    const errors = service.validate([
      itemRule({ type: 'min', items: [{ type: 'ability_level', ability_code: 'melee-fighting' }] }),
    ]);

    expect(errors).toHaveLength(1);
  });
});
