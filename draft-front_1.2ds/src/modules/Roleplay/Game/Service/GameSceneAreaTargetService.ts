import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneSpellAreaInput } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaInput';
import type { SceneSpellAreaResolution } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaResolution';
import { GameSceneStrikeDistanceService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeDistanceService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';
import { SceneConeService } from '@/modules/Roleplay/Game/Service/SceneConeService';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/**
 * Цели конуса площадного заклинания по загруженной сцене.
 *
 * Набор повторяет сервер: участники боя, размещённые, не скрытые, на поле
 * кастера, внутри конуса и с чистой линией. Линия проверяется тем же
 * сервисом, что и дистанция удара.
 */
export class GameSceneAreaTargetService {
  private readonly cone = new SceneConeService();
  private readonly units = new SceneUnits();
  private readonly roster = gameScenePlayRosterService;

  constructor(private readonly strike = new GameSceneStrikeDistanceService()) {}

  /**
   * Собирает ожидаемые цели конуса.
   *
   * @param input Данные сцены и кастера.
   *
   * @returns Ключи целей или причина отказа.
   */
  resolve(input: SceneSpellAreaInput): SceneSpellAreaResolution {
    const caster = this.findPiece(input.pieces, input.casterKey);
    if (caster === null || !caster.isPlaced || caster.boardId === null) {
      return { keys: [], reason: 'piece_not_placed' };
    }

    const casterCheck = this.strike.resolve({
      ...this.scene(input),
      initiatorKey: input.casterKey,
      targetKey: input.casterKey,
    });
    if (casterCheck.distance === null) {
      return { keys: [], reason: casterCheck.reason ?? 'no_surface' };
    }

    const length = this.units.fromIpari(input.size, input.resolution);
    const keys = new Set<CombatEntityKey>();
    for (const piece of input.pieces) {
      const key = this.roster.combatKeys([piece])[0];
      if (key === undefined || key === input.casterKey || piece.isHidden) continue;
      if (!piece.isPlaced || piece.boardId === null || piece.boardId !== caster.boardId) continue;
      if (!this.cone.isInside(caster.x, caster.y, caster.facing, piece.x, piece.y, length)) continue;

      const line = this.strike.resolve({
        ...this.scene(input),
        initiatorKey: input.casterKey,
        targetKey: key,
      });
      if (line.distance === null) continue;
      keys.add(key);
    }

    return { keys: [...keys].sort(), reason: null };
  }

  /** Поля сцены без пары участников: для сервиса дистанции. */
  private scene(input: SceneSpellAreaInput) {
    return {
      pieces: input.pieces,
      boards: input.boards,
      elements: input.elements,
      enclosures: input.enclosures,
      resolution: input.resolution,
      geometryVersion: input.geometryVersion,
    };
  }

  /** Фигура по ключу боя. */
  private findPiece(pieces: readonly GamePiece[], key: CombatEntityKey): GamePiece | null {
    return pieces.find((piece) => this.roster.combatKeys([piece])[0] === key) ?? null;
  }
}
