import { afterEach, describe, expect, it, vi } from 'vitest';
import { MockCardTableRealtimePort } from '@/modules/Cards/CardTable/Mock/MockCardTableRealtimePort';
import { cardTableStore, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockCardTableRealtime } from '@/modules/Cards/CardTable/Mock/mockCardTableRealtime';

describe('MockCardTableRealtimePort', () => {
  afterEach(() => {
    vi.useRealTimers();
    resetMockCardTableApi();
  });

  it('первый subscribe даёт hello, рост версии — кадр table, курсор сохраняется', () => {
    vi.useFakeTimers();
    const port = new MockCardTableRealtimePort(100);
    const frames: unknown[] = [];
    const stop = port.subscribe(1, null, (frame) => frames.push(frame));
    expect(frames[0]).toEqual({ cursor: 3, version: 3, keys: [] });

    cardTableStore.getTables().find((table) => table.id === 1)!.version = 4;
    vi.advanceTimersByTime(100);
    expect(frames[1]).toEqual({
      cursor: 4,
      version: 4,
      keys: [{ type: 'table', id: 1 }],
    });

    port.retryNow();
    expect(frames).toHaveLength(2);
    port.resetCursor();
    expect(frames[2]).toEqual({ cursor: 4, version: 4, keys: [] });
    stop();
  });

  it('исчезновение стола даёт CARD_NOT_FOUND, а resetMockCardTableApi сбрасывает таймеры и курсоры', () => {
    vi.useFakeTimers();
    const port = new MockCardTableRealtimePort(100);
    const onError = vi.fn();
    port.subscribe(999, null, vi.fn(), onError);
    expect(onError).toHaveBeenCalledWith(expect.objectContaining({ code: 'CARD_NOT_FOUND' }));

    const listener = vi.fn();
    mockCardTableRealtime.subscribe(1, null, listener);
    resetMockCardTableApi();
    vi.advanceTimersByTime(1000);
    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('onOpen срабатывает при подключении и тихом retryNow', () => {
    vi.useFakeTimers();
    const port = new MockCardTableRealtimePort(100);
    const onOpen = vi.fn();
    const stop = port.subscribe(1, null, vi.fn(), undefined, onOpen);
    expect(onOpen).toHaveBeenCalledTimes(1);
    port.retryNow();
    expect(onOpen).toHaveBeenCalledTimes(2);
    port.resetCursor();
    expect(onOpen).toHaveBeenCalledTimes(3);
    stop();
  });

  describe('MockCardTableRealtimePort: seatId и хот-сит', () => {
    afterEach(() => {
      vi.useRealTimers();
      resetMockCardTableApi();
    });

    function addHotSeatTable(): void {
      cardTableStore.getTables().push({
        id: 100,
        hostId: 1,
        ruleset: 'dki',
        mode: 'commander',
        hotSeat: true,
        name: 'Хот-сит',
        status: 'running',
        version: 5,
        chatId: null,
        turnSeatId: 101,
        round: 0,
        phase: '',
        createdAt: 1,
        updatedAt: 1,
        counters: [],
      });
      cardTableStore
        .getSeats()
        .push(
          { id: 101, tableId: 100, position: 1, userId: 1, reservedUserId: null, deckId: null },
          { id: 102, tableId: 100, position: 2, userId: null, reservedUserId: null, deckId: null },
          { id: 103, tableId: 100, position: 3, userId: null, reservedUserId: null, deckId: null },
        );
    }

    it('валидирует seatId до hello: чужой стул обычного стола и несуществующий стул hotSeat', () => {
      vi.useFakeTimers();
      const port = new MockCardTableRealtimePort(100);
      const onError = vi.fn();
      const listener = vi.fn();
      port.subscribe(1, 2, listener, onError);
      expect(listener).not.toHaveBeenCalled();
      expect(onError).toHaveBeenCalledWith(
        expect.objectContaining({ code: 'CARD_TABLE_DENIED', details: { field: 'seatId' } }),
      );

      addHotSeatTable();
      const hotError = vi.fn();
      const hotListener = vi.fn();
      port.subscribe(100, 999, hotListener, hotError);
      expect(hotListener).not.toHaveBeenCalled();
      expect(hotError).toHaveBeenCalledWith(expect.objectContaining({ code: 'CARD_NOT_FOUND' }));
    });

    it('смена seatId сбрасывает курсор и переотправляет hello, затем продолжает опрос', () => {
      vi.useFakeTimers();
      addHotSeatTable();
      const port = new MockCardTableRealtimePort(100);
      const frames: unknown[] = [];
      const stop = port.subscribe(100, 102, (frame) => frames.push(frame));
      expect(frames[0]).toEqual({ cursor: 5, version: 5, keys: [] });
      cardTableStore.getTables().find((table) => table.id === 100)!.version = 6;
      vi.advanceTimersByTime(100);
      expect(frames[1]).toEqual({ cursor: 6, version: 6, keys: [{ type: 'table', id: 100 }] });
      stop();

      const reopened: unknown[] = [];
      const stopNew = port.subscribe(100, 103, (frame) => reopened.push(frame));
      expect(reopened[0]).toEqual({ cursor: 6, version: 6, keys: [] });
      cardTableStore.getTables().find((table) => table.id === 100)!.version = 7;
      vi.advanceTimersByTime(100);
      expect(reopened[1]).toEqual({ cursor: 7, version: 7, keys: [{ type: 'table', id: 100 }] });
      stopNew();
    });

    it('удаление активного стула hotSeat во время опроса даёт CARD_NOT_FOUND', () => {
      vi.useFakeTimers();
      addHotSeatTable();
      const port = new MockCardTableRealtimePort(100);
      const onError = vi.fn();
      const frames: unknown[] = [];
      port.subscribe(100, 102, (frame) => frames.push(frame), onError);
      expect(frames).toHaveLength(1);
      cardTableStore.replaceSeats(cardTableStore.getSeats().filter((seat) => seat.id !== 102));
      vi.advanceTimersByTime(100);
      expect(onError).toHaveBeenCalledWith(expect.objectContaining({ code: 'CARD_NOT_FOUND' }));
    });
  });
});
