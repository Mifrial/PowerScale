import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';

/** Вход `game.sceneSetRoster`. */
export interface SetGameSceneRosterData {
  sceneId: number;
  expectedStateVersion: number;
  roster: GameSceneRosterEntry[];
}
