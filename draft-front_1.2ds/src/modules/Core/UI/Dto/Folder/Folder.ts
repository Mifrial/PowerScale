import type { FolderVisibility } from '@/modules/Core/UI/Dto/Folder/FolderVisibility';

/** Общий узел дерева папок: НПС, сцены и библиотеки карт хранят одинаковую форму. */
export interface Folder {
  code: string;
  name: string;
  description: string;
  /** Код родителя; '' — корень («Без папки»). */
  parentCode: string;
  sortOrder: number;
  icon: string;
  /** Видимость папки; у доменов без флага не задаётся. */
  visibility?: FolderVisibility;
  /** Прямое число объектов в папке, только с посчитанными счётчиками. */
  count?: number;
}
