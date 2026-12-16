import type { SceneLighting } from '@/modules/Roleplay/Scene/Enum/SceneLighting';
import type { SceneWeather } from '@/modules/Roleplay/Scene/Enum/SceneWeather';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Сцена игры без геометрии. */
export interface GameSceneSummary {
  id: number;
  gameId: number;
  sourceLocationId: number | null;
  sourceVersion: number | null;
  name: string;
  /** Код папки сцены; '' — корень («Без папки»). */
  folderCode: string;
  description: string;
  resolution: number;
  schemaVersion: number;
  lighting: SceneLighting;
  weather: SceneWeather;
  allowBlockedPlacement: boolean;
  status: GameScenePhase;
  battlegroundPolicy: string;
  isCurrent: boolean;
  isEnabled: boolean;
  /** Показывать сетку поверх сцены. */
  showGrid: boolean;
  /** Привязывать фигуры к сетке при постановке и перемещении. */
  snapToGrid: boolean;
  fogEnabled?: boolean;
  fogUnknownZone?: boolean;
  geometryVersion: number;
  stateVersion: number;
  createdAt: number;
  updatedAt: number;
}
