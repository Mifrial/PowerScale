import { describe, expect, it } from 'vitest';
import { pickerSpawnData } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';

describe('bestiary picker', () => {
  it('каждая строка экземпляра становится отдельным именем', () => {
    expect(pickerSpawnData(9, 12, [{ name: 'Вожак' }, { name: '' }, { name: 'Страж' }], 'uuid')).toEqual({
      creatureId: 9,
      count: 3,
      names: ['Вожак', '', 'Страж'],
      idempotencyKey: 'uuid',
      variationId: 12,
    });
  });

  it('пустой список даёт один экземпляр, флаг потерь сохраняется', () => {
    expect(pickerSpawnData(9, 12, [], 'uuid', true)).toEqual({
      creatureId: 9,
      count: 1,
      names: [],
      idempotencyKey: 'uuid',
      variationId: 12,
      acknowledgeLoss: true,
    });
  });
});
