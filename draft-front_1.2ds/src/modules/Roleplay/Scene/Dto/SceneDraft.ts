import type { SceneDraftBoard } from '@/modules/Roleplay/Scene/Dto/SceneDraftBoard';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { SceneSaveEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneSaveEnclosure';
import type { SceneLighting } from '@/modules/Roleplay/Scene/Enum/SceneLighting';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';

/** Черновик локации в редакторе: снимок плюс состояние строки. */
export interface SceneDraft {
  /** Id локации; null — ещё не сохранена. */
  id: number | null;
  version: number;
  canEdit: boolean;
  activeBoardId: number | null;
  name: string;
  description: string;
  resolution: number;
  schemaVersion: number;
  /** Освещение локации. */
  lighting: SceneLighting;
  /** Погода локации. */
  weather: SceneWeather;
  /** Сетка поверх содержимого — свойство сцены, в снимок геометрии не входит. */
  gridOnTop?: boolean;
  /** Настройки сетки сцены. */
  showGrid?: boolean;
  snapToGrid?: boolean;
  boards: SceneDraftBoard[];
  elements: SceneDraftElement[];
  enclosures: SceneSaveEnclosure[];
}
