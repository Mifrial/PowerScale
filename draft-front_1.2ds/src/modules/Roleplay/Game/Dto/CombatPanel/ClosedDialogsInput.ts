import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/** Состояние диалогов проверок до закрытия уже разрешённых оферт. */
export interface ClosedDialogsInput {
  pendingOffers: CheckOffer[];
  checkOpen: boolean;
  boundCheckOfferId: number | null;
  resumeOffer: CheckOffer | null;
  hitOpen: boolean;
  hitResumeOffer: CheckOffer | null;
  hitAttack: AttackOverview | null;
  hitAttackerKey: CombatEntityKey | null;
}
