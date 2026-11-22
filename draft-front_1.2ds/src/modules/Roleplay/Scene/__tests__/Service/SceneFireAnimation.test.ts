import { describe, expect, it } from 'vitest';
import {
  SceneFireFlame,
  fireFlamePose,
} from '@/modules/Roleplay/Scene/Service/SceneFireAnimation';

describe('fireFlamePose', () => {
  it('держит мерцание в узких границах', () => {
    for (let time = 0; time < 20; time += 0.07) {
      for (let index = 0; index < 3; index += 1) {
        const pose = fireFlamePose(time, index);
        expect(pose.scaleX).toBeGreaterThanOrEqual(0.95);
        expect(pose.scaleX).toBeLessThanOrEqual(1.05);
        expect(pose.scaleY).toBeGreaterThanOrEqual(0.8);
        expect(pose.scaleY).toBeLessThanOrEqual(1.12);
        expect(pose.alpha).toBeGreaterThanOrEqual(0.8);
        expect(pose.alpha).toBeLessThanOrEqual(1);
        expect(Math.abs(pose.rotation)).toBeLessThanOrEqual(0.045);
        expect(Math.abs(pose.offsetX)).toBeLessThanOrEqual(0.22);
      }
    }
  });

  it('языки качаются в разных фазах', () => {
    const first = fireFlamePose(1.3, 0);
    const second = fireFlamePose(1.3, 1);

    expect(first.scaleY).not.toBeCloseTo(second.scaleY, 3);
    expect(first.rotation).not.toBeCloseTo(second.rotation, 3);
  });

  it('детерминирован по времени', () => {
    expect(fireFlamePose(2.75, 1)).toEqual(fireFlamePose(2.75, 1));
  });
});

describe('SceneFireFlame', () => {
  it('update меняет transform, но не перерисовывает геометрию', () => {
    const flame = new SceneFireFlame(10, 20, 0, 0.9);
    flame.poly([0, 0, 1, 0, 0, 1]).closePath().fill({ color: 0xd97724 });
    const instructions = flame.context.instructions.length;

    flame.update(0);
    const before = {
      scaleY: flame.scale.y,
      alpha: flame.alpha,
      rotation: flame.rotation,
      x: flame.position.x,
    };
    flame.update(1.1);

    expect(flame.context.instructions.length).toBe(instructions);
    expect(flame.scale.y).not.toBe(before.scaleY);
    expect(flame.alpha).not.toBe(before.alpha);
    expect(flame.rotation).not.toBe(before.rotation);
    expect(flame.position.x).not.toBe(before.x);
    expect(flame.position.y).toBe(20);
  });
});
