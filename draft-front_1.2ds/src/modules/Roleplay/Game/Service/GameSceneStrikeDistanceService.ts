import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneStrikeDistance } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistance';
import type { SceneStrikeDistanceInput } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceInput';
import type { SceneStrikeDistanceResolution } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';
import type { ScenePortalLink } from '@/modules/Roleplay/Scene/Dto/ScenePortalLink';
import type { SceneWorldPoint } from '@/modules/Roleplay/Scene/Dto/SceneWorldPoint';
import { SceneUnits, SceneWorldGeometryService } from '@/modules/Roleplay/Scene/init';

/**
 * Дистанция удара по загруженной сцене.
 *
 * Метрика — край-край: центры фигур в 3D (высота поверхности под ногами),
 * минус оба радиуса, округление до целых единиц сцены. Поля с общим корнем
 * дают прямой отрезок в мире корня; поля разных корней — сумму «до входа +
 * от выхода» через парный проём. Профиль оружия, `reach`, falloff и «Выпад»
 * считает диалог, не этот сервис.
 */
export class GameSceneStrikeDistanceService {
  private readonly surfaces = new GameSceneSurfaceService();
  private readonly units = new SceneUnits();
  private readonly world = new SceneWorldGeometryService();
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

    const initiatorPoint = this.worldPointOf(input, initiator, initiatorBoardId);
    if (initiatorPoint === null) return this.failure('no_surface');
    const targetPoint = this.worldPointOf(input, target, targetBoardId);
    if (targetPoint === null) return this.failure('no_surface');

    if (initiatorPoint.rootBoardId === targetPoint.rootBoardId) {
      return this.distance(input, this.distance3d(initiatorPoint, targetPoint), initiator, target, 'direct', null);
    }

    const link = this.closestLink(
      this.world.portalLinks(input.boards, input.enclosures, input.elements),
      initiatorPoint,
      targetPoint,
    );
    if (link === null) return this.failure('no_portal_path');

    return this.distance(
      input,
      this.distance3d(initiatorPoint, link.from) + this.distance3d(link.to, targetPoint),
      initiator,
      target,
      'portal',
      link.kind,
    );
  }

  /**
   * Точка фигуры в мире корня.
   *
   * @param input Данные сцены.
   * @param piece Фигура.
   * @param boardId Поле фигуры.
   *
   * @returns Точка или null, если отметку поверхности получить нельзя.
   */
  private worldPointOf(input: SceneStrikeDistanceInput, piece: GamePiece, boardId: number): SceneWorldPoint | null {
    const elements = input.elements.filter((element) => element.boardId === boardId);
    const elevation = this.surfaces.elevationAt(elements, [piece.x, piece.y], piece.surfaceLevel, input.resolution);
    if (elevation === null) {
      return null;
    }

    return this.world.worldPoint(input.boards, input.enclosures, boardId, [piece.x, piece.y], elevation);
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
    const units = Math.round(edge);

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
