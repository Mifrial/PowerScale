import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { ApplyEndOfTurnDotsArgs } from '@/modules/Roleplay/Game/Dto/ApplyEndOfTurnDotsArgs';
import { endOfTurnDotsService } from '@/modules/Roleplay/Game/Service/Instance/endOfTurnDotsService';

/**
 * Конец хода участника: тики состояний и периодический урон.
 *
 * Отдельной ветки «кровь → истощение → увечье» больше нет: всё это тики спек
 * состояния, поэтому сервис только запускает общий конвейер.
 */
export class BloodLossService {
  async applyTurnWoundBleed(args: ApplyEndOfTurnDotsArgs): Promise<GameCombatOverlay | null> {
    return endOfTurnDotsService.applyEndOfTurnTicks(args);
  }
}
