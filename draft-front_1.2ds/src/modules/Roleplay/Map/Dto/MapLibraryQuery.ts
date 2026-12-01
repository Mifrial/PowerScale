/** Запрос `map.getLibrary`: счётчики под текущие фильтры. */
export interface MapLibraryQuery {
  ownerId?: number;
  q?: string;
  isArchived?: boolean;
}
