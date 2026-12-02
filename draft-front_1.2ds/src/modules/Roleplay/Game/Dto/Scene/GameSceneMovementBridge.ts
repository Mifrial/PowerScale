import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/**
 * Мост движения из боевой панели: всё, что нужно каталогу и планировщику.
 *
 * Лист, скорость и характеристики приходят из боевого состояния, ревизия —
 * из игры. Мост не читает сцену и не ходит в API.
 */
export interface GameSceneMovementBridge {
  rules: Rule[];
  actorVersion: CharacterVersion | null;
  currentSpeed: CurrentSpeed;
  /** Шаг персонажа в ипари. */
  movementStep: DimensionalNumberValue;
  characteristics: ReadonlyMap<string, DimensionalNumberValue>;
  resolution: number;
  actionPoints: { current: number; limit: number; refill: boolean };
  /** Код ходового ресурса; пусто — стоимость ОД не считается. */
  resourceCode: string;
}
