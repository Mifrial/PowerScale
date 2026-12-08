import { describe, expect, it } from 'vitest';
import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { terrainFeatherPixels } from '@/modules/Roleplay/Map/Utils/terrainFeather';

describe('terrainFeatherPixels', () => {
  it('ширина растушёвки в мире не зависит от зума', () => {
    for (const scale of [1, 2, 4, 9]) {
      const radius = terrainFeatherPixels(scale, 1);

      expect(radius / scale).toBeCloseTo(MAP_TERRAIN_SEAM.feather, 6);
    }
  });

  it('плотность пикселей увеличивает радиус, но не мир', () => {
    expect(terrainFeatherPixels(4, 2)).toBeCloseTo(terrainFeatherPixels(4, 1) * 2, 6);
  });

  it('переход занимает 8–12 px мира', () => {
    // Гауссов blur: переход 10–90 % занимает примерно 2.6 сигмы.
    expect(MAP_TERRAIN_SEAM.feather * 2.6).toBeGreaterThanOrEqual(8);
    expect(MAP_TERRAIN_SEAM.feather * 2.6).toBeLessThanOrEqual(12);
  });
});
