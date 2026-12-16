import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { GamePhpSpellCastUpgrade } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastUpgrade';
import type { DistanceValue } from '@/modules/Roleplay/Rule/Dto/Item/DistanceValue';

/** Запрос каста: GameApi отправляет его как game.runAction kind spell. */
export interface GamePhpSpellCastRequest {
  gameId: number;
  battleId: number;
  idempotencyKey: string;
  expectedVersion: number;
  expectedSheetVersion: number;
  expectedTargetVersion?: number;
  actor: GamePhpParticipant;
  spellCode: string;
  pathCode: string;
  parameters: Record<string, DimensionalNumberValue | number>;
  usedPower: {
    source:
      | { kind: 'characteristic'; code: string }
      | { kind: 'item'; inventoryId: number }
      | { kind: 'grant'; abilityCode: string };
    value: DimensionalNumberValue;
  };
  target?: GamePhpParticipant;
  /** Цели площадного заклинания; взаимоисключающе с target. */
  targets?: (GamePhpParticipant & { expectedVersion: number })[];
  /** Направление оси конуса, целые градусы 0..359; без него — взгляд кастера. */
  areaDirection?: number;
  /** Размерная дистанция до цели; у каста с улучшением дальности. */
  distance?: DistanceValue;
  upgrades?: GamePhpSpellCastUpgrade[];
  /** Строка поддержания, чей заряд тратится. */
  chargeSpellId?: string;
  /** Предмет-носитель записи заклинания; источник мощи остаётся в usedPower.source. */
  recordSourceKey?: string;
  /** Строка выбранного магического инструмента. */
  instrumentInventoryId?: number;
}
