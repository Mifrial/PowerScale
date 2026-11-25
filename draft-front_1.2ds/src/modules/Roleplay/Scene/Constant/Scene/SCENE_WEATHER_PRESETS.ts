import type { SceneWeatherPreset } from '@/modules/Roleplay/Scene/Dto/SceneWeatherPreset';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';

/**
 * Пресеты погоды локации.
 *
 * `none` не добавляет ничего. `rain` рисует капли поверх сцены, добавляет
 * мелкую шумовую рябь и расходящиеся круги на воду и приглушает блики.
 */
export const SCENE_WEATHER_PRESETS: Record<SceneWeather, SceneWeatherPreset> = {
  none: {
    glintShare: 1,
    rippleScaleIpari: 0.25,
    rippleSpeedIpari: 0.6,
    rippleBump: 0,
    ringScaleIpari: 0.08,
    ringSpeed: 1.1,
    ringBump: 0,
    ringGlint: 0,
    dropCount: 0,
    dropSpeed: 0,
    dropSlant: 0,
    dropLength: 0,
    dropAlpha: 0,
  },
  rain: {
    glintShare: 0.55,
    // Прежняя шумовая рябь: она давала мягкое «кипение» по всей воде.
    rippleScaleIpari: 0.25,
    rippleSpeedIpari: 0.6,
    rippleBump: 0.35,
    // Круги от капель: мелкая сетка, но место и фаза у каждой капли свои.
    ringScaleIpari: 0.08,
    ringSpeed: 1.1,
    ringBump: 0.12,
    ringGlint: 0.3,
    dropCount: 240,
    dropSpeed: 1.2,
    dropSlant: 0.12,
    dropLength: 20,
    // Капли — лишь намёк на дождь: основную работу делают вода и круги.
    dropAlpha: 0.14,
  },
};
