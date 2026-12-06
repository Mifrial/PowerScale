/**
 * Частота обновления дисплея по фактическим кадрам `requestAnimationFrame`.
 *
 * Нужна, чтобы не ставить `maxFPS = 60` на 60-герцовом экране: тикер Pixi
 * сравнивает целые миллисекунды, и такой предел может пропускать каждый
 * второй кадр. На высоких частотах предел, наоборот, полезен.
 */
export class SceneRefreshRateService {
  /**
   * Меряет частоту по нескольким кадрам.
   *
   * В скрытой вкладке `requestAnimationFrame` не идёт, поэтому есть таймаут:
   * сцена должна открыться, а не ждать кадров, которых не будет.
   */
  measure(frames = 7, timeoutMs = 600): Promise<number> {
    if (typeof window === 'undefined' || typeof window.requestAnimationFrame !== 'function') {
      return Promise.resolve(60);
    }

    return new Promise((resolve) => {
      let first = 0;
      let last = 0;
      let count = 0;
      let settled = false;
      let timeout = 0;

      const finish = (): void => {
        if (settled) {
          return;
        }
        settled = true;
        window.clearTimeout(timeout);
        const seconds = (last - first) / 1000;
        resolve(seconds > 0 && count > 1 ? (count - 1) / seconds : 60);
      };

      timeout = window.setTimeout(finish, timeoutMs);

      const step = (now: number): void => {
        if (settled) {
          return;
        }
        if (count === 0) {
          first = now;
        }
        last = now;
        count += 1;
        if (count >= frames) {
          finish();

          return;
        }
        window.requestAnimationFrame(step);
      };

      window.requestAnimationFrame(step);
    });
  }
}
