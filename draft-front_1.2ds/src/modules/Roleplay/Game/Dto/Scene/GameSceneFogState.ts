import type { SceneFogBoard } from '@/modules/Roleplay/Scene/Dto/SceneFogBoard';
import type { SceneFogMemory } from '@/modules/Roleplay/Scene/Dto/SceneFogMemory';

/** Туман войны сцены для текущего получателя. */
export interface GameSceneFogState {
  sceneId: number;
  enabled: boolean;
  unknownZone: boolean;
  geometryVersion: number;
  isMaster: boolean;
  boards: SceneFogBoard[];
  memories: SceneFogMemory[];
  /** Id фигур, видимых получателю: ведущий фильтрует по ним локально. */
  visiblePieceIds: number[];
}
