/** Фильтр счётчиков НПС по папкам: тот же поиск, теги и жизнь, что у списка НПС. */
export interface GameNpcFolderCountFilter {
  query?: string;
  tags?: string[];
  lifeStatus?: 'all' | 'alive' | 'dead';
}
