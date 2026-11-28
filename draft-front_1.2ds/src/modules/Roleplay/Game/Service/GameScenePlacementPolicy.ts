import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Контекст постановки фигуры. */
export interface GameScenePlacementContext {
  phase: GameScenePhase;
  canEdit: boolean;
}

/**
 * Можно ли начать постановку неразмещённой фигуры.
 *
 * Ведущий ставит любые фигуры в черновике; в подготовке игрок ставит только
 * своего персонажа. Дальше сервер проверяет границы поля и зону.
 */
export function canStartPiecePlacement(piece: GamePiece, context: GameScenePlacementContext): boolean {
  if (!piece.canMove || piece.isPlaced) return false;
  if (context.phase === 'draft') return context.canEdit;

  return context.phase === 'preparing' && piece.pieceKind === 'character';
}
