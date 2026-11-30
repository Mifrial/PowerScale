import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/init';

/**
 * Уровни поверхностей под точкой поля.
 *
 * Ноль — пол (вода даёт отрицательную отметку), дальше идут настилы и
 * проходимая крыша по возрастанию отметки. Сервер считает так же; клиенту
 * нужен только для подсветки недопустимой точки.
 */
export class GameSceneSurfaceService {
  /** Проходимая крыша поля: её видимость решает, доступен ли верхний уровень. */
  roofs(elements: readonly SceneElement[], boardId: number): SceneElement[] {
    return elements.filter(
      (element) =>
        element.boardId === boardId &&
        element.kind === 'support' &&
        element.props.kind === 'roof' &&
        element.props.walkable === true,
    );
  }

  /** Отметка запрошенного уровня или null, если его нет. */
  elevationAt(elements: readonly SceneElement[], point: ScenePoint, surfaceLevel: number): number | null {
    const levels = this.levels(elements, point);

    return levels[surfaceLevel] ?? null;
  }

  /** Отметки уровней: пол, затем настилы выше пола. */
  levels(elements: readonly SceneElement[], point: ScenePoint): number[] {
    const ground = this.groundElevation(elements, point);
    const decks: number[] = [];
    for (const element of elements) {
      if (element.kind !== 'support' || !this.covers(element, point)) continue;
      const props = element.props;
      const isDeck =
        ['bridge', 'ramp', 'stairs'].includes(props.kind ?? '') || (props.kind === 'roof' && props.walkable === true);
      if (!isDeck) continue;
      const elevation = this.intProp(props.elevation, 0);
      if (elevation <= ground || decks.includes(elevation)) continue;
      decks.push(elevation);
    }

    return [ground, ...decks.sort((left, right) => left - right)];
  }

  private groundElevation(elements: readonly SceneElement[], point: ScenePoint): number {
    let ground: number | null = null;
    for (const element of elements) {
      if (element.kind !== 'terrain' || !this.covers(element, point)) continue;
      const elevation =
        element.props.kind === 'water'
          ? -Math.max(0, this.intProp(element.props.depth, 0))
          : this.intProp(element.props.elevation, 0);
      ground = ground === null ? elevation : Math.max(ground, elevation);
    }

    return ground ?? 0;
  }

  private covers(element: SceneElement, point: ScenePoint): boolean {
    return sceneGeometryService.contains(element.shape, point, 1);
  }

  private intProp(value: unknown, fallback: number): number {
    return typeof value === 'number' && Number.isFinite(value) ? Math.trunc(value) : fallback;
  }
}
