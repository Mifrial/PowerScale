import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';

/** Состав сцены: фигуры персонажей и NPC. */
export interface GameSceneRoster {
  sceneId: number;
  roster: GamePiece[];
}
