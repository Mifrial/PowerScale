import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { BodyBaseSpec } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';

/** Тело персонажа: рост и база в ипари. */
export interface CharacterBody {
  height: DimensionalNumberValue;
  base: BodyBaseSpec;
}
