import type { CharacterAppearance } from '@/modules/Roleplay/Character/Dto/CharacterAppearance';
import type { GamePieceKind } from '@/modules/Roleplay/Game/Enum/GamePieceKind';
import type { SceneBase } from '@/modules/Roleplay/Scene/Dto/SceneBase';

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
  /** Габарит движения: база на размер меньше, единицы сцены. */
  clearanceRadius: number;
  height: number | null;
  /** База в единицах сцены; null — старый круг по `radius`. */
  base?: SceneBase | null;
  tint: number | null;
  /** Внешность листа: манекен с цветом или набор кадров; null — рисуется по `tint`. */
  appearance?: CharacterAppearance | null;
  isPlaced: boolean;
  isHidden: boolean;
  controlMode: GamePieceControlMode | null;
  version: number;
  canMove: boolean;
}
