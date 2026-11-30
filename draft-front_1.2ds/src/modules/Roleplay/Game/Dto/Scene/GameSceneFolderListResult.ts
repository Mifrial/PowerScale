import type { GameSceneFolder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolder';

/** Ответ game.getSceneFolders. */
export interface GameSceneFolderListResult {
  folders: GameSceneFolder[];
}
