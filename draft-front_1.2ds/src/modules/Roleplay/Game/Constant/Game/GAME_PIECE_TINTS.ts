import type { GamePieceKind } from '@/modules/Roleplay/Game/Enum/GamePieceKind';

/** Цвета фигур по виду, если у фигуры не задан `tint`. */
export const GAME_PIECE_TINTS: Record<GamePieceKind, number> = {
  character: 0x3b82f6,
  npc: 0xef4444,
  object: 0xd97706,
  decor: 0x6b7280,
};
