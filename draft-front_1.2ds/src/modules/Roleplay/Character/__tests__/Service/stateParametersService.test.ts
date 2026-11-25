import { describe, expect, it } from 'vitest';
import { stateParametersService } from '@/modules/Roleplay/Character/Service/Instance/stateParametersService';

describe('stateParametersService: выведение яда', () => {
  it('fixed-узел читается как размерное число с размером 0', () => {
    expect(stateParametersService.decayDimensional({ kind: 'fixed', value: 1 })).toEqual({ base: 1, size: 0 });
  });

  it('размерный узел сохраняет базу и размер', () => {
    expect(stateParametersService.decayDimensional({ kind: 'dimensional', base: 2, size: 1 })).toEqual({
      base: 2,
      size: 1,
    });
  });

  it('обратная запись всегда даёт размерный узел', () => {
    expect(stateParametersService.dimensionalDecay({ base: 1, size: 0 })).toEqual({
      kind: 'dimensional',
      base: 1,
      size: 0,
    });
    expect(stateParametersService.dimensionalDecay(null)).toBeUndefined();
  });
});
