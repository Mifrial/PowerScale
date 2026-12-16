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

  it('прижимает ось к фронтальной арке с переходом через 360°', () => {
    expect(service.clampDirection(0, 30)).toBe(30);
    expect(service.clampDirection(0, 80)).toBe(45);
    expect(service.clampDirection(0, 280)).toBe(315);
    expect(service.clampDirection(350, 35)).toBe(35);
    expect(service.clampDirection(350, 36)).toBe(35);
    expect(service.clampDirection(10, 300)).toBe(325);
  });

  it('проверяет допустимость оси относительно взгляда', () => {
    expect(service.isDirectionAllowed(0, 45)).toBe(true);
    expect(service.isDirectionAllowed(0, 315)).toBe(true);
    expect(service.isDirectionAllowed(0, 46)).toBe(false);
    expect(service.isDirectionAllowed(350, 35)).toBe(true);
    expect(service.isDirectionAllowed(350, 36)).toBe(false);
  });

  it('строит контур конуса и дугу допустимых осей', () => {
    const outline = service.outline([100, 100], 0, 200);
    expect(outline[0]).toEqual([100, 100]);
    expect(outline.length).toBeGreaterThan(10);
    const guide = service.guide([100, 100], 0, 200);
    expect(guide.length).toBeGreaterThan(4);
    expect(guide.every((point) => Math.hypot(point[0] - 100, point[1] - 100) > 0)).toBe(true);
  });
});
