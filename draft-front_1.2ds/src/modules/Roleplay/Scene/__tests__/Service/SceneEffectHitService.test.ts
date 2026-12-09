import { describe, expect, it } from 'vitest';
import { SceneEffectHitService } from '@/modules/Roleplay/Scene/Service/SceneEffectHitService';
import type { SceneFxHit } from '@/modules/Roleplay/Scene/Dto/SceneFxHit';

/** Реакция цели: до удара тишина, после — затухающая тряска, вспышка и сжатие. */
describe('SceneEffectHitService', () => {
  const service = new SceneEffectHitService();
  const hit: SceneFxHit = {
    at: 1,
    duration: 0.4,
    shakePixels: 10,
    pushUnits: 20,
    flashSeconds: 0.2,
    squash: 0.2,
  };

  it('до удара позы нет', () => {
    expect(service.pose(hit, 0.5, 1, 0)).toBeNull();
    expect(service.pose(hit, 1, 1, 0)).not.toBeNull();
  });

  it('после окна реакции поза гаснет', () => {
    expect(service.pose(hit, 1 + 0.4 + 0.01, 1, 0)).toBeNull();
    expect(service.duration(hit)).toBeCloseTo(1.4);
  });

  it('эффект нарастает к моменту удара и затухает к концу окна', () => {
    const start = service.pose(hit, 1.001, 1, 0);
    const end = service.pose(hit, 1.4, 1, 0);
    expect(start?.squash).toBeGreaterThan(end?.squash ?? 0);
    expect(start?.flash).toBeGreaterThan(end?.flash ?? 0);
    expect(end?.squash).toBeCloseTo(0, 2);
  });

  it('толчок направлен от точки удара и не переживает окно', () => {
    const pose = service.pose(hit, 1, 0, 1);
    expect(pose?.pushY).toBeCloseTo(20, 5);
    expect(pose?.pushX).toBe(0);
  });
});
