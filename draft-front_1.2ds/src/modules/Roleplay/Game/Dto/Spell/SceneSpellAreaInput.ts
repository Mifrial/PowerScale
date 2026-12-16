import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';

/** Данные сцены для набора целей конуса заклинания. */
export interface SceneSpellAreaInput {
  pieces: readonly GamePiece[];
  boards: readonly SceneBoard[];
  elements: readonly SceneElement[];
  enclosures: readonly SceneEnclosure[];
  resolution: number;
  /** Версия геометрии: по ней кэшируется дерево препятствий. */
  geometryVersion?: number;
  casterKey: CombatEntityKey;
  /** Размер конуса в ипари. */
  size: DimensionalNumberValue;
  /** Желаемое направление оси конуса, градусы; null — взгляд кастера. */
  direction?: number | null;
}
