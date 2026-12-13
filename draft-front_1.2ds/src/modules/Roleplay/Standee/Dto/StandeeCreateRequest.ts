/** Вход `standee.create`. */
export interface StandeeCreateRequest {
  /** Стабильный код набора; после создания не меняется. */
  code: string;
  /** Название для списка и выбора внешности. */
  title: string;
}
