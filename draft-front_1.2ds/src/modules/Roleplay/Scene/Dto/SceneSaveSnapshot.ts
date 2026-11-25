import type { SceneSaveBoard } from '@/modules/Roleplay/Scene/Dto/SceneSaveBoard';
import type { SceneSaveElement } from '@/modules/Roleplay/Scene/Dto/SceneSaveElement';
import type { SceneSaveEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneSaveEnclosure';
import type { SceneLighting } from '@/modules/Roleplay/Scene/Enum/SceneLighting';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';

/** Полный снимок для `scene.save`. */
export interface SceneSaveSnapshot {
  name: string;
  description: string;
  resolution: number;
  schemaVersion: number;
  /** Освещение локации. */
  lighting: SceneLighting;
  /** Погода локации. */
  weather: SceneWeather;
  boards: SceneSaveBoard[];
  elements: SceneSaveElement[];
  enclosures: SceneSaveEnclosure[];
}
