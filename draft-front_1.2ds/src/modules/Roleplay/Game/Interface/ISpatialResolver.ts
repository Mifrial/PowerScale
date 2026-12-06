import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ActionOperationRequest } from '@/modules/Roleplay/Game/Dto/ActionOperationRequest';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { SceneStrikeDistanceResolution } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution';

export interface ISpatialResolver {
  validateAttackTargets?: (
    initiator: CombatEntityKey,
    targets: CombatEntityKey[],
  ) => { valid: boolean; message?: string };
  /** Необязателен: резолвер дистанции удара не умеет движение. */
  resolveMovement?: (request: NonNullable<ActionOperationRequest['movement']>) => {
    horizontal?: { traversedDistance: DimensionalNumberValue };
    vertical?: { traversedDistance: DimensionalNumberValue };
    status: 'completed' | 'collision';
  };
  /** Дистанция удара по сцене; null — сцены нет, дистанция ручная. */
  resolveStrikeDistance?: (initiator: CombatEntityKey, target: CombatEntityKey) => SceneStrikeDistanceResolution | null;
}
