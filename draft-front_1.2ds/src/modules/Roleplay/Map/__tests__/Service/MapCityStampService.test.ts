import { describe, expect, it } from 'vitest';
import { MAP_CITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_CITY';
import type { MapCityStampInput } from '@/modules/Roleplay/Map/Dto/MapCityStampInput';
import { MapCityStampService } from '@/modules/Roleplay/Map/Service/MapCityStampService';

const service = new MapCityStampService();

function input(overrides: Partial<MapCityStampInput> = {}): MapCityStampInput {
  return {
    name: 'Аустан',
    icon: 'mdi-city',
    center: [372, 491],
    radius: 48,
    irregularity: 12,
    seed: 7,
    nodeId: -1,
    ...overrides,
  };
}

describe('MapCityStampService', () => {
  it('детерминирован по зерну', () => {
    expect(service.build(input())).toEqual(service.build(input()));
  });

  it('меняет контур при смене зерна', () => {
    expect(service.build(input({ seed: 8 }))).not.toEqual(service.build(input()));
  });

  it('создаёт одно пятно с узлом и без застройки', () => {
    const areas = service.build(input());
    const footprint = areas[0];

    expect(areas).toHaveLength(1);
    expect(footprint?.edit.nodeId).toBe(-1);
    expect(footprint?.edit.layer).toBe('object');
    expect(footprint?.edit.speed).toBeGreaterThan(0);
    expect(footprint?.edit.color).toBe(MAP_CITY.ground);
    expect(footprint?.edit.stroke).toBe('');
    expect(footprint?.edit.decor).toEqual({ fillOpacity: MAP_CITY.fillOpacity });
    expect(footprint?.edit.label).toBe('');
  });

  it('держит контур в радиусе и делает его полигоном', () => {
    const path = service.build(input()).at(0)?.path ?? [];

    expect(path.length).toBeGreaterThanOrEqual(3);
    for (const [x, y] of path) {
      expect(Math.hypot(x - 372, y - 491)).toBeLessThanOrEqual(48 * 1.15);
    }
  });

  it('подбирает размер пятна по типу места', () => {
    expect(service.defaults('mdi-city').radius).toBe(40);
    expect(service.defaults('mdi-home-group').radius).toBe(20);
    expect(service.defaults('mdi-castle').radius).toBe(26);
    expect(service.defaults('mdi-city').radius).toBeGreaterThan(service.defaults('mdi-home-group').radius);
  });
});
