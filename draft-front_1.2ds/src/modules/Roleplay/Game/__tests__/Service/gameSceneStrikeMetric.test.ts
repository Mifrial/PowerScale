import { describe, expect, it } from 'vitest';
import { GameSceneStrikeMetricService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeMetricService';

const service = new GameSceneStrikeMetricService();

describe('GameSceneStrikeMetricService', () => {
  it('считает контактную зону четвертью ипари', () => {
    expect(service.getBandUnits(32)).toBe(8);
    expect(service.getBandUnits(64)).toBe(16);
    expect(service.getBandUnits(128)).toBe(32);
  });

  it('поглощает край ближе зоны и округляет остальное', () => {
    expect(service.getUnits(15.4, 64)).toBe(0);
    expect(service.getUnits(16, 64)).toBe(16);
    expect(service.getUnits(2.4, 64)).toBe(0);
    expect(service.getUnits(40.4, 64)).toBe(40);
  });
});
