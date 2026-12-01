/** Запрос каталога публичных библиотек. */
export interface MapLibrariesQuery {
  limit: number;
  offset: number;
  q?: string;
}
