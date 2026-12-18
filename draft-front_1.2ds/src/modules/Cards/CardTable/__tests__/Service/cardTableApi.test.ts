import { describe, it, expect, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { CardTableApi } from '@/modules/Cards/CardTable/Service/CardTableApi';

function engineWith<T>(response: ActionResponse<T>): Engine {
  return { runAction: vi.fn().mockResolvedValue(response) } as unknown as Engine;
}

const detail = { table: { id: 1, version: 2 } } as CardTableDetail;

describe('CardTableApi', () => {
  it('вызывает 40 действий с точными именами и payload', async () => {
    const engine = engineWith<CardTableDetail>({ success: true, data: detail });
    const api = new CardTableApi(engine);
    await api.findTables({ includeFinished: true });
    expect(engine.runAction).toHaveBeenCalledWith('cardTable.findPage', { includeFinished: true }, undefined);
    await api.getTable(1);
    expect(engine.runAction).toHaveBeenCalledWith('cardTable.get', { id: 1 }, undefined);
    await api.createTable({ ruleset: 'dki', mode: 'commander', name: 'Стол', seats: [{}, {}] });
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardTable.create',
      { ruleset: 'dki', mode: 'commander', name: 'Стол', seats: [{}, {}] },
      undefined,
    );
    await api.updateTable({ id: 1, name: 'Новое', expectedVersion: 2 });
    await api.joinTable({ id: 1, seatId: 2, expectedVersion: 2 });
    await api.leaveTable({ id: 1, expectedVersion: 2 });
    await api.addSeat({ id: 1, position: 3, reservedUserId: null, expectedVersion: 2 });
    await api.removeSeat({ id: 1, seatId: 3, expectedVersion: 2 });
    await api.setReservation({ id: 1, seatId: 3, reservedUserId: 4, expectedVersion: 2 });
    await api.setSeatDeck({ id: 1, seatId: 1, deckId: 2, expectedVersion: 2 });
    await api.setSeatSetup({ id: 1, seatId: 1, zones: [], expectedVersion: 2 });
    await api.setTableSetup({ id: 1, zones: [], expectedVersion: 2 });
    await api.startTable({ id: 1, expectedVersion: 2 });
    await api.finishTable({ id: 1, expectedVersion: 2 });
    await api.shuffleDeck({ id: 1, zoneId: 3, expectedVersion: 2 });
    await api.moveCard({ id: 1, cardId: 4, targetZoneId: 5, targetPosition: 0, expectedVersion: 2 });
    await api.drawTop({ id: 1, deckZoneId: 3, handZoneId: 2, expectedVersion: 2 });
    await api.rotateCard({ id: 1, cardId: 4, rotated: true, expectedVersion: 2 });
    await api.flipCard({ id: 1, cardId: 4, faceUp: true, expectedVersion: 2 });
    await api.transferCard({ id: 1, cardId: 4, targetZoneId: 6, expectedVersion: 2 });
    await api.dealFromSharedDeck({ id: 1, deckZoneId: 7, targetZoneId: 6, expectedVersion: 2 });
    await api.setTurn({ id: 1, targetSeatId: 2, expectedVersion: 2 });
    await api.deleteTable({ id: 1, expectedVersion: 2 });
    await api.setCounter({ id: 1, targetType: 'table', type: 'hp', count: 3, expectedVersion: 2 });
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardTable.setCounter',
      { id: 1, targetType: 'table', type: 'hp', count: 3, expectedVersion: 2 },
      undefined,
    );
    await api.adjustCounter({ id: 1, targetType: 'card', targetId: 4, type: 'shield', delta: -1, expectedVersion: 2 });
    await api.removeCounter({ id: 1, targetType: 'zone', targetId: 5, type: 'shield', expectedVersion: 2 });
    await api.setOverride({ id: 1, cardId: 4, field: 'wall', value: 2, until: 'turn', expectedVersion: 2 });
    await api.removeOverride({ id: 1, cardId: 4, field: 'wall', expectedVersion: 2 });
    await api.linkCard({
      id: 1,
      parentInstanceId: 4,
      childInstanceId: 5,
      kind: 'attach',
      position: 1,
      expectedVersion: 2,
    });
    await api.unlinkCard({ id: 1, linkId: 7, expectedVersion: 2 });
    await api.createToken({ id: 1, definitionId: 1, targetZoneId: 2, expectedVersion: 2 });
    await api.deleteToken({ id: 1, cardId: 4, expectedVersion: 2 });
    await api.convertToken({ id: 1, cardId: 4, expectedVersion: 2 });
    await api.pushToStack({ id: 1, cardId: 4, stackZoneId: 9, expectedVersion: 2 });
    await api.popFromStack({ id: 1, stackZoneId: 9, targetZoneId: 2, expectedVersion: 2 });
    await api.stackToGraveyard({ id: 1, stackZoneId: 9, graveyardZoneId: 3, expectedVersion: 2 });
    await api.untapMine({ id: 1, expectedVersion: 2 });
    await api.resetHand({ id: 1, handZoneId: 2, graveyardZoneId: 3, expectedVersion: 2 });
    await api.setRound({ id: 1, round: 3, expectedVersion: 2 });
    await api.setPhase({ id: 1, phase: 'main', expectedVersion: 2 });
    const actions = (engine.runAction as ReturnType<typeof vi.fn>).mock.calls.map((call) => call[0]);
    expect(actions).toContain('cardTable.setTurn');
    expect(actions).toHaveLength(40);
    const calls = (engine.runAction as ReturnType<typeof vi.fn>).mock.calls;
    const targetSeatActions = [
      'cardTable.join',
      'cardTable.removeSeat',
      'cardTable.setReservation',
      'cardTable.setSeatDeck',
      'cardTable.setSeatSetup',
    ];
    for (const call of calls) {
      const action = call[0] as string;
      const payload = call[1] as Record<string, unknown>;
      expect(payload).not.toHaveProperty('activeSeatId');
      expect(payload).not.toHaveProperty('hotSeat');
      if (!targetSeatActions.includes(action)) expect(payload).not.toHaveProperty('seatId');
    }
  });

  it('getTable передаёт seatId только при наличии, create — hotSeat', async () => {
    const engine = engineWith<CardTableDetail>({ success: true, data: detail });
    const api = new CardTableApi(engine);
    await api.getTable(1);
    expect(engine.runAction).toHaveBeenCalledWith('cardTable.get', { id: 1 }, undefined);
    await api.getTable(1, 3);
    expect(engine.runAction).toHaveBeenCalledWith('cardTable.get', { id: 1, seatId: 3 }, undefined);
    await api.getTable(1, null);
    expect(engine.runAction).toHaveBeenLastCalledWith('cardTable.get', { id: 1 }, undefined);
    await api.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Хот-сит',
      hotSeat: true,
      seats: [{}, {}, {}],
    });
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardTable.create',
      { ruleset: 'dki', mode: 'commander', name: 'Хот-сит', hotSeat: true, seats: [{}, {}, {}] },
      undefined,
    );
    await api.createTable({ ruleset: 'dki', mode: 'commander', name: 'Обычный', hotSeat: false, seats: [{}, {}] });
    expect(engine.runAction).toHaveBeenCalledWith(
      'cardTable.create',
      { ruleset: 'dki', mode: 'commander', name: 'Обычный', hotSeat: false, seats: [{}, {}] },
      undefined,
    );
  });

  it('request-DTO с seatId и activeSeatId передаются как есть', async () => {
    const engine = engineWith<CardTableDetail>({ success: true, data: detail });
    const api = new CardTableApi(engine);
    await api.updateTable({ id: 1, name: 'Новое', expectedVersion: 2, seatId: 3 });
    await api.addSeat({ id: 1, position: 4, expectedVersion: 2, reservedUserId: null, seatId: 3 });
    await api.removeSeat({ id: 1, seatId: 4, expectedVersion: 2, activeSeatId: 3 });
    await api.setTableSetup({ id: 1, zones: [], expectedVersion: 2, seatId: 3 });
    await api.startTable({ id: 1, expectedVersion: 2, seatId: 3 });
    await api.finishTable({ id: 1, expectedVersion: 2, seatId: 3 });
    await api.shuffleDeck({ id: 1, zoneId: 5, expectedVersion: 2, seatId: 3 });
    await api.moveCard({ id: 1, cardId: 4, targetZoneId: 5, targetPosition: 0, expectedVersion: 2, seatId: 3 });
    await api.drawTop({ id: 1, deckZoneId: 3, handZoneId: 2, expectedVersion: 2, seatId: 3 });
    await api.rotateCard({ id: 1, cardId: 4, rotated: true, expectedVersion: 2, seatId: 3 });
    await api.flipCard({ id: 1, cardId: 4, faceUp: true, expectedVersion: 2, seatId: 3 });
    await api.transferCard({ id: 1, cardId: 4, targetZoneId: 6, expectedVersion: 2, seatId: 3 });
    await api.dealFromSharedDeck({ id: 1, deckZoneId: 7, targetZoneId: 6, expectedVersion: 2, seatId: 3 });
    await api.setTurn({ id: 1, targetSeatId: 2, expectedVersion: 2, seatId: 3 });
    await api.setCounter({ id: 1, targetType: 'table', type: 'hp', count: 3, expectedVersion: 2, seatId: 3 });
    await api.adjustCounter({
      id: 1,
      targetType: 'card',
      targetId: 4,
      type: 'shield',
      delta: -1,
      expectedVersion: 2,
      seatId: 3,
    });
    await api.removeCounter({ id: 1, targetType: 'zone', targetId: 5, type: 'shield', expectedVersion: 2, seatId: 3 });
    await api.setOverride({
      id: 1,
      cardId: 4,
      field: 'wall',
      value: 2,
      until: 'turn',
      expectedVersion: 2,
      seatId: 3,
    });
    await api.removeOverride({ id: 1, cardId: 4, field: 'wall', expectedVersion: 2, seatId: 3 });
    await api.unlinkCard({ id: 1, linkId: 7, expectedVersion: 2, seatId: 3 });
    await api.createToken({ id: 1, definitionId: 1, targetZoneId: 2, expectedVersion: 2, seatId: 3 });
    await api.deleteToken({ id: 1, cardId: 4, expectedVersion: 2, seatId: 3 });
    await api.convertToken({ id: 1, cardId: 4, expectedVersion: 2, seatId: 3 });
    await api.pushToStack({ id: 1, cardId: 4, stackZoneId: 9, expectedVersion: 2, seatId: 3 });
    await api.popFromStack({ id: 1, stackZoneId: 9, targetZoneId: 2, expectedVersion: 2, seatId: 3 });
    await api.stackToGraveyard({ id: 1, stackZoneId: 9, graveyardZoneId: 3, expectedVersion: 2, seatId: 3 });
    await api.untapMine({ id: 1, expectedVersion: 2, seatId: 3 });
    await api.resetHand({ id: 1, handZoneId: 2, graveyardZoneId: 3, expectedVersion: 2, seatId: 3 });
    await api.setRound({ id: 1, round: 3, expectedVersion: 2, seatId: 3 });
    await api.setPhase({ id: 1, phase: 'main', expectedVersion: 2, seatId: 3 });
    const calls = (engine.runAction as ReturnType<typeof vi.fn>).mock.calls;
    const seatPayloads = calls.slice(0, 6).map((call) => call[1] as Record<string, unknown>);
    expect(seatPayloads[0]).toMatchObject({ seatId: 3 });
    expect(seatPayloads[2]).toMatchObject({ activeSeatId: 3, seatId: 4 });
    for (const call of calls.slice(6)) {
      expect(call[1]).toMatchObject({ seatId: 3 });
    }
  });

  it('delete допускает success:true data:null; ошибки сохраняют code/message/details', async () => {
    const ok = engineWith<null>({ success: true, data: null });
    await expect(new CardTableApi(ok).deleteTable({ id: 1, expectedVersion: 1 })).resolves.toBeUndefined();
    expect(ok.runAction).toHaveBeenCalledWith('cardTable.delete', { id: 1, expectedVersion: 1 }, undefined);

    const nullEngine = engineWith<CardTableDetail>({ success: true, data: null });
    await expect(new CardTableApi(nullEngine).getTable(1)).rejects.toMatchObject({ code: 'INTERNAL' });

    const failed = engineWith<CardTableDetail>({
      success: false,
      data: null,
      error: {
        code: 'CARD_CONFLICT',
        message: 'Конфликт',
        details: { expectedVersion: 1, actualVersion: 2 },
      },
    });
    const error = await new CardTableApi(failed)
      .updateTable({ id: 1, name: 'x', expectedVersion: 1 })
      .catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ActionFailure);
    expect((error as ActionFailure).code).toBe('CARD_CONFLICT');
    expect((error as ActionFailure).details).toEqual({ expectedVersion: 1, actualVersion: 2 });
  });
});
