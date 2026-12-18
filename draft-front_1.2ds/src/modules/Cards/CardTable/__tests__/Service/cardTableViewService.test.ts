import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

describe('CardTableViewService', () => {
  it('группирует зоны, считает доступ, права на зону/карту и подписи', async () => {
    const detail = await mockCardTableApi.getTable(1);
    expect(detail.mySeatId).toBe(1);
    expect(cardTableViewService.getAccess(detail, 1)).toBe('host');
    expect(cardTableViewService.getMySeatId(detail, 1)).toBe(1);
    expect(cardTableViewService.canManage(detail, 1)).toBe(false);
    expect(cardTableViewService.canManage({ ...detail, table: { ...detail.table, status: 'preparing' } }, 1)).toBe(
      true,
    );
    expect(cardTableViewService.getSeatZones(detail)).toHaveLength(2);
    expect(cardTableViewService.getTableZones(detail).map((zone) => zone.code)).toEqual(['stack']);

    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!;
    const foreignHand = detail.zones.find((zone) => zone.seatId === 2 && zone.code === 'hand')!;
    const common = detail.zones.find((zone) => zone.seatId === null)!;
    const ownDeck = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'deck')!;
    expect(cardTableViewService.canUseZone(detail, ownHand, 1)).toBe(true);
    expect(cardTableViewService.canUseZone(detail, foreignHand, 1)).toBe(false);
    expect(cardTableViewService.canUseZone(detail, common, 1)).toBe(true);
    expect(cardTableViewService.canShuffle(detail, ownDeck, 1)).toBe(true);
    expect(cardTableViewService.canShuffle(detail, common, 1)).toBe(false);
    expect(cardTableViewService.canDraw(detail, ownDeck, ownHand, 1)).toBe(true);
    expect(cardTableViewService.canDraw(detail, ownDeck, foreignHand, 1)).toBe(false);

    const commonCard = common.cards[0]!;
    expect(cardTableViewService.canRotate(detail, commonCard, common, 1)).toBe(true);
    const deckCard = ownDeck.cards[0]!;
    expect(deckCard.hidden).toBe(false);
    expect(cardTableViewService.canRotate(detail, deckCard, ownDeck, 1)).toBe(true);
    const handCard = ownHand.cards[0]!;
    expect(cardTableViewService.canTransfer(detail, handCard, ownHand, 1)).toBe(true);
    expect(cardTableViewService.canTransfer(detail, handCard, ownHand, 2)).toBe(false);
    expect(cardTableViewService.isCurrentTurn(detail, 1)).toBe(true);
    expect(cardTableViewService.getStatusLabel('running')).toBe('Идёт');
    expect(cardTableViewService.getRelationLabel('reserved')).toBe('Резерв');
  });

  it('access=open и готовность занять стул; finished read-only', async () => {
    const open = await mockCardTableApi.getTable(2);
    expect(cardTableViewService.isOpenAccess(open)).toBe(true);
    const freeSeat = open.seats.find((seat) => seat.userId === null)!;
    expect(cardTableViewService.canJoinSeat(open, freeSeat, 1)).toBe(true);
    expect(cardTableViewService.canJoinSeat(open, open.seats[0]!, 1)).toBe(false);

    const running = await mockCardTableApi.getTable(1);
    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: running.table.version });
    expect(finished.table.status).toBe('finished');
    const common = finished.zones.find((zone) => zone.seatId === null)!;
    expect(cardTableViewService.canRotate(finished, common.cards[0]!, common, 1)).toBe(false);
  });

  it('подписи типа, стула и зоны', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const record = rulesetStore.getByCode('dki');
    expect(cardTableViewService.getTypeLabel(record, detail.table)).toBe('DKI 1.5 · Командир');
    expect(cardTableViewService.getSeatTitle(detail.seats[0]!, detail.manifest)).toContain('хост');
    expect(cardTableViewService.getZoneTitle(detail.zones[0]!)).toBeTruthy();
  });

  it('предикаты инструментов: счётчики, оверрайды, связи, стек, прогресс, массовые и фишки', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const stackZone = detail.zones.find((zone) => zone.kind === 'stack')!;
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'hand')!;
    const ownGrave = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'graveyard')!;
    const foreignHand = detail.zones.find((zone) => zone.seatId === 2 && zone.kind === 'hand')!;
    const visibleCard = stackZone.cards[0]!;
    const token = ownGrave.cards.find((card) => card.isToken)!;
    expect(detail.table.counters).toEqual([{ type: 'hp', count: 20 }]);
    expect(detail.seats[0]!.counters).toEqual([{ type: 'mana', count: 3 }]);
    expect(ownGrave.counters).toEqual([{ type: 'shield', count: 2 }]);
    expect(visibleCard.counters).toEqual([{ type: 'reaction', count: 1 }]);
    expect(visibleCard.overrides.map((override) => override.field)).toEqual(['attack', 'description']);
    expect(foreignHand.counters).toEqual([]);
    expect(detail.links.map((link) => link.id)).toEqual([1, 2]);

    expect(cardTableViewService.canEditCounter(detail, 'table', 1, 1)).toBe(true);
    expect(cardTableViewService.canEditCounter(detail, 'seat', 1, 1)).toBe(true);
    expect(cardTableViewService.canEditCounter(detail, 'seat', 2, 1)).toBe(false);
    expect(cardTableViewService.canEditCounter(detail, 'zone', ownGrave.id, 1)).toBe(true);
    expect(cardTableViewService.canEditCounter(detail, 'zone', foreignHand.id, 1)).toBe(false);
    expect(cardTableViewService.canEditCounter(detail, 'card', visibleCard.id, 1)).toBe(true);
    expect(cardTableViewService.canSetOverride(detail, visibleCard, stackZone, 1)).toBe(true);
    expect(cardTableViewService.canLink(detail, visibleCard, stackZone, token, ownGrave, 1)).toBe(true);
    expect(cardTableViewService.canUnlink(detail, detail.links[0]!, 1)).toBe(true);
    expect(cardTableViewService.getVisibleLinksForCard(detail, 1).map((link) => link.id)).toEqual([1, 2]);
    expect(cardTableViewService.getStackZones(detail).map((zone) => zone.id)).toEqual([stackZone.id]);
    expect(cardTableViewService.getStackTop(stackZone)?.id).toBe(visibleCard.id);
    expect(cardTableViewService.canPushToStack(detail, token, ownGrave, stackZone, 1)).toBe(true);
    expect(cardTableViewService.canPopFromStack(detail, stackZone, ownGrave, 1)).toBe(true);
    expect(cardTableViewService.canStackToGraveyard(detail, stackZone, ownGrave, 1)).toBe(true);
    expect(cardTableViewService.canSetRound(detail, 1)).toBe(true);
    expect(cardTableViewService.canSetPhase(detail, 1)).toBe(true);
    expect(cardTableViewService.canUntapMine(detail, 1)).toBe(true);
    expect(cardTableViewService.canResetHand(detail, ownHand, ownGrave, 1)).toBe(true);
    expect(cardTableViewService.canDeleteToken(detail, token, ownGrave, 1)).toBe(true);
    expect(cardTableViewService.canConvertToken(detail, token, ownGrave, 1)).toBe(true);
    expect(cardTableViewService.getOwnZonesByKind(detail, 1, 'hand').map((zone) => zone.id)).toEqual([ownHand.id]);

    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: detail.table.version });
    expect(cardTableViewService.canEditCounter(finished, 'table', 1, 1)).toBe(false);
    expect(cardTableViewService.canSetRound(finished, 1)).toBe(false);
    expect(cardTableViewService.canUntapMine(finished, 1)).toBe(false);
  });

  describe('CardTableViewService: hotSeat и canFinish', () => {
    it('getMySeat и права идут от detail.mySeatId активного стула, а не от userId', async () => {
      const created = await mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'Хот-сит',
        hotSeat: true,
        seats: [{}, {}, {}],
      });
      const seat1 = created.seats[0]!;
      const seat2 = created.seats[1]!;
      const detail = await mockCardTableApi.getTable(created.table.id, seat2.id);
      expect(detail.mySeatId).toBe(seat2.id);
      expect(detail.seats.every((seat) => seat.userId === 1)).toBe(true);
      expect(detail.seats.filter((seat) => seat.isHost).map((seat) => seat.id)).toEqual([seat1.id]);
      expect(cardTableViewService.getMySeat(detail, 1)?.id).toBe(seat2.id);
      expect(cardTableViewService.getMySeatId(detail, 1)).toBe(seat2.id);
      expect(cardTableViewService.canEditSeat(detail, seat1.id, 1)).toBe(true);
      expect(cardTableViewService.canEditSeat(detail, seat2.id, 1)).toBe(true);
      expect(cardTableViewService.canEditSeat(detail, seat2.id, 2)).toBe(false);
      expect(cardTableViewService.canEditSeat(detail, seat2.id, null)).toBe(false);
      expect(cardTablePresentationService.getSeatUserLabel(seat1, true)).toBe('Стул 1');
      expect(cardTableViewService.canJoinSeat(detail, seat2, 1)).toBe(false);
      expect(cardTableViewService.canJoinSeat(detail, { ...seat2, userId: null }, 1)).toBe(false);
      expect(cardTablePresentationService.getHotSeatLabel()).toBe('Хот-сит');
    });

    it('canEditSeat в обычном столе только для своего стула, canFinish — running-хост', async () => {
      const open = await mockCardTableApi.getTable(2);
      expect(cardTableViewService.canEditSeat(open, open.seats[0]!.id, 1)).toBe(false);
      const created = await mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'Обычный',
        seats: [{}, { reservedUserId: 2 }],
      });
      expect(cardTableViewService.canEditSeat(created, created.seats[0]!.id, 1)).toBe(true);
      expect(cardTableViewService.canEditSeat(created, created.seats[1]!.id, 1)).toBe(false);
      expect(cardTableViewService.canEditSeat(created, created.seats[0]!.id, 2)).toBe(false);

      const running = await mockCardTableApi.getTable(1);
      expect(cardTableViewService.canFinish(running, 1)).toBe(true);
      expect(cardTableViewService.canFinish(running, 2)).toBe(false);
      expect(cardTableViewService.isHostActor(running, 1)).toBe(true);
      const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: running.table.version });
      expect(cardTableViewService.canFinish(finished, 1)).toBe(false);

      const hotPreparing = await mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'Хот-сит',
        hotSeat: true,
        seats: [{}, {}, {}],
      });
      const hotRunning = { ...hotPreparing, table: { ...hotPreparing.table, status: 'running' as const } };
      expect(cardTableViewService.canFinish(hotPreparing, 1)).toBe(false);
      expect(cardTableViewService.canFinish(hotRunning, 1)).toBe(true);
      expect(cardTableViewService.canFinish(hotRunning, 2)).toBe(false);
    });

    it('цели передачи и хода исключают активный стул и включают остальные стулья hotSeat', async () => {
      const created = await mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'Хот-сит',
        hotSeat: true,
        seats: [{}, {}, {}],
      });
      const detail = await mockCardTableApi.getTable(created.table.id, created.seats[1]!.id);
      const turnTargets = cardTableViewService.getTurnTargets(detail, 1).map((seat) => seat.id);
      expect(turnTargets).toContain(created.seats[0]!.id);
      expect(turnTargets).toContain(created.seats[2]!.id);
      expect(turnTargets).not.toContain(created.seats[1]!.id);
    });
  });
});
