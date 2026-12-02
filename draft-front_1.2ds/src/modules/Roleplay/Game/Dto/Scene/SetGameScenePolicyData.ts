import type { GameBattlegroundPolicy } from '@/modules/Roleplay/Game/Dto/Scene/GameBattlegroundPolicy';

/** Вход `game.sceneSetPolicy`. */
export interface SetGameScenePolicyData {
  sceneId: number;
  expectedStateVersion: number;
  policy: GameBattlegroundPolicy;
}
