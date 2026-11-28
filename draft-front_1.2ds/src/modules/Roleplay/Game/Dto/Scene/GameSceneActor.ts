import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { GamePieceControlMode } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GamePieceKind } from '@/modules/Roleplay/Game/Enum/GamePieceKind';

/** Фигура сцены в терминах рендерера. */
export interface GameSceneActor extends SceneActor {
  pieceKind: GamePieceKind;
  pieceVersion: number;
  control: GamePieceControlMode | null;
  canMove: boolean;
  isHidden: boolean;
}
