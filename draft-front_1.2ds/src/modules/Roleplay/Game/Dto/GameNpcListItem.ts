import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';

/** Строка списка НПС с описательными тегами. */
export interface GameNpcListItem {
  id: number;
  name: string;
  actualVersion: number;
  tags: GameNpcTag[];
  /** Ревизия и мир сохранённого листа: нужны для признака «требует перехода». */
  rulesRevision?: number | null;
  spaceCode?: string | null;
  /** Пачка спавна: строки с одним id сворачиваются в списке. */
  batchId?: number | null;
  /** Существо-источник экземпляра. */
  creatureId?: number | null;
  /** Папка НПС; '' — без папки. */
  folderCode: string;
  /** Порядок в папке; старые ответы без колонки читаются как 0. */
  sortOrder?: number;
  /** Мёртв ли NPC по сохранённому листу. */
  dead?: boolean;
}
