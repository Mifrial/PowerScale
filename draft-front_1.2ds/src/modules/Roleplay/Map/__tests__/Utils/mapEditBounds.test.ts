import { describe, expect, it } from 'vitest';
import { clampToEditBounds, mapEditBounds, mapEditOverflow } from '@/modules/Roleplay/Map/Utils/mapEditBounds';

describe('mapEditBounds', () => {
  it('даёт запас в четверть большей стороны', () => {
    expect(mapEditOverflow({ width: 1200, height: 900 })).toBe(300);
    expect(mapEditBounds({ width: 1200, height: 900 })).toEqual({
      minX: -300,
      minY: -300,
      maxX: 1500,
      maxY: 1200,
    });
  });

  it('не даёт уехать дальше запаса и округляет', () => {
    const size = { width: 200, height: 100 };

    expect(clampToEditBounds([-500, -500], size)).toEqual([-50, -50]);
    expect(clampToEditBounds([500, 500], size)).toEqual([250, 150]);
    expect(clampToEditBounds([10.4, 20.6], size)).toEqual([10, 21]);
  });
});
