export interface GameNpcListQuery {
  gameId: number;
  query?: string;
  /** Точные теги (AND). */
  tags?: string[];
  /** Старые вызовы со status остаются совместимыми; серверу ключ не передаётся. */
  status?: 'active' | 'proposed';
  limit?: number;
  cursor?: string;
  /** Запросить подсказки тегов; по умолчанию false. */
  withFacets?: boolean;
}
