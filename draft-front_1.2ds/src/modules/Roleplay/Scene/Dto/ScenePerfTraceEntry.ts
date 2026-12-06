/** Последний замер участка работы, который может блокировать кадр. */
export interface ScenePerfTraceEntry {
  code: string;
  lastMs: number;
  maxMs: number;
  /** Сумма всех замеров: по ней видно повторные вызовы, а не только худший. */
  totalMs: number;
  count: number;
  detail: string;
}
