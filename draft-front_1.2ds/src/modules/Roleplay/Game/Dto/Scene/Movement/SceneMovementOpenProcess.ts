/** Открытый процесс движения, который переходит в следующий ход. */
export interface SceneMovementOpenProcess {
  ruleCode: string;
  stepCode: string;
  /** Шаг можно повторять в том же процессе (self-edge). */
  repeatable: boolean;
}
