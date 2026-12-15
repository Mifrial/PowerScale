import type { InjuryOutcome } from '@/modules/Roleplay/Game/Dto/InjuryOutcome';
import type { InjuryDeathPayload } from '@/modules/Roleplay/Game/Dto/InjuryDeathPayload';

/** Подробности проверки на увечье для кнопки [i] в чате. */
export interface InjuryDetailsPayload {
  injury: InjuryOutcome;
  damageTypeName?: string | null;
  death?: InjuryDeathPayload;
}
