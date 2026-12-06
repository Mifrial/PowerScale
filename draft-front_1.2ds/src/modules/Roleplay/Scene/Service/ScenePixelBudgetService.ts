import { SCENE_RENDER_BUDGET } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_RENDER_BUDGET';

/**
 * Плотность пикселей буфера с учётом площади канваса.
 *
 * Пользовательская настройка разрешения умножается на DPR, но результат
 * упирается в бюджет площади: иначе большой экран с масштабом 200 % получает
 * вчетверо больше пикселей, чем тот же кадр при 100 %.
 */
export class ScenePixelBudgetService {
  /** Эффективный DPR: не больше бюджета площади и не меньше разумного минимума. */
  ratio(width: number, height: number, devicePixelRatio: number, renderScale = 1): number {
    const scale = Math.min(1, Math.max(0.25, renderScale));
    const area = Math.max(1, width * height);
    const budgetRatio = Math.sqrt(SCENE_RENDER_BUDGET.maxPixels / area);
    const dpr = Number.isFinite(devicePixelRatio) && devicePixelRatio > 0 ? devicePixelRatio : 1;

    return Math.max(0.1, Math.min(dpr * scale, budgetRatio));
  }

  /** Пикселей в буфере при текущем соотношении. */
  bufferPixels(width: number, height: number, ratio: number): number {
    return Math.max(1, width * height * ratio * ratio);
  }
}
