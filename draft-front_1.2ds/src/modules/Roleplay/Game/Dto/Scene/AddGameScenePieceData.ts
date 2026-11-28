import type { GamePieceKind } from '@/modules/Roleplay/Game/Enum/GamePieceKind';

/** Вход `game.sceneAddPiece`. */
export interface AddGameScenePieceData {
  sceneId: number;
  expectedStateVersion: number;
  pieceKind: Extract<GamePieceKind, 'npc' | 'object' | 'decor'>;
  npcId?: number;
  label?: string;
}
