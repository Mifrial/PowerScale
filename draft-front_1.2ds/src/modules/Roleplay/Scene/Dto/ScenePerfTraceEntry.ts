/** Последний замер участка работы, который может блокировать кадр. */
export interface ScenePerfTraceEntry {
  code: string;
  lastMs: number;
  maxMs: number;
  count: number;
  detail: string;
}
