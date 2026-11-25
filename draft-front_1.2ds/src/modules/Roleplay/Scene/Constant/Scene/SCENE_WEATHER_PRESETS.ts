import type { SceneWeatherPreset } from '@/modules/Roleplay/Scene/Dto/SceneWeatherPreset';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';

/**
 * Пресеты погоды локации.
 *
 * `none` не добавляет ничего. `rain` рисует капли поверх сцены, добавляет
 * мелкую рябь на воду и приглушает блики.
 */
export const SCENE_WEATHER_PRESETS: Record<SceneWeather, SceneWeatherPreset> = {
  none: {
    glintShare: 1,
    rippleScaleIpari: 0.25,
    rippleSpeedIpari: 0.6,
    rippleBump: 0,
    dropCount: 0,
    dropSpeed: 0,
    dropSlant: 0,
    dropLength: 0,
    dropAlpha: 0,
  },
  rain: {
    glintShare: 0.55,
    rippleScaleIpari: 0.25,
    rippleSpeedIpari: 0.6,
    rippleBump: 0.35,
    dropCount: 280,
    dropSpeed: 1.4,
    dropSlant: 0.12,
    dropLength: 18,
    dropAlpha: 0.55,
  },
};
