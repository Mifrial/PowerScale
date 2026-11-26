import { describe, expect, it } from 'vitest';
import { pickerQuery, pickerSpawnData } from '@/modules/Roleplay/Bestiary/Utils/bestiaryPickerInput';

describe('bestiary picker', () => {
  it('запрос по области: игра подставляет gameId, теги режутся по запятой', () => {
    expect(pickerQuery('game', 7, '  волк ', 'Хищник, , мутант')).toEqual({
      scope: 'game',
      gameId: 7,
      query: 'волк',
      tags: ['Хищник', 'мутант'],
      limit: 100,
    });
    expect(pickerQuery('shared', 7, '', '').gameId).toBeUndefined();
  });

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
