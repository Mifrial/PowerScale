/**
 * Адрес проверки для scoped-эффектов: код проверки и/или характеристика.
 * Коды объединяются по OR; для попадания — отдельная форма.
 */
export type CheckAdvantageQuery =
  | { kind: 'hit' }
  | { kind: 'characteristic'; code: string; checkCode?: string }
  | { kind: 'check'; code: string; characteristicCode?: string };
