/**
 * Состояние на персонаже — ссылка на правило + значение. Один и тот же stateRuleCode
 * может встречаться несколько раз (повторы); как они объединяются — решает
 * StateSpec.aggregation правила.
 */
export interface CharacterStateValue {
  /** Id строки листа PHP; на mock-пути нет. */
  id?: number;
  /** Строка пришла из наложенного эффекта, а не из листа: её правят через эффект. */
  runtime?: boolean;
  /** Ключ временной строки (`<эффект>:<состояние>`); только для `runtime`. */
  runtimeId?: string;
  stateRuleCode: string;
  /** flag: не заполняется; number: целое значение. */
  value?: number;
  /** Только для value_type 'dimensional'. */
  dimensionalValue?: { base: number; size: number };
  /** Значения параметров экземпляра по схеме StateSpec.parameters. */
  parameters?: Record<string, unknown>;
  /** Код правила-источника строки (`inventory:id` / грант), не код состояния. */
  sourceRuleCode?: string;
  /** Привязка экземпляра к поддержанию (электрозаряд Генератора). */
  boundSustainId?: string;
  /** Привязка к источнику сотворения (`inventory:id` / `grant:code`). */
  boundSourceKey?: string;
  /** Только для состояния-увечья: срок и флаги этой записи (не суммируется с другими). */
  maim?: {
    permanent: boolean;
    healTotal?: number;
    healUnit?: 'days' | 'decades' | 'months' | 'years';
    lethal?: boolean;
    disfiguring?: boolean;
  };
}
