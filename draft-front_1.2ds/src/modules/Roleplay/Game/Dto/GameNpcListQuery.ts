export interface GameNpcListQuery {
  gameId: number;
  query?: string;
  /** Точные теги (AND). */
  tags?: string[];
  /** Коды папок (OR внутри набора); [] — без фильтра, [''] — только без папки. */
  folderCodes?: string[];
  /** Старые вызовы со status остаются совместимыми; серверу ключ не передаётся. */
  status?: 'active' | 'proposed';
  /** all, alive или dead; нет поля — все. */
  lifeStatus?: 'all' | 'alive' | 'dead';
  limit?: number;
  cursor?: string;
  /** Запросить подсказки тегов; по умолчанию false. */
  withFacets?: boolean;
}
