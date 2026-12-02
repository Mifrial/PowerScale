import { describe, expect, it } from 'vitest';
import { MAP_PLACE } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE';
import { MapPlaceLabelService } from '@/modules/Roleplay/Map/Service/MapPlaceLabelService';

const service = new MapPlaceLabelService();

describe('MapPlaceLabelService', () => {
  it('крупное пятно получает максимальный кегль', () => {
    expect(service.labelSize(120)).toBe(MAP_PLACE.maxLabelSize);
    expect(service.labelSize(80)).toBe(MAP_PLACE.maxLabelSize);
  });

  it('среднее пятно — на два пункта меньше', () => {
    expect(service.labelSize(50)).toBe(MAP_PLACE.maxLabelSize - 2);
    expect(service.labelSize(79)).toBe(MAP_PLACE.maxLabelSize - 2);
  });

  it('мелкое пятно остаётся на минимальном кегле', () => {
    expect(service.labelSize(49)).toBe(MAP_PLACE.minLabelSize);
    expect(service.labelSize(0)).toBe(MAP_PLACE.minLabelSize);
  });
});
