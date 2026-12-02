import { describe, expect, it } from 'vitest';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { MapSymbolPainter } from '@/modules/Roleplay/Map/Service/MapSymbolPainter';

function symbol(overrides: Partial<MapSymbol> = {}): MapSymbol {
  return {
    id: 1,
    assetId: 7,
    assetPublicId: null,
    assetMeta: { code: 'tree.cypress-01', kind: 'tree', size: 200 },
    x: 100,
    y: 100,
    scale: 100,
    rotation: 0,
    mirror: 'none',
    sortOrder: 0,
    ...overrides,
  };
}

describe('MapSymbolPainter', () => {
  it('ловит точку внутри спрайта и не ловит над основанием', () => {
    const painter = new MapSymbolPainter();
    const cypress = symbol();

    expect(painter.hitTest([cypress], [100, 50])?.id).toBe(1);
    expect(painter.hitTest([cypress], [100, 150])).toBeNull();
    expect(painter.hitTest([cypress], [250, 50])).toBeNull();
  });

  it('учитывает поворот вокруг основания', () => {
    const painter = new MapSymbolPainter();
    const rotated = symbol({ rotation: 90 });

    expect(painter.hitTest([rotated], [200, 100])?.id).toBe(1);
    expect(painter.hitTest([rotated], [0, 100])).toBeNull();
  });

  it('возвращает верхний штамп по порядку отрисовки', () => {
    const painter = new MapSymbolPainter();
    const lower = symbol({ id: 1, y: 100 });
    const upper = symbol({ id: 2, y: 110, sortOrder: 1 });

    expect(painter.hitTest([lower, upper], [100, 60])?.id).toBe(2);
  });

  it('ловит непроходимый контур за пределами спрайта', () => {
    const painter = new MapSymbolPainter();
    const rock = symbol({
      assetMeta: { code: 'rock.stone-01', kind: 'rock', size: 100 },
      footprint: [
        [-40, 0],
        [40, 0],
        [0, 60],
      ],
    });

    expect(painter.hitTest([rock], [100, 130])?.id).toBe(1);
    expect(painter.hitTest([rock], [100, 180])).toBeNull();
  });

  it('масштабирует контур вместе со штампом', () => {
    const painter = new MapSymbolPainter();
    const rock = symbol({
      assetMeta: { code: 'rock.stone-01', kind: 'rock', size: 100 },
      scale: 200,
      footprint: [
        [-40, 0],
        [40, 0],
        [0, 60],
      ],
    });

    expect(painter.hitTest([rock], [100, 210])?.id).toBe(1);
  });
});
