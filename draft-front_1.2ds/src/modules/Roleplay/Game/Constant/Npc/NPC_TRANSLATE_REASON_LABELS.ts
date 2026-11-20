/** Подписи причин, по которым НПС не был переведён массово. */
export const NPC_TRANSLATE_REASON_LABELS: Record<string, string> = {
  foreign_space: 'Лист другого мира правил',
  invalid_sheet: 'Лист не собирается на целевой ревизии',
  report_problems: 'При переводе есть проблемы',
  content_changed: 'Пересобрался производный лист',
  conflict: 'Одновременно changed лист',
};
