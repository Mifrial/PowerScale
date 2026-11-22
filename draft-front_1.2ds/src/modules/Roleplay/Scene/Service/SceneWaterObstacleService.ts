import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneWaterObstacle } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacle';
import { sceneDecorFootprint, type SceneWorldFootprint } from '@/modules/Roleplay/Scene/Service/SceneDecorFootprint';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';

/**
 * Круги предметов, которые вода должна обтекать.
 *
 * Источник — основание декора, а не размер спрайта: непроходимая площадка и
 * контактная пена обязаны совпадать. Полигон сводится к описанной окружности —
 * шейдеру нужен один круг на предмет, а форма основания видна в навмеше.
 */
export class SceneWaterObstacleService {
  /** Круги у заданного водоёма, в мировых координатах сцены. */
  collect(elements: readonly SceneElement[], water: SceneElement, resolution: number): SceneWaterObstacle[] {
    const bounds = sceneGeometryService.bounds(water.shape);
    // Пена живёт снаружи предмета, поэтому запас должен быть шире её полосы.
    const margin = resolution * 1.5;
    const result: SceneWaterObstacle[] = [];

    for (const element of elements) {
      if (element.id === water.id || element.kind !== 'decor' || element.shape.type !== 'point') {
        continue;
      }

      const footprint = sceneDecorFootprint(element, resolution);
      if (footprint === null) {
        continue;
      }

      const circle = this.circleOf(footprint);
      if (circle === null || !this.overlaps(circle, bounds, margin)) {
        continue;
      }

      const phase = (((element.id % 17) + 17) % 17) * 0.37;
      result.push({ center: circle.center, radius: circle.radius, phase });
      if (result.length >= SCENE_WATER_OBSTACLES.limit) {
        break;
      }
    }

    return result;
  }

  /** Описанная окружность основания: у круга она точная, у полигона — по вершинам. */
  private circleOf(footprint: SceneWorldFootprint): { center: ScenePoint; radius: number } | null {
    if (footprint.shape === 'circle') {
      return footprint.radius > 0 ? { center: footprint.center, radius: footprint.radius } : null;
    }

    if (footprint.points.length < 3) {
      return null;
    }

    const center: ScenePoint = [
      footprint.points.reduce((sum, point) => sum + point[0], 0) / footprint.points.length,
      footprint.points.reduce((sum, point) => sum + point[1], 0) / footprint.points.length,
    ];
    const radius = Math.max(...footprint.points.map((point) => Math.hypot(point[0] - center[0], point[1] - center[1])));

    return radius > 0 ? { center, radius } : null;
  }

  /** Круг задевает границы воды с запасом. */
  private overlaps(
    circle: { center: ScenePoint; radius: number },
    bounds: { x: number; y: number; width: number; height: number },
    margin: number,
  ): boolean {
    const reach = circle.radius + margin;

    return (
      circle.center[0] + reach >= bounds.x &&
      circle.center[0] - reach <= bounds.x + bounds.width &&
      circle.center[1] + reach >= bounds.y &&
      circle.center[1] - reach <= bounds.y + bounds.height
    );
  }
}
