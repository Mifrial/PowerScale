import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneStrikeDistance } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistance';
import type { SceneStrikeDistanceInput } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceInput';
import type { SceneStrikeDistanceResolution } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';
import { GameSceneStrikeMetricService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeMetricService';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';
import type { ScenePortalLink } from '@/modules/Roleplay/Scene/Dto/ScenePortalLink';
import type { SceneWorldPoint } from '@/modules/Roleplay/Scene/Dto/SceneWorldPoint';
import {
  SceneFloorSightService,
  type SceneFloorSightPoint,
  type SceneFloorSightScene,
  SceneUnits,
  SceneWorldGeometryService,
} from '@/modules/Roleplay/Scene/init';

/** Точка фигуры в мире корня и её локальная высота поверхности. */
interface ScenePiecePoint {
  point: SceneWorldPoint;
  surface: number;
}

/**
 * Дистанция удара по загруженной сцене.
 *
 * Метрика — край-край: центры фигур в 3D (высота поверхности под ногами),
 * минус оба радиуса, округление до целых единиц сцены. Край ближе контактной
 * зоны (четверть ипари) считается нулём: фигуры не могут пересечься, поэтому
 * ровно на окружность контакта целыми координатами не встать.
 * Поля с общим корнем дают прямой отрезок в мире корня; поля разных корней —
 * сумму «до входа + от выхода» через парный проём. Линию проверяет то же
 * дерево препятствий, что и обзор сцены: стена, плита и закрытая дверь удар
 * не пропускают. Профиль оружия, `reach`, falloff и «Выпад» считает диалог,
 * не этот сервис.
 */
export class GameSceneStrikeDistanceService {
  private readonly surfaces = new GameSceneSurfaceService();
  private readonly units = new SceneUnits();
  private readonly metric = new GameSceneStrikeMetricService();
  private readonly world = new SceneWorldGeometryService();
  private readonly sight = new SceneFloorSightService();
  private readonly sightCache = new Map<string, SceneFloorSightScene>();
  private readonly roster = gameScenePlayRosterService;

  resolve(input: SceneStrikeDistanceInput): SceneStrikeDistanceResolution {
    const initiator = this.findPiece(input.pieces, input.initiatorKey);
    if (initiator === null) return this.failure('piece_not_found');
    const target = this.findPiece(input.pieces, input.targetKey);
    if (target === null) return this.failure('piece_not_found');
    if (!initiator.isPlaced || initiator.boardId === null) return this.failure('piece_not_placed');
    if (!target.isPlaced || target.boardId === null) return this.failure('piece_not_placed');

    const initiatorBoardId = initiator.boardId;
    const targetBoardId = target.boardId;
    if (
      this.world.rootOf(input.boards, input.enclosures, initiatorBoardId) === null ||
      this.world.rootOf(input.boards, input.enclosures, targetBoardId) === null
    ) {
      return this.failure('no_root');
    }

    const initiatorPoint = this.pointOf(input, initiator, initiatorBoardId);
    if (initiatorPoint === null) return this.failure('no_surface');
    const targetPoint = this.pointOf(input, target, targetBoardId);
    if (targetPoint === null) return this.failure('no_surface');

    const initiatorSight = this.sightOf(initiator, initiatorBoardId, initiatorPoint.surface);
    const targetSight = this.sightOf(target, targetBoardId, targetPoint.surface);

    if (initiatorPoint.point.rootBoardId === targetPoint.point.rootBoardId) {
      if (!this.visible(input, initiatorPoint.point.rootBoardId, initiatorSight, targetSight)) {
        return this.failure('wall_blocked');
      }

      return this.distance(
        input,
        this.distance3d(initiatorPoint.point, targetPoint.point),
        initiator,
        target,
        'direct',
        null,
      );
    }

    const link = this.closestLink(
      this.world.portalLinks(input.boards, input.enclosures, input.elements),
      initiatorPoint.point,
      targetPoint.point,
    );
    if (link === null) return this.failure('no_portal_path');
    if (
      !this.portalVisible(
        input,
        link,
        initiatorPoint.point.rootBoardId,
        initiatorSight,
        targetPoint.point.rootBoardId,
        targetSight,
      )
    ) {
      return this.failure('wall_blocked');
    }

    return this.distance(
      input,
      this.distance3d(initiatorPoint.point, link.from) + this.distance3d(link.to, targetPoint.point),
      initiator,
      target,
      'portal',
      link.kind,
    );
  }

  /**
   * Линия через переход проверяется по сегментам в своих корнях.
   *
   * @param input Данные сцены.
   * @param link Парный проём.
   * @param initiatorRoot Корень атакующего.
   * @param initiatorSight Глаза атакующего.
   * @param targetRoot Корень цели.
   * @param targetSight Тело цели.
   *
   * @returns true — оба сегмента свободны.
   */
  private portalVisible(
    input: SceneStrikeDistanceInput,
    link: ScenePortalLink,
    initiatorRoot: number,
    initiatorSight: SceneFloorSightPoint,
    targetRoot: number,
    targetSight: SceneFloorSightPoint,
  ): boolean {
    const entry = this.portalSight(link.fromBoardId, link.fromPoint);
    const exit = this.portalSight(link.toBoardId, link.toPoint);

    return (
      this.visible(input, initiatorRoot, initiatorSight, entry) && this.visible(input, targetRoot, exit, targetSight)
    );
  }

  /**
   * Точка проёма как цель луча: на уровне пола, без роста тела.
   *
   * @param boardId Поле проёма.
   * @param point Локальная точка.
   *
   * @returns Точка для проверки линии.
   */
  private portalSight(boardId: number, point: SceneFloorSightPoint['point']): SceneFloorSightPoint {
    return { boardId, point, surface: 0, height: 1 };
  }

  /**
   * Свободна ли линия между точками в одном корне.
   *
   * @param input Данные сцены.
   * @param rootBoardId Корень.
   * @param from Глаза.
   * @param to Тело цели.
   *
   * @returns true — стена или плита не перекрыли луч.
   */
  private visible(
    input: SceneStrikeDistanceInput,
    rootBoardId: number,
    from: SceneFloorSightPoint,
    to: SceneFloorSightPoint,
  ): boolean {
    const scene = this.sightScene(input, rootBoardId);
    if (scene === null) return true;

    return this.sight.seesPoint(scene, from, to);
  }

  /**
   * Дерево препятствий одного корня.
   *
   * Сцена рендера строится по подмножеству полей корня: растр стен лежит в
   * координатах корня, и чужие корни в него попасть не должны. Кэш привязан
   * к версии геометрии; без версии (тесты) сцена собирается каждый раз.
   *
   * @param input Данные сцены.
   * @param rootBoardId Корень.
   *
   * @returns Дерево препятствий или null, если полей нет.
   */
  private sightScene(input: SceneStrikeDistanceInput, rootBoardId: number): SceneFloorSightScene | null {
    const boardIds = new Set<number>();
    const boards = input.boards.filter((board) => {
      const root = this.world.rootOf(input.boards, input.enclosures, board.id);
      if (root !== rootBoardId) return false;
      boardIds.add(board.id);

      return true;
    });
    if (boards.length === 0) return null;

    const key = input.geometryVersion === undefined ? null : `${input.geometryVersion}:${rootBoardId}`;
    if (key !== null) {
      const cached = this.sightCache.get(key);
      if (cached !== undefined) return cached;
    }

    const scene = this.sight.scene({
      activeBoardId: rootBoardId,
      resolution: input.resolution,
      boards: [...boards],
      elements: input.elements.filter((element) => boardIds.has(element.boardId)),
      enclosures: input.enclosures.filter(
        (enclosure) => boardIds.has(enclosure.parentBoardId) && boardIds.has(enclosure.childBoardId),
      ),
      selection: [],
      mode: 'play',
    });
    if (key !== null) {
      if (this.sightCache.size > 8) this.sightCache.clear();
      this.sightCache.set(key, scene);
    }

    return scene;
  }

  /** Точка наблюдения фигуры: поле, локальная точка, рост и высота под ногами. */
  private sightOf(piece: GamePiece, boardId: number, surface: number): SceneFloorSightPoint {
    return {
      boardId,
      point: [piece.x, piece.y],
      height: piece.height ?? undefined,
      surface,
    };
  }

  /**
   * Точка фигуры в мире корня и локальная высота поверхности.
   *
   * @param input Данные сцены.
   * @param piece Фигура.
   * @param boardId Поле фигуры.
   *
   * @returns Точка и высота или null, если отметить поверхность нельзя.
   */
  private pointOf(input: SceneStrikeDistanceInput, piece: GamePiece, boardId: number): ScenePiecePoint | null {
    const elements = input.elements.filter((element) => element.boardId === boardId);
    const surface = this.surfaces.elevationAt(elements, [piece.x, piece.y], piece.surfaceLevel, input.resolution);
    if (surface === null) {
      return null;
    }

    const point = this.world.worldPoint(input.boards, input.enclosures, boardId, [piece.x, piece.y], surface);
    if (point === null) {
      return null;
    }

    return { point, surface };
  }

  /**
   * Кратчайшая пара проёмов между корнями фигур.
   *
   * @param links Парные проёмы.
   * @param initiator Точка атакующего.
   * @param target Точка цели.
   *
   * @returns Проём или null, если связки между корнями нет.
   */
  private closestLink(
    links: readonly ScenePortalLink[],
    initiator: SceneWorldPoint,
    target: SceneWorldPoint,
  ): ScenePortalLink | null {
    let best: ScenePortalLink | null = null;
    let bestLength = Number.POSITIVE_INFINITY;
    for (const link of links) {
      let length: number | null = null;
      if (link.from.rootBoardId === initiator.rootBoardId && link.to.rootBoardId === target.rootBoardId) {
        length = this.distance3d(initiator, link.from) + this.distance3d(link.to, target);
      } else if (link.to.rootBoardId === initiator.rootBoardId && link.from.rootBoardId === target.rootBoardId) {
        length = this.distance3d(initiator, link.to) + this.distance3d(link.from, target);
      }

      if (length !== null && length < bestLength) {
        best = link;
        bestLength = length;
      }
    }

    return best;
  }

  /**
   * Сборка результата: радиусы вычитаются один раз, затем округление.
   *
   * @param input Данные сцены.
   * @param center Длина центров.
   * @param initiator Атакующий.
   * @param target Цель.
   * @param path Способ расчёта.
   * @param portalKind Вид проёма.
   *
   * @returns Результат расчёта.
   */
  private distance(
    input: SceneStrikeDistanceInput,
    center: number,
    initiator: GamePiece,
    target: GamePiece,
    path: SceneStrikeDistance['path'],
    portalKind: SceneStrikeDistance['portalKind'],
  ): SceneStrikeDistanceResolution {
    const edge = Math.max(0, center - initiator.radius - target.radius);
    const units = this.metric.getUnits(edge, input.resolution);

    return {
      distance: { units, ipari: this.units.toIpari(units, input.resolution), path, portalKind },
      reason: null,
    };
  }

  private distance3d(first: SceneWorldPoint, second: SceneWorldPoint): number {
    return Math.hypot(second.x - first.x, second.y - first.y, second.z - first.z);
  }

  private findPiece(pieces: readonly GamePiece[], key: CombatEntityKey): GamePiece | null {
    return pieces.find((piece) => this.roster.combatKeys([piece])[0] === key) ?? null;
  }

  private failure(reason: SceneStrikeDistanceReason): SceneStrikeDistanceResolution {
    return { distance: null, reason };
  }
}
