import type { SceneFxHit } from '@/modules/Roleplay/Scene/Dto/SceneFxHit';
import type { SceneEffectId } from '@/modules/Roleplay/Scene/Enum/SceneEffectId';

/**
 * Когда и как бьёт каждый эффект.
 *
 * У эффектов библиотеки «актёрская» часть есть только у части листов (у
 * `chain-lightning` она в метаданных), у удара молнии её нет — моменты удара
 * задаём здесь. `null` — эффект не бьёт по цели (погода, аура, волна).
 */
export const SCENE_FX_HITS: Record<SceneEffectId, SceneFxHit | null> = {
  'lightning-strike': {
    at: 0.8,
    duration: 0.26,
    shakePixels: 5,
    pushUnits: 0,
    flashSeconds: 0.14,
    squash: 0.14,
  },
  'chain-arc': {
    at: 0.07,
    duration: 0.2,
    shakePixels: 3,
    pushUnits: 0,
    flashSeconds: 0.1,
    squash: 0.1,
  },
  electrified: {
    at: 0.1,
    duration: 0.3,
    shakePixels: 4,
    pushUnits: 0,
    // Тело уже вспыхивает в самом листе: вторая белая вспышка только сушит кадр.
    flashSeconds: 0,
    squash: 0.12,
  },
  electrocharge: null,
  'fire-breath': null,
  'magic-wave': null,
};
