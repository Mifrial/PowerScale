import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';

/** Ответ game.getNpcFolders. */
export interface GameNpcFolderListResult {
  folders: GameNpcFolder[];
}
