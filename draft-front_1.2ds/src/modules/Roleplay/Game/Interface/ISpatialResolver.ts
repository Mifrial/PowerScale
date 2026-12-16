import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ActionOperationRequest } from '@/modules/Roleplay/Game/Dto/ActionOperationRequest';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { SceneStrikeDistanceResolution } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';
import type { SceneSpellAreaResolution } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaResolution';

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
  /** Дистанция заклинания по сцене; null — сцена дистанцией не владеет. */
  resolveSpellDistance?: (initiator: CombatEntityKey, target: CombatEntityKey) => SceneStrikeDistanceResolution | null;
  /** true — текущий бой идёт в проверяемой (`assisted`) сцене. */
  isSpellSceneActive?: () => boolean;
  /** Ожидаемые цели конуса по сцене; null — сцена площадью не владеет. */
  resolveSpellAreaTargets?: (
    initiator: CombatEntityKey,
    size: DimensionalNumberValue,
    direction?: number | null,
  ) => SceneSpellAreaResolution | null;
  /** Предпросмотр конуса по сцене; null — сцена площадью не владеет. */
  resolveSpellAreaPreview?: (
    initiator: CombatEntityKey,
    size: DimensionalNumberValue,
    direction?: number | null,
  ) => SceneSpellAreaPreview | null;
}
