/**
 * Эффективные доступ и параметры родословной, собранные из активных грантов.
 * `null` в параметрах — грант значение не задавал, действует расовая ссылка или дефолт спеки.
 */
export interface LineageGrantResolution {
  /**
   * Доступные коды каталога `effects_by_code`. `null` — грантов `lineage_access` нет,
   * доступен весь каталог; пустой список означает, что доступ явно закрыт.
   */
  codes: string[] | null;
  /** Переопределение числа выбираемых эффектов (`lineage_modify.x`); `null` — не задано. */
  x: number | null;
  /** Переопределение длительности в ходах (`lineage_modify.n`); `null` — не задано. */
  n: number | null;
  /** Переопределение отката в ходах (`lineage_modify.t`); `null` — не задано. */
  t: number | null;
  /** Суммарная прибавка к числу эффектов (`lineage_modify.x_add`); `null` — правок нет. */
  xAdd: number | null;
  /** Произведение множителей длительности (`lineage_modify.n_factor`); `null` — правок нет. */
  nFactor: number | null;
}
