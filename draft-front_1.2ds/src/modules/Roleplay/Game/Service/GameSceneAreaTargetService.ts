import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneSpellAreaInput } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaInput';
import type { SceneSpellAreaResolution } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaResolution';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';
import { GAME_SPELL_CONE } from '@/modules/Roleplay/Game/Constant/Spell/GAME_SPELL_CONE';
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
    const preview = this.resolvePreview(input);

    return { keys: preview.keys, reason: preview.reason };
  }

  /**
   * Строит предпросмотр конуса и его цели по направлению оси.
   *
   * @param input Данные сцены и кастера.
   *
   * @returns Геометрия конуса, ключи и id фигур целей.
   */
  resolvePreview(input: SceneSpellAreaInput): SceneSpellAreaPreview {
    const empty = this.empty(null);
    const caster = this.findPiece(input.pieces, input.casterKey);
    if (caster === null || !caster.isPlaced || caster.boardId === null) {
      return { ...empty, reason: 'piece_not_placed' };
    }

    const casterCheck = this.strike.resolve({
      ...this.scene(input),
      initiatorKey: input.casterKey,
      targetKey: input.casterKey,
    });
    if (casterCheck.distance === null) {
      return { ...empty, reason: casterCheck.reason ?? 'no_surface' };
    }

    const facing = this.cone.normalizeDirection(caster.facing);
    const direction = this.cone.clampDirection(facing, input.direction ?? facing);
    const length = this.units.fromIpari(input.size, input.resolution);
    const apex: [number, number] = [caster.x, caster.y];
    const keys = new Set<CombatEntityKey>();
    const targetPieceIds: number[] = [];
    for (const piece of input.pieces) {
      const key = this.roster.combatKeys([piece])[0];
      if (key === undefined || key === input.casterKey || piece.isHidden) continue;
      if (!piece.isPlaced || piece.boardId === null || piece.boardId !== caster.boardId) continue;
      if (!this.cone.isInside(caster.x, caster.y, direction, piece.x, piece.y, length)) continue;

      const line = this.strike.resolve({
        ...this.scene(input),
        initiatorKey: input.casterKey,
        targetKey: key,
      });
      if (line.distance === null) continue;
      keys.add(key);
      targetPieceIds.push(piece.id);
    }

    return {
      keys: [...keys].sort(),
      reason: null,
      direction,
      facing,
      halfAngle: GAME_SPELL_CONE.halfAngle,
      maxDeflection: GAME_SPELL_CONE.maxDeflection,
      lengthUnits: length,
      boardId: caster.boardId,
      casterPieceId: caster.id,
      apex,
      points: this.cone.outline(apex, direction, length),
      guide: this.cone.guide(apex, facing, length),
      targetPieceIds,
    };
  }

  /**
   * Пустой предпросмотр с причиной отказа.
   *
   * @param reason Причина отказа пли null.
   *
   * @returns Предпросмотр без геометрии и целей.
   */
  empty(reason: SceneStrikeDistanceReason | null): SceneSpellAreaPreview {
    return {
      keys: [],
      reason,
      direction: 0,
      facing: 0,
      halfAngle: GAME_SPELL_CONE.halfAngle,
      maxDeflection: GAME_SPELL_CONE.maxDeflection,
      lengthUnits: 0,
      boardId: null,
      casterPieceId: null,
      apex: null,
      points: [],
      guide: [],
      targetPieceIds: [],
    };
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
