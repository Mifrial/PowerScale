import type { StateTickDamage } from '@/modules/Roleplay/Game/Dto/StateTickDamage';
import type { StateMutation } from '@/modules/Roleplay/Game/Dto/StateMutation';
import type { StateTickIncrease } from '@/modules/Roleplay/Game/Dto/StateTickIncrease';
import type { StateTickRoll } from '@/modules/Roleplay/Game/Dto/StateTickRoll';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';

/** Итог тикового прохода по рабочей копии листа. */
export interface StateTickResult {
  version: CharacterVersion;
  operations: StateMutation[];
  rolls: StateTickRoll[];
  increase: StateTickIncrease[];
  damage: StateTickDamage[];
}
