import { describe, expect, it } from 'vitest';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/init';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

function characteristic(code: string, formula?: string): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'characteristic',
    name: code,
    description: '',
    spaceId: 1,
    spec: formula ? { type: 'characteristic', formula } : { type: 'characteristic' },
    createdAt: 0,
  };
}

describe('stateRuntimeEffectsService.characteristicDependsOn', () => {
  it('видит производную min/max', () => {
    const derived: Rule[] = [
      characteristic('strength'),
      characteristic('dexterity'),
      characteristic('might', 'min(strength, dexterity)'),
    ];

    expect(stateRuntimeEffectsService.characteristicDependsOn('might', 'strength', derived)).toBe(true);
    expect(stateRuntimeEffectsService.characteristicDependsOn('might', 'willpower', derived)).toBe(false);
  });
});
