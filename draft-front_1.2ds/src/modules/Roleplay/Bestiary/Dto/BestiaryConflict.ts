/** Конфликт авто-remap'а: путь указывает на поле choices для правки. */
export interface BestiaryConflict {
  code: string;
  message: string;
  path?: string;
  stage?: string;
}
