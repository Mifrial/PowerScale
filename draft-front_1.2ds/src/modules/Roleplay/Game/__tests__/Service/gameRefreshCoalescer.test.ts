import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { GameRefreshCoalescer } from '@/modules/Roleplay/Game/Service/GameRefreshCoalescer';

describe('GameRefreshCoalescer', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('схлопывает серию запросов в одно обновление', async () => {
    const refresh = vi.fn(async () => undefined);
    const coalescer = new GameRefreshCoalescer(refresh, 200);

    coalescer.request();
    coalescer.request();
    coalescer.request();
    await vi.advanceTimersByTimeAsync(200);

    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it('на паузе не читает, а после неё — один раз', async () => {
    const refresh = vi.fn(async () => undefined);
    const coalescer = new GameRefreshCoalescer(refresh, 200);

    coalescer.pause();
    coalescer.request();
    await vi.advanceTimersByTimeAsync(500);
    expect(refresh).not.toHaveBeenCalled();

    await coalescer.resume();
    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it('догоняет событие, пришедшее во время обновления', async () => {
    const refresh = vi.fn(async () => undefined);
    const coalescer = new GameRefreshCoalescer(refresh, 200);

    coalescer.request();
    await vi.advanceTimersByTimeAsync(200);
    coalescer.request();
    await vi.advanceTimersByTimeAsync(200);

    expect(refresh).toHaveBeenCalledTimes(2);
  });

  it('после паузы перечитывает даже без новых событий', async () => {
    const refresh = vi.fn(async () => undefined);
    const coalescer = new GameRefreshCoalescer(refresh, 200);

    coalescer.pause();
    await coalescer.resume(true);

    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it('dispose снимает отложенное обновление', async () => {
    const refresh = vi.fn(async () => undefined);
    const coalescer = new GameRefreshCoalescer(refresh, 200);

    coalescer.request();
    coalescer.dispose();
    await vi.advanceTimersByTimeAsync(500);

    expect(refresh).not.toHaveBeenCalled();
  });
});
