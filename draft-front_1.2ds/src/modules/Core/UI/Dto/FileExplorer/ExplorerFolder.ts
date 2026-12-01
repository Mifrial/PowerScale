/** Папкаconductора «папки/файлы»: нейтральная к домену строка дерева. */
export interface ExplorerFolder {
  code: string;
  name: string;
  /** null — корень бестиария; '' — корень папок НПС. */
  parentCode: string | null;
  icon: string;
  sortOrder: number;
  /** Готовая подпись с числом, включая(filter-)совпадения. */
  countLabel: string;
  /** mdi-иконка статуса рядом с именем, например замок приватной папки. */
  badge?: string;
  /** Подсказка к badge. */
  badgeTitle?: string;
}
