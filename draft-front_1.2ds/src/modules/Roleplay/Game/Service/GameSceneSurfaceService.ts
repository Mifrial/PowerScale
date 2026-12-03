import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneSurfaceSpec } from '@/modules/Roleplay/Scene/init';
import { sceneGeometryService, sceneSurfaceSpecOf, sceneSurfaceTopAt } from '@/modules/Roleplay/Scene/init';

/**
 * Уровни поверхностей под точкой поля.
 *
 * Ноль — пол (вода даёт отрицательную отметку), дальше идут настилы, верхушки
 * предметов и проходимая крыша по возрастанию отметки. Правило одной поверхности
 * живёт в `Scene`; сервер считает так же.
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

  /** Spec ходимой верхушки элемента; `walkable: false` — поверхности нет. */
  specOf(elements: readonly SceneElement[], element: SceneElement, resolution = 64): SceneSurfaceSpec {
    return sceneSurfaceSpecOf(element, elements, resolution);
  }

  /**
   * Отметка запрошенного уровня в точке или null, если уровня нет.
   *
   * Уровень — это слой поверхности, а его отметка у марша меняется вдоль
   * наклона: фигура на нижней ступени стоит на уровне лестницы, но не на её
   * верхнем торце.
   */
  elevationAt(
    elements: readonly SceneElement[],
    point: ScenePoint,
    surfaceLevel: number,
    resolution = 64,
  ): number | null {
    const ground = this.groundElevation(elements, point);
    if (surfaceLevel === 0) return ground;
    if (surfaceLevel < 0) return null;

    const spec = this.decks(elements, point, resolution, ground)[surfaceLevel - 1]?.spec;

    return spec === undefined ? null : Math.round(sceneSurfaceTopAt(spec, point));
  }

  /** Отметки уровней: пол, затем поверхности выше пола. */
  levels(elements: readonly SceneElement[], point: ScenePoint, resolution = 64): number[] {
    const ground = this.groundElevation(elements, point);

    return [ground, ...this.decks(elements, point, resolution, ground).map((deck) => deck.spec.elevation)];
  }

  /** Поверхности выше пола по возрастанию верхней отметки. */
  private decks(
    elements: readonly SceneElement[],
    point: ScenePoint,
    resolution: number,
    ground: number,
  ): { element: SceneElement; spec: SceneSurfaceSpec }[] {
    const decks: { element: SceneElement; spec: SceneSurfaceSpec }[] = [];
    for (const element of elements) {
      const spec = this.specOf(elements, element, resolution);
      if (!spec.walkable || !this.covers(element, point)) continue;
      if (spec.elevation <= ground || decks.some((deck) => deck.spec.elevation === spec.elevation)) continue;
      decks.push({ element, spec });
    }

    return decks.sort((left, right) => left.spec.elevation - right.spec.elevation);
  }

  /**
   * Уровень, куда попадает клик по точке поля.
   *
   * Показанная крыша — верхний уровень. Скрытая крыша не выбирается: если под
   * ней есть другая поверхность (лестница, настил, предмет), клик идёт на неё,
   * иначе — на пол. Индексы уровней остаются теми же, что у сервера.
   */
  levelAtPoint(
    elements: readonly SceneElement[],
    boardId: number,
    point: ScenePoint,
    roofVisible: boolean,
    resolution = 64,
  ): number {
    const own = elements.filter((element) => element.boardId === boardId);
    const levels = this.levels(own, point, resolution);
    if (levels.length <= 1 || roofVisible) return Math.max(0, levels.length - 1);

    for (let level = levels.length - 1; level > 0; level -= 1) {
      const surfaced = own.some((element) => {
        const spec = this.specOf(own, element, resolution);

        return (
          spec.walkable &&
          element.props.kind !== 'roof' &&
          this.covers(element, point) &&
          spec.elevation === levels[level]
        );
      });
      if (surfaced) return level;
    }

    return 0;
  }

  /**
   * Фигура стоит на проходимой крыше, а не на поверхности под ней.
   *
   * Камера показывает кровлю, только когда ходящий действительно на ней:
   * фигура на нижнем этаже иначе скрылась бы под крышей. Уровень сверяем по
   * отметке: настил и лестницу под крышей за неё не считаем.
   */
  onRoof(
    elements: readonly SceneElement[],
    boardId: number,
    point: ScenePoint,
    surfaceLevel: number,
    resolution = 64,
  ): boolean {
    if (surfaceLevel <= 0) return false;
    const own = elements.filter((element) => element.boardId === boardId);
    const elevation = this.levels(own, point, resolution)[surfaceLevel];
    if (elevation === undefined) return false;

    return own.some((element) => {
      if (element.kind !== 'support' || element.props.kind !== 'roof') return false;
      const spec = this.specOf(own, element, resolution);

      return spec.walkable && spec.elevation === elevation && this.covers(element, point);
    });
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
