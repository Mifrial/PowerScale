import { describe, expect, it } from 'vitest';
import { SCENE_RENDER_BUDGET } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_RENDER_BUDGET';
import { ScenePixelBudgetService } from '@/modules/Roleplay/Scene/Service/ScenePixelBudgetService';

const service = new ScenePixelBudgetService();

describe('ScenePixelBudgetService', () => {
  it('не превышает бюджет площади на большом буфере', () => {
    const ratio = service.ratio(2560, 1440, 2);
    const pixels = service.bufferPixels(2560, 1440, ratio);

    expect(pixels).toBeLessThanOrEqual(SCENE_RENDER_BUDGET.maxPixels + 1);
    expect(ratio).toBeLessThan(2);
  });

  it('оставляет полный DPR на маленьком буфере', () => {
    expect(service.ratio(800, 600, 2)).toBe(2);
  });

  it('умножает DPR на пользовательское разрешение, но не выше бюджета', () => {
    expect(service.ratio(800, 600, 2, 0.5)).toBe(1);
    expect(service.ratio(2560, 1440, 2, 0.75)).toBeLessThan(1.5);
  });

  it('подменяет некорректный DPR единицей', () => {
    expect(service.ratio(800, 600, Number.NaN)).toBe(1);
    expect(service.ratio(800, 600, 0)).toBe(1);
  });
});
