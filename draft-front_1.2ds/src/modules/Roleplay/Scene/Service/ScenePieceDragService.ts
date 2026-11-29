import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import { SceneFloorPlanService } from '@/modules/Roleplay/Scene/Service/SceneFloorPlanService';

/**
 * Определяет поле и точку перетаскиваемой фигуры.
 *
 * Перетаскивание начинается на активном поле. Точка под курсором может
 * оказаться колодцем срезанной плиты — тогда фигура переходит на этаж ниже.
 * В остальных случаях она остаётся на исходном поле, даже если сверху нарисован
 * другой этаж.
 */
export class ScenePieceDragService {
  constructor(private readonly floorPlan: SceneFloorPlanService = new SceneFloorPlanService()) {}

  /** Возвращает точку в координатах целевого поля и id этого поля. */
  resolveTarget(
    model: SceneRenderModel,
    world: ScenePoint,
    sourceBoardId: number,
    offset: ScenePoint,
  ): { point: ScenePoint; boardId: number } {
    const top = this.floorPlan.targetAt(model, world, false);
    if (top?.boardId === sourceBoardId) {
      const below = this.floorPlan.targetAt(model, world, true);
      if (below !== null && below.boardId !== sourceBoardId) {
        return { point: [Math.round(below.point[0]), Math.round(below.point[1])], boardId: below.boardId };
      }

      return { point: this.withOffset(top.point, offset), boardId: sourceBoardId };
    }

    const transform = this.floorPlan.transform(model, sourceBoardId);
    const local = this.floorPlan.toLocal(transform, world);

    return { point: this.withOffset(local, offset), boardId: sourceBoardId };
  }

  private withOffset(point: ScenePoint, offset: ScenePoint): ScenePoint {
    return [Math.round(point[0] - offset[0]), Math.round(point[1] - offset[1])];
  }
}
