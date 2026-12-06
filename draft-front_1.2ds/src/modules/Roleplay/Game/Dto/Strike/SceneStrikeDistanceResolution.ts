import type { SceneStrikeDistance } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistance';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';

/** Результат расчёта: дистанция или объяснимая причина отказа. */
export interface SceneStrikeDistanceResolution {
  distance: SceneStrikeDistance | null;
  reason: SceneStrikeDistanceReason | null;
}
