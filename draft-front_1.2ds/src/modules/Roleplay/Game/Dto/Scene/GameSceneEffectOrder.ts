import type { SceneEffectCue } from '@/modules/Roleplay/Scene/Dto/SceneEffectCue';

/** Заказ сцене: что играть и через сколько секунд после события. */
export interface GameSceneEffectOrder {
  cue: SceneEffectCue;
  delaySeconds: number;
}
