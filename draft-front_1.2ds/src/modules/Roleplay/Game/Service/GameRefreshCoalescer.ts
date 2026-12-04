/**
 * Схлопывает серию запросов на перечитывание в одно обновление.
 *
 * Сетевой вызов не должен стоять внутри упорядоченной очереди событий:
 * очередь только помечает данные устаревшими, а этот класс перечитывает их
 * один раз, когда события перестали приходить. Пауза нужна исполнителю
 * движения: промежуточные шаги не перечитывают бой.
 */
export class GameRefreshCoalescer {
  private timer: ReturnType<typeof setTimeout> | null = null;
  private running = false;
  private dirty = false;
  private paused = false;

  constructor(
    private readonly refresh: () => Promise<void>,
    private readonly delayMs: number,
  ) {}

  /** Помечает данные устаревшими и планирует обновление. */
  request(): void {
    this.dirty = true;
    this.schedule();
  }

  /** Останавливает обновления на время пакетной операции. */
  pause(): void {
    this.paused = true;
    this.clearTimer();
  }

  /** Возобновляет обновления; `force` — перечитать даже без новых событий. */
  async resume(force = false): Promise<void> {
    this.paused = false;
    if (force) this.dirty = true;
    await this.flush();
  }

  /** Выполняет накопленное обновление немедленно. */
  async flush(): Promise<void> {
    this.clearTimer();
    if (this.paused || this.running || !this.dirty) return;
    this.dirty = false;
    this.running = true;
    try {
      await this.refresh();
    } finally {
      this.running = false;
      if (this.dirty && !this.paused) this.schedule();
    }
  }

  /** Снимает таймер при размонтировании. */
  dispose(): void {
    this.paused = true;
    this.clearTimer();
  }

  private schedule(): void {
    if (this.paused || this.running || this.timer !== null) return;
    this.timer = setTimeout(() => {
      this.timer = null;
      void this.flush();
    }, this.delayMs);
  }

  private clearTimer(): void {
    if (this.timer === null) return;
    clearTimeout(this.timer);
    this.timer = null;
  }
}
