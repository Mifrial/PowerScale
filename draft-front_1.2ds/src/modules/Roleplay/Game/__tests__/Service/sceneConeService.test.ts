import { describe, expect, it } from 'vitest';
import { SceneConeService } from '@/modules/Roleplay/Game/Service/SceneConeService';

const service = new SceneConeService();

describe('SceneConeService', () => {
  it('включает цель перед кастером', () => {
    expect(service.isInside(0, 0, 0, 100, 0, 200)).toBe(true);
    expect(service.isInside(0, 0, 90, 0, 100, 200)).toBe(true);
  });

  it('не включает цель сбоку и сзади', () => {
    expect(service.isInside(0, 0, 0, 0, 100, 200)).toBe(false);
    expect(service.isInside(0, 0, 0, -100, 0, 200)).toBe(false);
  });

  it('держит границу 45°', () => {
    expect(service.isInside(0, 0, 0, 100, 100, 200)).toBe(true);
    expect(service.isInside(0, 0, 0, 100, 101, 200)).toBe(false);
  });

  it('ограничивает длину конуса', () => {
    expect(service.isInside(0, 0, 0, 100, 0, 100)).toBe(true);
    expect(service.isInside(0, 0, 0, 101, 0, 100)).toBe(false);
  });

  it('считает центр кастера попаданием', () => {
    expect(service.isInside(10, 10, 0, 10, 10, 100)).toBe(true);
  });
});
