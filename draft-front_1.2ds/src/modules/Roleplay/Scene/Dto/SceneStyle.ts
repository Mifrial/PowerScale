import type { SceneLighting } from '@/modules/Roleplay/Scene/Enum/SceneLighting';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';

/** Визуальный стиль локации: освещение и погода. */
export interface SceneStyle {
  lighting: SceneLighting;
  weather: SceneWeather;
}
