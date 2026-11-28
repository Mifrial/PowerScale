import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';

/** Видимые актору фигуры сцены. */
export interface GameScenePieces {
  sceneId: number;
  pieces: GamePiece[];
}
