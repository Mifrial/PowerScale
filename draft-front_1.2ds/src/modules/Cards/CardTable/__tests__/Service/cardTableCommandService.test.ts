import { describe, expect, it, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';

const detail: CardTableDetail = {
  table: {
    id: 1,
    hostId: 1,
    ruleset: 'dki',
    mode: 'commander',
    hotSeat: false,
    name: 'Стол',
    status: 'running',
    version: 5,
    chatId: null,
    turnSeatId: 1,
    round: 0,
    phase: '',
    createdAt: 1,
    updatedAt: 1,
    counters: [],
  },
  manifest: { code: 'dki', title: 'DKI', modes: [], types: [], tokenTypes: [] },
  seats: [
    { id: 1, position: 1, userId: 1, reservedUserId: null, deckId: 1, isHost: true, handCount: 1, counters: [] },
    { id: 2, position: 2, userId: 2, reservedUserId: null, deckId: 2, isHost: false, handCount: 0, counters: [] },
  ],
  setup: null,
  mySeatId: 1,
  access: 'host',
  zones: [
    {
      id: 1,
      seatId: 1,
      code: 'hand',
      title: 'Рука',
      scope: 'seat',
      kind: 'hand',
      visibility: 'private',
      ownerOnly: true,
      active: true,
      publicFace: false,
      position: 0,
      count: 1,
      hidden: false,
      counters: [],
      cards: [
        {
          id: 10,
          zoneId: 1,
          position: 0,
          faceUp: false,
          rotated: false,
          isToken: false,
          ownerSeatId: 1,
          controllerSeatId: 1,
          hidden: false,
          sourceInstanceId: null,
          definitionId: 1,
          definition: null,
          counters: [],
          overrides: [],
        },
      ],
    },
    {
      id: 2,
      seatId: 2,
      code: 'hand',
      title: 'Рука',
      scope: 'seat',
      kind: 'hand',
      visibility: 'private',
      ownerOnly: true,
      active: true,
      publicFace: false,
      position: 0,
      count: 0,
      hidden: true,
      counters: [],
      cards: [],
    },
    {
      id: 3,
      seatId: 1,
      code: 'graveyard',
      title: 'Кладбище',
      scope: 'seat',
      kind: 'graveyard',
      visibility: 'public',
      ownerOnly: true,
      active: true,
      publicFace: false,
      position: 2,
      count: 0,
      hidden: false,
      counters: [],
      cards: [],
    },
  ],
  links: [],
};

describe('CardTableCommandService', () => {
  it('считает позицию drag-and-drop между зонами и внутри зоны', () => {
    const handZone = detail.zones[0]!;
    expect(cardTableCommandService.computeMovePosition(handZone, 10, 0, false)).toBe(0);
    expect(cardTableCommandService.computeMovePosition(handZone, 10, 5, false)).toBe(1);
    expect(cardTableCommandService.computeMovePosition(handZone, 10, 5, true)).toBe(0);
    const threeCardsZone = {
      ...handZone,
      cards: [
        ...handZone.cards,
        { ...handZone.cards[0]!, id: 11, position: 1 },
        { ...handZone.cards[0]!, id: 12, position: 2 },
      ],
    };
    expect(cardTableCommandService.computeMovePosition(threeCardsZone, 10, 2, true)).toBe(1);
    expect(cardTableCommandService.computeMovePosition(threeCardsZone, 12, 0, true)).toBe(0);
    expect(cardTableCommandService.computeMovePosition(threeCardsZone, 10, 3, true)).toBe(2);
    const request = cardTableCommandService.buildMoveRequest(detail, handZone.cards[0]!, detail.zones[2]!, 0);
    expect(request).toEqual({ id: 1, cardId: 10, targetZoneId: 3, targetPosition: 0, expectedVersion: 5 });
    expect(
      cardTableCommandService.buildMoveRequestAt(detail, handZone.cards[0]!, detail.zones[2]!, 0, true),
    ).toMatchObject({ faceUp: true });
    expect(
      cardTableCommandService.buildMoveRequestAt(detail, handZone.cards[0]!, detail.zones[2]!, 0),
    ).not.toHaveProperty('faceUp');
  });

  it('собирает запросы команд и цели передачи/раздачи/хода', () => {
    expect(cardTableCommandService.buildShuffleRequest(detail, 4)).toEqual({ id: 1, zoneId: 4, expectedVersion: 5 });
    expect(cardTableCommandService.buildDrawRequest(detail, 4, 1)).toEqual({
      id: 1,
      deckZoneId: 4,
      handZoneId: 1,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildRotateRequest(detail, 10, true)).toMatchObject({ rotated: true });
    expect(cardTableCommandService.buildFlipRequest(detail, 10, false)).toMatchObject({ faceUp: false });
    expect(cardTableCommandService.buildTransferRequest(detail, 10, 2)).toMatchObject({ targetZoneId: 2 });
    expect(cardTableCommandService.buildDealRequest(detail, 5, 2)).toMatchObject({
      deckZoneId: 5,
      targetZoneId: 2,
    });
    expect(cardTableCommandService.buildTurnRequest(detail, 2)).toEqual({
      id: 1,
      targetSeatId: 2,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildPassTurnRequest(detail)).toEqual({
      id: 1,
      advance: true,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.getTransferTargets(detail, 1).map((zone) => zone.id)).toEqual([2]);
    expect(cardTableCommandService.getTargetHands(detail, 1).map((target) => target.zone.id)).toEqual([2]);
  });

  it('разбирает CARD_CONFLICT/CARD_INVALID и перечитывает состояние', async () => {
    const conflict = cardTableCommandService.describeFailure(
      new ActionFailure('CARD_CONFLICT', 'Конфликт', { expectedVersion: 1, actualVersion: 2 }),
    );
    expect(conflict.shouldReload).toBe(true);
    expect(conflict.conflictActualVersion).toBe(2);
    const invalid = cardTableCommandService.describeFailure(
      new ActionFailure('CARD_INVALID', 'Плохо', { field: 'targetPosition' }),
    );
    expect(invalid.field).toBe('targetPosition');
    expect(invalid.shouldReload).toBe(false);
    const refresh = vi.fn().mockResolvedValue(undefined);
    await expect(
      cardTableCommandService.runWithRefresh(
        () => Promise.reject(new ActionFailure('CARD_CONFLICT', 'x', { actualVersion: 3 })),
        refresh,
      ),
    ).rejects.toMatchObject({ code: 'CARD_CONFLICT' });
    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it('собирает 17 новых запросов с точными payload', () => {
    expect(cardTableCommandService.buildCounterSetRequest(detail, 'table', null, 'hp', 5)).toEqual({
      id: 1,
      targetType: 'table',
      type: 'hp',
      count: 5,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildCounterSetRequest(detail, 'card', 10, 'shield', 2)).toEqual({
      id: 1,
      targetType: 'card',
      targetId: 10,
      type: 'shield',
      count: 2,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildCounterAdjustRequest(detail, 'seat', 1, 'mana', -1)).toMatchObject({
      targetType: 'seat',
      targetId: 1,
      delta: -1,
    });
    expect(cardTableCommandService.buildCounterRemoveRequest(detail, 'zone', 3, 'shield')).toMatchObject({
      targetType: 'zone',
      targetId: 3,
      type: 'shield',
    });
    expect(cardTableCommandService.buildOverrideSetRequest(detail, 10, 'wall', 3, 'turn')).toEqual({
      id: 1,
      cardId: 10,
      field: 'wall',
      value: 3,
      until: 'turn',
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildOverrideRemoveRequest(detail, 10, 'wall')).toEqual({
      id: 1,
      cardId: 10,
      field: 'wall',
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildLinkRequest(detail, 10, 11, 'attach', 2)).toEqual({
      id: 1,
      parentInstanceId: 10,
      childInstanceId: 11,
      kind: 'attach',
      position: 2,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildUnlinkRequest(detail, 7)).toEqual({
      id: 1,
      linkId: 7,
      expectedVersion: 5,
    });
    expect(
      cardTableCommandService.buildCreateTokenRequest(detail, 1, null, 3, [
        { field: 'destroy_at_turn_end', value: true, until: 'end_of_turn' },
      ]),
    ).toEqual({
      id: 1,
      definitionId: 1,
      targetZoneId: 3,
      overrides: [{ field: 'destroy_at_turn_end', value: true, until: 'end_of_turn' }],
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildDeleteTokenRequest(detail, 10)).toEqual({
      id: 1,
      cardId: 10,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildConvertTokenRequest(detail, 10)).toEqual({
      id: 1,
      cardId: 10,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildPushToStackRequest(detail, 10, 9)).toEqual({
      id: 1,
      cardId: 10,
      stackZoneId: 9,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildPopFromStackRequest(detail, 9, 3)).toEqual({
      id: 1,
      stackZoneId: 9,
      targetZoneId: 3,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildStackToGraveyardRequest(detail, 9, 3)).toEqual({
      id: 1,
      stackZoneId: 9,
      graveyardZoneId: 3,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildUntapMineRequest(detail)).toEqual({
      id: 1,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildResetHandRequest(detail, 1, 3)).toEqual({
      id: 1,
      handZoneId: 1,
      graveyardZoneId: 3,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildSetRoundRequest(detail, 4)).toEqual({
      id: 1,
      round: 4,
      expectedVersion: 5,
    });
    expect(cardTableCommandService.buildSetPhaseRequest(detail, 'main')).toEqual({
      id: 1,
      phase: 'main',
      expectedVersion: 5,
    });
  });

  describe('CardTableCommandService: hotSeat', () => {
    const hotDetail: CardTableDetail = {
      ...detail,
      table: { ...detail.table, hotSeat: true },
      mySeatId: 2,
      seats: [
        { ...detail.seats[0]!, id: 1, position: 1, userId: 1, isHost: true },
        { ...detail.seats[0]!, id: 2, position: 2, userId: 1, isHost: false },
        { ...detail.seats[0]!, id: 3, position: 3, userId: 1, isHost: false },
      ],
      zones: [
        ...detail.zones,
        {
          ...detail.zones[1]!,
          id: 4,
          seatId: 3,
          title: 'Рука',
          hidden: true,
          cards: [],
        },
      ],
    };

    it('все команды добавляют seatId активного стула; normal payloadы без seatId', () => {
      const requests = [
        cardTableCommandService.buildMoveRequest(hotDetail, hotDetail.zones[0]!.cards[0]!, hotDetail.zones[2]!, 0),
        cardTableCommandService.buildShuffleRequest(hotDetail, 4),
        cardTableCommandService.buildDrawRequest(hotDetail, 4, 1),
        cardTableCommandService.buildRotateRequest(hotDetail, 10, true),
        cardTableCommandService.buildFlipRequest(hotDetail, 10, false),
        cardTableCommandService.buildTransferRequest(hotDetail, 10, 4),
        cardTableCommandService.buildDealRequest(hotDetail, 5, 4),
        cardTableCommandService.buildTurnRequest(hotDetail, 3),
        cardTableCommandService.buildPassTurnRequest(hotDetail),
        cardTableCommandService.buildCounterSetRequest(hotDetail, 'seat', 2, 'hp', 1),
        cardTableCommandService.buildCounterAdjustRequest(hotDetail, 'card', 10, 'hp', 1),
        cardTableCommandService.buildCounterRemoveRequest(hotDetail, 'zone', 1, 'hp'),
        cardTableCommandService.buildOverrideSetRequest(hotDetail, 10, 'wall', 1, 'turn'),
        cardTableCommandService.buildOverrideRemoveRequest(hotDetail, 10, 'wall'),
        cardTableCommandService.buildLinkRequest(hotDetail, 10, 11, 'attach'),
        cardTableCommandService.buildUnlinkRequest(hotDetail, 7),
        cardTableCommandService.buildCreateTokenRequest(hotDetail, 1, null, 1),
        cardTableCommandService.buildDeleteTokenRequest(hotDetail, 10),
        cardTableCommandService.buildConvertTokenRequest(hotDetail, 10),
        cardTableCommandService.buildPushToStackRequest(hotDetail, 10, 9),
        cardTableCommandService.buildPopFromStackRequest(hotDetail, 9, 1),
        cardTableCommandService.buildStackToGraveyardRequest(hotDetail, 9, 3),
        cardTableCommandService.buildUntapMineRequest(hotDetail),
        cardTableCommandService.buildResetHandRequest(hotDetail, 1, 3),
        cardTableCommandService.buildSetRoundRequest(hotDetail, 2),
        cardTableCommandService.buildSetPhaseRequest(hotDetail, 'main'),
      ];
      expect(requests).toHaveLength(26);
      for (const request of requests) expect(request.seatId).toBe(2);
      expect(cardTableCommandService.buildShuffleRequest(detail, 4)).not.toHaveProperty('seatId');
      expect(cardTableCommandService.buildUntapMineRequest(detail)).not.toHaveProperty('seatId');
    });

    it('host-действия и removeSeat передают seatId/activeSeatId только для hotSeat', () => {
      expect(cardTableCommandService.buildUpdateRequest(hotDetail, 'Имя')).toMatchObject({ name: 'Имя', seatId: 2 });
      expect(cardTableCommandService.buildAddSeatRequest(hotDetail, 4, null)).toMatchObject({
        position: 4,
        reservedUserId: null,
        seatId: 2,
      });
      expect(cardTableCommandService.buildSetTableSetupRequest(hotDetail, [])).toMatchObject({ zones: [], seatId: 2 });
      expect(cardTableCommandService.buildStartRequest(hotDetail)).toMatchObject({ id: 1, seatId: 2 });
      expect(cardTableCommandService.buildFinishRequest(hotDetail)).toMatchObject({ id: 1, seatId: 2 });
      expect(cardTableCommandService.buildSetSeatDeckRequest(hotDetail, 3, 1)).toMatchObject({
        seatId: 3,
        deckId: 1,
      });
      expect(cardTableCommandService.buildSetSeatSetupRequest(hotDetail, 3, [])).toMatchObject({
        seatId: 3,
        zones: [],
      });

      expect(cardTableCommandService.buildRemoveSeatRequest(hotDetail, 3)).toEqual({
        id: 1,
        seatId: 3,
        expectedVersion: 5,
        activeSeatId: 2,
      });
      expect(cardTableCommandService.buildRemoveSeatRequest(detail, 3)).toEqual({
        id: 1,
        seatId: 3,
        expectedVersion: 5,
      });
      expect(cardTableCommandService.buildUpdateRequest(detail, 'Имя')).toEqual({
        id: 1,
        name: 'Имя',
        expectedVersion: 5,
      });
      expect(cardTableCommandService.buildAddSeatRequest(detail, 3, null)).toEqual({
        id: 1,
        position: 3,
        reservedUserId: null,
        expectedVersion: 5,
      });
      expect(cardTableCommandService.buildStartRequest(detail)).toEqual({
        id: 1,
        expectedVersion: 5,
        randomTurnOrder: true,
      });
      expect(cardTableCommandService.buildFinishRequest(detail)).toEqual({ id: 1, expectedVersion: 5 });
      expect(cardTableCommandService.buildSetTableSetupRequest(detail, [])).toEqual({
        id: 1,
        zones: [],
        expectedVersion: 5,
      });
    });

    it('цели передачи/раздачи/хода считаются от активного стула', () => {
      expect(cardTableCommandService.getTargetHands(hotDetail, 2).map((target) => target.seat.id)).toEqual([1, 3]);
      expect(cardTableCommandService.getTargetHands(hotDetail, 3).map((target) => target.seat.id)).toEqual([1, 2]);
      expect(cardTableCommandService.getTransferTargets(hotDetail, 2).map((zone) => zone.id)).toEqual([1, 4]);
    });
  });
});
