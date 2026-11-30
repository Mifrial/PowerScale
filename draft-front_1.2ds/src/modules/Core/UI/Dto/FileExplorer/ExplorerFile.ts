/** Файлconductора: строка, которую можно перенести в другую папку. */
export interface ExplorerFile {
  /** Устойчивый идентификатор; у бестиария — `variationId:creatureId`. */
  id: string;
  name: string;
  /** Подпись под названием; пусто — строка без второй линии. */
  subtitle?: string;
  folderCode: string | null;
  sortOrder: number;
}
