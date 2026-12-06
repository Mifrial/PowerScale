import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';

/** Данные загруженной сцены для расчёта дистанции удара. */
export interface SceneStrikeDistanceInput {
  pieces: readonly GamePiece[];
  elements: readonly SceneElement[];
  resolution: number;
  initiatorKey: CombatEntityKey;
  targetKey: CombatEntityKey;
}
