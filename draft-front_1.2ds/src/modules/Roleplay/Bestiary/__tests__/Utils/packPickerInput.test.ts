import { describe, expect, it } from 'vitest';
import { packPickerQuery } from '@/modules/Roleplay/Bestiary/Utils/packPickerInput';
import { pickerSpawnData } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';

describe('packPickerQuery', () => {
  it('keeps variation ids and omits empty tags', () => {
    expect(packPickerQuery('shared', [10, 11], '  Разбойник  ', '  ')).toEqual({
      scope: 'shared',
      variationIds: [10, 11],
      query: 'Разбойник',
    });
  });
});

describe('pickerSpawnData with variation', () => {
  it('adds variationId only when provided', () => {
    const base = pickerSpawnData(4, 2, '', 'key');
    expect(base).not.toHaveProperty('variationId');

    const result = pickerSpawnData(4, 2, '', 'key', 11);
    expect(result.variationId).toBe(11);
  });
});
