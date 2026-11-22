import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import { SceneWaterDepthService } from '@/modules/Roleplay/Scene/Service/SceneWaterDepthService';
import { signedDistanceField } from '@/modules/Roleplay/Scene/Service/SceneSurfaceDistance';

const waterElement: SceneElement = {
  id: 3,
  boardId: 1,
  kind: 'terrain',
  shape: { type: 'rect', x: 0, y: 0, w: 300, h: 200 },
  props: { kind: 'water' },
  sortOrder: 0,
  targetBoardId: null,
  asset: null,
};

/** Маска из строк: `#` — вода, `.` — берег. */
const maskOf = (rows: string[]): { mask: Float32Array; cols: number; rows: number } => {
  const cols = rows[0].length;
  const mask = new Float32Array(cols * rows.length);
  rows.forEach((row, y) => {
    for (let x = 0; x < cols; x += 1) {
      mask[y * cols + x] = row[x] === '#' ? 1 : 0;
    }
  });

  return { mask, cols, rows: rows.length };
};

describe('signedDistanceField', () => {
  it('держит знак: плюс внутри воды, минус на берегу', () => {
    const { mask, cols, rows } = maskOf(['.....', '.###.', '.###.', '.###.', '.....']);
    const signed = signedDistanceField(mask, cols, rows);

    expect(signed[2 * cols + 2]).toBeGreaterThan(0);
    expect(signed[0]).toBeLessThan(0);
  });

  it('отсчитывает урез между клетками, а не по их центрам', () => {
    const { mask, cols, rows } = maskOf(['##..', '##..', '##..', '##..']);
    const signed = signedDistanceField(mask, cols, rows);

    // Последняя клетка воды и первая клетка берега равноудалены от уреза.
    expect(signed[1]).toBeCloseTo(0.5);
    expect(signed[2]).toBeCloseTo(-0.5);
  });

  it('растёт вглубь на полклетки на каждую клетку', () => {
    const { mask, cols, rows } = maskOf(['.....', '.###.', '.###.', '.###.', '.....']);
    const signed = signedDistanceField(mask, cols, rows);

    expect(signed[1 * cols + 1]).toBeCloseTo(0.5);
    expect(signed[2 * cols + 2]).toBeCloseTo(1.5);
  });

  it('не отдаёт бесконечность на маске без берега или без воды', () => {
    const full = maskOf(['###', '###', '###']);
    const empty = maskOf(['...', '...', '...']);

    for (const value of signedDistanceField(full.mask, full.cols, full.rows)) {
      expect(Number.isFinite(value)).toBe(true);
      expect(value).toBeGreaterThan(0);
    }

    for (const value of signedDistanceField(empty.mask, empty.cols, empty.rows)) {
      expect(Number.isFinite(value)).toBe(true);
      expect(value).toBeLessThan(0);
    }
  });

  it('считает остров берегом: внутри дырки минус, у кромки мель', () => {
    // Остров — дырка в воде: у его уреза глубина такая же маленькая, как у
    // внешнего берега, а в середине дырки суша.
    const { mask, cols } = maskOf([
      '#########',
      '#########',
      '#########',
      '###...###',
      '###...###',
      '###...###',
      '#########',
      '#########',
      '#########',
    ]);
    const signed = signedDistanceField(mask, cols, 9);

    expect(signed[4 * cols + 4]).toBeLessThan(0);
    expect(signed[3 * cols + 2]).toBeCloseTo(0.5);
    expect(signed[2 * cols + 4]).toBeCloseTo(0.5);
    expect(signed[1 * cols + 1]).toBeGreaterThan(1);
  });

  it('поле оснований использует сетку воды и шкалу из константы', () => {
    const service = new SceneWaterDepthService();
    const depth = service.field(waterElement, 64);
    const field = service.obstacleField(
      waterElement,
      64,
      [0, 0],
      [
        {
          points: [
            [100, 100],
            [130, 100],
            [130, 130],
          ],
        },
      ],
    );

    expect(field.bounds).toEqual(depth.bounds);
    expect(field.distanceScale).toBe(64 * SCENE_WATER_OBSTACLES.distanceIpari);
    // Повторный вызов отдаёт закэшированную текстуру.
    expect(
      service.obstacleField(
        waterElement,
        64,
        [0, 0],
        [
          {
            points: [
              [100, 100],
              [130, 100],
              [130, 130],
            ],
          },
        ],
      ).data,
    ).toBe(field.data);
    service.destroy();
  });
});
