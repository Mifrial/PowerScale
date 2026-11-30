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
      if (!this.isDeck(element) || !this.covers(element, point)) continue;
      const elevation = this.intProp(element.props.elevation, 0);
      if (elevation <= ground || decks.includes(elevation)) continue;
      decks.push(elevation);
    }

    return [ground, ...decks.sort((left, right) => left - right)];
  }

  /**
   * Уровень, куда попадает клик по точке поля.
   *
   * Показанная крыша — верхний уровень. Скрытая крыша не выбирается: если под
   * ней есть настил (в том числе лестница на той же отметке), клик идёт на
   * него, иначе — на пол. Индексы уровней остаются теми же, что у сервера:
   * крыша не удаляется из списка, а только пропускается при выборе.
   */
  levelAtPoint(elements: readonly SceneElement[], boardId: number, point: ScenePoint, roofVisible: boolean): number {
    const own = elements.filter((element) => element.boardId === boardId);
    const levels = this.levels(own, point);
    if (levels.length <= 1 || roofVisible) return Math.max(0, levels.length - 1);

    for (let level = levels.length - 1; level > 0; level -= 1) {
      const deck = own.some(
        (element) =>
          this.isDeck(element) &&
          element.props.kind !== 'roof' &&
          this.covers(element, point) &&
          this.intProp(element.props.elevation, 0) === levels[level],
      );
      if (deck) return level;
    }

    return 0;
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

  /** Настил, по которому может стоять фигура: мост, съезд, лестница, крыша. */
  private isDeck(element: SceneElement): boolean {
    if (element.kind !== 'support') return false;
    const kind = element.props.kind ?? '';

    return ['bridge', 'ramp', 'stairs'].includes(kind) || (kind === 'roof' && element.props.walkable === true);
  }

  private covers(element: SceneElement, point: ScenePoint): boolean {
    return sceneGeometryService.contains(element.shape, point, 1);
  }

  private intProp(value: unknown, fallback: number): number {
    return typeof value === 'number' && Number.isFinite(value) ? Math.trunc(value) : fallback;
  }
}
