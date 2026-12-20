import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardTableRelation } from '@/modules/Cards/CardTable/Enum/CardTableRelation';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { ZoneKind } from '@/modules/Cards/Card/Enum/ZoneKind';
import type { TableStatus } from '@/modules/Cards/CardTable/Enum/TableStatus';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';

interface SeatZonesGroup {
  seat: CardTableSeat;
  zones: CardTableZone[];
}

/** Проекционные права, группировки и подписи стола без мутаций DTO. */
export class CardTableViewService {
  getTypeLabel(record: RuleSetRecord | null, table: { ruleset: string; mode: string }): string {
    const title = record?.manifest.title ?? table.ruleset;
    const mode = record?.manifest.modes.find((entry) => entry.code === table.mode);

    return `${title} · ${mode?.title ?? table.mode}`;
  }

  getStatusLabel(status: TableStatus): string {
    return CARD_TABLE_LIMITS.statusLabels[status];
  }

  getRelationLabel(relation: CardTableRelation): string {
    return CARD_TABLE_LIMITS.relationLabels[relation];
  }

  getAccess(detail: CardTableDetail, userId: number | null | undefined): CardTableRelation {
    if (userId != null) {
      if (detail.table.hostId === userId) return 'host';
      if (detail.seats.some((seat) => seat.userId === userId)) return 'seat';
    }

    return detail.access;
  }

  getMySeat(detail: CardTableDetail, userId: number | null | undefined): CardTableSeat | null {
    if (detail.table.hotSeat && detail.mySeatId !== null) {
      const activeSeat = detail.seats.find((seat) => seat.id === detail.mySeatId);
      if (activeSeat) return activeSeat;
    }
    if (userId != null) return detail.seats.find((seat) => seat.userId === userId) ?? null;
    if (detail.mySeatId !== null) {
      return detail.seats.find((seat) => seat.id === detail.mySeatId) ?? null;
    }

    return null;
  }

  getMySeatId(detail: CardTableDetail, userId: number | null | undefined): number | null {
    if (detail.table.hotSeat && detail.mySeatId !== null) return detail.mySeatId;

    return this.getMySeat(detail, userId)?.id ?? detail.mySeatId;
  }

  canManage(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return detail.access === 'host' && detail.table.status === 'preparing' && userId === detail.table.hostId;
  }

  canEditOwnSeat(detail: CardTableDetail, userId: number | null | undefined): boolean {
    const seat = this.getMySeat(detail, userId);

    return detail.access === 'seat' && detail.table.status === 'preparing' && seat?.userId === userId;
  }

  canEditSeat(detail: CardTableDetail, seatId: number, userId: number | null | undefined): boolean {
    if (detail.table.status !== 'preparing') return false;
    const seat = detail.seats.find((entry) => entry.id === seatId);
    if (!seat) return false;
    if (detail.table.hotSeat) {
      return detail.access === 'host' && userId != null && userId === detail.table.hostId;
    }

    return userId != null && seat.userId === userId;
  }

  isHostActor(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return detail.access === 'host' && userId != null && detail.table.hostId === userId;
  }

  canFinish(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return this.isHostActor(detail, userId) && detail.table.status === 'running';
  }

  isOpenAccess(detail: CardTableDetail): boolean {
    return detail.access === 'open' && detail.table.status === 'preparing';
  }

  canJoinSeat(detail: CardTableDetail, seat: CardTableSeat, userId: number | null | undefined): boolean {
    if (detail.table.hotSeat) return false;
    if (detail.table.status !== 'preparing') return false;
    if (userId == null) return false;
    if (detail.access === 'reserved') return seat.userId === null && seat.reservedUserId === userId;
    if (detail.access === 'open') return seat.userId === null && seat.reservedUserId === null;

    return false;
  }

  getSeatZones(detail: CardTableDetail): SeatZonesGroup[] {
    return detail.seats.map((seat) => ({
      seat,
      zones: detail.zones.filter((zone) => zone.seatId === seat.id),
    }));
  }

  getTableZones(detail: CardTableDetail): CardTableZone[] {
    return detail.zones.filter((zone) => zone.seatId === null);
  }

  getZoneByCode(detail: CardTableDetail, seatId: number | null, code: string): CardTableZone | null {
    return detail.zones.find((zone) => zone.seatId === seatId && zone.code === code) ?? null;
  }

  canUseZone(detail: CardTableDetail, zone: CardTableZone, userId: number | null | undefined): boolean {
    const seatId = this.getMySeatId(detail, userId);
    if (detail.access !== 'seat' && detail.access !== 'host') return false;
    if (seatId === null) return false;
    if (zone.seatId === null) return !zone.ownerOnly;

    return zone.seatId === seatId;
  }

  canActOnCard(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running') return false;
    if (zone.hidden || card.hidden) return false;
    if (!this.canUseZone(detail, zone, userId)) return false;
    if (card.faceUp) return true;
    const seatId = this.getMySeatId(detail, userId);

    return seatId !== null && card.controllerSeatId === seatId;
  }

  canShuffle(detail: CardTableDetail, zone: CardTableZone, userId: number | null | undefined): boolean {
    return (
      detail.table.status === 'running' && zone.kind === 'deck' && !zone.hidden && this.canUseZone(detail, zone, userId)
    );
  }

  canDraw(
    detail: CardTableDetail,
    deckZone: CardTableZone,
    handZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    const seatId = this.getMySeatId(detail, userId);

    return (
      detail.table.status === 'running' &&
      seatId !== null &&
      deckZone.kind === 'deck' &&
      deckZone.seatId === seatId &&
      handZone.kind === 'hand' &&
      handZone.seatId === seatId &&
      deckZone.count > 0
    );
  }

  canTransfer(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    const seatId = this.getMySeatId(detail, userId);

    return (
      detail.table.status === 'running' &&
      seatId !== null &&
      zone.kind === 'hand' &&
      zone.seatId === seatId &&
      card.zoneId === zone.id
    );
  }

  canDealShared(
    detail: CardTableDetail,
    deckZone: CardTableZone,
    targetHand: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    const seatId = this.getMySeatId(detail, userId);
    const targetSeat = detail.seats.find((seat) => seat.id === targetHand.seatId);

    return (
      detail.table.status === 'running' &&
      seatId !== null &&
      deckZone.scope === 'table' &&
      deckZone.kind === 'deck' &&
      deckZone.count > 0 &&
      targetHand.kind === 'hand' &&
      targetHand.seatId !== null &&
      targetHand.seatId !== seatId &&
      targetSeat?.userId != null
    );
  }

  canRotate(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    return this.canActOnCard(detail, card, zone, userId);
  }

  canFlip(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running') return false;
    if (zone.scope === 'table' && zone.kind === 'deck') return false;

    return this.canActOnCard(detail, card, zone, userId);
  }

  canMove(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    return this.canActOnCard(detail, card, zone, userId);
  }

  isCurrentTurn(detail: CardTableDetail, userId: number | null | undefined): boolean {
    const seatId = this.getMySeatId(detail, userId);

    return detail.table.status === 'running' && seatId !== null && detail.table.turnSeatId === seatId;
  }

  canSetTurn(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return this.isCurrentTurn(detail, userId);
  }

  getTurnTargets(detail: CardTableDetail, userId: number | null | undefined): CardTableSeat[] {
    const seatId = this.getMySeatId(detail, userId);

    return detail.seats.filter((seat) => seat.userId !== null && seat.id !== seatId);
  }

  canUseSeatedTools(detail: CardTableDetail, userId: number | null | undefined): boolean {
    if (detail.table.status !== 'running') return false;
    if (detail.access !== 'host' && detail.access !== 'seat') return false;

    return this.getMySeatId(detail, userId) !== null;
  }

  canEditCounter(
    detail: CardTableDetail,
    targetType: CounterTargetType,
    targetId: number | null,
    userId: number | null | undefined,
  ): boolean {
    if (!this.canUseSeatedTools(detail, userId)) return false;
    if (targetType === 'table') return true;
    if (targetId === null) return false;
    const mySeatId = this.getMySeatId(detail, userId);
    if (targetType === 'seat') return mySeatId !== null && targetId === mySeatId;
    if (targetType === 'zone') {
      const zone = detail.zones.find((entry) => entry.id === targetId);
      if (!zone || zone.hidden) return false;

      return this.canUseZone(detail, zone, userId);
    }

    for (const zone of detail.zones) {
      if (zone.hidden) continue;
      const card = zone.cards.find((entry) => entry.id === targetId);
      if (card) return this.canActOnCard(detail, card, zone, userId);
    }

    return false;
  }

  canSetOverride(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    return this.canActOnCard(detail, card, zone, userId);
  }

  canRemoveOverride(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    return this.canActOnCard(detail, card, zone, userId);
  }

  canLink(
    detail: CardTableDetail,
    parentCard: CardInstanceView,
    parentZone: CardTableZone,
    childCard: CardInstanceView,
    childZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running' || parentCard.id === childCard.id) return false;

    return (
      this.canActOnCard(detail, parentCard, parentZone, userId) &&
      this.canActOnCard(detail, childCard, childZone, userId)
    );
  }

  canUnlink(detail: CardTableDetail, link: CardLinkView, userId: number | null | undefined): boolean {
    if (detail.table.status !== 'running') return false;
    const parent = this.findCardWithZone(detail, link.parentInstanceId);
    const child = this.findCardWithZone(detail, link.childInstanceId);
    if (!parent || !child) return false;

    return (
      this.canActOnCard(detail, parent.card, parent.zone, userId) &&
      this.canActOnCard(detail, child.card, child.zone, userId)
    );
  }

  getVisibleLinksForCard(detail: CardTableDetail, cardId: number): CardLinkView[] {
    return detail.links.filter((link) => link.parentInstanceId === cardId || link.childInstanceId === cardId);
  }

  getLinkTargets(
    detail: CardTableDetail,
    cardId: number,
    kind: 'attach' | 'embed',
    userId: number | null | undefined,
  ): CardInstanceView[] {
    if (detail.table.status !== 'running') return [];
    const result: CardInstanceView[] = [];
    detail.zones.forEach((zone) => {
      if (zone.hidden) return;
      zone.cards.forEach((card) => {
        if (card.id === cardId || card.hidden) return;
        if (!this.canActOnCard(detail, card, zone, userId)) return;
        const duplicate = detail.links.some(
          (link) => link.parentInstanceId === cardId && link.childInstanceId === card.id && link.kind === kind,
        );
        if (duplicate) return;
        if (this.wouldCreateCycle(detail.links, cardId, card.id)) return;
        result.push(card);
      });
    });

    return result;
  }

  getStackZones(detail: CardTableDetail): CardTableZone[] {
    return detail.zones.filter((zone) => !zone.hidden && zone.kind === 'stack');
  }

  getStackTop(zone: CardTableZone): CardInstanceView | null {
    if (zone.cards.length === 0) return null;

    return zone.cards[zone.cards.length - 1] ?? null;
  }

  canPushToStack(
    detail: CardTableDetail,
    card: CardInstanceView,
    sourceZone: CardTableZone,
    stackZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running') return false;
    if (stackZone.kind !== 'stack' || stackZone.hidden) return false;
    if (sourceZone.id === stackZone.id) return false;
    if (!this.canUseZone(detail, stackZone, userId)) return false;
    if (!this.canActOnCard(detail, card, sourceZone, userId)) return false;
    if (sourceZone.kind === 'stack') {
      const top = this.getStackTop(sourceZone);

      return top !== null && top.id === card.id;
    }

    return true;
  }

  canPopFromStack(
    detail: CardTableDetail,
    stackZone: CardTableZone,
    targetZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running') return false;
    if (stackZone.kind !== 'stack' || stackZone.hidden) return false;
    if (targetZone.id === stackZone.id || targetZone.hidden) return false;
    if (!this.canUseZone(detail, targetZone, userId)) return false;
    const top = this.getStackTop(stackZone);
    if (!top) return false;

    return this.canActOnCard(detail, top, stackZone, userId);
  }

  canStackToGraveyard(
    detail: CardTableDetail,
    stackZone: CardTableZone,
    graveyardZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running') return false;
    if (!this.isHostOrCurrentTurn(detail, userId)) return false;
    if (stackZone.kind !== 'stack' || stackZone.hidden) return false;
    if (!this.canUseZone(detail, stackZone, userId)) return false;
    if (graveyardZone.kind !== 'graveyard' || graveyardZone.hidden) return false;
    if (!this.canUseZone(detail, graveyardZone, userId)) return false;

    return stackZone.cards.every((card) => this.canActOnCard(detail, card, stackZone, userId));
  }

  canSetRound(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return detail.table.status === 'running' && this.isHostOrCurrentTurn(detail, userId);
  }

  canSetPhase(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return detail.table.status === 'running' && this.isHostOrCurrentTurn(detail, userId);
  }

  canUntapMine(detail: CardTableDetail, userId: number | null | undefined): boolean {
    return this.canUseSeatedTools(detail, userId);
  }

  canResetHand(
    detail: CardTableDetail,
    handZone: CardTableZone,
    graveyardZone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    const seatId = this.getMySeatId(detail, userId);
    if (detail.table.status !== 'running' || seatId === null) return false;

    return (
      handZone.seatId === seatId &&
      handZone.kind === 'hand' &&
      !handZone.hidden &&
      graveyardZone.seatId === seatId &&
      graveyardZone.kind === 'graveyard' &&
      !graveyardZone.hidden
    );
  }

  canDeleteToken(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    return card.isToken && this.canActOnCard(detail, card, zone, userId);
  }

  canConvertToken(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    return card.isToken && card.definitionId !== null && this.canActOnCard(detail, card, zone, userId);
  }

  getOwnZonesByKind(detail: CardTableDetail, userId: number | null | undefined, kind: ZoneKind): CardTableZone[] {
    const seatId = this.getMySeatId(detail, userId);
    if (seatId === null) return [];

    return detail.zones.filter((zone) => zone.seatId === seatId && zone.kind === kind && !zone.hidden);
  }

  isHostOrCurrentTurn(detail: CardTableDetail, userId: number | null | undefined): boolean {
    if (userId === null || userId === undefined) return false;
    if (detail.table.hostId === userId) return this.getMySeatId(detail, userId) !== null;

    return this.isCurrentTurn(detail, userId);
  }

  canShowHand(detail: CardTableDetail, userId: number | null | undefined): boolean {
    if (!this.canUseSeatedTools(detail, userId)) return false;

    return this.getOwnZonesByKind(detail, userId, 'hand').some((zone) => zone.cards.length > 0);
  }

  getShowTargets(detail: CardTableDetail, userId: number | null | undefined): CardTableSeat[] {
    const mySeatId = this.getMySeatId(detail, userId);

    return detail.seats
      .filter((seat) => seat.id !== mySeatId)
      .filter((seat) => detail.table.hotSeat || seat.userId !== null);
  }

  getClaimableOffers(detail: CardTableDetail, userId: number | null | undefined) {
    const mySeatId = this.getMySeatId(detail, userId);
    if (mySeatId === null || detail.table.status !== 'running') return [];

    return (detail.offers ?? []).filter(
      (offer) => !offer.mine && (offer.targetSeatId === null || offer.targetSeatId === mySeatId),
    );
  }

  getOwnedOffers(detail: CardTableDetail, userId: number | null | undefined) {
    const mySeatId = this.getMySeatId(detail, userId);

    return mySeatId === null ? [] : (detail.offers ?? []).filter((offer) => offer.fromSeatId === mySeatId);
  }

  getPendingClaims(detail: CardTableDetail, userId: number | null | undefined) {
    return this.getOwnedOffers(detail, userId).filter((offer) => offer.claim !== null);
  }

  canClaimOffer(
    detail: CardTableDetail,
    offer: { mine: boolean; targetSeatId: number | null; claim: { seatId: number } | null },
    userId: number | null | undefined,
  ): boolean {
    const mySeatId = this.getMySeatId(detail, userId);
    if (mySeatId === null || detail.table.status !== 'running' || offer.mine) return false;
    if (offer.targetSeatId !== null && offer.targetSeatId !== mySeatId) return false;
    if (offer.claim !== null && offer.claim.seatId !== mySeatId) return false;

    return true;
  }

  canResolveOfferClaim(
    detail: CardTableDetail,
    offer: { mine: boolean; claim: { seatId: number } | null },
    userId: number | null | undefined,
  ): boolean {
    if (detail.table.status !== 'running' || !offer.mine || offer.claim === null) return false;

    return this.getMySeatId(detail, userId) !== null;
  }

  canCancelOffer(detail: CardTableDetail, offer: { mine: boolean }, userId: number | null | undefined): boolean {
    if (detail.table.status !== 'running' || !offer.mine) return false;

    return this.getMySeatId(detail, userId) !== null;
  }

  private findCardWithZone(
    detail: CardTableDetail,
    cardId: number,
  ): { card: CardInstanceView; zone: CardTableZone } | null {
    for (const zone of detail.zones) {
      if (zone.hidden) continue;
      const card = zone.cards.find((entry) => entry.id === cardId);
      if (card) return { card, zone };
    }

    return null;
  }

  private wouldCreateCycle(links: CardLinkView[], parentId: number, childId: number): boolean {
    if (parentId === childId) return true;
    const visited = new Set<number>();
    const stack = [childId];
    while (stack.length > 0) {
      const node = stack.pop();
      if (node === undefined || visited.has(node)) continue;
      if (node === parentId) return true;
      visited.add(node);
      links.forEach((link) => {
        if (link.parentInstanceId === node) stack.push(link.childInstanceId);
      });
    }

    return false;
  }

  getSummaryRelation(summary: CardTableSummary): CardTableRelation {
    return summary.relation;
  }

  getSeatTitle(seat: CardTableSeat, _manifest: RuleSetManifest | null): string {
    if (seat.isHost) return `Стул ${seat.position} · хост`;
    if (seat.userId !== null) return `Стул ${seat.position}`;
    if (seat.reservedUserId !== null) return `Стул ${seat.position} · резерв`;
    if (seat.deckId !== null) return `Стул ${seat.position}`;

    return `Стул ${seat.position} · свободный`;
  }

  getZoneTitle(zone: CardTableZone): string {
    return zone.title || zone.code;
  }
}
