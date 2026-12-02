import { describe, expect, it } from 'vitest';
import { MAP_CITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_CITY';
import type { MapCityStampInput } from '@/modules/Roleplay/Map/Dto/MapCityStampInput';
import { MapCityStampService } from '@/modules/Roleplay/Map/Service/MapCityStampService';

const mapCityStampService = new MapCityStampService();

function input(overrides: Partial<MapCityStampInput> = {}): MapCityStampInput {
  return {
    name: 'Аустан',
    icon: 'mdi-city',
    center: [372, 491],
    radius: 55,
    irregularity: 12,
    rings: 1,
    gates: 4,
    citadel: true,
    suburb: true,
    density: 120,
    seed: 7,
    nodeId: -1,
    ...overrides,
  };
}

describe('MapCityStampService', () => {
  it('детерминирован по зерну', () => {
    expect(mapCityStampService.build(input())).toEqual(mapCityStampService.build(input()));
  });

  it('меняет город при смене зерна', () => {
    expect(mapCityStampService.build(input({ seed: 8 }))).not.toEqual(mapCityStampService.build(input()));
  });

  it('делает пятно, кольца стен, цитадель и посад', () => {
    const areas = mapCityStampService.build(input());
    const footprint = areas.find((area) => area.edit.nodeId !== null);

    expect(footprint).toBeDefined();
    expect(footprint?.edit.label).toBe('Аустан');
    expect(footprint?.edit.decor.set).toBe('city');
    expect(footprint?.edit.speed).toBeGreaterThan(0);
    expect(areas.filter((area) => area.edit.layer === 'surface')).toHaveLength(1);
    // Четыре сектора внешней стены и одна стена цитадели.
    expect(areas.filter((area) => area.edit.speed === 0)).toHaveLength(5);
    expect(areas.filter((area) => area.edit.color === MAP_CITY.colors.citadelGround)).toHaveLength(1);
  });

  it('каждый путь — полигон, пятно не выходит за радиус', () => {
    const areas = mapCityStampService.build(input());
    const footprint = areas.find((area) => area.edit.nodeId !== null);

    for (const area of areas) {
      expect(area.path.length).toBeGreaterThanOrEqual(3);
    }
    for (const [x, y] of footprint?.path ?? []) {
      expect(Math.hypot(x - 372, y - 491)).toBeLessThanOrEqual(55 * 1.15);
    }
  });

  it('без посада и цитадели оставляет только пятно и стены', () => {
    const areas = mapCityStampService.build(input({ citadel: false, suburb: false }));

    expect(areas).toHaveLength(5);
    expect(areas.some((area) => area.edit.layer === 'surface')).toBe(false);
  });

  it('второе кольцо добавляет сектора по числу ворот', () => {
    const one = mapCityStampService.build(input({ citadel: false, suburb: false }));
    const two = mapCityStampService.build(input({ citadel: false, suburb: false, rings: 2 }));

    expect(two.length - one.length).toBe(4);
  });

  it('без ворот делает замкнутое кольцо', () => {
    const areas = mapCityStampService.build(input({ gates: 0, citadel: false, suburb: false }));

    expect(areas.filter((area) => area.edit.speed === 0)).toHaveLength(1);
  });

  it('подбирает размер по типу места', () => {
    expect(mapCityStampService.defaults('mdi-city').radius).toBe(55);
    expect(mapCityStampService.defaults('mdi-home-group').radius).toBe(24);
    expect(mapCityStampService.defaults('mdi-castle').citadel).toBe(true);
  });
});
