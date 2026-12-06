import type { ScenePerfTraceEntry } from '@/modules/Roleplay/Scene/Dto/ScenePerfTraceEntry';

/**
 * Короткая история тяжёлых синхронных участков: маршрут, план, сборка.
 *
 * Нужна, чтобы увидеть цену операции после её завершения: во время
 * двухсекундного расчёта панель не успевает обновиться и скопировать снимок
 * невозможно.
 */
export class ScenePerfTraceService {
  private readonly entries = new Map<string, Omit<ScenePerfTraceEntry, 'code'>>();

  record(code: string, ms: number, detail = ''): void {
    const previous = this.entries.get(code);
    const lastMs = Math.round(ms * 10) / 10;
    this.entries.set(code, {
      lastMs,
      maxMs: Math.max(previous?.maxMs ?? 0, lastMs),
      count: (previous?.count ?? 0) + 1,
      detail,
    });
  }

  snapshot(): ScenePerfTraceEntry[] {
    return [...this.entries].map(([code, entry]) => ({ code, ...entry }));
  }

  reset(): void {
    this.entries.clear();
  }
}
