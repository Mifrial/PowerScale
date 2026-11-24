/** Бросок серверной проверки тика (параметр, порог, увечье). */
export interface StateTickRoll {
  checkCode: string;
  label: string;
  difficulty: number;
  rating: number;
  success: boolean;
}
