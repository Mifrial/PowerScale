import { describe, expect, it } from 'vitest';
import { pickerSpawnData } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';

describe('bestiary picker', () => {
  it('спавн ограничивает число и разбирает явные имена', () => {
    expect(pickerSpawnData(9, 0, '', 'uuid')).toEqual({
      creatureId: 9,
      count: 1,
      names: [],
      idempotencyKey: 'uuid',
    });
    expect(pickerSpawnData(9, 100, ' Вожак \nСтраж\n', 'uuid')).toEqual({
      creatureId: 9,
      count: 50,
      names: ['Вожак', 'Страж'],
      idempotencyKey: 'uuid',
    });
    expect(pickerSpawnData(9, 1, '', 'uuid', 12, true)).toEqual({
      creatureId: 9,
      count: 1,
      names: [],
      idempotencyKey: 'uuid',
      variationId: 12,
      acknowledgeLoss: true,
    });
  });
});
