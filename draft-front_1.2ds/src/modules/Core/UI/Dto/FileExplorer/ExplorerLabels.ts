/** Подписиconductора, задаваемые доменным адаптером. */
export interface ExplorerLabels {
  /** Кнопка сброса фильтра папки («Все NPC» / «Все существа»). */
  allLabel: string;
  /** Корневая папка («Без папки»); null — domains без отдельного корня. */
  rootLabel: string | null;
  createLabel: string;
  editLabel: string;
  moveLabel: string;
  deleteLabel: string;
  emptyText: string;
  searchEmptyText: string;
}
