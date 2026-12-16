import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { CardTableRealtimeApi } from '@/modules/Cards/CardTable/Service/CardTableRealtimeApi';

type SseHandlers = {
  onOpen?: () => void;
  onEvent: (name: string, payload: unknown) => void;
  onError: (error: { code: string; message: string }) => void;
  onEnd?: () => void;
};

function handlersOf(openSse: ReturnType<typeof vi.fn>, call = 0): SseHandlers {
  return openSse.mock.calls[call][2] as SseHandlers;
}

function engineWithSse(): { engine: Engine; openSse: ReturnType<typeof vi.fn>; runAction: ReturnType<typeof vi.fn> } {
  const openSse = vi.fn().mockReturnValue({ close: vi.fn() });
  const runAction = vi.fn();

  return { engine: { openSse, runAction } as unknown as Engine, openSse, runAction };
}

describe('CardTableRealtimeApi', () => {
  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it('открывает /cards/sync и принимает валидный кадр, игнорируя мусор', () => {
    const { engine, openSse, runAction } = engineWithSse();
    const api = new CardTableRealtimeApi(engine);
    const listener = vi.fn();
    api.subscribe(7, listener);

    expect(openSse).toHaveBeenCalledWith('/cards/sync', { tableId: 7 }, expect.any(Object));
    expect(runAction).not.toHaveBeenCalled();
    const handlers = handlersOf(openSse);
    handlers.onEvent('sync', { cursor: 4, version: 3, keys: [{ type: 'card', id: 5 }] });
    handlers.onEvent('sync', { cursor: -1, version: 3, keys: [] });
    handlers.onEvent('sync', { cursor: 1, version: 0, keys: [] });
    handlers.onEvent('sync', { cursor: 1, version: 2, keys: [{ type: 'counter', id: 1 }] });
    handlers.onEvent('other', { cursor: 5, version: 4, keys: [] });
    expect(listener).toHaveBeenCalledTimes(1);
    expect(listener).toHaveBeenCalledWith({ cursor: 4, version: 3, keys: [{ type: 'card', id: 5 }] });
  });

  it('reconnect после onEnd идёт с lastCursor и начальным backoff', () => {
    vi.useFakeTimers();
    vi.spyOn(Math, 'random').mockReturnValue(0);
    const { engine, openSse } = engineWithSse();
    const api = new CardTableRealtimeApi(engine);
    api.subscribe(7, vi.fn());
    handlersOf(openSse).onEvent('sync', { cursor: 15, version: 15, keys: [] });
    handlersOf(openSse).onEnd?.();

    vi.advanceTimersByTime(999);
    expect(openSse).toHaveBeenCalledTimes(1);
    vi.advanceTimersByTime(1);
    expect(openSse).toHaveBeenCalledTimes(2);
    expect(openSse).toHaveBeenLastCalledWith('/cards/sync', { tableId: 7, lastCursor: 15 }, expect.anything());
  });

  it('ошибка INTERNAL уведомляет и переподключает с растущим backoff; кадр сбрасывает backoff', () => {
    vi.useFakeTimers();
    vi.spyOn(Math, 'random').mockReturnValue(0);
    const { engine, openSse } = engineWithSse();
    const api = new CardTableRealtimeApi(engine);
    const onError = vi.fn();
    api.subscribe(7, vi.fn(), onError);
    handlersOf(openSse).onEvent('sync', { cursor: 3, version: 2, keys: [] });
    handlersOf(openSse).onError({ code: 'INTERNAL', message: 'обрыв' });
    expect(onError).toHaveBeenCalledWith(expect.objectContaining({ code: 'INTERNAL' }));
    vi.advanceTimersByTime(1000);
    expect(openSse).toHaveBeenCalledTimes(2);
    handlersOf(openSse, 1).onError({ code: 'INTERNAL', message: 'обрыв' });
    vi.advanceTimersByTime(1999);
    expect(openSse).toHaveBeenCalledTimes(2);
    vi.advanceTimersByTime(1);
    expect(openSse).toHaveBeenCalledTimes(3);
  });

  it('терминальная CARD_TABLE_DENIED останавливает reconnect; resetCursor открывает hello', () => {
    vi.useFakeTimers();
    const { engine, openSse } = engineWithSse();
    const api = new CardTableRealtimeApi(engine);
    const onError = vi.fn();
    api.subscribe(7, vi.fn(), onError);
    handlersOf(openSse).onEvent('sync', { cursor: 9, version: 9, keys: [] });
    handlersOf(openSse).onError({ code: 'CARD_TABLE_DENIED', message: 'нет доступа' });
    vi.advanceTimersByTime(100000);
    expect(openSse).toHaveBeenCalledTimes(1);
    expect(onError).toHaveBeenCalledWith(expect.objectContaining({ code: 'CARD_TABLE_DENIED' }));

    api.resetCursor();
    expect(openSse).toHaveBeenCalledTimes(2);
    expect(openSse).toHaveBeenLastCalledWith('/cards/sync', { tableId: 7 }, expect.anything());
  });

  it('retryNow открывает сразу с сохранённым курсором', () => {
    vi.useFakeTimers();
    const { engine, openSse } = engineWithSse();
    const api = new CardTableRealtimeApi(engine);
    api.subscribe(7, vi.fn());
    handlersOf(openSse).onEvent('sync', { cursor: 12, version: 12, keys: [] });
    handlersOf(openSse).onError({ code: 'INTERNAL', message: 'обрыв' });
    api.retryNow();
    expect(openSse).toHaveBeenCalledTimes(2);
    expect(openSse).toHaveBeenLastCalledWith('/cards/sync', { tableId: 7, lastCursor: 12 }, expect.anything());
  });

  it('смена стола сбрасывает курсор, подписчики делят поток, последняя отписка закрывает', () => {
    const close = vi.fn();
    const openSse = vi.fn().mockReturnValue({ close });
    const engine = { openSse } as unknown as Engine;
    const api = new CardTableRealtimeApi(engine);
    const first = vi.fn();
    const second = vi.fn();
    const stopFirst = api.subscribe(7, first);
    const stopSecond = api.subscribe(7, second);
    expect(openSse).toHaveBeenCalledTimes(1);
    handlersOf(openSse).onEvent('sync', { cursor: 5, version: 5, keys: [] });
    expect(first).toHaveBeenCalledTimes(1);
    expect(second).toHaveBeenCalledTimes(1);

    stopFirst();
    expect(close).not.toHaveBeenCalled();
    api.subscribe(8, vi.fn());
    expect(close).toHaveBeenCalledTimes(1);
    expect(openSse).toHaveBeenLastCalledWith('/cards/sync', { tableId: 8 }, expect.anything());
    stopSecond();
  });

  it('onOpen потока уведомляет подписчика и повторяется после retryNow', () => {
    vi.useFakeTimers();
    const { engine, openSse } = engineWithSse();
    const api = new CardTableRealtimeApi(engine);
    const onOpen = vi.fn();
    api.subscribe(7, vi.fn(), undefined, onOpen);
    handlersOf(openSse).onOpen?.();
    expect(onOpen).toHaveBeenCalledTimes(1);
    handlersOf(openSse).onEvent('sync', { cursor: 4, version: 4, keys: [] });
    handlersOf(openSse).onError({ code: 'INTERNAL', message: 'обрыв' });
    api.retryNow();
    handlersOf(openSse, 1).onOpen?.();
    expect(onOpen).toHaveBeenCalledTimes(2);
  });
});
