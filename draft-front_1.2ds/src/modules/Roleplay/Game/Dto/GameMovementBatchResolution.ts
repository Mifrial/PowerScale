/** Итог пакетного движения: сколько шагов применилось и почему остановка. */
export interface GameMovementBatchResolution {
  applied: number;
  total: number;
  status: 'completed' | 'interrupted' | 'blocked';
  /** Ошибка шага, на котором пачка остановилась, или null. */
  error: { code: string; message: string } | null;
  /** Процесс закрыт сервером: продолжать его не нужно. */
  closed: boolean;
}
