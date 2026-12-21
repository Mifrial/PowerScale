import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { debounce } from '@/modules/Core/UI/Utils/debounce';

describe('debounce', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it('вызывает функцию один раз после паузы с последними аргументами', () => {
    const spy = vi.fn();
    const debounced = debounce(spy, 100);
    debounced('первый');
    debounced('второй');
    expect(spy).not.toHaveBeenCalled();
    vi.advanceTimersByTime(99);
    expect(spy).not.toHaveBeenCalled();
    vi.advanceTimersByTime(1);
    expect(spy).toHaveBeenCalledTimes(1);
    expect(spy).toHaveBeenCalledWith('второй');
  });

  it('сбрасывает таймер повторным вызовом', () => {
    const spy = vi.fn();
    const debounced = debounce(spy, 100);
    debounced();
    vi.advanceTimersByTime(80);
    debounced();
    vi.advanceTimersByTime(80);
    expect(spy).not.toHaveBeenCalled();
    vi.advanceTimersByTime(20);
    expect(spy).toHaveBeenCalledTimes(1);
  });

  it('cancel не вызывает отложенную функцию', () => {
    const spy = vi.fn();
    const debounced = debounce(spy, 100);
    debounced();
    debounced.cancel();
    vi.advanceTimersByTime(200);
    expect(spy).not.toHaveBeenCalled();
  });

  it('после cancel новый вызов снова планируется', () => {
    const spy = vi.fn();
    const debounced = debounce(spy, 100);
    debounced();
    debounced.cancel();
    debounced('снова');
    vi.advanceTimersByTime(100);
    expect(spy).toHaveBeenCalledTimes(1);
    expect(spy).toHaveBeenCalledWith('снова');
  });
});
