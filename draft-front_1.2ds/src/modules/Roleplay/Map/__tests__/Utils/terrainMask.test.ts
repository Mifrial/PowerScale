import { describe, expect, it } from 'vitest';
import {
  terrainBiomeAlpha,
  terrainFineNoise,
  terrainMaskNoise,
  terrainSmoothNoise,
} from '@/modules/Roleplay/Map/Utils/terrainMask';

describe('terrainMaskNoise', () => {
  it('остаётся в 0..1 и считается от точки мира', () => {
    for (let index = 0; index < 400; index += 1) {
      const x = index * 1.7 - 300;
      const y = index * 0.9 - 150;
      const noise = terrainMaskNoise(x, y);

      expect(noise).toBeGreaterThanOrEqual(0);
      expect(noise).toBeLessThanOrEqual(1);
      // Одинаковая точка мира даёт то же число: рисунок не плывёт.
      expect(terrainMaskNoise(x, y)).toBe(noise);
    }
  });

  it('держит крупные изгибы плавными', () => {
    let step = 0;
    for (let x = 0; x < 600; x += 3.5) {
      step = Math.max(step, Math.abs(terrainSmoothNoise(x, 37) - terrainSmoothNoise(x + 4, 37)));
    }

    // Волна шириной в десятки пикселей не даёт отвесных ступеней.
    expect(step).toBeLessThan(0.3);
  });

  it('рвёт кромку плотной фактурой', () => {
    let fine = 0;
    let smooth = 0;
    const steps = 600;
    for (let index = 0; index < steps; index += 1) {
      const x = index * 0.37;
      const y = 17 + index * 0.11;
      fine += Math.abs(terrainFineNoise(x, y) - terrainFineNoise(x + 1.6, y));
      smooth += Math.abs(terrainSmoothNoise(x, y) - terrainSmoothNoise(x + 1.6, y));
    }
    fine /= steps;
    smooth /= steps;

    // На шаге в пару пикселей фактура меняется заметно, а крупная волна
    // почти стоит: значит в маске есть плотный рисунок, а не только облако.
    expect(fine).toBeGreaterThan(0.08);
    expect(fine).toBeGreaterThan(smooth * 3);
  });

  it('фактура доходит до краёв поля, а не висит в середине', () => {
    let min = 1;
    let max = 0;
    for (let y = 0; y < 64; y += 1) {
      for (let x = 0; x < 64; x += 1) {
        const value = terrainFineNoise(x, y);
        min = Math.min(min, value);
        max = Math.max(max, value);
      }
    }

    expect(min).toBeLessThan(0.1);
    expect(max).toBeGreaterThan(0.9);
  });
});

describe('terrainBiomeAlpha', () => {
  const slope = 11.6;
  const amount = 1;
  const rim = 0.1;

  it('контур полигона — это 50 %-я линия перехода', () => {
    expect(terrainBiomeAlpha(0.5, 0.5, slope, amount, rim)).toBeCloseTo(0.5, 6);
  });

  it('снаружи кладёт островки биома на траву', () => {
    // У самой кромки шум поднимает покрытие до плотного биома.
    expect(terrainBiomeAlpha(0.49, 1, slope, amount, rim)).toBe(1);
    // Дальше от контура биома уже нет ни при каком шуме.
    expect(terrainBiomeAlpha(0.4, 1, slope, amount, rim)).toBe(0);
    expect(terrainBiomeAlpha(0, 1, slope, amount, rim)).toBe(0);
  });

  it('внутри выгрызает траву такими же островками', () => {
    // У самой кромки шум опускает покрытие до нуля — трава входит в биом.
    expect(terrainBiomeAlpha(0.51, 0, slope, amount, rim)).toBe(0);
    expect(terrainBiomeAlpha(0.6, 0, slope, amount, rim)).toBe(1);
    // Глубоко внутри биом плотный.
    expect(terrainBiomeAlpha(0.8, 0, slope, amount, rim)).toBe(1);
    expect(terrainBiomeAlpha(1, 0, slope, amount, rim)).toBe(1);
  });

  it('ядра островков плотные, а не полупрозрачные', () => {
    expect(terrainBiomeAlpha(0.5, 1, slope, amount, rim)).toBe(1);
    expect(terrainBiomeAlpha(0.5, 0, slope, amount, rim)).toBe(0);
    // Полупрозрачным остаётся только узкий стык.
    const edge = terrainBiomeAlpha(0.5, 0.5 + rim / (2 * amount), slope, amount, rim);
    expect(edge).toBeGreaterThan(0.4);
    expect(edge).toBeLessThan(1);
  });

  it('растёт вместе с шумом и не выходит за 0..1', () => {
    let previous = -1;
    for (let step = 0; step <= 10; step += 1) {
      const value = terrainBiomeAlpha(0.45, step / 10, slope, amount, rim);
      expect(value).toBeGreaterThanOrEqual(0);
      expect(value).toBeLessThanOrEqual(1);
      expect(value).toBeGreaterThanOrEqual(previous);
      previous = value;
    }
  });
});
