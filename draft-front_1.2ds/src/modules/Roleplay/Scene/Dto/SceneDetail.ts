import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { SceneSummary } from '@/modules/Roleplay/Scene/Dto/SceneSummary';
import type { SceneLighting } from '@/modules/Roleplay/Scene/Enum/SceneLighting';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';

/** Полный снимок локации. */
export interface SceneDetail extends SceneSummary {
  canEdit: boolean;
  /** Освещение локации. */
  lighting: SceneLighting;
  /** Погода локации. */
  weather: SceneWeather;
  /** Сетка рисуется поверх содержимого: важно для тактической расстановки. */
  gridOnTop?: boolean;
  /** Явно включённая сетка сцены; без значения — обычная сетка локации. */
  showGrid?: boolean;
  /** Привязка фигур к сетке. */
  snapToGrid?: boolean;
  boards: SceneBoard[];
  elements: SceneElement[];
  enclosures: SceneEnclosure[];
}
