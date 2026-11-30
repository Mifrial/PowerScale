import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/** Решение, какие диалоги проверок закрыть после обновления оферт. */
export interface ClosedDialogsResolution {
  checkOpen: boolean;
  boundCheckOfferId: number | null;
  resumeOffer: CheckOffer | null;
  hitOpen: boolean;
  hitResumeOffer: CheckOffer | null;
  hitAttack: AttackOverview | null;
  hitAttackerKey: CombatEntityKey | null;
}
