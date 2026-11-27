/** Файлconductора: строка, которую можно перенести в другую папку. */
export interface ExplorerFile {
  /** Устойчивый идентификатор; у бестиария — `variationId:creatureId`. */
  id: string;
  name: string;
  folderCode: string | null;
  sortOrder: number;
}
