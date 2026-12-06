/** Что-то с идентификатором: ассет, код, штамп. */
export interface BrushVariant {
  id: number;
}

/**
 * Выбирает вариант для кисти-набора.
 *
 * Соседние отпечатки не повторяются: два одинаковых спрайта подряд на карте
 * читаются как ошибка, а не как другой камень. Если вариант всего один,
 * повтор неизбежен и он разрешён. `random` передаётся снаружи, чтобы выбор
 * можно было проверить тестом.
 *
 * @param items Доступные варианты.
 * @param lastId Идентификатор прошлого отпечатка или null.
 * @param random Источник случайного числа 0–1.
 *
 * @returns Выбранный вариант или null, если вариантов нет.
 */
export function pickBrushVariant<T extends BrushVariant>(
  items: readonly T[],
  lastId: number | null,
  random: () => number,
): T | null {
  if (items.length === 0) return null;
  if (items.length === 1) return items[0];
  const fresh = lastId === null ? items : items.filter((item) => item.id !== lastId);
  const pool = fresh.length > 0 ? fresh : items;
  const index = Math.min(pool.length - 1, Math.max(0, Math.floor(random() * pool.length)));

  return pool[index];
}
