import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';

/** Вход каталога: ревизия, лист и текущая скорость. */
export interface SceneMovementCatalogInput {
  rules: Rule[];
  actorVersion: CharacterVersion | null;
  currentSpeed: CurrentSpeed;
  movementStep: DimensionalNumberValue;
  characteristics: ReadonlyMap<string, DimensionalNumberValue>;
  /** Рост актора в ипари; без него действует разрешение сцены (1 ипари). */
  height: DimensionalNumberValue;
  /** Код ходового ресурса; пусто — берём ресурс с `auto_add`. */
  resourceCode?: string;
}
