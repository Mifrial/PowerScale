import type { GamePieceKind } from '@/modules/Roleplay/Game/Enum/GamePieceKind';

/** Подписи видов фигур. */
export const GAME_PIECE_KIND_LABELS: Record<GamePieceKind, string> = {
  character: 'Персонаж',
  npc: 'NPC',
  object: 'Объект',
  decor: 'Декор',
};
