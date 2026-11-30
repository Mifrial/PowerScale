import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Режим работы с фигурами сцены. */
export type GameSceneActionMode = 'select' | 'move';

/** Публичные действия и состояние рабочей области сцены, доступные оболочке через ref. */
export interface GameSceneWorkspaceHandle {
  requestSceneChange: (request: GameSceneChangeRequest) => void;
  toggleRoof: () => void;
  setActionMode: (mode: GameSceneActionMode) => void;
  /** Текущий режим действий: выделение или перенос фигур. */
  readonly actionMode: GameSceneActionMode;
  /** Перенос доступен только при выделенной фигуре. */
  readonly canMove: boolean;
  readonly phase: GameScenePhase | null;
  readonly phaseLabel: string;
}
