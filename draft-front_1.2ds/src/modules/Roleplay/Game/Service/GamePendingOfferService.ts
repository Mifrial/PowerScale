import type { ClosedDialogsInput } from '@/modules/Roleplay/Game/Dto/CombatPanel/ClosedDialogsInput';
import type { ClosedDialogsResolution } from '@/modules/Roleplay/Game/Dto/CombatPanel/ClosedDialogsResolution';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/** Решения по ожидающим офертам проверок и закрытию уже разрешённых диалогов. */
export class GamePendingOfferService {
  isWaitingOnSpeaker(offer: CheckOffer, key: CombatEntityKey | null, asGm: boolean): boolean {
    if (offer.status !== 'pending') return false;
    if (asGm) return true;
    if (key === null) return false;

    return this.isAddressedTo(offer, key);
  }

  isActionable(
    offer: CheckOffer,
    dismissedOfferIds: ReadonlySet<number>,
    key: CombatEntityKey | null,
    asGm: boolean,
  ): boolean {
    if (dismissedOfferIds.has(offer.id)) return false;

    return this.isWaitingOnSpeaker(offer, key, asGm);
  }

  isWaitingOnYou(offer: CheckOffer, key: CombatEntityKey | null): boolean {
    if (offer.status !== 'pending' || key === null) return false;

    return this.isAddressedTo(offer, key);
  }

  isHitOffer(offer: CheckOffer, hitCheckCode: string): boolean {
    return hitCheckCode !== '' && offer.checkCode === hitCheckCode;
  }

  /** Hit-оферта от прикрывающего/противника имеет приоритет перед первой ожидающей. */
  selectResume(
    offers: CheckOffer[],
    dismissedOfferIds: ReadonlySet<number>,
    key: CombatEntityKey | null,
    asGm: boolean,
    hitCheckCode: string,
    hasRules: boolean,
  ): CheckOffer | null {
    if (!hasRules) return null;

    const actionable = offers.filter((offer) => this.isActionable(offer, dismissedOfferIds, key, asGm));
    const hit = actionable.find(
      (offer) =>
        this.isHitOffer(offer, hitCheckCode) && (offer.waitingOn === 'covering' || offer.waitingOn === 'opponent'),
    );

    return hit ?? actionable[0] ?? null;
  }

  resolveClosedDialogs(input: ClosedDialogsInput): ClosedDialogsResolution {
    const ids = new Set(input.pendingOffers.map((offer) => offer.id));
    const checkResolved = input.checkOpen && input.boundCheckOfferId !== null && !ids.has(input.boundCheckOfferId);
    const hitResolved = input.hitOpen && input.hitResumeOffer !== null && !ids.has(input.hitResumeOffer.id);

    return {
      checkOpen: checkResolved ? false : input.checkOpen,
      boundCheckOfferId: checkResolved ? null : input.boundCheckOfferId,
      resumeOffer: checkResolved ? null : input.resumeOffer,
      hitOpen: hitResolved ? false : input.hitOpen,
      hitResumeOffer: hitResolved ? null : input.hitResumeOffer,
      hitAttack: hitResolved ? null : input.hitAttack,
      hitAttackerKey: hitResolved ? null : input.hitAttackerKey,
    };
  }

  private isAddressedTo(offer: CheckOffer, key: CombatEntityKey): boolean {
    return (
      (offer.waitingOn === 'covering' && Boolean(offer.waitingOnCoverers?.includes(key))) ||
      (offer.waitingOn === 'opponent' && (offer.opponent === key || Boolean(offer.waitingOnTargets?.includes(key)))) ||
      (offer.waitingOn === 'initiator' && offer.initiator === key)
    );
  }
}
