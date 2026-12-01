export interface MapFindPageQuery {
  limit: number;
  offset: number;
  q?: string;
  /** Библиотека; без значения — своя. */
  ownerId?: number;
  /** Папка; '' — корень, без значения — все папки. */
  folderCode?: string;
  isArchived?: boolean;
}
