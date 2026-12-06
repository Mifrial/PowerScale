/** Один блок main thread длиннее порога long task. */
export interface SceneLongTask {
  /** Время окончания задачи от старта страницы, мс. */
  atMs: number;
  durationMs: number;
}

/** Сводка long tasks: панель не успевает обновиться во время зависания. */
export interface SceneLongTaskSnapshot {
  entries: SceneLongTask[];
  maxMs: number;
  totalMs: number;
  count: number;
}
