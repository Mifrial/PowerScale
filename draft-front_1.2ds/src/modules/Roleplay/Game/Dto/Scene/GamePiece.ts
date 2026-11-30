import type { GamePieceKind } from '@/modules/Roleplay/Game/Enum/GamePieceKind';

/** Кто управляет объектом сцены. */
export type GamePieceControlMode = 'master' | 'users' | 'anyone';

/** Фигура игровой сцены. */
export interface GamePiece {
  id: number;
  pieceKind: GamePieceKind;
  actorKind: 'character' | 'npc' | null;
  actorId: number | null;
  /** Id для обратной записи состава: Character id или NPC id. */
  rosterId?: number | null;
  objectTemplateId: number | null;
  label: string;
  boardId: number | null;
  x: number;
  y: number;
  /** Уровень поверхности: 0 — пол, больше — настилы и проходимая крыша. */
  surfaceLevel: number;
  facing: number;
  radius: number;
  height: number | null;
  tint: number | null;
  isPlaced: boolean;
  isHidden: boolean;
  controlMode: GamePieceControlMode | null;
  version: number;
  canMove: boolean;
}
