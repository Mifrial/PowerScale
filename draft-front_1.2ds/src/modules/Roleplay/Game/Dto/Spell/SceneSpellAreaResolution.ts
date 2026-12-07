import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';

/** Ожидаемые цели конуса по сцене или причина, почему набор недоступен. */
export interface SceneSpellAreaResolution {
  /** Ключи участников боя, попавших в конус. */
  keys: CombatEntityKey[];
  /** Причина отказа сцены; null — набор собран. */
  reason: SceneStrikeDistanceReason | null;
}
