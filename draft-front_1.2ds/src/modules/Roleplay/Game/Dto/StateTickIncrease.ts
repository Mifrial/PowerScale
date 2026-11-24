/** Прирост состояния за проход: до/после и объявленная проверка прироста. */
export interface StateTickIncrease {
  code: string;
  before: number;
  after: number;
  checkCode: string | null;
}
