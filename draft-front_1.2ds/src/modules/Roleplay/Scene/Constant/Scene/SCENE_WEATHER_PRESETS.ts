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
    rippleScaleIpari: 0.12,
    rippleSpeedIpari: 1.6,
    rippleBump: 0,
    rippleGlint: 0,
    dropCount: 0,
    dropSpeed: 0,
    dropSlant: 0,
    dropLength: 0,
    dropAlpha: 0,
  },
  rain: {
    glintShare: 0.55,
    // Мелкая сетка: круги небольшие, но их много. Цена шейдера от плотности
    // не зависит — это по-прежнему один хеш на пиксель.
    rippleScaleIpari: 0.12,
    rippleSpeedIpari: 1.6,
    rippleBump: 0.35,
    rippleGlint: 0.18,
    dropCount: 240,
    dropSpeed: 1.2,
    dropSlant: 0.12,
    dropLength: 20,
    // Капли — лишь намёк на дождь: основную работу делают круги на воде.
    dropAlpha: 0.18,
  },
};
