import type { ScenePerfTraceEntry } from '@/modules/Roleplay/Scene/Dto/ScenePerfTraceEntry';

/**
 * Короткая история тяжёлых синхронных участков: маршрут, план, сборка.
 *
 * Нужна, чтобы увидеть цену операции после её завершения: во время
 * двухсекундного расчёта панель не успевает обновиться и скопировать снимок
 * невозможно.
 *
 * Считает только при включённой диагностике (`?scenePerf=1`): в обычной игре
 * трассы не должны стоить ни одной лишней операции.
 */
export class ScenePerfTraceService {
  private readonly entries = new Map<string, Omit<ScenePerfTraceEntry, 'code'>>();

  private enabled = false;

  setEnabled(value: boolean): void {
    this.enabled = value;
  }

  isEnabled(): boolean {
    return this.enabled;
  }

  record(code: string, ms: number, detail = ''): void {
    if (!this.enabled) {
      return;
    }

    const previous = this.entries.get(code);
    const lastMs = Math.round(ms * 10) / 10;
    this.entries.set(code, {
      lastMs,
      maxMs: Math.max(previous?.maxMs ?? 0, lastMs),
      totalMs: Math.round(((previous?.totalMs ?? 0) + lastMs) * 10) / 10,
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
