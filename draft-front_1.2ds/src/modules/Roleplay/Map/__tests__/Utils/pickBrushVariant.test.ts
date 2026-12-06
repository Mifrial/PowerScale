import { describe, expect, it } from 'vitest';
import { pickBrushVariant } from '@/modules/Roleplay/Map/Utils/pickBrushVariant';

const items = [{ id: 1 }, { id: 2 }, { id: 3 }];

describe('pickBrushVariant', () => {
  it('без вариантов возвращает null', () => {
    expect(pickBrushVariant([], null, () => 0)).toBeNull();
  });

  it('единственный вариант повторяется', () => {
    expect(pickBrushVariant([{ id: 5 }], null, () => 0.9)).toEqual({ id: 5 });
    expect(pickBrushVariant([{ id: 5 }], 5, () => 0.9)).toEqual({ id: 5 });
  });

  it('не повторяет прошлый отпечаток', () => {
    expect(pickBrushVariant(items, 1, () => 0)).toEqual({ id: 2 });
    expect(pickBrushVariant(items, 1, () => 0.99)).toEqual({ id: 3 });
    expect(pickBrushVariant(items, 3, () => 0.99)).toEqual({ id: 2 });
  });

  it('держит выбор в границах пула', () => {
    expect(pickBrushVariant(items, null, () => 0.999)).toEqual({ id: 3 });
    expect(pickBrushVariant(items, null, () => 1)).toEqual({ id: 3 });
    expect(pickBrushVariant(items, null, () => -1)).toEqual({ id: 1 });
  });
});
