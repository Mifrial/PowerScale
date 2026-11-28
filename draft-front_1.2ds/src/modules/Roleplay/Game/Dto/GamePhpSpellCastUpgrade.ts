/** Выбранное улучшение каста для серверного запроса. */
export interface GamePhpSpellCastUpgrade {
  code: string;
  /** Только для улучшения с шагами: пробитие, дальность или заём ресурса. */
  value?: number;
  /** Только для `resource_spend`: строка `sheet.items`, из которой тратится мана. */
  sourceKey?: string;
}
