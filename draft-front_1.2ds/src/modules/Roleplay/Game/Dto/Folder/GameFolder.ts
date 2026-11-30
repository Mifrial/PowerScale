/** Общий узел дерева папок игры: НПС и сцены хранят одинаковую форму. */
export interface GameFolder {
  code: string;
  name: string;
  description: string;
  /** Код родителя; '' — корень («Без папки»). */
  parentCode: string;
  sortOrder: number;
  icon: string;
  /** Прямое число объектов в папке, только с посчитанными счётчиками. */
  count?: number;
}
