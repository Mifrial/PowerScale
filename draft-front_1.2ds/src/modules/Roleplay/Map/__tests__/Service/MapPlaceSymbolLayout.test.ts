import { describe, expect, it } from 'vitest';
import {
  MAP_PLACE_SYMBOL,
  placeKindOfIcon,
  placeLodOf,
  placeSymbolWidth,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';
import { placeSymbolLayout } from '@/modules/Roleplay/Map/Service/MapPlaceSymbolLayout';

describe('placeSymbolLayout', () => {
  it('детерминирован по зерну', () => {
    expect(placeSymbolLayout('city', 7)).toEqual(placeSymbolLayout('city', 7));
    expect(placeSymbolLayout('city', 7)).not.toEqual(placeSymbolLayout('city', 8));
  });

  it('строит город со стеной, воротами, донжоном и домами', () => {
    const layout = placeSymbolLayout('city', 7);

    expect(layout.wall).not.toBeNull();
    expect(layout.gate).not.toBeNull();
    expect(layout.keep).not.toBeNull();
    // Двор ограничен стеной и донжоном: несколько слотов отбраковывается.
    expect(layout.houses.length).toBeGreaterThanOrEqual(MAP_PLACE_SYMBOL.city.houses - 2);
    expect(layout.towers.filter((tower) => tower.gate)).toHaveLength(2);
  });

  it('держит дома внутри стены и не застраивает улицу от ворот', () => {
    const layout = placeSymbolLayout('city', 7);
    const wall = layout.wall;

    expect(wall).not.toBeNull();
    for (const house of layout.houses) {
      const rx = (wall?.rx ?? 0.4) - 0.05;
      const ry = (wall?.ry ?? 0.2) - 0.03;
      expect((house.x / rx) ** 2 + (house.y / ry) ** 2).toBeLessThanOrEqual(1);
      expect(Math.abs(house.x) < 0.02 && house.y > 0).toBe(false);
    }
  });

  it('село — без стены и башен', () => {
    const layout = placeSymbolLayout('village', 3);

    expect(layout.wall).toBeNull();
    expect(layout.towers).toHaveLength(0);
    expect(layout.houses.length).toBeGreaterThan(0);
  });

  it('крепость — стена и донжон без домов', () => {
    const layout = placeSymbolLayout('castle', 5);

    expect(layout.wall).not.toBeNull();
    expect(layout.keep).not.toBeNull();
    expect(layout.houses).toHaveLength(0);
  });
});

describe('placeKindOfIcon', () => {
  it('переводит иконку узла в тип знака', () => {
    expect(placeKindOfIcon('mdi-city')).toBe('city');
    expect(placeKindOfIcon('mdi-home-city-outline')).toBe('town');
    expect(placeKindOfIcon('mdi-home-group')).toBe('village');
    expect(placeKindOfIcon('mdi-castle')).toBe('castle');
    expect(placeKindOfIcon('mdi-shield-home')).toBe('fort');
  });

  it('незнакомую иконку считает городком', () => {
    expect(placeKindOfIcon('mdi-map-marker')).toBe('town');
    expect(placeKindOfIcon('')).toBe('town');
  });
});

describe('placeLodOf', () => {
  it('на обзоре — точка, в середине — силуэт, вблизи — знак', () => {
    expect(placeLodOf(0)).toBe('dot');
    expect(placeLodOf(13)).toBe('dot');
    expect(placeLodOf(20)).toBe('silhouette');
    expect(placeLodOf(29)).toBe('silhouette');
    expect(placeLodOf(30)).toBe('full');
    expect(placeLodOf(200)).toBe('full');
  });
});

describe('placeSymbolWidth', () => {
  it('крупное пятно получает знак чуть крупнее, но в узком коридоре', () => {
    const small = placeSymbolWidth('city', 20);
    const base = placeSymbolWidth('city', 56);
    const huge = placeSymbolWidth('city', 400);

    expect(base).toBe(MAP_PLACE_SYMBOL.city.width);
    expect(small).toBeLessThan(base);
    expect(huge).toBeGreaterThan(base);
    expect(huge / base).toBeLessThanOrEqual(1.3);
    expect(small / base).toBeGreaterThanOrEqual(0.85);
  });
});
