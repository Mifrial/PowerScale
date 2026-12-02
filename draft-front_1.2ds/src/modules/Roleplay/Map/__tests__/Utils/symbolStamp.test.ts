import { describe, expect, it } from 'vitest';
import { stampPointsAlong } from '@/modules/Roleplay/Map/Utils/symbolStamp';

describe('stampPointsAlong', () => {
  it('ставит отпечатки через шаг и не повторяет начальную точку', () => {
    const points = stampPointsAlong([0, 0], [100, 0], 40);

    expect(points).toEqual([
      [40, 0],
      [80, 0],
    ]);
  });

  it('не ставит отпечаток, если сдвиг меньше шага', () => {
    expect(stampPointsAlong([10, 10], [20, 10], 40)).toEqual([]);
  });

  it('идёт по диагонали с тем же шагом', () => {
    const points = stampPointsAlong([0, 0], [0, 90], 30);

    expect(points).toHaveLength(3);
    expect(points.map((point) => Math.round(point[1]))).toEqual([30, 60, 90]);
  });

  it('не зацикливается на нулевом шаге', () => {
    const points = stampPointsAlong([0, 0], [10, 0], 0, 5);

    expect(points).toHaveLength(5);
  });
});
