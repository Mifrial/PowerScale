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
 * Ведущий ставит любые фигуры в любой незавершённой фазе. Игрок в
 * расстановке ставит только своего персонажа; в игре — тоже своего, если
 * фигура ещё не на карте. Точку проверяет сервер.
 */
export function canStartPiecePlacement(piece: GamePiece, context: GameScenePlacementContext): boolean {
  if (piece.isPlaced || !piece.canMove) return false;
  if (context.phase === 'finished') return false;
  if (context.canEdit) return true;

  return (context.phase === 'preparing' || context.phase === 'active') && piece.pieceKind === 'character';
}
