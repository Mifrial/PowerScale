import { describe, expect, it } from 'vitest';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import { MapSettlementService } from '@/modules/Roleplay/Map/Service/MapSettlementService';

function asset(id: number, name: string, meta: Record<string, unknown>): AssetItem {
  return {
    id,
    name,
    meta,
    collectionModule: 'Roleplay/Map',
    collectionCode: 'symbols',
    collectionTitle: 'Штампы',
    filePublicId: `file-${id}`,
    width: 512,
    height: 512,
    mime: 'image/webp',
    size: 1,
    isShared: true,
    ownerId: null,
    isArchived: false,
    createdAt: 0,
  };
}

describe('MapSettlementService', () => {
  const service = new MapSettlementService();

  it('maps settlement sprite codes to node icons', () => {
    expect(service.iconOf({ code: 'settle.city-01' })).toBe('mdi-city');
    expect(service.iconOf({ code: 'settle.town-03' })).toBe('mdi-home-city-outline');
    expect(service.iconOf({ code: 'settle.village-01' })).toBe('mdi-home-group');
    expect(service.iconOf({ code: 'settle.fortress-01' })).toBe('mdi-shield-home');
    expect(service.iconOf({ code: 'settle.fort-01' })).toBe('mdi-castle');
  });

  it('counts only settlement assets and prefers the city', () => {
    const city = asset(1, 'Город', { code: 'settle.city-01', kind: 'settlement' });
    const tree = asset(2, 'Дуб', { code: 'tree.broadleaf-01', kind: 'tree' });
    const town = asset(3, 'Городок', { code: 'settle.town-01', kind: 'settlement' });

    expect(service.settlementAssets([tree, town, city])).toEqual([town, city]);
    expect(service.defaultAsset([tree, town, city])).toBe(city);
    expect(service.defaultAsset([tree])).toBeNull();
  });

  it('turns world height into a sprite scale', () => {
    expect(service.scaleOf({ size: 100 }, 150)).toBe(150);
    expect(service.scaleOf({ size: 200 }, 100)).toBe(50);
    expect(service.scaleOf({}, 100)).toBe(83);
  });

  it('keeps rotation in the allowed range', () => {
    expect(service.rotationOf(400)).toBe(359);
    expect(service.rotationOf(-5)).toBe(0);
    expect(service.rotationOf(90.4)).toBe(90);
  });
});
