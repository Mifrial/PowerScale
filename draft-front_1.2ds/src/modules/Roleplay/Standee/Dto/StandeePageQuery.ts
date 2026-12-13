/** Запрос страницы наборов моделек. */
export interface StandeePageQuery {
  /** Подстрока кода или названия. */
  q?: string;
  /** Только активные или только отключённые. */
  isActive?: boolean;
  /** Только показанные в выборе или только снятые. */
  isListed?: boolean;
  /** Размер страницы. */
  limit: number;
  /** Сдвиг. */
  offset: number;
}
