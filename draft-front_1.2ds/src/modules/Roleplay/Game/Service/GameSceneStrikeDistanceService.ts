import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneStrikeDistanceInput } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceInput';
import type { SceneStrikeDistanceResolution } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/**
 * Дистанция удара по загруженной сцене.
 *
 * Метрика — край-край: центры фигур в 3D (высота поверхности под ногами),
 * минус оба радиуса, округление до целых единиц сцены. Профиль оружия,
 * `reach`, falloff и «Выпад» считает диалог, не этот сервис.
 */
export class GameSceneStrikeDistanceService {
  private readonly surfaces = new GameSceneSurfaceService();
  private readonly units = new SceneUnits();
  private readonly roster = gameScenePlayRosterService;

  resolve(input: SceneStrikeDistanceInput): SceneStrikeDistanceResolution {
    const initiator = this.findPiece(input.pieces, input.initiatorKey);
    if (initiator === null) return this.failure('piece_not_found');
    const target = this.findPiece(input.pieces, input.targetKey);
    if (target === null) return this.failure('piece_not_found');
    if (!initiator.isPlaced || initiator.boardId === null) return this.failure('piece_not_placed');
    if (!target.isPlaced || target.boardId === null) return this.failure('piece_not_placed');
    // Разные поля — обязательный B3; до него честный отказ, а не «примерно ноль».
    if (initiator.boardId !== target.boardId) return this.failure('different_boards');

    const elements = input.elements.filter((element) => element.boardId === initiator.boardId);
    const initiatorZ = this.surfaces.elevationAt(
      elements,
      [initiator.x, initiator.y],
      initiator.surfaceLevel,
      input.resolution,
    );
    if (initiatorZ === null) return this.failure('no_surface');
    const targetZ = this.surfaces.elevationAt(elements, [target.x, target.y], target.surfaceLevel, input.resolution);
    if (targetZ === null) return this.failure('no_surface');

    const center = Math.hypot(target.x - initiator.x, target.y - initiator.y, targetZ - initiatorZ);
    const edge = Math.max(0, center - initiator.radius - target.radius);
    const units = Math.round(edge);

    return {
      distance: { units, ipari: this.units.toIpari(units, input.resolution) },
      reason: null,
    };
  }

  private findPiece(pieces: readonly GamePiece[], key: CombatEntityKey): GamePiece | null {
    return pieces.find((piece) => this.roster.combatKeys([piece])[0] === key) ?? null;
  }

  private failure(reason: SceneStrikeDistanceReason): SceneStrikeDistanceResolution {
    return { distance: null, reason };
  }
}
