/** Папка НПС игры: узел дерева с одним родителем. */
export interface GameNpcFolder {
  code: string;
  name: string;
  description: string;
  /** Код родителя; '' — корень («Без папки»). */
  parentCode: string;
  sortOrder: number;
  icon: string;
  /** Прямое число допустимых актору НПС, только с withCounts. */
  count?: number;
}
