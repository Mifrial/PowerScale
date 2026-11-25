import type { SceneLightingPreset } from '@/modules/Roleplay/Scene/Dto/SceneLightingPreset';
import type { SceneLighting } from '@/modules/Roleplay/Scene/Enum/SceneLighting';

/**
 * Пресеты освещения локации.
 *
 * Дневной пресет повторяет прежнюю константу `SCENE_WATER_LIGHT`: старые
 * сцены выглядят как раньше. Сумерки и ночь меняют солнце, небо, блики и
 * общий тон содержательных слоёв.
 */
export const SCENE_LIGHTING_PRESETS: Record<SceneLighting, SceneLightingPreset> = {
  day: {
    sun: [-0.38, -0.52, 0.76],
    sunColor: [1.0, 0.97, 0.9],
    skyColor: [0.72, 0.86, 0.96],
    skyIntensityShare: 1,
    glintShare: 1,
    worldTint: 0xffffff,
    worldBrightness: 1,
    worldSaturation: 1,
  },
  dusk: {
    sun: [-0.55, -0.38, 0.74],
    // Тёплый, но не оранжевый закат: красного в солнце и небе меньше, а тон
    // мира уходит в прохладный сиренево-серый, иначе сцена выглядела красной.
    sunColor: [1.0, 0.88, 0.76],
    skyColor: [0.86, 0.8, 0.84],
    skyIntensityShare: 1.1,
    glintShare: 0.85,
    worldTint: 0xdcd8e2,
    worldBrightness: 0.86,
    worldSaturation: 0.92,
  },
  night: {
    sun: [-0.3, -0.66, 0.69],
    sunColor: [0.62, 0.72, 1.0],
    skyColor: [0.28, 0.36, 0.58],
    skyIntensityShare: 1.25,
    glintShare: 0.4,
    worldTint: 0x7b8fc7,
    worldBrightness: 0.62,
    worldSaturation: 0.78,
  },
};
