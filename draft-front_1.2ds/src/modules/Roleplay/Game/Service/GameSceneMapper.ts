import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneActor } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneActor';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import { GAME_PIECE_TINTS } from '@/modules/Roleplay/Game/Constant/Game/GAME_PIECE_TINTS';
import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';

/** Переводит игровые фигуры и геометрию в формы общего рендерера и редактора. */
export class GameSceneMapper {
  toActor(piece: GamePiece): GameSceneActor {
    return {
      id: piece.id,
      boardId: piece.boardId ?? undefined,
      x: piece.x,
      y: piece.y,
      facing: piece.facing,
      radius: piece.radius,
      height: piece.height ?? undefined,
      level: piece.surfaceLevel,
      tint: piece.tint ?? GAME_PIECE_TINTS[piece.pieceKind],
      label: piece.label,
      pieceKind: piece.pieceKind,
      pieceVersion: piece.version,
      control: piece.controlMode,
      canMove: piece.canMove,
      isHidden: piece.isHidden,
    };
  }

  toActors(pieces: readonly GamePiece[]): GameSceneActor[] {
    return pieces.filter((piece) => piece.isPlaced && piece.boardId !== null).map((piece) => this.toActor(piece));
  }

  toDetail(geometry: GameSceneGeometry): SceneDetail {
    return {
      id: geometry.id,
      ownerId: 0,
      name: geometry.name,
      description: geometry.description,
      resolution: geometry.resolution,
      schemaVersion: geometry.schemaVersion,
      lighting: geometry.lighting,
      weather: geometry.weather,
      gridOnTop: geometry.battlegroundPolicy === 'freeform',
      showGrid: geometry.showGrid,
      snapToGrid: geometry.snapToGrid,
      isArchived: false,
      version: geometry.geometryVersion,
      updatedBy: null,
      createdAt: geometry.createdAt,
      updatedAt: geometry.updatedAt,
      canEdit: geometry.canEdit,
      boards: geometry.boards,
      elements: geometry.elements,
      enclosures: geometry.enclosures,
    };
  }
}
