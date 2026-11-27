/** Изменение порядка НПС внутри папки перетаскиванием. */
export interface ReorderGameNpcData {
  npcId: number;
  folderCode: string;
  /** Строка, перед/после которой вставляется НПС; null — в конец. */
  targetNpcId: number | null;
  placement: 'before' | 'after';
}
