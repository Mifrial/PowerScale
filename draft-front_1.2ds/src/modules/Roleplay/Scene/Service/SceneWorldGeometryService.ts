import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { ScenePortalKind, ScenePortalLink } from '@/modules/Roleplay/Scene/Dto/ScenePortalLink';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneWorldPoint } from '@/modules/Roleplay/Scene/Dto/SceneWorldPoint';
import { SceneFloorPlanService } from '@/modules/Roleplay/Scene/Service/SceneFloorPlanService';
import { ScenePortalService } from '@/modules/Roleplay/Scene/Service/ScenePortalService';

/**
 * Геометрия мира корня для чужих модулей.
 *
 * Узкий фасад над планом полей и переходами: `Game` не должен тянуть
 * внутренние сервисы `Scene` и копировать формулы вложений. Корень — верхнее
 * поле цепочки `enclosure`; `z` — абсолютная отметка, сумма `elevation` по
 * цепочке плюс локальная высота поверхности.
 */
export class SceneWorldGeometryService {
  private readonly floors = new SceneFloorPlanService();
  private readonly portals = new ScenePortalService();

  /**
   * Корень стопки, в которую входит поле.
   *
   * @param boards Поля локации.
   * @param enclosures Вложения.
   * @param boardId Поле.
   *
   * @returns Id верхнего поля цепочки или null, если поля нет.
   */
  rootOf(boards: readonly SceneBoard[], enclosures: readonly SceneEnclosure[], boardId: number): number | null {
    return this.floors.rootOf(boards, enclosures, boardId);
  }

  /**
   * Точка поля в мире корня.
   *
   * @param boards Поля локации.
   * @param enclosures Вложения.
   * @param boardId Поле.
   * @param point Локальная точка поля.
   * @param localElevation Высота поверхности над полем.
   *
   * @returns Точка мира корня или null, если поля нет.
   */
  worldPoint(
    boards: readonly SceneBoard[],
    enclosures: readonly SceneEnclosure[],
    boardId: number,
    point: ScenePoint,
    localElevation = 0,
  ): SceneWorldPoint | null {
    const rootBoardId = this.floors.rootOf(boards, enclosures, boardId);
    if (rootBoardId === null) {
      return null;
    }

    const transform = this.floors.transformFor(boards, enclosures, boardId);
    const [x, y] = this.floors.toRoot(transform, point);

    return {
      x,
      y,
      z: this.floors.elevationOf(boards, enclosures, boardId) + localElevation,
      rootBoardId,
    };
  }

  /**
   * Парные проёмы между разными корнями.
   *
   * Проёмы ищутся по обратной ссылке `targetBoardId`. Внутри одного корня
   * пара — соседние этажи, и сумма через неё не нужна: это прямой отрезок.
   * Пары в разных корнях связывают два мира координат, поэтому дистанция
   * считается суммой «до входа + от выхода».
   *
   * @param boards Поля локации.
   * @param enclosures Вложения.
   * @param elements Элементы полей.
   *
   * @returns Пары проёмов между разными корнями.
   */
  portalLinks(
    boards: readonly SceneBoard[],
    enclosures: readonly SceneEnclosure[],
    elements: readonly SceneElement[],
  ): ScenePortalLink[] {
    const openings = elements.filter((element) => element.kind === 'opening' && element.targetBoardId !== null);
    const paired = new Set<number>();
    const links: ScenePortalLink[] = [];

    for (const opening of openings) {
      if (paired.has(opening.id) || opening.targetBoardId === null) {
        continue;
      }

      const partner = this.partnerOf(opening, openings, paired);
      if (partner === null || partner.targetBoardId === null) {
        continue;
      }

      const fromRoot = this.floors.rootOf(boards, enclosures, opening.boardId);
      const toRoot = this.floors.rootOf(boards, enclosures, partner.boardId);
      if (fromRoot === null || toRoot === null || fromRoot === toRoot) {
        continue;
      }

      paired.add(opening.id);
      paired.add(partner.id);
      const fromCenter = this.portals.center(opening);
      const toCenter = this.portals.center(partner);
      const from = this.worldPoint(boards, enclosures, opening.boardId, fromCenter);
      const to = this.worldPoint(boards, enclosures, partner.boardId, toCenter);
      if (from === null || to === null) {
        continue;
      }

      links.push({
        fromBoardId: opening.boardId,
        toBoardId: partner.boardId,
        kind: this.portalKind(opening),
        from,
        to,
        fromPoint: fromCenter,
        toPoint: toCenter,
      });
    }

    return links;
  }

  /**
   * Парный проём на целевом поле.
   *
   * Сгенерированные лестницей площадки связаны общим `generatedByStairs` —
   * это самый надёжный признак. Дальше внутри корня берётся ближайшая пара:
   * двери и лестницы хранят только обратную ссылку, а не общий id. Для разных
   * корней сравнить координаты нельзя, поэтому остаётся порядок id.
   *
   * @param opening Проём.
   * @param openings Все проёмы локации.
   * @param paired Уже связанные проёмы.
   *
   * @returns Парный проём или null.
   */
  private partnerOf(
    opening: SceneElement,
    openings: readonly SceneElement[],
    paired: ReadonlySet<number>,
  ): SceneElement | null {
    const candidates = openings.filter(
      (candidate) =>
        candidate.id !== opening.id &&
        !paired.has(candidate.id) &&
        candidate.boardId === opening.targetBoardId &&
        candidate.targetBoardId === opening.boardId,
    );
    if (candidates.length === 0) {
      return null;
    }

    const stairsId = opening.props.generatedByStairs;
    if (stairsId !== undefined) {
      const sameStairs = candidates.find((candidate) => candidate.props.generatedByStairs === stairsId);
      if (sameStairs !== undefined) {
        return sameStairs;
      }
    }

    if (candidates.length === 1) {
      return candidates[0] ?? null;
    }

    // Порядок id — детерминированный выбор, когда геометрия не сравнима.
    return [...candidates].sort((left, right) => left.id - right.id)[0] ?? null;
  }

  /**
   * Вид проёма для подписи в интерфейсе.
   *
   * @param element Проём.
   *
   * @returns Телепорт, дверь, ворота, лестница или прочее.
   */
  private portalKind(element: SceneElement): ScenePortalKind {
    const kind = element.props.kind;
    if (kind === 'teleport' || kind === 'door' || kind === 'gate' || kind === 'stairs') {
      return kind;
    }

    return 'other';
  }
}
