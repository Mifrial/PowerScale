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
    const stop = port.subscribe(1, (frame) => frames.push(frame));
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
    port.subscribe(999, vi.fn(), onError);
    expect(onError).toHaveBeenCalledWith(expect.objectContaining({ code: 'CARD_NOT_FOUND' }));

    const listener = vi.fn();
    mockCardTableRealtime.subscribe(1, listener);
    resetMockCardTableApi();
    vi.advanceTimersByTime(1000);
    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('onOpen срабатывает при подключении и тихом retryNow', () => {
    vi.useFakeTimers();
    const port = new MockCardTableRealtimePort(100);
    const onOpen = vi.fn();
    const stop = port.subscribe(1, vi.fn(), undefined, onOpen);
    expect(onOpen).toHaveBeenCalledTimes(1);
    port.retryNow();
    expect(onOpen).toHaveBeenCalledTimes(2);
    port.resetCursor();
    expect(onOpen).toHaveBeenCalledTimes(3);
    stop();
  });
});
