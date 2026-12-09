import type { SceneFxHit } from '@/modules/Roleplay/Scene/Dto/SceneFxHit';
import type { SceneFxHitPose } from '@/modules/Roleplay/Scene/Dto/SceneFxHitPose';

/**
 * Поза реакции цели на попадание.
 *
 * Чистая математика без Pixi: на вход момент удара и направление толчка, на
 * выходе смещения и доли. Дрожь затухает к концу окна, вспышка гаснет быстрее
 * тряски — цель «отпускает» удар постепенно.
 */
export class SceneEffectHitService {
  /** Поза в момент `elapsed`; null — удар ещё не дошёл или реакция кончилась. */
  pose(hit: SceneFxHit, elapsed: number, directionX: number, directionY: number): SceneFxHitPose | null {
    const local = elapsed - hit.at;
    const window = Math.max(hit.duration, hit.flashSeconds);
    if (local < 0 || local > window) {
      return null;
    }

    const decay = Math.max(0, 1 - local / Math.max(0.001, hit.duration));
    const push = hit.pushUnits * decay * decay;
    const flash = hit.flashSeconds > 0 ? Math.max(0, 1 - local / hit.flashSeconds) : 0;

    return {
      // Две несоизмеримые частоты: фигура дрожит, а не ходит по кругу.
      shakeX: Math.sin(local * 92) * hit.shakePixels * decay,
      shakeY: Math.cos(local * 71) * hit.shakePixels * 0.7 * decay,
      pushX: directionX * push,
      pushY: directionY * push,
      flash,
      squash: hit.squash * decay,
    };
  }

  /** Длительность реакции в секундах: сколько держать узел в списке активных. */
  duration(hit: SceneFxHit): number {
    return hit.at + Math.max(hit.duration, hit.flashSeconds);
  }
}
