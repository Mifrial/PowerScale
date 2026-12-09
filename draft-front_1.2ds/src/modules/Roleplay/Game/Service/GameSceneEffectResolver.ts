import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneEffectOrder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectOrder';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';
import type { GamePhpSceneVfxCue } from '@/modules/Roleplay/Game/Dto/GamePhpSceneVfxCue';
import { GAME_SCENE_EFFECT } from '@/modules/Roleplay/Game/Constant/Scene/GAME_SCENE_EFFECT';
import { GameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/GameScenePlayRosterService';
import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';
import { SCENE_FX_SHEETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

/**
 * Перевод эффектов правила в заказы сцены.
 *
 * Сервер присылает только форму: какой эффект, к какой точке и по какому
 * событию. Точки фигур клиент знает сам, поэтому позиции и адреса реакции
 * считаются здесь. Неизвестный эффект или фигура, которой нет на сцене, —
 * пропуск, а не ошибка: правило не должно падать из-за вида карты.
 */
export class GameSceneEffectResolver {
  constructor(private readonly roster = new GameScenePlayRosterService()) {}

  /**
   * Заказы для одного события правила.
   *
   * @param request Эффекты и участники события.
   * @param pieces Фигуры сцены, известные клиенту.
   *
   * @returns Заказы по порядку целей; пусто — играть нечего.
   */
  resolve(request: GameSceneEffectRequest, pieces: readonly GamePiece[]): GameSceneEffectOrder[] {
    const orders: GameSceneEffectOrder[] = [];
    for (const effect of request.cues) {
      if (effect.on !== request.trigger) {
        continue;
      }

      const sheetId = this.sheetId(effect.effectId);
      if (sheetId === null) {
        continue;
      }

      for (const key of this.keysOf(effect, request)) {
        const piece = this.pieceOf(key, pieces);
        if (piece === null) {
          continue;
        }

        orders.push({
          cue: {
            id: sheetId,
            x: piece.x,
            y: piece.y,
            boardId: piece.boardId ?? undefined,
            mode: GAME_SCENE_EFFECT.mode,
            scale: GAME_SCENE_EFFECT.scale * (effect.scale ?? 1),
            targetActorId: effect.anchor === 'caster' ? undefined : piece.id,
          },
          delaySeconds: Math.max(0, effect.delay ?? 0),
        });
      }
    }

    return orders;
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
        // Площадь пока играет по целям: центр площади клиенту не приходит.
        return request.targetKeys;
      default:
        return [];
    }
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

  /** Идентификатор запечённого листа; null — такого эффекта сцена не знает. */
  private sheetId(value: string): SceneEffectSheetId | null {
    return value in SCENE_FX_SHEETS ? (value as SceneEffectSheetId) : null;
  }
}
