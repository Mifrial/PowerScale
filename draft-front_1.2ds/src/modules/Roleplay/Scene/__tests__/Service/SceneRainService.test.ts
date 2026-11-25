import { describe, expect, it } from 'vitest';
import { SCENE_WEATHER_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WEATHER_PRESETS';
import { SceneRainService } from '@/modules/Roleplay/Scene/Service/SceneRainService';

interface RainDropView {
  x: number;
  y: number;
  speed: number;
}

/** Доступ к каплям: слой проверяется без рендера в canvas. */
function dropsOf(service: SceneRainService): RainDropView[] {
  return (service as unknown as { drops: RainDropView[] }).drops;
}

describe('SceneRainService', () => {
  it('строит детерминированный набор капель по пресету', () => {
    const first = new SceneRainService();
    const second = new SceneRainService();
    first.setPreset(SCENE_WEATHER_PRESETS.rain);
    second.setPreset(SCENE_WEATHER_PRESETS.rain);

    expect(dropsOf(first)).toHaveLength(SCENE_WEATHER_PRESETS.rain.dropCount);
    expect(dropsOf(first)).toEqual(dropsOf(second));
    expect(first.view.visible).toBe(true);
  });

  it('двигает капли и оставляет их в пределах экрана', () => {
    const service = new SceneRainService();
    service.setPreset(SCENE_WEATHER_PRESETS.rain);
    const drop = dropsOf(service)[0];
    const before = drop.y;

    service.update(0.016, 320, 240);

    expect(drop.y).not.toBe(before);
    expect(drop.y).toBeGreaterThanOrEqual(0);
    expect(drop.y).toBeLessThanOrEqual(1);
    expect(drop.x).toBeGreaterThanOrEqual(0);
    expect(drop.x).toBeLessThanOrEqual(1);
  });

  it('без эффекта прячет слой и не строит капель', () => {
    const service = new SceneRainService();
    service.setPreset(SCENE_WEATHER_PRESETS.none);

    expect(dropsOf(service)).toHaveLength(0);
    expect(service.view.visible).toBe(false);
  });

  it('приглушает слой по доле освещения', () => {
    const service = new SceneRainService();
    service.setPreset(SCENE_WEATHER_PRESETS.rain);
    service.setOpacity(0.35);

    expect(service.view.alpha).toBeCloseTo(0.35);

    // Новый пресет не должен сбрасывать ночную прозрачность.
    service.setPreset(SCENE_WEATHER_PRESETS.rain);
    expect(service.view.alpha).toBeCloseTo(0.35);
  });
});
