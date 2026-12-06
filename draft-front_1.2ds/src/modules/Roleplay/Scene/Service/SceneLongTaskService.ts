import type { SceneLongTask, SceneLongTaskSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneLongTask';

/**
 * Наблюдатель long tasks: блоки main thread дольше 50 мс.
 *
 * Трассы внутри сервисов не всегда переживают зависание: браузер может
 * заморозить панель, а запись ещё не дойдёт. Наблюдатель живёт отдельно от
 * кадра и отдаёт длительность каждого блока, поэтому по нему видно, был ли
 * это один двадцатисекундный расчёт или сотня коротких.
 *
 * `longtask` есть в Chromium; в остальных браузерах наблюдатель просто не
 * запустится, и снимок останется пустым.
 */
export class SceneLongTaskService {
  private observer: PerformanceObserver | null = null;

  private readonly tasks: SceneLongTask[] = [];

  private maxMs = 0;

  private totalMs = 0;

  private count = 0;

  start(): void {
    if (this.observer !== null || typeof PerformanceObserver === 'undefined') {
      return;
    }

    try {
      this.observer = new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) {
          const durationMs = Math.round(entry.duration * 10) / 10;
          const atMs = Math.round(entry.startTime + entry.duration);
          this.tasks.push({ atMs, durationMs });
          if (this.tasks.length > 12) {
            this.tasks.shift();
          }
          this.maxMs = Math.max(this.maxMs, durationMs);
          this.totalMs = Math.round((this.totalMs + durationMs) * 10) / 10;
          this.count += 1;
        }
      });
      this.observer.observe({ entryTypes: ['longtask'] });
    } catch {
      this.observer = null;
    }
  }

  stop(): void {
    this.observer?.disconnect();
    this.observer = null;
  }

  reset(): void {
    this.tasks.length = 0;
    this.maxMs = 0;
    this.totalMs = 0;
    this.count = 0;
  }

  snapshot(): SceneLongTaskSnapshot {
    return {
      entries: [...this.tasks],
      maxMs: this.maxMs,
      totalMs: this.totalMs,
      count: this.count,
    };
  }
}
