import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneActor } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneActor';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import { GAME_PIECE_TINTS } from '@/modules/Roleplay/Game/Constant/Game/GAME_PIECE_TINTS';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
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
      base: piece.base ?? undefined,
      height: piece.height ?? undefined,
      level: piece.surfaceLevel,
      tint: piece.tint ?? GAME_PIECE_TINTS[piece.pieceKind],
      appearance: this.appearanceOf(piece),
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

  /**
   * Внешность листа в терминах сцены.
   *
   * Типы модулей совпадают по форме, но не по имени: Character не знает Scene,
   * поэтому перевод делает Game — единственный, кто видит оба модуля.
   */
  private appearanceOf(piece: GamePiece): SceneActorAppearance | undefined {
    const appearance = piece.appearance;
    if (appearance === undefined || appearance === null) {
      return undefined;
    }

    return {
      variant: appearance.variant,
      color: appearance.color,
      packCode: appearance.packCode,
    };
  }
}
