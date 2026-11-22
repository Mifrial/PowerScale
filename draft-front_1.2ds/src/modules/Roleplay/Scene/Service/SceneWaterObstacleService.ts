import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneWaterObstacle } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacle';
import { sceneDecorSilhouette, type SceneWorldFootprint } from '@/modules/Roleplay/Scene/Service/SceneDecorFootprint';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';

/** Число вершин для кругового основания: в SDF он идёт тем же полигоном. */
const CIRCLE_SIDES = 16;

/**
 * Основания предметов, которые вода должна обтекать.
 *
 * Источник — видимый силуэт декора (`props.silhouette`, иначе `props.footprint`),
 * а не размер спрайта: пена живёт у видимой кромки предмета, и полоса по
 * невидимому основанию целиком пряталась под спрайтом. Полигон уходит в шейдер
 * как есть; круг из старых сцен аппроксимируется 16 вершинами.
 */
export class SceneWaterObstacleService {
  /** Основания у заданного водоёма, в мировых координатах сцены. */
  collect(elements: readonly SceneElement[], water: SceneElement, resolution: number): SceneWaterObstacle[] {
    const bounds = sceneGeometryService.bounds(water.shape);
    // Пена живёт снаружи предмета, поэтому запас шире её полосы.
    const margin = resolution * 1.5;
    const result: SceneWaterObstacle[] = [];

    for (const element of elements) {
      if (element.id === water.id || element.kind !== 'decor' || element.shape.type !== 'point') {
        continue;
      }

      const silhouette = sceneDecorSilhouette(element, resolution);
      if (silhouette === null) {
        continue;
      }

      const points = this.polygonOf(silhouette.area);
      if (points === null || !this.overlaps(points, bounds, margin)) {
        continue;
      }

      result.push({ points });
      if (result.length >= SCENE_WATER_OBSTACLES.limit) {
        break;
      }
    }

    return result;
  }

  /** Мировые вершины основания: полигон как есть, круг — набором точек. */
  private polygonOf(footprint: SceneWorldFootprint): ScenePoint[] | null {
    if (footprint.shape === 'polygon') {
      return footprint.points.length >= 3 ? [...footprint.points] : null;
    }

    if (footprint.radius <= 0) {
      return null;
    }

    return Array.from({ length: CIRCLE_SIDES }, (_, index): ScenePoint => {
      const angle = (index / CIRCLE_SIDES) * Math.PI * 2;

      return [
        footprint.center[0] + Math.cos(angle) * footprint.radius,
        footprint.center[1] + Math.sin(angle) * footprint.radius,
      ];
    });
  }

  /** Полигон задевает границы воды с запасом. */
  private overlaps(
    points: readonly ScenePoint[],
    bounds: { x: number; y: number; width: number; height: number },
    margin: number,
  ): boolean {
    let minX = Infinity;
    let minY = Infinity;
    let maxX = -Infinity;
    let maxY = -Infinity;
    for (const point of points) {
      minX = Math.min(minX, point[0]);
      minY = Math.min(minY, point[1]);
      maxX = Math.max(maxX, point[0]);
      maxY = Math.max(maxY, point[1]);
    }

    return (
      maxX + margin >= bounds.x &&
      minX - margin <= bounds.x + bounds.width &&
      maxY + margin >= bounds.y &&
      minY - margin <= bounds.y + bounds.height
    );
  }
}
