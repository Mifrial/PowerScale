import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneEffectOrder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectOrder';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import type { GamePhpSceneVfxCue } from '@/modules/Roleplay/Game/Dto/GamePhpSceneVfxCue';
import { GAME_SCENE_EFFECT } from '@/modules/Roleplay/Game/Constant/Scene/GAME_SCENE_EFFECT';
import { GameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/GameScenePlayRosterService';
import type { SceneEffectId } from '@/modules/Roleplay/Scene/Enum/SceneEffectId';
import {
  SCENE_FX_ACTOR_SHEETS,
  SCENE_FX_AURAS,
  SCENE_FX_CONE_SHEETS,
  SCENE_FX_LINK_SHEETS,
  SCENE_FX_SHEETS,
  SCENE_FX_WAVES,
} from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/**
 * Перевод эффектов правила в заказы сцены.
 *
 * Сервер присылает только форму: какой эффект, к какой точке и по какому
 * событию. Точки фигур клиент знает сам, поэтому позиции и адреса реакции
 * считаются здесь. Неизвестный эффект или фигура, которой нет на сцене, —
 * пропуск, а не ошибка: правило не должно падать из-за вида карты.
 */
export class GameSceneEffectResolver {
  private readonly units = new SceneUnits();

  constructor(private readonly roster = new GameScenePlayRosterService()) {}

  /**
   * Заказы для одного события правила.
   *
   * @param request Эффекты и участники события.
   * @param pieces Фигуры сцены, известные клиенту.
   * @param resolution Разрешение поля для перевода ипари в единицы сцены.
   *
   * @returns Заказы по порядку целей; пусто — играть нечего.
   */
  resolve(request: GameSceneEffectRequest, pieces: readonly GamePiece[], resolution = 64): GameSceneEffectOrder[] {
    const orders: GameSceneEffectOrder[] = [];
    const from = request.fromKey === undefined ? null : this.pieceOf(request.fromKey, pieces);
    for (const effect of request.cues) {
      if (effect.on !== request.trigger) {
        continue;
      }

      const sheetId = this.effectId(effect.effectId);
      if (sheetId === null) {
        continue;
      }

      if (effect.anchor === 'area' && SCENE_FX_CONE_SHEETS.has(sheetId)) {
        const order = this.coneOrder(effect, sheetId, request, pieces, resolution);
        if (order !== null) {
          orders.push(order);
        }
        continue;
      }

      const isLink = SCENE_FX_LINK_SHEETS.has(sheetId);
      const isWave = SCENE_FX_WAVES.has(sheetId);
      const isCone = SCENE_FX_CONE_SHEETS.has(sheetId);
      for (const key of this.keysOf(effect, request)) {
        const piece = this.pieceOf(key, pieces);
        if (piece === null) {
          continue;
        }

        const linkFrom = this.linkFrom(effect, isLink, piece, from);
        const isActor = SCENE_FX_ACTOR_SHEETS.has(sheetId);
        orders.push({
          cue: {
            id: sheetId,
            x: piece.x,
            y: piece.y,
            boardId: piece.boardId ?? undefined,
            mode: GAME_SCENE_EFFECT.mode,
            // Связка сама подгоняет длину под расстояние; волна — под радиус
            // взрыва; лист-фигура — под рост цели; конус — под длину области.
            // Общий множитель под размер фигуры им не нужен.
            scale:
              isLink || isWave || isActor || isCone
                ? (effect.scale ?? 1)
                : GAME_SCENE_EFFECT.scale * (effect.scale ?? 1),
            targetActorId: effect.anchor === 'caster' ? undefined : piece.id,
            ...(linkFrom === null ? {} : { fromX: linkFrom.x, fromY: linkFrom.y }),
            ...(request.radius === undefined ? {} : { radius: request.radius }),
          },
          delaySeconds: Math.max(0, effect.delay ?? 0),
        });
      }
    }

    return orders;
  }

  /**
   * Конусный эффект площади: один заказ у вершины конуса.
   *
   * Направление берётся из заказа или взгляда кастера, длина переводится из
   * ипари в единицы поля. Цели конуса не множат эффект: пламя одно на каст.
   *
   * @param effect Эффект правила.
   * @param sheetId Лист конуса.
   * @param request Событие с геометрией площади.
   * @param pieces Фигуры сцены.
   * @param resolution Разрешение поля.
   *
   * @returns Заказ или null, если фигуры или геометрии нет.
   */
  private coneOrder(
    effect: GamePhpSceneVfxCue,
    sheetId: SceneEffectId,
    request: GameSceneEffectRequest,
    pieces: readonly GamePiece[],
    resolution: number,
  ): GameSceneEffectOrder | null {
    const piece = this.pieceOf(request.casterKey, pieces);
    const area = request.area;
    if (piece === null || area === undefined) {
      return null;
    }
    const length = this.units.fromIpari(area.size, resolution);
    if (length <= 0) {
      return null;
    }

    return {
      cue: {
        id: sheetId,
        x: piece.x,
        y: piece.y,
        boardId: piece.boardId ?? undefined,
        mode: GAME_SCENE_EFFECT.mode,
        scale: effect.scale ?? 1,
        direction: area.direction ?? piece.facing,
        length,
      },
      delaySeconds: Math.max(0, effect.delay ?? 0),
    };
  }

  /** Ключи, к которым привязан эффект. */
  private keysOf(effect: GamePhpSceneVfxCue, request: GameSceneEffectRequest): CombatEntityKey[] {
    switch (effect.anchor) {
      case 'caster':
        return [request.casterKey];
      case 'target':
        return request.targetKeys.slice(0, 1);
      case 'targets':
      case 'area':
        // Не-конусная площадь пока играет по целям: её центр клиенту не приходит.
        return request.targetKeys;
      default:
        return [];
    }
  }

  /**
   * Откуда рисуется связка: предыдущая цель в том же поле.
   *
   * @param effect Эффект правила.
   * @param isLink Лист умеет соединять две точки.
   * @param piece Текущая цель.
   * @param from Предыдущая цель или null.
   *
   * @returns Фигура-источник или null, если связку рисовать не от чего.
   */
  private linkFrom(
    effect: GamePhpSceneVfxCue,
    isLink: boolean,
    piece: GamePiece,
    from: GamePiece | null,
  ): GamePiece | null {
    if (!isLink || effect.anchor !== 'target' || from === null) {
      return null;
    }
    if (piece.boardId === null || from.boardId === null || piece.boardId !== from.boardId) {
      return null;
    }
    if (piece.x === from.x && piece.y === from.y) {
      return null;
    }

    return from;
  }

  /** Фигура, которой принадлежит участник боя; null — на сцене её нет. */
  private pieceOf(key: CombatEntityKey, pieces: readonly GamePiece[]): GamePiece | null {
    const [kind, rawId] = key.split(':');
    const id = Number(rawId);
    if (kind !== 'character' && kind !== 'npc') {
      return null;
    }

    return (
      pieces.find((piece) => {
        if (!piece.isPlaced || piece.boardId === null) {
          return false;
        }

        // Персонаж адресуется Character id, НПС — id состава: правило одно, в ростере.
        const entry = this.roster.entryOfPiece(piece);

        return entry !== null && entry.kind === kind && entry.id === id;
      }) ?? null
    );
  }

  /** Идентификатор эффекта сцены; null — такого эффекта сцена не знает. */
  private effectId(value: string): SceneEffectId | null {
    // Ауры состояния не играются разовым заказом: их ведёт лист фигуры.
    if (value in SCENE_FX_SHEETS && !SCENE_FX_AURAS.has(value as SceneEffectId)) {
      return value as SceneEffectId;
    }

    return SCENE_FX_WAVES.has(value as SceneEffectId) ? (value as SceneEffectId) : null;
  }
}
