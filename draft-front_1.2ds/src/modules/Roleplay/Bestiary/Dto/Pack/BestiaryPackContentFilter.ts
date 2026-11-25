/** Локальный фильтр содержимого набора: имена и описание раздела. */
export interface BestiaryPackContentFilter {
  /** Имя существа или раздела в нижнем регистре; пустая строка — без отбора по именам. */
  name: string;
  /** Описание раздела в нижнем регистре; null — без отбора по описанию. */
  description: { value: string; exact: boolean } | null;
}
